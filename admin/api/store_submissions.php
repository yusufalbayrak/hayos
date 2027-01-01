<?php
// Urun basvurulari (admin): liste, paket indirme (inceleme), onay, red, sil,
// katalog senkronu.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/StoreSubmissions.php';
require_once __DIR__ . '/../lib/PluginStore.php';
header('Content-Type: application/json; charset=utf-8');
requireRole('admin');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET' && isset($_GET['download'])) {
    $id = (int)$_GET['download'];
    $row = StoreSubmissions::get($pdo, $id);
    if ($row === null) fail('not_found', 404);
    $path = StoreSubmissions::fileForId($pdo, $storage, $id);
    if ($path === null) fail('not_found', 404);
    header('Content-Type: application/zip');
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: attachment; filename="' . $row['slug'] . '.zip"');
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}
if ($method === 'GET') {
    $subs = StoreSubmissions::all($pdo);
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    foreach ($subs as $s) if (isset($counts[$s['status']])) $counts[$s['status']]++;
    out([
        'ok' => true,
        'submissions' => $subs,
        'counts' => $counts,
        'seller_catalog_count' => count(PluginStore::localItems($pdo, $storage)),
    ]);
}
if ($method !== 'POST') fail('method', 405);
$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'approve':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $ov = [];
            foreach (['type', 'price_cents', 'currency', 'license_required', 'description'] as $k) {
                if (array_key_exists($k, $b)) $ov[$k] = $b[$k];
            }
            $row = StoreSubmissions::approve($pdo, $storage, $id, $ov);
            audit('store_submission_approve', (string)$row['slug'] . ' v' . (string)$row['version']);
            out(['ok' => true, 'submission' => $row, 'submissions' => StoreSubmissions::all($pdo)]);

        case 'reject':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $row = StoreSubmissions::reject($pdo, $storage, $id, (string)($b['note'] ?? ''));
            audit('store_submission_reject', (string)$row['slug']);
            out(['ok' => true, 'submission' => $row, 'submissions' => StoreSubmissions::all($pdo)]);

        case 'delete':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $row = StoreSubmissions::get($pdo, $id);
            StoreSubmissions::delete($pdo, $storage, $id);
            audit('store_submission_delete', (string)($row['slug'] ?? $id));
            out(['ok' => true, 'submissions' => StoreSubmissions::all($pdo)]);

        case 'sync':
            $cat = PluginStore::syncLocal($pdo, $storage);
            audit('store_submission_sync', 'items=' . count((array)($cat['items'] ?? [])));
            out(['ok' => true, 'catalog' => $cat, 'submissions' => StoreSubmissions::all($pdo)]);

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('submission_error', 422, ['message' => $e->getMessage()]);
}
