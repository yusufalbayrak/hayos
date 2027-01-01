<?php
// Canli site izleme CLI: php scripts/monitor-live.php [--url=https://...] [--max=20] [--json]
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/app/autoload.php';
require_once $root . '/admin/lib/LiveMonitor.php';
$opts = getopt('', ['url::', 'max::', 'json']);
$url = trim((string)($opts['url'] ?? getenv('HAYOS_MONITOR_URL') ?: ''));
if ($url === '') {
    require_once $root . '/admin/lib/config-loader.php';
    $c = panel_config();
    if ($c) {
        try {
            $pdo = new PDO('mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4', $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $url = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn());
        } catch (Throwable $e) {
            $url = '';
        }
    }
}
$max = max(1, min(100, (int)($opts['max'] ?? 25)));
if (LiveMonitor::normalizeBaseUrl($url) === null) {
    fwrite(STDERR, "Gecerli bir --url ya da settings.domain gerekli\n");
    exit(2);
}
$report = LiveMonitor::run($url, $max);
LiveMonitor::save($report, $root);
if (array_key_exists('json', $opts)) {
    echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    printf("Canli izleme: %s | %d sayfa | kirik %d | yavas %d | ort %d ms\n", (string)$report['base_url'], (int)$report['pages_checked'], (int)$report['broken_count'], (int)$report['slow_count'], (int)$report['avg_ms']);
    foreach ($report['broken'] as $b) echo "  KIRIK {$b['status']} {$b['url']}\n";
    foreach ($report['slow'] as $s) echo "  YAVAS {$s['time_ms']}ms {$s['url']}\n";
}
exit(!empty($report['ok']) ? 0 : 1);
