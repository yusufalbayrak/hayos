<?php
// Tek istekte icerik + durum (D5). Icerik ve durum degisikligi tek transaction icinde
// olur; ikinci adim basarisizsa icerik de geri alinir. Basaridan sonra site uretilir.
// POST {id?, title, slug, short, descr, category, cover_alt, ozet, body, faq, words,
//       reading_min, seo_score, target: draft|published|scheduled, published_at?}
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$me = requireAuth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/RedirectService.php';
$b = body();
$id = (int)($b['id'] ?? 0);
$target = (string)($b['target'] ?? 'draft');
if (!in_array($target, ['draft', 'published', 'scheduled'], true)) fail('status', 400);
// Yazar kilidi: author yalniz kendi taslagini kaydeder ve yalniz draft hedefler.
if (currentRole() === 'author' && $target !== 'draft') fail('forbidden', 403);
if ($id > 0 && !\MiniCms\Http\Access::canEditPost($pdo, $id, $me, currentRole())) fail('forbidden', 403);
$title = trim((string)($b['title'] ?? ''));
$slug = slugify((string)($b['slug'] ?? ''));
if ($title === '' || $slug === '') fail('required', 422);
if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) fail('slug', 422);
// Temiz yazi URL'si (/<slug>) sayfa dosyalariyla cakismamali.
try {
    $pageClash = $pdo->prepare("SELECT 1 FROM pages WHERE slug = ? AND status <> 'archived' LIMIT 1");
    $pageClash->execute([$slug]);
    if ($pageClash->fetchColumn()) fail('slug_taken', 409);
} catch (Throwable $e) {
    if ($e instanceof \MiniCms\Http\ApiException) throw $e;
}
$faq = $b['faq'] ?? [];
if (!is_array($faq)) $faq = [];
$faq = array_values(array_filter(array_map(function ($f) {
    if (!is_array($f)) return null;
    $q = trim((string)($f[0] ?? ''));
    $a = trim((string)($f[1] ?? ''));
    return ($q !== '' && $a !== '') ? [$q, $a] : null;
}, $faq)));
$pubAt = null;
if ($target === 'published') {
    $pubAt = date('Y-m-d H:i:s');
} elseif ($target === 'scheduled') {
    $pubAt = trim((string)($b['published_at'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $pubAt)) fail('published_at', 422);
    if (strlen($pubAt) === 10) $pubAt .= ' 09:00:00';
    if (strtotime($pubAt) <= time()) fail('published_at_past', 422);
}
$fields = [
    'slug' => $slug,
    'title' => mb_substr($title, 0, 200),
    'short' => mb_substr(trim((string)($b['short'] ?? '')), 0, 120),
    'descr' => mb_substr(trim((string)($b['descr'] ?? '')), 0, 200),
    'category' => mb_substr(trim((string)($b['category'] ?? 'Reklam')), 0, 64),
    'category_id' => (function () use ($b, $pdo) {
        $id = (int)($b['category_id'] ?? 0);
        if ($id <= 0) return null;
        $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? LIMIT 1');
        $chk->execute([$id]);
        return $chk->fetch() ? $id : null;
    })(),
    'cover_alt' => mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200),
    // Davranis: kapak yolu ortak ThemeEditor::safeAssetPath ile dogrulanir (tek kural).
    'cover_image' => (function () use ($b) {
        $safe = ThemeEditor::safeAssetPath((string)($b['cover_image'] ?? ''));
        if ($safe === null) return null;
        return mb_substr($safe, 0, 200);
    })(),
    'ozet' => trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($b['ozet'] ?? '')))),
    'body' => clean_body((string)($b['body'] ?? '')),
    'faq' => json_encode($faq, JSON_UNESCAPED_UNICODE),
    'words' => max(0, (int)($b['words'] ?? 0)),
    'reading_min' => max(1, (int)($b['reading_min'] ?? 1)),
    'seo_score' => min(100, max(0, (int)($b['seo_score'] ?? 0))),
    'meta_title' => mb_substr(trim((string)($b['meta_title'] ?? '')), 0, 200) ?: null,
    'meta_description' => mb_substr(trim((string)($b['meta_description'] ?? '')), 0, 200) ?: null,
    'og_image' => (function () use ($b) {
        $safe = ThemeEditor::safeAssetPath((string)($b['og_image'] ?? ''));
        return $safe !== null ? mb_substr($safe, 0, 200) : null;
    })(),
    'no_index' => !empty($b['no_index']) ? 1 : 0,
];
$chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
$chk->execute([$slug]);
$hit = $chk->fetch();
if ($hit && (int)$hit['id'] !== $id) fail('slug_taken', 409);
try {
    $pdo->beginTransaction();
    $oldRow = null;
    if ($id > 0) {
        $ex = $pdo->prepare('SELECT id, status, file, slug FROM posts WHERE id = ? LIMIT 1 FOR UPDATE');
        $ex->execute([$id]);
        $oldRow = $ex->fetch();
        if (!$oldRow) {
            $pdo->rollBack();
            fail('notfound', 404);
        }
        $set = implode(', ', array_map(function ($k) { return "$k = :$k"; }, array_keys($fields)));
        $stmt = $pdo->prepare("UPDATE posts SET $set, status = :st, published_at = :pub WHERE id = :id");
        $fields['st'] = $target;
        $fields['pub'] = $target === 'draft' ? null : $pubAt;
        $fields['id'] = $id;
        $stmt->execute($fields);
        // Yayindaki yazinin slug'i degistiyse eski adres 301 ile yenisine gider.
        $oldSlug = trim((string)($oldRow['slug'] ?? ''));
        if ($oldSlug !== '' && $oldSlug !== $slug && (string)($oldRow['status'] ?? '') === 'published') {
            $oldFile = trim((string)($oldRow['file'] ?? ''));
            $oldPath = '/' . (string)preg_replace('/\.html$/i', '', basename($oldFile !== '' ? $oldFile : 'article-' . $oldSlug . '.html'));
            $newPath = '/' . $slug;
            RedirectService::recordSlugChange($pdo, $oldPath, $newPath, 'slug-change');
        }
    } else {
        $stmt = $pdo->prepare('INSERT INTO posts (slug, title, short, descr, category, category_id, cover_alt, cover_image, ozet, body, faq, words, reading_min, seo_score, meta_title, meta_description, og_image, no_index, status, published_at, owner_admin_id) VALUES (:slug, :title, :short, :descr, :category, :category_id, :cover_alt, :cover_image, :ozet, :body, :faq, :words, :reading_min, :seo_score, :meta_title, :meta_description, :og_image, :no_index, :st, :pub, :owner)');
        $fields['st'] = $target;
        $fields['pub'] = $target === 'draft' ? null : $pubAt;
        $fields['owner'] = $me;
        $stmt->execute($fields);
        $id = (int)$pdo->lastInsertId();
    }
    $wasPublished = $oldRow && ($oldRow['status'] ?? '') === 'published';
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('posts_publish: ' . $e->getMessage());
    // Paralel istek yarisi: UNIQUE(slug) ihlali 409 olmali, 500 degil.
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
        fail('slug_taken', 409);
    }
    fail('store', 500);
}
try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    \Onboarding::mark($pdo, 'content');
} catch (Throwable $e) {
    error_log('content onboarding: ' . $e->getMessage());
}
$publication = ($target === 'published' || $wasPublished) ? site_rebuild() : ['ok' => true, 'message' => 'Publishing is not needed for a draft'];
audit('posts_publish');
if ($target === 'published' && !empty($publication['ok'])) {
    \MiniCms\Support\Events::emit($pdo, 'post.published', ['id' => $id, 'slug' => $slug, 'title' => $title]);
}
out_with_publication(['id' => $id, 'status' => $target, 'published_at' => $target === 'draft' ? null : $pubAt], $publication);
