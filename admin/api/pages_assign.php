<?php
// Sabit sayfa atama: 6 rolden biri tek sayfaya baglanir (Ayarlar > Sabit Sayfalar).
// Tek kaynak pages.purpose'tur: onceki tasiyici normale duser, secilen role gecer.
// Yayin ciktisini etkileyebilir (or. checkout noindex) -> site yeniden kurulur.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'pages_assign', 20, 60);

const ASSIGNABLE_ROLES = ['home', 'posts', 'checkout', 'privacy', 'terms', 'distance'];

$b = body();
$role = strtolower(trim((string)($b['role'] ?? '')));
$pageId = (int)($b['page_id'] ?? 0);
if (!in_array($role, ASSIGNABLE_ROLES, true)) fail('role', 422);

try {
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN purpose VARCHAR(24) NOT NULL DEFAULT 'normal' AFTER template");
    } catch (Throwable $e) {
        // Kolon zaten var; yok say.
    }
    if ($pageId > 0) {
        $chk = $pdo->prepare('SELECT id, status FROM pages WHERE id = ? LIMIT 1');
        $chk->execute([$pageId]);
        $row = $chk->fetch();
        if (!$row) fail('notfound', 404);
    }
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE pages SET purpose = ? WHERE purpose = ? AND id <> ?')->execute(['normal', $role, $pageId]);
    if ($pageId > 0) {
        $pdo->prepare('UPDATE pages SET purpose = ? WHERE id = ?')->execute([$role, $pageId]);
    }
    $pdo->commit();
    out_with_publication(['ok' => true, 'role' => $role, 'page_id' => $pageId], site_rebuild());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('pages_assign: ' . $e->getMessage());
    fail('store', 500);
}
