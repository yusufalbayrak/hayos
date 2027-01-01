<?php
// Fleet agent ucu: /api/fleet/agent — X-Fleet-Key basligiyla korunur,
// sitenin surum/yayin/tema/eklenti/magaza/SEO/GEO ozetini JSON dondurur.
// Sema yoksa JSON yerine 404 uretebilir; hub her durumda offline isaretler.
declare(strict_types=1);

$__appRoot = dirname(__DIR__);
$__rootFile = __DIR__ . '/app_root.txt';
if (is_file($__rootFile)) {
    $__cand = trim((string)@file_get_contents($__rootFile));
    if ($__cand !== '') {
        if ($__cand[0] !== '/') $__cand = __DIR__ . '/' . $__cand;
        if (is_dir($__cand)) $__appRoot = rtrim($__cand, '/');
    }
}
require_once $__appRoot . '/app/autoload.php';
require_once $__appRoot . '/admin/lib/config-loader.php';
if (!panel_config()) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'not_configured']);
    exit;
}
require $__appRoot . '/app/bootstrap.php';
require_once $__appRoot . '/admin/lib/FleetManager.php';
global $pdo, $config;

use MiniCms\Security\RateLimit;

header('Content-Type: application/json; charset=utf-8');
if (!in_array(($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'POST'], true)) fail('method', 405);
if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['admin_id'])) {
    session_abort();
    $n = session_name();
    if ($n !== '' && isset($_COOKIE[$n])) @setcookie($n, '', time() - 42000, '/admin');
}
$storage = rtrim((string)($config['paths']['storage'] ?? ($__appRoot . '/storage')), '/');
$provided = (string)($_SERVER['HTTP_X_FLEET_KEY'] ?? '');
if (FleetManager::siteKey($pdo) === '') {
    fail('fleet_key_missing', 409, ['message' => 'Fleet anahtarı oluşturulmamış.']);
}
if (FleetManager::siteKey($pdo) !== '' && !RateLimit::hit($pdo, 'fleet_agent', 120, 3600, RateLimit::trustedProxies())) {
    fail('rate_limit', 429, ['message' => 'Çok fazla istek.']);
}
if (!FleetManager::verifyKey($pdo, $provided)) fail('fleet_auth', 401, ['message' => 'Fleet anahtarı geçersiz.']);

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = 'ping';
if ($method === 'POST') {
    $raw = (string)file_get_contents('php://input');
    if (strlen($raw) > 4096) fail('bad_body', 413, ['message' => 'İstek gövdesi çok büyük.']);
    $body = json_decode($raw, true);
    if (!is_array($body)) $body = [];
    $action = trim((string)($body['action'] ?? 'ping'));
    if (!in_array($action, ['ping', 'rebuild', 'cache_purge'], true)) fail('unknown_action', 422, ['message' => 'Bilinmeyen Fleet aksiyonu.']);
}
if ($action === 'ping') out(['ok' => true, 'data' => FleetManager::agentPayload($pdo, $storage, $config)]);

// Toplu/uzaktan aksiyonlar: yalniz izinli liste, ayri hiz siniri.
if (!RateLimit::hit($pdo, 'fleet_action', 20, 3600, RateLimit::trustedProxies())) {
    fail('rate_limit', 429, ['message' => 'Çok fazla Fleet aksiyonu. Lütfen sonra tekrar deneyin.']);
}
$actionOut = ['action' => $action, 'ok' => false, 'skipped' => false, 'message' => '', 'result' => []];
try {
    if ($action === 'rebuild') {
        $res = site_rebuild();
        $ok = !empty($res['ok']);
        $actionOut = ['action' => 'rebuild', 'ok' => $ok, 'skipped' => false, 'message' => (string)($res['message'] ?? ($ok ? 'Site yeniden yayınlandı.' : 'Yeniden yayınlama başarısız.')), 'result' => $res];
    } elseif ($action === 'cache_purge') {
        require_once $__appRoot . '/admin/lib/CachePurge.php';
        $res = CachePurge::purge($pdo, $storage);
        $ok = !empty($res['ok']);
        $actionOut = ['action' => 'cache_purge', 'ok' => $ok, 'skipped' => !empty($res['skipped']), 'message' => (string)($res['message'] ?? ($ok ? 'Önbellek temizlendi.' : 'Önbellek temizlenemedi.')), 'result' => $res];
    }
} catch (Throwable $e) {
    $actionOut['message'] = 'Aksiyon hatası: ' . mb_substr($e->getMessage(), 0, 160);
}
out(['ok' => true, 'data' => FleetManager::agentPayload($pdo, $storage, $config), 'action' => $actionOut]);
