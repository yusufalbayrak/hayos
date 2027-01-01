<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

$status = trim((string)($_GET['status'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));
$query = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'updated_at');
$direction = strtolower((string)($_GET['direction'] ?? 'desc'));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = (int)($_GET['per_page'] ?? 25);
$slim = (string)($_GET['slim'] ?? '') === '1';
$maxSeo = $_GET['max_seo'] ?? null;
$allowedStatus = ['draft', 'scheduled', 'published', 'archived'];
$allowedSort = ['title', 'category', 'status', 'seo_score', 'published_at', 'updated_at'];
if ($status !== '' && !in_array($status, $allowedStatus, true)) fail('status', 400);
if (!in_array($sort, $allowedSort, true)) fail('sort', 400);
if (!in_array($direction, ['asc', 'desc'], true)) fail('direction', 400);
if ($slim) {
    if (!in_array($perPage, [10, 25, 50, 100, 250, 500, 1000, 2000], true)) fail('per_page', 400);
} elseif (!in_array($perPage, [10, 25, 50, 100, 250, 500], true)) fail('per_page', 400);
if ($maxSeo !== null) {
    $maxSeo = (int)$maxSeo;
    if ($maxSeo < 0 || $maxSeo > 100) fail('max_seo', 400);
}
if (mb_strlen($query) > 100 || mb_strlen($category) > 64) fail('filter', 400);

$where = [];
$params = [];
if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
if ($category !== '') { $where[] = 'category = ?'; $params[] = $category; }
if ($query !== '') {
    $where[] = "(title LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!' OR category LIKE ? ESCAPE '!')";
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
    array_push($params, $like, $like, $like);
}
if ($maxSeo !== null) { $where[] = 'seo_score <= ?'; $params[] = $maxSeo; }
// Sahiplik: yazar yalniz kendi satirlarini listeler.
if (currentRole() === 'author') { $where[] = 'owner_admin_id = ?'; $params[] = (int)($_SESSION['admin_id'] ?? 0); }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$count = $pdo->prepare('SELECT COUNT(*) FROM posts' . $whereSql);
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;
$sql = $slim
    ? 'SELECT id, slug FROM posts' . $whereSql . " ORDER BY $sort " . strtoupper($direction) . ', id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset
    : 'SELECT id, slug, title, short, category, status, published_at, words, reading_min, seo_score, updated_at FROM posts'
    . $whereSql . " ORDER BY $sort " . strtoupper($direction) . ', id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
out(['ok' => true, 'posts' => $stmt->fetchAll(), 'pagination' => [
    'page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => $pages,
]]);
