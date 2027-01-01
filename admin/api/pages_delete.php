<?php
// Sayfa silme (kalici). Silinen sayfa statik temada ayni adli dosyayla
// yeniden yayinlanabilir; site yeniden uretilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'pages_delete', 20, 60);
$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('id', 400);

$old = $pdo->prepare('SELECT id, slug, title FROM pages WHERE id = ? LIMIT 1');
$old->execute([$id]);
$page = $old->fetch();
if (!$page) fail('notfound', 404);

try {
    $pdo->prepare('DELETE FROM pages WHERE id = ?')->execute([$id]);
    try {
        $pdo->prepare('DELETE FROM page_revisions WHERE page_id = ?')->execute([$id]);
    } catch (Throwable $e) {
        // Revizyon tablosu yoksa (eski kurulum) sessiz gec.
    }
} catch (Throwable $e) {
    error_log('pages_delete: ' . $e->getMessage());
    fail('store', 500);
}
audit('pages_delete');
out_with_publication(['deleted' => true, 'id' => $id], site_rebuild());
