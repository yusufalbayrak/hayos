<?php
// Yazi silme: once cop kutusuna tasir (30 gun saklanir), kalici silme ayri adim.
// POST {id} -> cope tasir. POST {id, hard:1} -> cop kaydindan kalici siler.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('id', 400);
if (!empty($b['hard'])) {
    $t = $pdo->prepare('SELECT id, payload FROM trash WHERE kind = ? AND ref_id = ? LIMIT 1');
    $t->execute(['post', $id]);
    $row = $t->fetch();
    if (!$row) fail('notfound', 404);
    $data = json_decode((string)$row['payload'], true) ?: [];
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM trash WHERE id = ?')->execute([(int)$row['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        fail('store', 500);
    }
    out(['ok' => true, 'hard' => true]);
}
$old = $pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
$old->execute([$id]);
$post = $old->fetch();
if (!$post) fail('notfound', 404);
$tr = $pdo->prepare('SELECT lang, title, descr, ozet, body, faq, cover_alt, status FROM post_translations WHERE post_id = ?');
$tr->execute([$id]);
try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO trash (kind, ref_id, title, payload) VALUES (?, ?, ?, ?)')
        ->execute(['post', $id, mb_substr((string)$post['title'], 0, 200), json_encode(['post' => $post, 'translations' => $tr->fetchAll()], JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('posts_delete: ' . $e->getMessage());
    fail('store', 500);
}
$publication = ($post['status'] ?? '') === 'published' ? site_rebuild() : ['ok' => true, 'message' => 'Publishing is not needed'];
audit('posts_delete');
out_with_publication(['trashed' => true, 'id' => $id], $publication);
