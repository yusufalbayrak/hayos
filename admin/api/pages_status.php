<?php
// Sayfa durumu güncelleme (taslak/yayında/arşiv) + site yeniden üretimi.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'pages_status', 60, 60);
$b = body();
$id = (int)($b['id'] ?? 0);
$status = (string)($b['status'] ?? '');
if ($id <= 0) fail('id', 400);
if (!in_array($status, ['draft', 'scheduled', 'published', 'archived'], true)) fail('status', 422);

// Zamanlama: scheduler (publish-due) `scheduled_at <= NOW()` ile yayinlar.
// Status='scheduled' ise vade gerekli; aksi halde sayfa ASLA yayinlanmaz.
$scheduledAt = trim((string)($b['scheduled_at'] ?? ''));
if ($scheduledAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $scheduledAt)) fail('scheduled_at', 422);
if ($scheduledAt !== '' && strtotime($scheduledAt) <= time()) fail('scheduled_at_past', 422);

$cur = $pdo->prepare('SELECT scheduled_at FROM pages WHERE id = ? LIMIT 1');
$cur->execute([$id]);
$row = $cur->fetch();
if (!$row) fail('notfound', 404);
$prevSched = $row['scheduled_at'];
if ($status === 'scheduled') {
    if ($scheduledAt === '' && ($prevSched === null || $prevSched === '')) fail('scheduled_at_required', 422);
    $scheduledAt = $scheduledAt !== '' ? $scheduledAt : (string)$prevSched;
}

try {
    $pdo->prepare('UPDATE pages SET status = ?, scheduled_at = ? WHERE id = ?')->execute([$status, ($scheduledAt !== '' ? $scheduledAt : $prevSched), $id]);
} catch (Throwable $e) {
    error_log('pages_status: ' . $e->getMessage());
    fail('store', 500);
}
audit('pages_status');
out_with_publication(['ok' => true, 'id' => $id, 'status' => $status], site_rebuild());
