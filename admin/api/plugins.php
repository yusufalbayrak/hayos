<?php
// Eklenti yonetimi (cekirdek platform): liste, ZIP kurulum, etkinlestir/kapat,
// ayarlar, kaldirma. Yukleme app/Support/Plugins::boot() tarafindadir.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/PluginManager.php';
header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

$pluginsDir = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/') . '/plugins';
$pm = new PluginManager($pdo, $pluginsDir);
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    out([
        'ok' => true,
        'plugins' => $pm->listPlugins(),
        'capabilities' => PluginManager::CAPABILITIES,
        'limits' => ['zip_mb' => 20],
    ]);
}

if ($method !== 'POST') fail('method', 405);

// ZIP yukleme (multipart): alan adi plugin_zip.
if (isset($_FILES['plugin_zip'])) {
    $file = $_FILES['plugin_zip'];
    $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'Dosya cok buyuk (php.ini limiti)',
            UPLOAD_ERR_FORM_SIZE => 'Dosya cok buyuk (form limiti)',
            UPLOAD_ERR_PARTIAL => 'Kismi yukleme',
            UPLOAD_ERR_NO_FILE => 'Dosya secilmedi',
            UPLOAD_ERR_NO_TMP_DIR => 'No temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Yazma hatasi',
            UPLOAD_ERR_EXTENSION => 'PHP uzantisi engelledi',
        ];
        fail('upload_failed', 422, ['message' => $messages[$errCode] ?? 'Yukleme hatasi']);
    }
    $tmpPath = (string)$file['tmp_name'];
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) fail('upload_failed', 422, ['message' => 'Gecersiz yukleme']);
    try {
        $installed = $pm->installZip($tmpPath, (string)($file['name'] ?? ''));
    } catch (InvalidArgumentException | RuntimeException $e) {
        fail('plugin_invalid', 422, ['message' => $e->getMessage()]);
    }
    audit('plugin.install', (string)($installed['slug'] ?? '') . ' ' . (string)($installed['version'] ?? ''));
    out(['ok' => true, 'plugin' => $installed, 'plugins' => $pm->listPlugins()]);
}

$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'toggle':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) fail('slug', 422);
            $enabled = !empty($b['enabled']);
            if ($enabled) $pm->enable($slug); else $pm->disable($slug);
            audit($enabled ? 'plugin.enable' : 'plugin.disable', $slug);
            out(['ok' => true, 'plugin' => $pm->get($slug)]);

        case 'settings_save':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) fail('slug', 422);
            $values = is_array($b['settings'] ?? null) ? $b['settings'] : [];
            $saved = $pm->saveSettings($slug, $values);
            audit('plugin.settings', $slug);
            out(['ok' => true, 'settings' => $saved]);

        case 'delete':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) fail('slug', 422);
            $pm->uninstall($slug);
            audit('plugin.delete', $slug);
            out(['ok' => true, 'plugins' => $pm->listPlugins()]);

        case 'sync':
            $n = $pm->sync();
            out(['ok' => true, 'count' => $n, 'plugins' => $pm->listPlugins()]);

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('plugin_error', 422, ['message' => $e->getMessage()]);
}
