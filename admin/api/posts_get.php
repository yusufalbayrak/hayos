<?php
// Tek yazi. ?id=
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) fail('id', 400);
$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) fail('notfound', 404);
// Sahiplik: yazar baskasinin yazisini acamaz.
if (!\MiniCms\Http\Access::canEditPost($pdo, $id, (int)($_SESSION['admin_id'] ?? 0), currentRole())) fail('forbidden', 403);
$row['faq'] = $row['faq'] !== null ? json_decode((string)$row['faq'], true) : [];
$row['meta_title'] = $row['meta_title'] ?? null;
$row['meta_description'] = $row['meta_description'] ?? null;
$row['og_image'] = $row['og_image'] ?? null;
$row['no_index'] = (int)($row['no_index'] ?? 0);
out(['ok' => true, 'post' => $row]);
