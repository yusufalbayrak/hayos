<?php
// Sunucu taraflı otomatik kayıt: editör her değişikliği taslak olarak buraya yazar.
// POST {id?, title, slug, body, ozet, descr, ...} -> draft satırı döner. Yayın kuralları uygulanmaz.
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
$me = requireAuth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Repositories\PostRepository;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

$b = body();
$id = (int)($b['id'] ?? 0);
// Sahiplik: yazar yalniz kendi satirini gunceller; yeni satir ona yazilir.
if ($id > 0 && !\MiniCms\Http\Access::canEditPost($pdo, $id, $me, currentRole())) fail('forbidden', 403);
$title = trim((string)($b['title'] ?? ''));
$slug = Str::slugify((string)($b['slug'] ?? ''));
if ($title === '' || $slug === '' || !Validator::slug($slug)) fail('required', 422);
$faq = $b['faq'] ?? [];
if (!is_array($faq)) $faq = [];
$coverImage = trim((string)($b['cover_image'] ?? ''));
if ($coverImage !== '' && (!preg_match('#^(uploads/|assets/)#', $coverImage) || str_contains($coverImage, '..'))) $coverImage = '';
// Yayindaki/zamanlanmis yazi duzenlenirken durum YOK SAYILAMAZ: autosave bu
// yazilari sessizce taslaga cevirmemeli (yayinlanmis icerik siteden duserdi).
// Yalniz taslak satirlar 'draft' olarak islenir; yayin durumu ve vakti korunur.
$keepStatus = 'draft';
$keepPublishedAt = null;
if ($id > 0) {
    $cur = $pdo->prepare('SELECT status, published_at FROM posts WHERE id = ? LIMIT 1');
    $cur->execute([$id]);
    if ($c = $cur->fetch()) {
        $cs = (string)($c['status'] ?? 'draft');
        if (in_array($cs, ['published', 'scheduled'], true)) {
            $keepStatus = $cs;
            $keepPublishedAt = $c['published_at'];
        }
    }
}
$fields = [
    'slug' => $slug,
    'title' => mb_substr($title, 0, 200),
    'short' => mb_substr(trim((string)($b['short'] ?? '')), 0, 120),
    'descr' => mb_substr(trim((string)($b['descr'] ?? '')), 0, 200),
    'category' => mb_substr(trim((string)($b['category'] ?? '')), 0, 64),
    'cover_alt' => mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200),
    'cover_image' => $coverImage !== '' ? mb_substr($coverImage, 0, 200) : null,
    'ozet' => trim((string)($b['ozet'] ?? '')),
    'body' => clean_body((string)($b['body'] ?? '')),
    'faq' => array_values(array_filter(array_map(static function ($f) {
        if (!is_array($f)) return null;
        $q = trim((string)($f[0] ?? ''));
        $a = trim((string)($f[1] ?? ''));
        return ($q !== '' && $a !== '') ? [$q, $a] : null;
    }, $faq))),
    'seo_score' => min(100, max(0, (int)($b['seo_score'] ?? 0))),
    'status' => $keepStatus,
    'published_at' => $keepPublishedAt,
    'owner_admin_id' => $id > 0 ? null : $me,
];
$chk = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
$chk->execute([$slug]);
$hit = $chk->fetch();
if ($hit && (int)$hit['id'] !== $id) fail('slug_taken', 409);
// Revizyon: mevcut içeriği sakla (son 20). INSERT+prune+save tek transaction.
try {
    $pdo->beginTransaction();
    if ($id > 0) {
        $ex = $pdo->prepare('SELECT title, body, ozet, faq FROM posts WHERE id = ? LIMIT 1 FOR UPDATE');
        $ex->execute([$id]);
        if ($old = $ex->fetch()) {
            // Eski/ice aktarilmis yazilarda faq NULL olabilir; (string)NULL = '' MySQL
            // JSON kolonunda 3140 hatasi verir. faqJson NULL/bos degeri '[]' yapar.
            $pdo->prepare('INSERT INTO post_revisions (post_id, title, body, ozet, faq) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, (string)$old['title'], (string)$old['body'], (string)$old['ozet'], PostRepository::faqJson($old['faq'] ?? null)]);
            $prune = $pdo->prepare('DELETE FROM post_revisions WHERE post_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM post_revisions WHERE post_id = ? ORDER BY id DESC LIMIT 20) t)');
            $prune->execute([$id, $id]);
        }
    }
    $repo = new PostRepository($pdo);
    $newId = $repo->save($fields, $id > 0 ? $id : null);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') fail('slug_taken', 409);
    throw $e;
}
out(['ok' => true, 'id' => $newId, 'saved_at' => date('c')]);
