<?php
// Sayfa otomatik kayit: editor her degisikligi buraya yazar (debounce'lu).
// POST {id?, title, slug, body, template?, cover_image?, cover_alt?, descr?, parent_id?, sort_order?}
// Yeni kayit taslak acilir; mevcut kaydin durumu DEGISTIRILMEZ (yayindan dusurmez).
// Her cagrida onceki icerik page_revisions'a anlik goruntu olarak saklanir (son 20).
// Yayın kurallari uygulanmaz, site yeniden uretilmez.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'pages_autosave', 30, 60);

$b = body();
$id = (int)($b['id'] ?? 0);
$title = trim((string)($b['title'] ?? ''));
$slug = trim((string)($b['slug'] ?? ''));
$short = mb_substr(trim((string)($b['short'] ?? '')), 0, 120);
$category = mb_substr(trim((string)($b['category'] ?? '')), 0, 64);
$categoryId = (int)($b['category_id'] ?? 0) > 0 ? (int)($b['category_id'] ?? 0) : null;
if ($categoryId !== null) {
    $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? LIMIT 1');
    $chk->execute([$categoryId]);
    if (!$chk->fetch()) $categoryId = null;
}
$body = (string)($b['body'] ?? '');
if ($title === '' || $slug === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) fail('required', 422);
$templateRaw = strtolower(trim((string)($b['template'] ?? '')));
if ($templateRaw === '' || $templateRaw === 'standard' || $templateRaw === 'page.html') {
    $template = null;
} elseif ($templateRaw === 'document') {
    $template = 'document';
} else {
    fail('template', 422);
}
$coverImage = trim((string)($b['cover_image'] ?? ''));
if ($coverImage !== '' && (!preg_match('#^(uploads/|assets/)#', $coverImage) || str_contains($coverImage, '..'))) fail('cover', 422);
$coverAlt = mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200);
$descr = mb_substr(trim((string)($b['descr'] ?? '')), 0, 200);
$ozet = trim((string)($b['ozet'] ?? ''));
$faqRaw = $b['faq'] ?? [];
if (!is_array($faqRaw)) $faqRaw = [];
$faq = array_values(array_filter(array_map(static function ($f) {
    if (!is_array($f)) return null;
    $q = mb_substr(trim((string)($f[0] ?? '')), 0, 200);
    $a = mb_substr(trim((string)($f[1] ?? '')), 0, 2000);
    // Soru yeterli: cevap bos olabilir (briften on doldurma; basim tam cift ister).
    return $q !== '' ? [$q, $a] : null;
}, $faqRaw)));
if (count($faq) > 10) fail('faq', 422);
$faqJson = json_encode($faq, JSON_UNESCAPED_UNICODE);
$seoScore = min(100, max(0, (int)($b['seo_score'] ?? 50)));
$scheduledAt = trim((string)($b['scheduled_at'] ?? ''));
if ($scheduledAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $scheduledAt)) fail('scheduled_at', 422);
if ($scheduledAt !== '' && strlen($scheduledAt) === 10) $scheduledAt .= ' 09:00:00';
$parentId = (int)($b['parent_id'] ?? 0);
if ($parentId < 0) fail('parent', 422);
$sortOrder = max(-9999, min(9999, (int)($b['sort_order'] ?? 0)));

$chk = $pdo->prepare('SELECT id FROM pages WHERE slug = ? LIMIT 1');
$chk->execute([$slug]);
$hit = $chk->fetch();
if ($hit && (int)$hit['id'] !== $id) fail('slug_taken', 409);
// Eski kurulumda yeni kolonlar yoksa sessizce ac (pages_save ile ayni kume).
// Schema::ensurePages zaten çağrıldı; burada tekrar DDL gerekmez.

try {
    \MiniCms\DB\Schema::ensurePages($pdo);
    $pdo->beginTransaction();
    if ($id > 0) {
        $ex = $pdo->prepare('SELECT title, body, template, parent_id FROM pages WHERE id = ? LIMIT 1 FOR UPDATE');
        $ex->execute([$id]);
        $old = $ex->fetch();
        if (!$old) fail('notfound', 404);
        // Ust sayfa dogrulama (dongu kuramaz).
        $parentDb = null;
        if ($parentId > 0) {
            if ($parentId === $id) fail('parent', 422);
            $pchk = $pdo->prepare('SELECT id, parent_id FROM pages WHERE id = ? LIMIT 1');
            $pchk->execute([$parentId]);
            $prow = $pchk->fetch();
            if (!$prow) fail('parent', 422);
            $seen = [$id => true];
            $up = (int)$prow['parent_id'];
            $depth = 0;
            while ($up > 0 && $depth < 10) {
                if (isset($seen[$up])) fail('parent', 422);
                $seen[$up] = true;
                $q = $pdo->prepare('SELECT parent_id FROM pages WHERE id = ? LIMIT 1');
                $q->execute([$up]);
                $r = $q->fetch();
                $up = $r ? (int)$r['parent_id'] : 0;
                $depth++;
            }
            $parentDb = $parentId;
        }
        $pdo->prepare('INSERT INTO page_revisions (page_id, title, body, template) VALUES (?, ?, ?, ?)')
            ->execute([$id, (string)$old['title'], (string)$old['body'], $old['template'] !== null ? (string)$old['template'] : null]);
        $prune = $pdo->prepare('DELETE FROM page_revisions WHERE page_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 20) t)');
        $prune->execute([$id, $id]);
        $upd = $pdo->prepare('UPDATE pages SET title = ?, short = ?, slug = ?, body = ?, template = ?, category = ?, category_id = ?, cover_image = ?, cover_alt = ?, descr = ?, parent_id = ?, sort_order = ?, ozet = ?, faq = ?, seo_score = ?, scheduled_at = ? WHERE id = ?');
        $upd->execute([$title, $short, $slug, $body, $template, $category, $categoryId, ($coverImage !== '' ? $coverImage : null), $coverAlt, $descr, $parentDb, $sortOrder, ($ozet !== '' ? $ozet : null), $faqJson, $seoScore, ($scheduledAt !== '' ? $scheduledAt : null), $id]);
        $newId = $id;
    } else {
        $parentDb = null;
        if ($parentId > 0) {
            $pchk = $pdo->prepare('SELECT id FROM pages WHERE id = ? LIMIT 1');
            $pchk->execute([$parentId]);
            if (!$pchk->fetch()) fail('parent', 422);
            $parentDb = $parentId;
        }
        $ins = $pdo->prepare('INSERT INTO pages (title, short, slug, body, status, template, category, category_id, cover_image, cover_alt, descr, parent_id, sort_order, ozet, faq, seo_score, scheduled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([$title, $short, $slug, $body, 'draft', $template, $category, $categoryId, ($coverImage !== '' ? $coverImage : null), $coverAlt, $descr, $parentDb, $sortOrder, ($ozet !== '' ? $ozet : null), $faqJson, $seoScore, ($scheduledAt !== '' ? $scheduledAt : null)]);
        $newId = (int)$pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') fail('slug_taken', 409);
    throw $e;
}
out(['ok' => true, 'id' => $newId, 'saved_at' => date('c')]);
