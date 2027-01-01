<?php
// Tasinabilir icerik disari aktar: JSON indir (admin only).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'transfer:export', 10, 600);
$data = \MiniCms\Services\TransferService::export($pdo);
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($json)) fail('store', 500);
$name = 'hayos-transfer-' . date('Ymd-His') . '.json';
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($json));
header('Cache-Control: no-store');
echo $json;
exit;
