<?php
// Ilk yayin suresi raporu (CLI): php scripts/first-run-report.php [--json]
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/app/autoload.php';
require_once $root . '/admin/lib/config-loader.php';
require_once $root . '/admin/lib/FirstRunMetrics.php';

$c = panel_config();
if (!$c) {
    fwrite(STDERR, "panel_config bulunamadi\n");
    exit(1);
}
$pdo = new PDO('mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$report = \FirstRunMetrics::report($pdo);
if (in_array('--json', $argv, true)) {
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    echo 'Baslangic: ' . ($report['started_at'] ?? '-') . "\n";
    echo 'Ilk yayin: ' . ($report['published_at'] ?? '-') . "\n";
    echo 'Sure: ' . ($report['formatted'] ?? '-') . "\n";
}
