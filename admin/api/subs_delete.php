<?php
// Abone silme.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$id = (int)(body()['id'] ?? 0);
if ($id <= 0) fail('id', 400);
$stmt = $pdo->prepare('DELETE FROM subscribers WHERE id = ?');
$stmt->execute([$id]);
if ($stmt->rowCount() === 0) fail('notfound', 404);
audit('subscribers.delete', '#' . $id);
out(['ok' => true, 'id' => $id]);
