<?php
// API anahtarlari: liste / uret (ham deger TEK sefer doner) / sil (admin only).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');

use MiniCms\Security\ApiKey;
use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $rows = $pdo->query('SELECT k.id, k.name, k.prefix, k.scope, k.last_used_at, k.created_at, a.username FROM api_keys k JOIN admins a ON a.id = k.admin_id ORDER BY k.id DESC LIMIT 100')->fetchAll();
    out(['ok' => true, 'keys' => $rows]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'apikeys:write', 20, 600);
$b = body();
$action = (string)($b['action'] ?? '');
if ($action === 'create') {
    $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 80);
    if ($name === '') fail('required', 422);
    $m = ApiKey::mint();
    $pdo->prepare('INSERT INTO api_keys (admin_id, name, key_hash, prefix, scope) VALUES (?, ?, ?, ?, ?)')
        ->execute([(int)$_SESSION['admin_id'], $name, $m['hash'], $m['prefix'], 'read']);
    audit('apikey_create', $name . ' ' . $m['prefix']);
    out(['ok' => true, 'key' => $m['key'], 'prefix' => $m['prefix']], 201);
}
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $pdo->prepare('DELETE FROM api_keys WHERE id = ?')->execute([$id]);
    audit('apikey_delete', 'id=' . $id);
    out(['ok' => true]);
}
fail('action', 400);
