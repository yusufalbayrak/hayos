<?php
// Kullanicilar: liste (admin only). Parola hash'i ASLA donmez.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') fail('method', 405);
try {
    $rows = $pdo->query('SELECT id, username, email, role, status, created_at, totp_required, (totp_secret IS NOT NULL) AS totp_enabled FROM admins ORDER BY id ASC LIMIT 200')->fetchAll();
} catch (Throwable $e) {
    // 042/043 oncesi sema.
    $rows = $pdo->query('SELECT id, username, role, status, created_at FROM admins ORDER BY id ASC LIMIT 200')->fetchAll();
    foreach ($rows as &$r) { $r['email'] = null; $r['totp_required'] = 0; $r['totp_enabled'] = 0; }
    unset($r);
}
foreach ($rows as &$r) { $r['totp_required'] = (int)($r['totp_required'] ?? 0); $r['totp_enabled'] = (int)($r['totp_enabled'] ?? 0); }
unset($r);
out(['ok' => true, 'users' => $rows]);
