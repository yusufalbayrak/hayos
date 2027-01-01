<?php
declare(strict_types=1);

namespace MiniCms\Services;

/**
 * Iki ekran goruntusunu piksel bazinda karsilastirir (GD).
 * Esik asilirsa pass=false; rapor mean_abs, changed_pct ve diff PNG icerir.
 */
final class ThemeVisualDiff
{
    /**
     * @param array{threshold?:int,max_changed_pct?:float,diff_path?:string|null} $opts
     * @return array<string,mixed>
     */
    public function compareFiles(string $livePath, string $candidatePath, array $opts = []): array
    {
        if (!is_file($livePath) || !is_file($candidatePath)) {
            throw new \RuntimeException('Karsilastirilacak ekran goruntusu bulunamadi.');
        }
        $live = @imagecreatefromstring((string)file_get_contents($livePath));
        $cand = @imagecreatefromstring((string)file_get_contents($candidatePath));
        if (!$live || !$cand) throw new \RuntimeException('Ekran goruntusu okunamadi (PNG/JPEG bekleniyor).');
        return $this->compareImages($live, $cand, $opts);
    }

    /**
     * @param resource|\GdImage $live
     * @param resource|\GdImage $candidate
     * @param array{threshold?:int,max_changed_pct?:float,diff_path?:string|null} $opts
     * @return array<string,mixed>
     */
    public function compareImages($live, $candidate, array $opts = []): array
    {
        $w1 = imagesx($live); $h1 = imagesy($live);
        $w2 = imagesx($candidate); $h2 = imagesy($candidate);
        $threshold = max(1, min(255, (int)($opts['threshold'] ?? 25)));
        $maxPct = max(0.0, min(100.0, (float)($opts['max_changed_pct'] ?? 2.5)));
        if ($w1 !== $w2 || $h1 !== $h2) {
            return [
                'ok' => true,
                'pass' => false,
                'reason' => 'size_mismatch',
                'width' => $w1, 'height' => $h1,
                'candidate_width' => $w2, 'candidate_height' => $h2,
                'mean_abs' => [255.0, 255.0, 255.0],
                'changed_pct' => 100.0,
                'threshold' => $threshold,
                'max_changed_pct' => $maxPct,
                'diff_path' => null,
            ];
        }
        $diff = null;
        $diffPath = isset($opts['diff_path']) && is_string($opts['diff_path']) && $opts['diff_path'] !== '' ? $opts['diff_path'] : null;
        if ($diffPath !== null) {
            $diff = imagecreatetruecolor($w1, $h1);
            if ($diff !== false) imagefill($diff, 0, 0, imagecolorallocate($diff, 255, 255, 255));
        }
        $red = $diff !== false && $diff !== null ? imagecolorallocate($diff, 255, 0, 0) : 0;
        $changed = 0; $sumR = 0.0; $sumG = 0.0; $sumB = 0.0;
        for ($y = 0; $y < $h1; $y++) {
            for ($x = 0; $x < $w1; $x++) {
                $c1 = imagecolorat($live, $x, $y);
                $c2 = imagecolorat($candidate, $x, $y);
                $r1 = ($c1 >> 16) & 0xFF; $g1 = ($c1 >> 8) & 0xFF; $b1 = $c1 & 0xFF;
                $r2 = ($c2 >> 16) & 0xFF; $g2 = ($c2 >> 8) & 0xFF; $b2 = $c2 & 0xFF;
                $dr = abs($r1 - $r2); $dg = abs($g1 - $g2); $db = abs($b1 - $b2);
                $sumR += $dr; $sumG += $dg; $sumB += $db;
                $isDiff = max($dr, $dg, $db) > $threshold;
                if ($isDiff) $changed++;
                if ($diff !== null && $isDiff) imagesetpixel($diff, $x, $y, $red);
            }
        }
        if ($diff !== null && $diffPath !== null) {
            $dir = dirname($diffPath);
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            imagepng($diff, $diffPath);
        }
        $total = max(1, $w1 * $h1);
        $changedPct = round(100.0 * $changed / $total, 3);
        return [
            'ok' => true,
            'pass' => $changedPct <= $maxPct,
            'reason' => $changedPct <= $maxPct ? 'ok' : 'diff',
            'width' => $w1, 'height' => $h1,
            'mean_abs' => [round($sumR / $total, 2), round($sumG / $total, 2), round($sumB / $total, 2)],
            'changed_pct' => $changedPct,
            'threshold' => $threshold,
            'max_changed_pct' => $maxPct,
            'diff_path' => $diff !== null ? $diffPath : null,
        ];
    }
}
