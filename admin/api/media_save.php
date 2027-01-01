<?php
// Medya meta duzenleme: alt, caption, yeniden adlandirma (dosya adi degismez).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
require_once __DIR__ . '/../lib/MediaSchema.php';
MediaSchema::ensureTags($pdo);
MediaSchema::ensureDescription($pdo);
$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('id', 400);
// Düz metin alanlar: etiket barındırmaz, saklamadan önce soy (stored-XSS payı).
$text = static fn(string $v, int $max): string => mb_substr(trim(strip_tags($v)), 0, $max);
$stmt = $pdo->prepare('UPDATE media SET alt = ?, caption = ?, description = ?, orig_name = ? WHERE id = ?');
$stmt->execute([
    $text((string)($b['alt'] ?? ''), 200),
    $text((string)($b['caption'] ?? ''), 255),
    $text((string)($b['description'] ?? ''), 2000),
    $text((string)($b['orig_name'] ?? ''), 200),
    $id,
]);
if ($stmt->rowCount() === 0) {
    $ex = $pdo->prepare('SELECT id FROM media WHERE id = ? LIMIT 1');
    $ex->execute([$id]);
    if (!$ex->fetch()) fail('notfound', 404);
}
if (array_key_exists('folder', $b)) {
    $folder = trim((string)$b['folder']);
    if (mb_strlen($folder) > 60 || str_contains($folder, '/')) fail('required', 422);
    if ($folder !== '') {
        $fchk = $pdo->prepare('SELECT id FROM media_folders WHERE name = ? LIMIT 1');
        $fchk->execute([$folder]);
        if (!$fchk->fetch()) fail('folder', 422);
    }
    $pdo->prepare('UPDATE media SET folder = ? WHERE id = ?')->execute([$folder, $id]);
}
if (array_key_exists('tags', $b)) {
    $raw = $b['tags'];
    if (is_string($raw)) $raw = explode(',', $raw);
    if (!is_array($raw)) fail('required', 422);
    $tags = [];
    foreach ($raw as $tag) {
        $tag = mb_strtolower(trim(strip_tags((string)str_replace(',', ' ', (string)$tag))));
        if ($tag === '') continue;
        if (mb_strlen($tag) > 30) fail('required', 422);
        if (!in_array($tag, $tags, true)) $tags[] = $tag;
        if (count($tags) >= 20) break;
    }
    $pdo->prepare('UPDATE media SET tags = ? WHERE id = ?')->execute([implode(',', $tags), $id]);
}
audit('media.save', '#' . $id);
out(['ok' => true, 'id' => $id]);
