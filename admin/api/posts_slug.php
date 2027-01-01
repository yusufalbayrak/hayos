<?php
// Slug musaitlik kontrolu. ?slug=&ignore_id=
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
$slug = slugify((string)($_GET['slug'] ?? ''));
$ignore = (int)($_GET['ignore_id'] ?? 0);
if ($slug === '' || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) out(['ok' => true, 'available' => false, 'reason' => 'format']);
$stmt = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
$stmt->execute([$slug]);
$hit = $stmt->fetch();
out(['ok' => true, 'available' => !$hit || (int)$hit['id'] === $ignore]);
