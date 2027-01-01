<?php
// Tema gorselini medya kutuphanesine aktar: dosya kopyalanir, tema aynen
// korunur. Kopya normal medya kaydi olur (duzenlenebilir/silinebilir).
// JSON govde: { path: "assets/img/..." } (yalnizca aktif tema, gorsel turler).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Services\MediaService;
use MiniCms\Security\RateLimit;

require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/MediaSchema.php';

RateLimit::check($pdo, 'media:import', 60, 3600, RateLimit::trustedProxies());

$b = body();
$path = rawurldecode(trim((string)($b['path'] ?? '')));
$ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/') || !in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
    fail('path', 422);
}

$repo = new ThemeRepository($pdo, (string)$config['paths']['themes_dir']);
$theme = $repo->getActive();
$base = $theme ? realpath((string)$theme['storage_path']) : false;
$file = ($base !== false && $path !== '') ? realpath($base . '/' . $path) : false;
if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
    fail('notfound', 404);
}
$dir = (string)$config['paths']['uploads_dir'];
if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) fail('storage', 500);
// Daha once aktarilmissa kopya olusmaz: dosya duruyorsa mevcut kayit doner,
// kaybolmussa temadan geri yuklenip kayit onarilir.
$seen = $pdo->prepare('SELECT id, filename FROM media WHERE theme_path = ? LIMIT 1');
$seen->execute([$path]);
if ($hit = $seen->fetch()) {
    $id = (int)$hit['id'];
    if (is_file($dir . '/' . basename((string)$hit['filename']))) {
        out(['ok' => true, 'id' => $id, 'filename' => (string)$hit['filename'], 'duplicate' => true]);
    }
    $stem = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string)pathinfo($path, PATHINFO_FILENAME)));
    $stem = trim((string)preg_replace('/-+/', '-', (string)$stem), '-') ?: 'tema';
    try {
        $stored = (new MediaService($dir))->import($file, mb_substr($stem, 0, 80));
    } catch (RuntimeException $e) {
        fail($e->getMessage(), in_array($e->getMessage(), ['type', 'dimensions', 'size', 'notfound'], true) ? 422 : 500);
    }
    MediaSchema::ensureVariants($pdo);
    $pdo->prepare('UPDATE media SET filename = ?, mime = ?, size_kb = ?, width = ?, height = ?, variants = ? WHERE id = ?')
        ->execute([$stored['filename'], $stored['mime'], $stored['size_kb'], $stored['width'], $stored['height'], json_encode($stored['variants'] ?? [], JSON_UNESCAPED_SLASHES), $id]);
    audit('media_import_restore', $path . ' -> ' . $stored['filename']);
    out(['ok' => true, 'id' => $id, 'filename' => $stored['filename'], 'restored' => true]);
}
$stem = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string)pathinfo($path, PATHINFO_FILENAME)));
$stem = trim((string)preg_replace('/-+/', '-', (string)$stem), '-') ?: 'tema';
$stem = mb_substr($stem, 0, 80);
try {
    $stored = (new MediaService($dir))->import($file, $stem);
} catch (RuntimeException $e) {
    fail($e->getMessage(), in_array($e->getMessage(), ['type', 'dimensions', 'size', 'notfound'], true) ? 422 : 500);
}
try {
    $stmt = $pdo->prepare('INSERT INTO media (filename, orig_name, folder, theme_path, mime, size_kb, width, height) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$stored['filename'], basename($path), '', $path, $stored['mime'], $stored['size_kb'], $stored['width'], $stored['height']]);
    $id = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    @unlink($dir . '/' . $stored['filename']);
    fail('store', 500);
}
audit('media_import', $path . ' -> ' . $stored['filename']);
out(['ok' => true, 'id' => $id, 'filename' => $stored['filename']], 201);
