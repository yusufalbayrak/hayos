<?php
declare(strict_types=1);

namespace MiniCms\Services;

/**
 * Kaynak site ile yayinlanan HayOS sitesinin ayni viewport ekran goruntulerini
 * alip ThemeVisualDiff ile karsilastirir. Playwright/Node gerektirir; yoksa
 * kontrollu sekilde skipped doner.
 */
final class ThemeVisualVerifier
{
    /**
     * @param array{width?:int,height?:int,max_changed_pct?:float,threshold?:int,report_dir?:string,timeout?:int} $opts
     * @return array<string,mixed>
     */
    public function verify(string $sourceUrl, string $candidateUrl, array $opts = []): array
    {
        if (getenv('HAYOS_VISUAL_DIFF') === '0') {
            return ['ok' => false, 'skipped' => true, 'error' => 'HAYOS_VISUAL_DIFF=0'];
        }
        $root = dirname(__DIR__, 2);
        $script = $root . '/scripts/theme-screenshot.mjs';
        if (!is_file($script)) return ['ok' => false, 'skipped' => true, 'error' => 'theme-screenshot.mjs not found'];
        $node = trim((string)(getenv('HAYOS_NODE_BIN') ?: 'node'));
        $width = (int)($opts['width'] ?? 1440);
        $height = (int)($opts['height'] ?? 900);
        $dir = (string)($opts['report_dir'] ?? ($root . '/storage/cache/visual-diff'));
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'skipped' => true, 'error' => 'Report directory could not be created'];
        }
        $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $livePng = $dir . '/' . $stamp . '-live.png';
        $stagePng = $dir . '/' . $stamp . '-stage.png';
        $diffPng = $dir . '/' . $stamp . '-diff.png';
        $timeout = (int)($opts['timeout'] ?? 60);
        foreach ([[$sourceUrl, $livePng], [$candidateUrl, $stagePng]] as [$url, $out]) {
            $cmd = escapeshellarg($node) . ' ' . escapeshellarg($script)
                . ' --url=' . escapeshellarg($url)
                . ' --out=' . escapeshellarg($out)
                . ' --width=' . $width . ' --height=' . $height;
            $run = $this->run($cmd, $root, $timeout);
            if ($run['code'] !== 0 || !is_file($out)) {
                return ['ok' => false, 'skipped' => true, 'error' => 'Ekran goruntusu alinamadi: ' . mb_substr(trim($run['output']), 0, 240)];
            }
        }
        try {
            $report = (new ThemeVisualDiff())->compareFiles($livePng, $stagePng, [
                'diff_path' => $diffPng,
                'max_changed_pct' => (float)($opts['max_changed_pct'] ?? 2.5),
                'threshold' => (int)($opts['threshold'] ?? 25),
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'skipped' => true, 'error' => $e->getMessage()];
        }
        return $report + [
            'source_url' => $sourceUrl,
            'candidate_url' => $candidateUrl,
            'live_screenshot' => $livePng,
            'stage_screenshot' => $stagePng,
        ];
    }

    /** @return array{code:int,output:string} */
    private function run(string $cmd, string $cwd, int $timeout): array
    {
        if (!function_exists('proc_open')) return ['code' => 127, 'output' => 'proc_open kapali'];
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = @proc_open($cmd, $spec, $pipes, $cwd);
        if (!is_resource($proc)) return ['code' => 127, 'output' => 'komut baslatilamadi'];
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $start = microtime(true);
        while (true) {
            $status = proc_get_status($proc);
            $out .= (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
            if (!$status['running']) break;
            if (microtime(true) - $start > $timeout) {
                @proc_terminate($proc);
                $out .= "\nzaman asimi";
                break;
            }
            usleep(100000);
        }
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        return ['code' => $code, 'output' => $out];
    }
}
