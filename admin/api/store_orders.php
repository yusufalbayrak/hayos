<?php
// Magaza siparisleri (admin): liste/ozet, checkout olusturma, manuel odeme onayi.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/StoreOrders.php';
require_once __DIR__ . '/../lib/PluginStore.php';
header('Content-Type: application/json; charset=utf-8');
requireRole('admin');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$siteDomain = LicenseManager::setting($pdo, 'domain');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $catalog = PluginStore::load($storage);
    $products = [];
    foreach ((array)($catalog['items'] ?? []) as $it) {
        if (!empty($it['license_required']) || ($it['type'] ?? 'free') === 'paid') {
            $products[] = ['slug' => $it['slug'], 'name' => $it['name'], 'price_cents' => (int)($it['price_cents'] ?? 0), 'currency' => $it['currency'] ?? 'TRY', 'seller_slug' => $it['seller_slug'] ?? ''];
        }
    }
    out([
        'ok' => true,
        'summary' => StoreOrders::summary($pdo),
        'orders' => StoreOrders::listAll($pdo, $storage, 100),
        'providers' => PaymentGateway::PROVIDERS,
        'products' => $products,
        'signing_key_set' => LicenseManager::signingKeySet($pdo, $storage),
    ]);
}
if ($method !== 'POST') fail('method', 405);
$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'checkout':
            $catalog = PluginStore::load($storage);
            if ($catalog === null) throw new RuntimeException('Catalog cache is empty. Refresh the catalog from the Store screen first.');
            $order = StoreOrders::createOrder(
                $pdo, $storage, $catalog,
                trim((string)($b['slug'] ?? '')),
                trim((string)($b['buyer_email'] ?? '')),
                trim((string)($b['buyer_name'] ?? '')),
                trim((string)($b['provider'] ?? 'manual')),
                $siteDomain,
                $siteDomain
            );
            audit('store_order_create', $order['order_no'] . ' ' . $order['provider'] . ' ' . $order['status']);
            out(['ok' => true, 'order' => $order, 'orders' => StoreOrders::listAll($pdo, $storage, 100), 'summary' => StoreOrders::summary($pdo)]);
        case 'mark_paid':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $order = StoreOrders::markPaid($pdo, $storage, $id, '', $siteDomain);
            audit('store_order_paid', $order['order_no']);
            out(['ok' => true, 'order' => $order, 'orders' => StoreOrders::listAll($pdo, $storage, 100), 'summary' => StoreOrders::summary($pdo)]);
        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('order_error', 422, ['message' => $e->getMessage()]);
}
