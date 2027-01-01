<?php
// Posta silme (isimli onay panelde).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$id = (int)($b['id'] ?? 0);
if ($id <= 0) fail('required', 422);
$ex = $pdo->prepare('SELECT id FROM mails WHERE id = ? LIMIT 1');
$ex->execute([$id]);
if (!$ex->fetch()) fail('notfound', 404);
$pdo->prepare('DELETE FROM mails WHERE id = ?')->execute([$id]);
audit('mails.delete', '#' . $id);
out(['ok' => true]);
