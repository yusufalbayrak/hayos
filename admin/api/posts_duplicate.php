<?php
// İçerik kopyalama: mevcut yazıyı taslak olarak kopyala
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$me = requireRole('editor');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$id = (int)(body()['id'] ?? 0);
if ($id <= 0) fail('id', 422);

// Mevcut yazıyı oku
$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$post = $stmt->fetch();
if (!$post) fail('notfound', 404);

// Yeni slug: orijinal + "-copy"
$newSlug = $post['slug'] . '-copy';
$baseSlug = $newSlug;
$counter = 1;
$slugChk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
while (true) {
    $slugChk->execute([$newSlug]);
    if (!$slugChk->fetch()) break;
    $newSlug = $baseSlug . '-' . (++$counter);
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO posts (slug, title, short, descr, category, category_id, cover_alt, cover_image, ozet, body, faq, words, reading_min, seo_score, meta_title, meta_description, og_image, no_index, owner_admin_id, status, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\', NULL)');
    $stmt->execute([
        $newSlug,
        $post['title'] . ' (kopya)',
        $post['short'],
        $post['descr'],
        $post['category'],
        $post['category_id'],
        $post['cover_alt'],
        $post['cover_image'],
        $post['ozet'],
        $post['body'],
        $post['faq'],
        $post['words'],
        $post['reading_min'],
        $post['seo_score'],
        $post['meta_title'],
        $post['meta_description'],
        $post['og_image'],
        $post['no_index'],
        $me,
    ]);
    $newId = (int)$pdo->lastInsertId();

    $pdo->commit();
    audit('posts_duplicate', "$id -> $newId");
    out(['ok' => true, 'id' => $newId, 'slug' => $newSlug]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('posts_duplicate: ' . $e->getMessage());
    fail('store', 500);
}
