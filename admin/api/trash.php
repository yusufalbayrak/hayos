<?php
// Cop kutusu: liste / geri al / kalici sil. 30 gunden eski kayitlar listede gorunmez.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    $stmt = $pdo->query("SELECT id, kind, ref_id, title, deleted_at FROM trash WHERE deleted_at > NOW() - INTERVAL 30 DAY ORDER BY deleted_at DESC");
    out(['ok' => true, 'trash' => $stmt->fetchAll()]);
}
if ($method !== 'POST') fail('method', 405);
requireRole('editor');
$b = body();
$action = (string)($b['action'] ?? '');
$tid = (int)($b['id'] ?? 0);
if ($tid <= 0 || !in_array($action, ['restore', 'purge'], true)) fail('required', 422);
$t = $pdo->prepare('SELECT * FROM trash WHERE id = ? LIMIT 1');
$t->execute([$tid]);
$row = $t->fetch();
if (!$row) fail('notfound', 404);
if ($action === 'purge') {
    requireRole('admin');
    $pdo->prepare('DELETE FROM trash WHERE id = ?')->execute([$tid]);
    audit('trash.purge', 'trash#' . $tid);
    out(['ok' => true, 'purged' => true]);
}
$data = json_decode((string)$row['payload'], true) ?: [];
$post = $data['post'] ?? [];
$trs = $data['translations'] ?? [];
if (!$post || !isset($post['slug'], $post['title'])) fail('corrupt', 422);
try {
    $pdo->beginTransaction();
    // Satiri kilitle: paralel restore ayni kaydi iki kez islemesin.
    $lock = $pdo->prepare('SELECT id FROM trash WHERE id = ? FOR UPDATE');
    $lock->execute([$tid]);
    if (!$lock->fetch()) {
        $pdo->rollBack();
        fail('notfound', 404);
    }
    $chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1 FOR UPDATE');
    $chk->execute([(string)$post['slug']]);
    if ($chk->fetch()) {
        $pdo->rollBack();
        fail('slug_taken', 409);
    }
    $cols = ['slug', 'file', 'title', 'short', 'descr', 'category', 'status', 'published_at', 'cover_alt', 'cover_image', 'ozet', 'body', 'faq', 'words', 'reading_min', 'seo_score', 'owner_admin_id'];
    $vals = [];
    foreach ($cols as $c) $vals[$c] = $post[$c] ?? null;
    $vals['faq'] = is_string($vals['faq']) ? $vals['faq'] : json_encode($vals['faq'] ?? [], JSON_UNESCAPED_UNICODE);
    $ins = $pdo->prepare('INSERT INTO posts (slug, file, title, short, descr, category, status, published_at, cover_alt, cover_image, ozet, body, faq, words, reading_min, seo_score, owner_admin_id) VALUES (:slug, :file, :title, :short, :descr, :category, :status, :published_at, :cover_alt, :cover_image, :ozet, :body, :faq, :words, :reading_min, :seo_score, :owner_admin_id)');
    $ins->execute($vals);
    $newId = (int)$pdo->lastInsertId();
    foreach ((array)$trs as $tr) {
        if (!isset($tr['lang'])) continue;
        $pdo->prepare('INSERT INTO post_translations (post_id, lang, title, descr, ozet, body, faq, cover_alt, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$newId, (string)$tr['lang'], (string)($tr['title'] ?? ''), (string)($tr['descr'] ?? ''), (string)($tr['ozet'] ?? ''), (string)($tr['body'] ?? ''), is_string($tr['faq'] ?? null) ? $tr['faq'] : json_encode($tr['faq'] ?? [], JSON_UNESCAPED_UNICODE), (string)($tr['cover_alt'] ?? ''), (string)($tr['status'] ?? 'draft')]);
    }
    $pdo->prepare('DELETE FROM trash WHERE id = ?')->execute([$tid]);
    $pdo->commit();
    audit('trash.restore', (string)($post['slug'] ?? '') . ' #' . $newId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (($e->getMessage() ?? '') === 'slug_taken') throw $e;
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') fail('slug_taken', 409);
    error_log('trash_restore: ' . $e->getMessage());
    fail('store', 500);
}
$publication = ($post['status'] ?? '') === 'published' ? site_rebuild() : ['ok' => true, 'message' => 'Publishing is not needed'];
out_with_publication(['restored' => true, 'id' => $newId], $publication);
