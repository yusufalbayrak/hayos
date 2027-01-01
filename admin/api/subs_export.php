<?php
// Aboneler: CSV dışa aktarma (istenen filtre ile).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'subs_export', 10, 60);

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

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
    $stmt = $pdo->prepare("
        SELECT id, name, email, status, consent_source, consent_at, confirmed_at, created_at
        FROM subscribers $whereSql
        ORDER BY created_at DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('subs_export: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Subscribers could not be read (database error).']);
}

$csv = fopen('php://temp', 'wb+');
$rowCsv = static function (array $fields) use ($csv): void {
    fputcsv($csv, array_values($fields), ',', '"', '\\');
};
$rowCsv(['id', 'name', 'email', 'status', 'consent_source', 'consent_at', 'confirmed_at', 'created_at']);
foreach ($rows as $row) $rowCsv($row);
rewind($csv);
$csvContent = stream_get_contents($csv);
fclose($csv);

out(['ok' => true, 'csv' => $csvContent, 'count' => count($rows)]);