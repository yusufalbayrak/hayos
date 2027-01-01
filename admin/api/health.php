<?php
// Herkese acik saglik ucu: auth YOK, hassas detay YOK (kimlikli admin'e ozel).
// Doner: ok + status(up/degraded/down). Kimlikli istekte detayli kontrol eklenir.
// Ayristirici: sys_health.php (auth'lu, detayli) aynen korunur.
declare(strict_types=1);
require __DIR__ . '/../../app/autoload.php';
require_once __DIR__ . '/../../app/Support/LogDir.php';
require_once __DIR__ . '/../lib/config-loader.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Kimlikli admin mi? Tespit icin oturum okunur; anonim istekte session
// YAZILMAZ (dosya/cerez buyumesin) ve cerez temizlenir (track.php deseni).
$authed = false;
$cfgSess = [];
$sessName = 'minicms_sid';
$cfgFile = dirname(__DIR__, 2) . '/config/defaults.php';
if (is_file($cfgFile)) $cfgSess = (array)require $cfgFile;
$sessName = (string)($cfgSess['product']['session_name'] ?? $sessName);
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name($sessName);
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.cookie_path', '/admin');
    session_start();
    $authed = !empty($_SESSION['admin_id']);
    if (!$authed) {
        session_abort();
        if (isset($_COOKIE[$sessName])) @setcookie($sessName, '', time() - 42000, '/admin');
    }
}

$status = 'up';
$checks = [];
try {
    $cfg = panel_config();
    if (!$cfg) throw new RuntimeException('config yok');
    if ($authed) {
        $pdo = new PDO(
            'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4',
            $cfg['db_user'],
            $cfg['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        $pdo->query('SELECT 1');
        $checks['db'] = true;
    }
} catch (Throwable $e) {
    $status = 'down';
    if ($authed) $checks['error'] = 'db';
}
if ($authed) {
    $root = dirname(__DIR__, 2);
    $logDir = hayos_log_dir();
    $writable = is_dir($logDir) ? is_writable($logDir) : (is_writable(hayos_storage_dir()) || is_writable($root));
    $checks['writable'] = (bool)$writable;
    if (!$checks['writable'] && $status === 'up') $status = 'degraded';
}

http_response_code($status === 'up' ? 200 : 503);
echo json_encode(['ok' => $status === 'up', 'status' => $status, 'checks' => $checks]);