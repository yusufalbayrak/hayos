<?php
// Satici hakedis yonetimi (admin): liste, satici bakiyeleri, odendi/reddet.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/SellerPayouts.php';
header('Content-Type: application/json; charset=utf-8');
requireRole('admin');
global $pdo;
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
    out([
        'ok' => true,
        'payouts' => SellerPayouts::all($pdo),
        'balances' => SellerPayouts::sellerBalances($pdo),
        'stats' => SellerPayouts::stats($pdo),
    ]);
}
if ($method !== 'POST') fail('method', 405);
$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'mark_paid':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $row = SellerPayouts::markPaid($pdo, $id, (string)($b['note'] ?? ''), (string)($b['ref'] ?? ''));
            audit('payout_paid', (string)$row['payout_no'] . ' ' . (string)$row['seller_slug'] . ' ' . (string)$row['currency'] . ' ' . (string)$row['amount_cents']);
            out(['ok' => true, 'payout' => $row, 'payouts' => SellerPayouts::all($pdo), 'balances' => SellerPayouts::sellerBalances($pdo), 'stats' => SellerPayouts::stats($pdo)]);

        case 'reject':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $row = SellerPayouts::reject($pdo, $id, (string)($b['note'] ?? ''));
            audit('payout_reject', (string)$row['payout_no']);
            out(['ok' => true, 'payout' => $row, 'payouts' => SellerPayouts::all($pdo), 'balances' => SellerPayouts::sellerBalances($pdo), 'stats' => SellerPayouts::stats($pdo)]);

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('payout_error', 422, ['message' => $e->getMessage()]);
}
