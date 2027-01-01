<?php
// Revizyon geçmişi: liste + geri yükle.
// ?scope=post (varsayılan) -> post_revisions/posts; ?scope=page -> page_revisions/pages.
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
$me = requireAuth();
$action = (string)($_GET['action'] ?? 'list');
$scope = (string)($_GET['scope'] ?? 'post');
if (!in_array($scope, ['post', 'page'], true)) fail('scope', 400);
// Sayfa revizyonlari editor+ erisimine aciktir (pages modulu editor kapisi).
if ($scope === 'page' && !\MiniCms\Http\Access::allows(currentRole(), 'editor')) fail('forbidden', 403);
if ($action === 'list') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    if ($scope === 'post' && !\MiniCms\Http\Access::canEditPost($pdo, $id, $me, currentRole())) fail('forbidden', 403);
    if ($scope === 'page') {
        $s = $pdo->prepare('SELECT id, title, created_at, CHAR_LENGTH(body) AS body_len FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 20');
        $s->execute([$id]);
        out(['ok' => true, 'revisions' => $s->fetchAll()]);
    }
    $s = $pdo->prepare('SELECT id, title, created_at, CHAR_LENGTH(body) AS body_len FROM post_revisions WHERE post_id = ? ORDER BY id DESC LIMIT 20');
    $s->execute([$id]);
    out(['ok' => true, 'revisions' => $s->fetchAll()]);
}
if ($action === 'body') {
    // Revizyonun tam body'sini getir (diff için)
    $rid = (int)($_GET['rev_id'] ?? 0);
    if ($rid <= 0) fail('required', 422);
    if ($scope === 'post') {
        $owner = $pdo->prepare('SELECT post_id FROM post_revisions WHERE id = ? LIMIT 1');
        $owner->execute([$rid]);
        $postId = $owner->fetchColumn();
        if (!$postId || !\MiniCms\Http\Access::canEditPost($pdo, (int)$postId, $me, currentRole())) fail('forbidden', 403);
    }
    if ($scope === 'page') {
        $s = $pdo->prepare('SELECT id, title, body, template, created_at FROM page_revisions WHERE id = ? LIMIT 1');
        $s->execute([$rid]);
        $rev = $s->fetch();
        if (!$rev) fail('notfound', 404);
        out(['ok' => true, 'revision' => $rev]);
    }
    $s = $pdo->prepare('SELECT id, title, body, ozet, faq, created_at FROM post_revisions WHERE id = ? LIMIT 1');
    $s->execute([$rid]);
    $rev = $s->fetch();
    if (!$rev) fail('notfound', 404);
    $rev['faq'] = $rev['faq'] !== null ? json_decode((string)$rev['faq'], true) : [];
    out(['ok' => true, 'revision' => $rev]);
}
if ($action === 'restore') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    requireRole('editor');
    $b = body();
    $rid = (int)($b['revision_id'] ?? 0);
    if ($rid <= 0) fail('required', 422);
    // Sahiplik bağı: istemci hangi kaydın revizyonunu istediğini söyler;
    // revizyon başka bir kayda aitse yıkıcı ezmeyi engelle.
    $wantId = (int)($b['id'] ?? 0);
    if ($scope === 'page') {
        $s = $pdo->prepare('SELECT * FROM page_revisions WHERE id = ? LIMIT 1');
        $s->execute([$rid]);
        $rev = $s->fetch();
        if (!$rev) fail('notfound', 404);
        if ($wantId > 0 && (int)$rev['page_id'] !== $wantId) fail('mismatch', 409);
        $owner = $pdo->prepare('SELECT id, status, title, body, template FROM pages WHERE id = ? LIMIT 1');
        $owner->execute([(int)$rev['page_id']]);
        $page = $owner->fetch();
        if (!$page) fail('notfound', 404);
        // Güvenlik ağı: mevcut içeriği revizyona al, geri yükleme asla yıkıcı olmasın.
        $pdo->prepare('INSERT INTO page_revisions (page_id, title, body, template) VALUES (?, ?, ?, ?)')
            ->execute([(int)$page['id'], (string)$page['title'], (string)$page['body'], $page['template'] !== null ? (string)$page['template'] : null]);
        $updated = $pdo->prepare('UPDATE pages SET title = ?, body = ?, template = ? WHERE id = ?');
        $updated->execute([(string)$rev['title'], (string)$rev['body'], $rev['template'] !== null ? (string)$rev['template'] : null, (int)$rev['page_id']]);
        if ($updated->rowCount() === 0) fail('notfound', 404);
        audit('page_revision_restore', (string)$rid);
        $publication = ((string)$page['status'] === 'published') ? site_rebuild() : ['ok' => true, 'message' => 'Taslak revizyonu'];
        out_with_publication(['page_id' => (int)$rev['page_id']], $publication);
    }
    $s = $pdo->prepare('SELECT * FROM post_revisions WHERE id = ? LIMIT 1');
    $s->execute([$rid]);
    $rev = $s->fetch();
    if (!$rev) fail('notfound', 404);
    if ($wantId > 0 && (int)$rev['post_id'] !== $wantId) fail('mismatch', 409);
    // Sahiplik: revizyonun yazisi duruyor mu?
    $owner = $pdo->prepare('SELECT id, status, title, body, ozet, faq FROM posts WHERE id = ? LIMIT 1');
    $owner->execute([(int)$rev['post_id']]);
    $post = $owner->fetch();
    if (!$post) fail('notfound', 404);
    // Güvenlik ağı: mevcut içeriği revizyona al, geri yükleme asla yıkıcı olmasın.
    $pdo->prepare('INSERT INTO post_revisions (post_id, title, body, ozet, faq) VALUES (?, ?, ?, ?, ?)')
        ->execute([(int)$post['id'], (string)$post['title'], (string)$post['body'], (string)$post['ozet'], \MiniCms\Repositories\PostRepository::faqJson($post['faq'] ?? null)]);
    $updated = $pdo->prepare('UPDATE posts SET title = ?, body = ?, ozet = ?, faq = ? WHERE id = ?');
    $updated->execute([(string)$rev['title'], (string)$rev['body'], (string)$rev['ozet'], \MiniCms\Repositories\PostRepository::faqJson($rev['faq'] ?? null), (int)$rev['post_id']]);
    if ($updated->rowCount() === 0) fail('notfound', 404);
    audit('revision_restore', (string)$rid);
    $publication = ((string)$post['status'] === 'published') ? site_rebuild() : ['ok' => true, 'message' => 'Taslak revizyonu'];
    out_with_publication(['post_id' => (int)$rev['post_id']], $publication);
}
fail('action', 400);
