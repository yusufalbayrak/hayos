<?php
// Oturum kapatma (CSRF korumali: POST + token zorunlu).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
out(['ok' => true]);
