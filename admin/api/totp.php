<?php
// 2FA: kur (secret+QR URL) + doğrula + kapat. Hepsi auth'lu.
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
requireAuth();

use MiniCms\Security\Totp;

$id = (int)$_SESSION['admin_id'];
$action = (string)($_GET['action'] ?? 'status');
if ($action === 'status') {
    $s = $pdo->prepare('SELECT totp_secret FROM admins WHERE id = ? LIMIT 1');
    $s->execute([$id]);
    out(['ok' => true, 'enabled' => (bool)$s->fetchColumn()]);
}
if ($action === 'setup') {
    // Kurulum secret + QR adres uretir; request-forgery ile baslasa bile
    // kayitli oturuma dokunmaz, yalnizca bir pending secret doldurur. Yine de
    // GET ile değişiklik/sürpriz yok: yanlışlıkla preflight/iframeler toleranssız.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $secret = Totp::secret();
    $_SESSION['totp_pending'] = $secret;
    $u = $pdo->prepare('SELECT username FROM admins WHERE id = ? LIMIT 1');
    $u->execute([$id]);
    out(['ok' => true, 'otpauth' => Totp::otpauthUrl($secret, (string)$u->fetchColumn())]);
}
if ($action === 'verify') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $secret = (string)($_SESSION['totp_pending'] ?? '');
    if ($secret === '') fail('setup', 422);
    if (!Totp::verify($secret, (string)(body()['code'] ?? ''))) fail('totp', 401);
    $pdo->prepare('UPDATE admins SET totp_secret = ? WHERE id = ?')->execute([$secret, $id]);
    unset($_SESSION['totp_pending']);
    audit('totp_enable');
    out(['ok' => true]);
}
if ($action === 'disable') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    // Session tek basina yetmemeli: mevcut TOTP kodu zorunlu (yoksa kapatma yok).
    $cur = $pdo->prepare('SELECT totp_secret FROM admins WHERE id = ? LIMIT 1');
    $cur->execute([$id]);
    $existing = (string)$cur->fetchColumn();
    if ($existing !== '') {
        $code = trim((string)(body()['code'] ?? ''));
        if ($code === '' || !Totp::verify($existing, $code)) fail('totp', 401);
    }
    $pdo->prepare('UPDATE admins SET totp_secret = NULL WHERE id = ?')->execute([$id]);
    audit('totp_disable');
    out(['ok' => true]);
}
fail('action', 400);
