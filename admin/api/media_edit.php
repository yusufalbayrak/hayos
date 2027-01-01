<?php
// Gorsel duzenleme: dondurme (90'in katlari), yatay/dikey cevirme, kirpma.
// Ayni uzantiya yeniden kodlanir; WebP varyanti yenilenir. Sadece gorseller.
// JSON govde: { id, rotate?: 90|180|270|-90, flip_h?, flip_v?, crop?: {x,y,w,h} }
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Security\RateLimit;
use MiniCms\Services\MediaService;

require_once __DIR__ . '/../lib/MediaSchema.php';

RateLimit::check($pdo, 'media:edit', 180, 3600, RateLimit::trustedProxies());

$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('id', 400);

$rotate = (int)($b['rotate'] ?? 0);
if ($rotate % 90 !== 0) fail('rotate', 422);
$rotate %= 360;

$crop = null;
if (isset($b['crop']) && is_array($b['crop'])) {
    $crop = [
        'x' => (int)($b['crop']['x'] ?? 0),
        'y' => (int)($b['crop']['y'] ?? 0),
        'w' => (int)($b['crop']['w'] ?? 0),
        'h' => (int)($b['crop']['h'] ?? 0),
    ];
}
$flipH = !empty($b['flip_h']);
$flipV = !empty($b['flip_v']);
if ($rotate === 0 && $crop === null && !$flipH && !$flipV) fail('noop', 422);

$stmt = $pdo->prepare('SELECT filename FROM media WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) fail('notfound', 404);

$dir = (string)$config['paths']['uploads_dir'];
try {
    $result = (new MediaService($dir))->edit((string)$row['filename'], ['rotate' => $rotate, 'flip_h' => $flipH, 'flip_v' => $flipV, 'crop' => $crop]);
} catch (RuntimeException $e) {
    $msg = $e->getMessage();
    if ($msg === 'notfound') fail('notfound', 404);
    fail($msg, in_array($msg, ['type', 'crop', 'dimensions'], true) ? 422 : 500);
}

MediaSchema::ensureVariants($pdo);
$pdo->prepare('UPDATE media SET size_kb = ?, width = ?, height = ?, variants = ? WHERE id = ?')
    ->execute([$result['size_kb'], $result['width'], $result['height'], json_encode($result['variants'] ?? [], JSON_UNESCAPED_SLASHES), $id]);
audit('media_edit', (string)$row['filename']);
out(['ok' => true, 'id' => $id] + $result);
