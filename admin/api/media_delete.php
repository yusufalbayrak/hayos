<?php
// Medya silme: kullanimdaysa 409 + kullanan yazilar. Varyant dosyasi da silinir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Repositories\MediaRepository;
use MiniCms\Services\MediaService;

$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('id', 400);
$stmt = $pdo->prepare('SELECT filename FROM media WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) fail('notfound', 404);
$dir = (string)$config['paths']['uploads_dir'];
$repo = new MediaRepository($pdo);
$used = $repo->usedIn((string)$row['filename']);
if ($used) fail('in_use', 409, ['posts' => array_slice($used, 0, 5), 'count' => count($used)]);
// Sira: once dosya silinebilirlik/kullanim kontrolu + dosya silme, sonra DB DELETE.
// (Tersi sira dosya kalip DB kaydi giderse yetim dosya birakir.)
try {
    (new MediaService($dir))->delete((string)$row['filename'], $repo);
} catch (RuntimeException $e) {
    // Yaris durumu: ilk kontrolden sonra kullanim baslamissa posts/count bilgisini koru.
    // Baska bir ariza (disk/izin) ise gercek hatayi maskeleme.
    if (!str_starts_with($e->getMessage(), 'in_use')) fail('delete_failed', 500);
    $again = $repo->usedIn((string)$row['filename']);
    $posts = $again ?: $used;
    fail('in_use', 409, ['posts' => array_slice($posts, 0, 5), 'count' => count($posts)]);
}
$pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
audit('media_delete', (string)$row['filename']);
out(['ok' => true, 'id' => $id]);
