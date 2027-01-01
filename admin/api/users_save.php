<?php
// Kullanici davet/guncelle: {username, password?, role, status?}. password verilmezse degismez.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'users:save', 20, 600);
$b = body();
$username = trim((string)($b['username'] ?? ''));
$role = (string)($b['role'] ?? '');
$status = (string)($b['status'] ?? 'active');
$password = (string)($b['password'] ?? '');
if (!\MiniCms\Support\Validator::username($username)) fail('username', 422);
$email = trim((string)($b['email'] ?? ''));
if ($email !== '' && (!\MiniCms\Support\Validator::email($email) || mb_strlen($email) > 160)) fail('email', 422);
if (!in_array($role, ['admin', 'editor', 'author'], true)) fail('role', 422);
if (!in_array($status, ['active', 'disabled'], true)) fail('status', 422);
if ($password !== '' && (mb_strlen($password) < 12 || mb_strlen($password) > 200)) fail('weak', 422);
$ex = $pdo->prepare('SELECT id FROM admins WHERE username = ? LIMIT 1');
$ex->execute([$username]);
$row = $ex->fetch();
// 043 oncesi sema: e-posta kolonu yoksa sessizce atlanir (migrate sonrasi dolar).
$hasEmail = true;
try {
    $hasEmail = (bool)$pdo->query("SHOW COLUMNS FROM admins LIKE 'email'")->fetch();
} catch (Throwable $e) {
    $hasEmail = false;
}
if ($email !== '' && $hasEmail) {
    $dup = $pdo->prepare('SELECT id FROM admins WHERE email = ? LIMIT 1');
    $dup->execute([$email]);
    $taken = $dup->fetch();
    if ($taken && (!$row || (int)$taken['id'] !== (int)$row['id'])) fail('email_taken', 422);
}
if ($row) {
    // Kendini pasiflestirme / yetkisini dusurme kilidi: once kontrol, sonra yaz.
    if ((int)$row['id'] === (int)($_SESSION['admin_id'] ?? 0) && ($status !== 'active' || $role !== 'admin')) {
        fail('self_lock', 422);
    }
    if ($password !== '') {
        $pdo->prepare('UPDATE admins SET role = ?, status = ?, pass_hash = ?' . ($hasEmail ? ', email = ?' : '') . ' WHERE id = ?')
            ->execute($hasEmail ? [$role, $status, password_hash($password, PASSWORD_DEFAULT), $email === '' ? null : $email, (int)$row['id']] : [$role, $status, password_hash($password, PASSWORD_DEFAULT), (int)$row['id']]);
    } else {
        $pdo->prepare('UPDATE admins SET role = ?, status = ?' . ($hasEmail ? ', email = ?' : '') . ' WHERE id = ?')
            ->execute($hasEmail ? [$role, $status, $email === '' ? null : $email, (int)$row['id']] : [$role, $status, (int)$row['id']]);
    }
    audit('users_update', $username . ' ' . $role . ' ' . $status);
    out(['ok' => true, 'updated' => true]);
}
$pdo->prepare('INSERT INTO admins (username, pass_hash, role, status, totp_required' . ($hasEmail ? ', email' : '') . ') VALUES (?, ?, ?, ?, 1' . ($hasEmail ? ', ?' : '') . ')')
    ->execute($hasEmail ? [$username, password_hash($password !== '' ? $password : bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $role, $status, $email === '' ? null : $email] : [$username, password_hash($password !== '' ? $password : bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $role, $status]);
audit('users_invite', $username . ' ' . $role);
out(['ok' => true, 'created' => true], 201);
