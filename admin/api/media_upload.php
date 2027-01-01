<?php
// Yukleme: gorseller GD ile yeniden kodlanir (metadata temizligi + WebP varyanti),
// pdf/ses/video ham kaydedilir. Tur/boyut dogrulamasi MediaService'de (finfo + limitler).
// multipart/form-data, alan adi: file. Tek hedef: storage/uploads.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
require_once __DIR__ . '/../lib/MediaSchema.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Repositories\MediaRepository;
use MiniCms\Services\MediaService;
use MiniCms\Security\RateLimit;

// Upload kotu kullanimi sinirla: saatte 60 yukleme (oturum bazinda, IP kovasi).
RateLimit::check($pdo, 'media:upload', 60, 3600, RateLimit::trustedProxies());

$f = $_FILES['file'] ?? null;
$folder = trim((string)($_POST['folder'] ?? ''));
if ($folder !== '') {
    $fchk = $pdo->prepare('SELECT id FROM media_folders WHERE name = ? LIMIT 1');
    $fchk->execute([$folder]);
    if (!$fchk->fetch()) fail('folder', 422);
}
$base = preg_replace('/[^a-z0-9-]+/', '-', strtolower(pathinfo((string)($f['name'] ?? 'dosya'), PATHINFO_FILENAME)));
$base = trim((string)preg_replace('/-+/', '-', (string)$base), '-') ?: 'dosya';
$base = mb_substr($base, 0, 80);
$dir = (string)$config['paths']['uploads_dir'];
if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) fail('storage', 500);
$svc = new MediaService($dir);
try {
    $stored = $svc->store($f ?? [], $base);
} catch (RuntimeException $e) {
    fail($e->getMessage(), in_array($e->getMessage(), ['type', 'dimensions', 'size', 'file'], true) ? 422 : 500);
}
try {
    if (class_exists('MediaSchema')) MediaSchema::ensureVariants($pdo);
    $pdo->beginTransaction();
    $variantsJson = json_encode($stored['variants'] ?? [], JSON_UNESCAPED_SLASHES);
    $stmt = $pdo->prepare('INSERT INTO media (filename, orig_name, folder, mime, size_kb, width, height, variants) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$stored['filename'], (string)$f['name'], $folder, $stored['mime'], $stored['size_kb'], $stored['width'], $stored['height'], $variantsJson]);
    $id = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $svc->delete($stored['filename'], new MediaRepository($pdo));
    fail('store', 500);
}
audit('media_upload', $stored['filename']);
out(['ok' => true, 'id' => $id, 'filename' => $stored['filename'], 'variant' => $stored['variant'], 'variants' => $stored['variants'] ?? [], 'width' => $stored['width'], 'height' => $stored['height'], 'kind' => $stored['kind']], 201);
