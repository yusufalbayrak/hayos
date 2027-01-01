<?php
// Oturum acma. Canonical akis AuthController::login ile birebir tutulur:
// ayni kilit/TOTP/audit kurallari (AuthController::attempt/establish); farkli davranis yok.
// 5 hata / 15 dk -> 15 dk kilit (IP + kullanici). Basarili giris sayaci sifirlar (D7).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use MiniCms\Controllers\AuthController;
use MiniCms\Http\Request;
use MiniCms\Security\RateLimit;

if (Request::method() !== 'POST') fail('method', 405);
// Login CSRF onlemi: POST govdesiyle form-based cross site istekte tarayici
// Origin veya Referer gonderir. Eslesmeyen kaynak reddedilir (login, logout'un
// aksine oturum-bagli CSRF token tasimaz).
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
$check = $origin !== '' ? $origin : $referer;
if ($check !== '') {
    $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqHost = (string)preg_replace('/:\d+$/', '', $reqHost);
    $checkHost = strtolower((string)(parse_url($check, PHP_URL_HOST) ?: $reqHost));
    if ($checkHost !== $reqHost) fail('origin', 403);
}
RateLimit::check($pdo, 'auth:login', 10, 900);
$b = body();
$u = trim((string)($b['username'] ?? ''));
$p = (string)($b['password'] ?? '');
$code = trim((string)($b['totp'] ?? ''));
if (!\MiniCms\Support\Validator::loginId($u) || $p === '') fail('auth', 401);
$r = AuthController::attempt($pdo, $u, $p, $code);
if (!$r['ok']) fail($r['error'], $r['code']);
// Eski kilit/kalp kayit temizligi (24 saatten eski basarisiz denemeler) attempt() icindedir.
$csrf = AuthController::establish($pdo, $r['id']);
out(['ok' => true, 'csrf' => $csrf, 'totp_setup_required' => (bool)($r['totp_setup_required'] ?? false)]);
