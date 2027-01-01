<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/admin/lib/EnvironmentPreflight.php';
require_once dirname(__DIR__, 2) . '/admin/lib/LiveMonitor.php';
require_once dirname(__DIR__, 2) . '/app/Services/BackupService.php';

// 1) Ortam on kontrolu: gerekli ve fallback kontrolleri eksiksiz.
$__preflight = EnvironmentPreflight::check(dirname(__DIR__, 2));
$__keys = array_column($__preflight['checks'], 'key');
t('operasyon: ortam on kontrolu php, eklenti, arsiv ve yazma kontrollerini dondurur', isset($__preflight['ok']) && is_bool($__preflight['ok']) && in_array('php', $__keys, true) && in_array('ext_pdo_mysql', $__keys, true) && in_array('tar', $__keys, true) && in_array('mysqldump', $__keys, true) && in_array('storage', $__keys, true) && in_array('backups', $__keys, true));
$__allBool = true;
foreach ($__preflight['checks'] as $__c) if (!is_bool($__c['ok'] ?? null) || ($__c['label'] ?? '') === '') $__allBool = false;
t('operasyon: on kontrol ogeleri tutarli etiket ve boolean durum tasir', $__allBool);

// 2) Canli izleme: sitemap ayni-host filtresi, kirik/yavas ozet, kaydet/oku.
$__base = 'https://example.com';
$__xml = '<?xml version="1.0"?><urlset>'
    . '<url><loc>https://example.com/</loc></url>'
    . '<url><loc>https://example.com/hakkimizda</loc></url>'
    . '<url><loc>https://baska.example/kotu</loc></url>'
    . '<url><loc>http://example.com/guvensiz</loc></url>'
    . '<url><loc>https://example.com/</loc></url>'
    . '</urlset>';
$__urls = LiveMonitor::parseSitemap($__xml, $__base);
t('operasyon: canli izleme sitemap ayni host ve sema URLlerini secer', $__urls === ['https://example.com/', 'https://example.com/hakkimizda']);
$__summary = LiveMonitor::summarize([
    ['url' => 'https://example.com/', 'status' => 200, 'time_ms' => 120, 'bytes' => 1000],
    ['url' => 'https://example.com/yavas', 'status' => 200, 'time_ms' => 3200, 'bytes' => 2000],
    ['url' => 'https://example.com/kirik', 'status' => 404, 'time_ms' => 80, 'bytes' => 10],
], $__base, '2026-12-28T12:00:00Z', 2500);
t('operasyon: canli izleme kirik ve yavas sayfalari ayirir', $__summary['ok'] === false && $__summary['pages_checked'] === 3 && $__summary['broken_count'] === 1 && $__summary['slow_count'] === 1 && $__summary['broken'][0]['status'] === 404 && $__summary['slow'][0]['time_ms'] === 3200);
$__fakeFetcher = static function (string $url): array {
    if (str_ends_with($url, '/sitemap.xml')) return ['status' => 200, 'time_ms' => 10, 'bytes' => 100, 'body' => '<urlset><url><loc>https://example.com/a</loc></url></urlset>'];
    return ['status' => 200, 'time_ms' => 50, 'bytes' => 500, 'body' => 'ok'];
};
$__report = LiveMonitor::run('https://example.com', 5, 2, 2500, $__fakeFetcher);
$__tmpRoot = sys_get_temp_dir() . '/hayos-live-test-' . bin2hex(random_bytes(4));
mkdir($__tmpRoot . '/storage/seo', 0755, true);
LiveMonitor::save($__report, $__tmpRoot);
$__latest = LiveMonitor::latest($__tmpRoot);
t('operasyon: canli izleme raporu diskten geri okunur', $__report['ok'] === true && $__latest !== null && ($__latest['base_url'] ?? '') === 'https://example.com' && (int)($__latest['pages_checked'] ?? 0) === 1);
@unlink($__tmpRoot . '/storage/seo/live-monitor-latest.json'); @rmdir($__tmpRoot . '/storage/seo'); @rmdir($__tmpRoot . '/storage'); @rmdir($__tmpRoot);

// 3) Yedek provasi: SQL yapisi + uploads guvenlik kontrolu; DB yoksa yapisal mod.
$__pdo = new PDO('sqlite::memory:');
$__backupDir = sys_get_temp_dir() . '/hayos-backup-test-' . bin2hex(random_bytes(4));
mkdir($__backupDir, 0755, true);
$__stamp = '20261228-120000';
$__sql = "-- test dump\nCREATE TABLE `settings` (`k` varchar(32) PRIMARY KEY, `v` text);\n"
    . "CREATE TABLE `admins` (`id` int PRIMARY KEY, `username` varchar(64));\n"
    . "INSERT INTO `settings` VALUES ('site_name','Test');\nINSERT INTO `admins` VALUES (1,'admin');\n";
file_put_contents($__backupDir . '/' . $__stamp . '.sql', $__sql);
$__svc = new \MiniCms\Services\BackupService($__pdo, dirname(__DIR__, 2), $__backupDir);
$__rehearsal = $__svc->rehearse($__stamp);
t('operasyon: yedek provasi sql tablolarini ve zorunlu semayi dogrular', $__rehearsal['ok'] === true && ($__rehearsal['required_missing'] ?? null) === [] && ($__rehearsal['tables'] ?? 0) >= 2 && ($__rehearsal['inserts'] ?? 0) === 2);
t('operasyon: yedek provasi gecici DB yoksa yapisal moda duser', in_array($__rehearsal['mode'] ?? '', ['structural', 'scratch_db'], true));
@unlink($__backupDir . '/' . $__stamp . '.sql'); @rmdir($__backupDir);
$__bad = new \MiniCms\Services\BackupService($__pdo, dirname(__DIR__, 2), sys_get_temp_dir() . '/hayos-empty-' . bin2hex(random_bytes(4)));
t('operasyon: olmayan yedek provasi hata dondurur', ($__bad->rehearse('20261228-120000')['ok'] ?? true) === false);

// 4) Kablolama: API, CLI, panel ve CI.
$__root = dirname(__DIR__, 2);
$__backupsApi = (string)file_get_contents($__root . '/admin/api/backups.php');
$__liveApi = (string)file_get_contents($__root . '/admin/api/live_monitor.php');
$__cli = (string)file_get_contents($__root . '/scripts/monitor-live.php');
$__systemTsx = (string)file_get_contents($__root . '/src/features/operations/system-page.tsx');
$__healthApi = (string)file_get_contents($__root . '/admin/api/sys_health.php');
$__ci = (string)file_get_contents($__root . '/.github/workflows/ci.yml');
t('operasyon: yedek rehearse ucu ve saglik preflight alani bagli', str_contains($__backupsApi, "action === 'rehearse'") && str_contains($__backupsApi, 'rehearse($stamp)') && str_contains($__healthApi, 'EnvironmentPreflight::check'));
t('operasyon: canli izleme API, CLI ve panel karti bagli', str_contains($__liveApi, 'LiveMonitor::run') && str_contains($__cli, 'LiveMonitor::save') && str_contains($__systemTsx, 'LiveMonitorCard') && str_contains($__systemTsx, 'PreflightCard') && str_contains($__systemTsx, "backups.php?action=rehearse"));
t('ci: playwright e2e ve axe kapisi php 8.2 matrisine bagli', str_contains($__ci, 'Playwright E2E + Axe') && str_contains($__ci, "matrix.php == '8.2'") && str_contains($__ci, 'npm run test:e2e') && str_contains($__ci, 'E2E_SKIP_VISUAL'));
