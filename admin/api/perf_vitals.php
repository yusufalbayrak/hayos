<?php
// Hiz motoru ozeti: Core Web Vitals (RUM p75) + Cloudflare onbellek durumu.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/WebVitals.php';
require_once __DIR__ . '/../lib/CachePurge.php';

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') fail('method', 405);
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$days = max(1, min(365, (int)($_GET['days'] ?? 30)));
WebVitals::ensure($pdo);
$cf = CachePurge::status($pdo, $storage);
out([
    'ok' => true,
    'summary' => WebVitals::summary($pdo, $days),
    'ratings' => WebVitals::RATINGS,
    'cloudflare' => ['configured' => $cf['configured'], 'last' => CachePurge::last($storage)],
]);
