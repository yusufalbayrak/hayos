<?php
/**
 * GET /admin/api/debug_log.php -> {ok, status:{enabled,path,bytes,lines}, lines:[...]}
 * POST /admin/api/debug_log.php {action:"clear"} -> {ok, status}
 * Tanilama kaydi goruntuleyici (Sistem Durumu sayfasi kullanir).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/Debug.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'POST') {
    $b = body();
    if (($b['action'] ?? '') === 'clear') {
        $ok = Debug::clear();
        echo json_encode(['ok' => $ok, 'status' => Debug::status()]);
        exit;
    }
    fail('bad_action', 400, ['message' => 'Bilinmeyen işlem.']);
}

$n = (int)($_GET['n'] ?? 200);
echo json_encode(['ok' => true, 'status' => Debug::status(), 'lines' => Debug::tail($n)]);
