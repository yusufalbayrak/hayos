<?php
// Jetonla parola belirleme: tek kullanimlik, 1 saatlik, min 12 karakter.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'auth:reset', 5, 3600);
$b = body();
$token = trim((string)($b['token'] ?? ''));
$next = (string)($b['password'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) fail('token', 422);
if (mb_strlen($next) < 12 || mb_strlen($next) > 200) fail('weak', 422);
$th = hash('sha256', $token);
$st = $pdo->prepare('SELECT id, admin_id, expires_at, used_at FROM password_resets WHERE token_hash = ? LIMIT 1');
$st->execute([$th]);
$r = $st->fetch();
if (!$r || $r['used_at'] !== null || strtotime((string)$r['expires_at']) < time()) fail('token', 422);
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id FROM password_resets WHERE id = ? FOR UPDATE');
    $lock->execute([(int)$r['id']]);
    if (!$lock->fetch()) {
        $pdo->rollBack();
        fail('token', 422);
    }
    $pdo->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([password_hash($next, PASSWORD_DEFAULT), (int)$r['admin_id']]);
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([(int)$r['id']]);
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail('store', 500);
}
audit('auth_reset', 'id=' . (int)$r['admin_id']);
out(['ok' => true]);
