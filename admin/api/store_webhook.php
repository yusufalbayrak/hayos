<?php
// Stripe webhook (herkese acik): imza dogrulanir, checkout.session.completed
// olayinda siparis odendi + lisans uretilir. Govde ham okunur (CSRF yok).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/StoreOrders.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$raw = (string)file_get_contents('php://input');
if ($raw === '' || strlen($raw) > 262144) fail('bad_body', 400);
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$sig = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
$res = StoreOrders::handleStripeWebhook($pdo, $storage, $raw, $sig);
if (empty($res['ok'])) {
    $code = (string)($res['error'] ?? 'webhook');
    $http = in_array($code, ['signature'], true) ? 400 : ($code === 'order_not_found' ? 404 : ($code === 'webhook_secret_missing' ? 409 : 400));
    fail($code, $http, ['message' => (string)($res['message'] ?? 'Webhook could not be processed.')]);
}
audit('store_webhook', (string)($res['event'] ?? '') . ' ' . (!empty($res['handled']) ? 'handled' : 'ignored'));
out(['ok' => true, 'handled' => !empty($res['handled']), 'event' => (string)($res['event'] ?? '')]);
