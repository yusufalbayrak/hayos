<?php
// Satici yonetimi (admin): olustur, guncelle (komisyon/durum/sifre), sil.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/SellerManager.php';
header('Content-Type: application/json; charset=utf-8');
requireRole('admin');
global $pdo;
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') out(['ok' => true, 'sellers' => SellerManager::all($pdo), 'statuses' => SellerManager::STATUSES]);
if ($method !== 'POST') fail('method', 405);
$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'create':
            $seller = SellerManager::create($pdo, $b);
            audit('seller_create', (string)$seller['slug']);
            out(['ok' => true, 'seller' => $seller, 'sellers' => SellerManager::all($pdo)]);
        case 'update':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $seller = SellerManager::update($pdo, $id, $b);
            audit('seller_update', (string)$seller['slug'] . ' ' . (string)$seller['status']);
            out(['ok' => true, 'seller' => $seller, 'sellers' => SellerManager::all($pdo)]);
        case 'delete':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $old = SellerManager::get($pdo, $id);
            SellerManager::delete($pdo, $id);
            audit('seller_delete', (string)($old['slug'] ?? $id));
            out(['ok' => true, 'sellers' => SellerManager::all($pdo)]);
        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException $e) {
    fail('seller_error', 422, ['message' => $e->getMessage()]);
}
