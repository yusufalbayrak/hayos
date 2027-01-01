<?php
// Bakım modu: JSON dosyası ile toggle
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
requireRole('admin');

$root = dirname(__DIR__, 2);
$file = $root . '/storage/.maintenance.json';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $data = ['enabled' => false, 'message' => '', 'allowed_ips' => []];
    if (is_file($file)) {
        $raw = file_get_contents($file);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) $data = array_merge($data, $decoded);
    }
    out(['ok' => true, 'maintenance' => $data]);
}

if (($_SERVER['REQUEST_METHOD'] !== 'POST')) fail('method', 405);
$b = body();
$enabled = !empty($b['enabled']);
$message = trim((string)($b['message'] ?? ''));
$allowedIps = array_filter(array_map('trim', (array)($b['allowed_ips'] ?? [])));

$data = [
    'enabled' => $enabled,
    'message' => $message !== '' ? mb_substr($message, 0, 500) : 'We are doing a short maintenance. We will be back shortly.',
    'allowed_ips' => array_values($allowedIps),
    'updated_at' => date('Y-m-d H:i:s'),
];

$dir = dirname($file);
if (!is_dir($dir)) @mkdir($dir, 0755, true);
file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

audit('maintenance', $enabled ? 'on' : 'off');
out(['ok' => true, 'maintenance' => $data]);
