<?php
// Yazı çevirisi kaydet/oku. GET ?post_id= / POST {post_id, lang, title, descr, ozet, body, faq, cover_alt, publish?}
// Manuel kayit gozden gecirilmis sayilir: publish=1 yoksa taslak kalir, siteye cikmaz.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
$langs = ['en', 'ar', 'es', 'fr', 'it', 'de', 'pt', 'ru'];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $pid = (int)($_GET['post_id'] ?? 0);
    if ($pid <= 0) fail('id', 400);
    $stmt = $pdo->prepare('SELECT lang, title, descr, ozet, body, faq, cover_alt, status, updated_at FROM post_translations WHERE post_id = ?');
    $stmt->execute([$pid]);
    $rows = $stmt->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $r['faq'] = $r['faq'] !== null ? json_decode((string)$r['faq'], true) : [];
        $out[$r['lang']] = $r;
    }
    out(['ok' => true, 'translations' => $out]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$pid = (int)($b['post_id'] ?? 0);
$lang = strtolower(trim((string)($b['lang'] ?? '')));
if ($pid <= 0 || !in_array($lang, $langs, true)) fail('required', 422);
$ex = $pdo->prepare('SELECT id FROM posts WHERE id = ? LIMIT 1');
$ex->execute([$pid]);
if (!$ex->fetch()) fail('notfound', 404);
$faq = $b['faq'] ?? [];
if (!is_array($faq)) $faq = [];
$faq = array_values(array_filter(array_map(function ($f) {
    if (!is_array($f)) return null;
    $q = trim((string)($f[0] ?? ''));
    $a = trim((string)($f[1] ?? ''));
    return ($q !== '' && $a !== '') ? [$q, $a] : null;
}, $faq)));
$fields = [
    'title' => mb_substr(trim((string)($b['title'] ?? '')), 0, 200),
    'descr' => mb_substr(trim((string)($b['descr'] ?? '')), 0, 200),
    'ozet' => trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($b['ozet'] ?? '')))),
    'body' => clean_body((string)($b['body'] ?? '')),
    'faq' => json_encode($faq, JSON_UNESCAPED_UNICODE),
    'cover_alt' => mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200),
];
$pdo->prepare('INSERT INTO post_translations (post_id, lang, title, descr, ozet, body, faq, cover_alt, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE title = VALUES(title), descr = VALUES(descr), ozet = VALUES(ozet), body = VALUES(body), faq = VALUES(faq), cover_alt = VALUES(cover_alt), status = VALUES(status)')
    ->execute([$pid, $lang, $fields['title'], $fields['descr'], $fields['ozet'], $fields['body'], $fields['faq'], $fields['cover_alt'], !empty($b['publish']) ? 'published' : 'draft']);
$status = !empty($b['publish']) ? 'published' : 'draft';
if ($status === 'published') {
    $publication = site_rebuild();
} else {
    $publication = ['ok' => true, 'message' => 'Publishing is not needed for a draft translation'];
}
out_with_publication(['post_id' => $pid, 'lang' => $lang, 'status' => $status], $publication);
