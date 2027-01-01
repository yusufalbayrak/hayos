<?php
// SEO/GEO sağlık özeti: tüm denetim raporlarını tek kart için birleştirir.
// GET -> {ok, health:{overall, grade, seo, geo, perf, gate, vitals}}.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/SeoHealth.php';

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
out(['ok' => true, 'health' => SeoHealth::collect($pdo, $storage)]);
