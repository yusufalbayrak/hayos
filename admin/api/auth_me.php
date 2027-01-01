<?php
// Oturum durumu: giris yoksa 401. Yasm suresi config/defaults.php -> session
// (absolute_timeout) uzerinden TEK KAYNAKTAN gelir; `12 * 3600` sabiti
// burada ve HTML giris kapilarinda tekrarlaniyordu, boylece config degisince
// bu kapilar eski surumu uygulamaya devam ediyordu.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
use MiniCms\Http\Middleware;
global $config;
$id = adminId();
if (!$id) fail('auth', 401);
if (isset($_SESSION['login_at']) && Middleware::sessionExpired()) {
    $_SESSION = [];
    session_destroy();
    fail('expired', 401);
}
try {
    $stmt = $pdo->prepare('SELECT id, username, role, totp_secret, totp_required FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
} catch (Throwable $e) {
    // 042 oncesi sema.
    $stmt = $pdo->prepare('SELECT id, username, role FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (is_array($row)) { $row['totp_secret'] = null; $row['totp_required'] = 0; }
}
if (!$row) fail('auth', 401);
// Varsayilan EN YUKSEK yetki ('admin') idi: role NULL/boş/geçersiz olan bir kayit
// panelde yönetici görünürdü. Guvenli varsayilan yok yetkidir; yetki gercek
// rolden okunur (bootstrap.php ile ayni politika).
$role = (string)($row['role'] ?? '');
if (!in_array($role, ['admin', 'editor', 'author'], true)) $role = '';
out(['ok' => true, 'version' => (string)($config['product']['version'] ?? '0.1.0'), 'product' => ['name' => (string)($config['product']['name'] ?? 'HayOS'), 'tagline' => (string)($config['product']['tagline'] ?? 'powered by Yusuf Albayrak'), 'author_url' => (string)($config['product']['author_url'] ?? 'https://yusufalbayrak.dev'), 'version' => (string)($config['product']['version'] ?? '0.1.0')], 'admin' => ['id' => (int)$row['id'], 'username' => $row['username'], 'role' => $role, 'totp_enabled' => !empty($row['totp_secret']), 'totp_setup_required' => !empty($row['totp_required']) && empty($row['totp_secret'])]]);
