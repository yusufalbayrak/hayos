<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$id = (int)(body()['id'] ?? 0);
if ($id < 1) fail('id', 422);
try {
    $pdo->beginTransaction();
    $find = $pdo->prepare('SELECT status FROM posts WHERE id = ? LIMIT 1 FOR UPDATE');
    $find->execute([$id]);
    $row = $find->fetch();
    if (!$row) { $pdo->rollBack(); fail('notfound', 404); }
    $pdo->prepare("UPDATE posts SET status = 'archived', published_at = NULL WHERE id = ?")->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('posts_archive: ' . $e->getMessage());
    fail('store', 500);
}
$publication = (($row['status'] ?? '') === 'published') ? site_rebuild() : ['ok' => true, 'message' => 'Publishing is not needed'];
audit('posts_archive', (string)$id);
out_with_publication(['id' => $id, 'status' => 'archived'], $publication);
