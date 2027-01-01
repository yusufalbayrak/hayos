<?php
// Entegrasyon kasasi (cekirdek platform): saglayici listesi, sifreli bilgi
// kaydi, bicim/saglik testi, kaldirma. Sir alanlar istemciye donmez.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/IntegrationVault.php';
header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;
$storage = (string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage');
$vault = new IntegrationVault($pdo, $storage);
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    out(['ok' => true, 'providers' => $vault->listProviders(), 'statuses' => IntegrationVault::STATUSES]);
}
if ($method !== 'POST') fail('method', 405);

$b = body();
$action = trim((string)($b['action'] ?? ''));
$provider = trim((string)($b['provider'] ?? ''));
try {
    switch ($action) {
        case 'save':
            $creds = is_array($b['credentials'] ?? null) ? $b['credentials'] : [];
            $saved = $vault->save($provider, $creds);
            audit('integration_save', $provider);
            out(['ok' => true, 'provider' => $saved, 'providers' => $vault->listProviders()]);

        case 'test':
            $res = $vault->test($provider);
            audit('integration_test', $provider . ' ' . ($res['ok'] ? 'ok' : 'hata'));
            out(['ok' => true, 'test' => $res, 'providers' => $vault->listProviders()]);

        case 'delete':
            $vault->delete($provider);
            audit('integration_delete', $provider);
            out(['ok' => true, 'providers' => $vault->listProviders()]);

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('integration_error', 422, ['message' => $e->getMessage()]);
}
