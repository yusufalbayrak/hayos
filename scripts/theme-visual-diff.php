<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/autoload.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("cli only\n"); }
$opts = getopt('', ['live:', 'candidate:', 'diff::', 'threshold::', 'max-pct::', 'json']);
foreach (['live', 'candidate'] as $k) {
    if (empty($opts[$k])) {
        fwrite(STDERR, "Kullanim: php scripts/theme-visual-diff.php --live=/tmp/live.png --candidate=/tmp/stage.png [--diff=/tmp/diff.png] [--max-pct=2.5] [--threshold=25] [--json]\n");
        exit(2);
    }
}
try {
    $report = (new \MiniCms\Services\ThemeVisualDiff())->compareFiles(
        (string)$opts['live'],
        (string)$opts['candidate'],
        [
            'diff_path' => isset($opts['diff']) ? (string)$opts['diff'] : null,
            'max_changed_pct' => isset($opts['max-pct']) ? (float)$opts['max-pct'] : 2.5,
            'threshold' => isset($opts['threshold']) ? (int)$opts['threshold'] : 25,
        ]
    );
} catch (Throwable $e) {
    if (array_key_exists('json', $opts)) echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE), "\n";
    else fwrite(STDERR, 'diff hatasi: ' . $e->getMessage() . "\n");
    exit(1);
}
if (array_key_exists('json', $opts)) echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
else echo ($report['pass'] ? 'PASS' : 'FAIL') . " changed={$report['changed_pct']}% mean=" . implode('/', $report['mean_abs']) . "\n";
exit($report['pass'] ? 0 : 1);
