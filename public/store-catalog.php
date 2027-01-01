<?php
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
if (!panel_config()) { http_response_code(503); header('Content-Type: text/plain; charset=utf-8'); echo 'Installation required'; exit; }
require $__appRoot . '/app/bootstrap.php';
global $pdo, $config;
$__storage = rtrim((string)($config['paths']['storage'] ?? ($__appRoot . '/storage')), '/');
require_once $__appRoot . '/admin/lib/PluginStore.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); exit; }
PluginStore::syncLocal($pdo, $__storage);
$catalog = PluginStore::load($__storage) ?? ['schema_version' => 1, 'items' => []];
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
