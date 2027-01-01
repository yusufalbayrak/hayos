<?php
// Panel SEO panosu: mevcut raporlarin (gate/perf/css/indexnow/gsc) ozeti +
// sayfa bazli eksik listesi. Yalnizca okur; raporlar yayin aninda uretilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/SeoDashboard.php';

$storage = (string)($config['paths']['storage'] ?? '');
if ($storage === '') $storage = dirname(__DIR__, 2) . '/storage';
$siteDir = (string)($config['paths']['public'] ?? dirname(__DIR__, 2) . '/public') . '/site';
$envSite = (string)getenv('HAYOS_SITE_DIR');
if ($envSite !== '') $siteDir = rtrim($envSite, '/');

$settings = [];
try {
    foreach ($pdo->query('SELECT k, v FROM settings')->fetchAll() as $row) {
        $settings[(string)$row['k']] = (string)$row['v'];
    }
} catch (Throwable $e) {
    $settings = [];
}

out([
    'ok' => true,
    'dashboard' => SeoDashboard::build(
        $storage,
        $settings,
        $siteDir,
        rtrim($storage, '/') . '/verification'
    ),
]);
