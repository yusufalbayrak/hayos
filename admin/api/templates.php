<?php
// İçerik şablonları: liste + kaydet
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Security\RateLimit;

$type = (string)($_GET['type'] ?? 'post');
if (!in_array($type, ['post', 'page'], true)) $type = 'post';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    RateLimit::check($pdo, 'templates_list', 30, 60);
    $stmt = $pdo->prepare('SELECT id, name, body, created_at FROM content_templates WHERE type = ? ORDER BY created_at DESC');
    $stmt->execute([$type]);
    out(['ok' => true, 'templates' => $stmt->fetchAll()]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
requireRole('admin');
$b = body();
$id = (int)($b['id'] ?? 0);
$name = trim((string)($b['name'] ?? ''));
$body = (string)($b['body'] ?? '');
if ($name === '') fail('required', 422);
if (mb_strlen($name) > 120) fail('too_long', 422);

if ($id > 0) {
    // Düzenleme: aynı şablonu güncelle (kopya oluşturma).
    $check = $pdo->prepare('SELECT id FROM content_templates WHERE id = ? AND type = ? LIMIT 1');
    $check->execute([$id, $type]);
    if (!$check->fetch()) fail('notfound', 404);
    $stmt = $pdo->prepare('UPDATE content_templates SET name = ?, body = ? WHERE id = ?');
    $stmt->execute([$name, $body, $id]);
    audit('templates_update', $type . ': ' . $name);
    out(['ok' => true, 'id' => $id]);
}

$stmt = $pdo->prepare('INSERT INTO content_templates (type, name, body, created_by) VALUES (?, ?, ?, ?)');
$stmt->execute([$type, $name, $body, (int)($_SESSION['admin_id'] ?? 0)]);
$id = (int)$pdo->lastInsertId();
audit('templates_save', $type . ': ' . $name);
out(['ok' => true, 'id' => $id]);
