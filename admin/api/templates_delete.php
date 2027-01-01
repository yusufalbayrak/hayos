<?php
// Şablon silme
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$id = (int)(body()['id'] ?? 0);
if ($id <= 0) fail('id', 422);

$pdo->prepare('DELETE FROM content_templates WHERE id = ?')->execute([$id]);
audit('templates_delete', (string)$id);
out(['ok' => true]);
