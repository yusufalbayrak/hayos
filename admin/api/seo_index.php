<?php
// SEO indeks takibi: GSC + Bing + Yandex Webmaster ozetleri (entegrasyon
// kasasindaki kimlik bilgileriyle). GET son rapor; POST tazeleme.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/SeoIndex.php';
require_once __DIR__ . '/../lib/seo-index-due.php';

use MiniCms\Security\RateLimit;

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$domain = '';
try {
    $st = $pdo->prepare("SELECT v FROM settings WHERE k='domain' LIMIT 1");
    $st->execute();
    $domain = trim((string)$st->fetchColumn());
} catch (Throwable $e) {
}
if ($domain !== '' && !preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;
$tracker = new SeoIndex($pdo, $storage, $domain);
$schedule = hayos_seo_index_schedule($pdo, 24);

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
    out(['ok' => true, 'report' => SeoIndex::load($storage), 'configured' => $tracker->configured(), 'domain' => $domain, 'schedule' => $schedule]);
}
if ($method !== 'POST') fail('method', 405);

RateLimit::check($pdo, 'seo_index', 10, 3600);
try {
    $report = $tracker->run();
    $okCount = 0;
    foreach ($report['providers'] as $p) if (!empty($p['ok'])) $okCount++;
    audit('seo_index_refresh', 'ok=' . $okCount . '/' . count($report['providers']));
    out(['ok' => true, 'report' => $report, 'configured' => $tracker->configured(), 'schedule' => $schedule]);
} catch (Throwable $e) {
    fail('seo_index_failed', 500, ['message' => $e->getMessage()]);
}
