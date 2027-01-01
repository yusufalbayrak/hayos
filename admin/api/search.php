<?php
// Genel arama: posts + pages (media yok, ağır olur)
// GET q=term&scope=all
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Security\RateLimit;
RateLimit::check($pdo, 'search', 60, 60);

$q = trim((string)($_GET['q'] ?? ''));
$scope = (string)($_GET['scope'] ?? 'all');
if ($q === '') out(['ok' => true, 'results' => []]);
if (mb_strlen($q) > 100) fail('too_long', 400);

$results = [];

// Posts (published only)
if (in_array($scope, ['all', 'posts'], true)) {
    $stmt = $pdo->prepare("SELECT id, title, slug, 'post' as type, published_at FROM posts WHERE status = 'published' AND (title LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!') ORDER BY published_at DESC LIMIT 10");
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $stmt->execute([$like, $like]);
    $results = array_merge($results, $stmt->fetchAll());
}

// Pages (published only)
if (in_array($scope, ['all', 'pages'], true)) {
    $stmt = $pdo->prepare("SELECT id, title, slug, 'page' as type, updated_at as published_at FROM pages WHERE status = 'published' AND (title LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!') ORDER BY updated_at DESC LIMIT 10");
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $stmt->execute([$like, $like]);
    $results = array_merge($results, $stmt->fetchAll());
}

// Sonuçları published_at'a göre sırala (post ve page birlikte)
usort($results, function ($a, $b) {
    return strtotime($b['published_at'] ?? '0') <=> strtotime($a['published_at'] ?? '0');
});

out(['ok' => true, 'results' => array_slice($results, 0, 15)]);
