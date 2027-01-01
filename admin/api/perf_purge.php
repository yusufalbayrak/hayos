<?php
// Cloudflare onbellek temizligini elle tetikler (admin, saatte 10).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/CachePurge.php';

use MiniCms\Security\RateLimit;

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
RateLimit::check($pdo, 'perf_purge', 10, 3600);
$res = CachePurge::purge($pdo, $storage);
audit('cache_purge', !empty($res['ok']) ? 'ok' : (string)($res['error'] ?? 'hata'));
out(['ok' => true, 'result' => $res]);
