<?php
// Aboneler: liste (sayfali + arama + durum filtresi).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'subs_list', 30, 60);

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE ? OR email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($status !== '' && in_array($status = mb_substr($status, 0, 16), ['Aktif', 'Bekliyor', 'Pasif', 'Hata', 'Çıktı'], true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM subscribers $whereSql");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("
        SELECT id, name, email, status, consent_source, confirmed_at, created_at
        FROM subscribers $whereSql
        ORDER BY created_at DESC
        LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $subscribers = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('subs_list: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Subscribers could not be read (database error).']);
}

out([
    'ok' => true,
    'subscribers' => $subscribers,
    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => (int)ceil($total / max(1, $perPage))],
]);