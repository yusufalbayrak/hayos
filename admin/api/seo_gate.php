<?php
// SEO kapisi + performans butcesi raporlari: en son yayinin sayfa sayfa
// hata/uyari listeleri. Raporlar yayin aninda SeoGate / PerfGate tarafindan
// storage/seo/*.json dosyalarina yazilir; bu uc yalnizca okur (read-only).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

require_once __DIR__ . '/../lib/SeoGate.php';
require_once __DIR__ . '/../lib/PerfGate.php';
require_once __DIR__ . '/../lib/IndexNow.php';

$storage = (string)($config['paths']['storage'] ?? '');
$report = $storage !== '' ? SeoGate::loadReport($storage) : null;
$perf = $storage !== '' ? PerfGate::loadReport($storage) : null;
$indexnow = $storage !== '' ? IndexNow::loadReport($storage) : null;
out([
    'ok' => true,
    'report' => $report,
    'perf' => $perf,
    'indexnow' => $indexnow,
    'message' => $report === null ? 'Henüz yayın raporu yok.' : '',
]);
