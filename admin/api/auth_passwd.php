<?php
// Parola degistirme: mevcut dogrulanir, yeni hashlenir. Kolon: admins.pass_hash.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'auth:passwd', 5, 900);
$b = body();
$old = (string)($b['old'] ?? '');
$next = (string)($b['next'] ?? '');
if ($old === '' || mb_strlen($next) < 12 || mb_strlen($next) > 200) fail('weak', 422);
$stmt = $pdo->prepare('SELECT id, pass_hash, totp_secret FROM admins WHERE id = ? LIMIT 1');
$stmt->execute([(int)$_SESSION['admin_id']]);
$row = $stmt->fetch();
if (!$row || !password_verify($old, (string)$row['pass_hash'])) fail('wrong', 403);
// 2FA aciksa sifre degisimi de TOTP ister.
if (!empty($row['totp_secret'])) {
    $code = trim((string)($b['totp'] ?? ''));
    if ($code === '' || !\MiniCms\Security\Totp::verify((string)$row['totp_secret'], $code)) fail('totp', 401);
}
$pdo->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([password_hash($next, PASSWORD_DEFAULT), (int)$row['id']]);
audit('auth_passwd');
out(['ok' => true]);
