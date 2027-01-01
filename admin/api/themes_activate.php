<?php
/**
 * POST /admin/api/themes_activate.php
 * Tema etkinlestirme (Faz 8): hedef tema acik parametre; eski aktif korunur.
 * Tum mutasyonlarda CSRF + audit log.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

// Davranis: canonical body() kullanilir (1MB sinir + bad_json reddi).
$input = body();
$slug = (string)($input['slug'] ?? '');
$version = (string)($input['version'] ?? '');

if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || $version === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'MISSING_PARAMS', 'message' => 'slug ve version gerekli']);
    exit;
}

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$theme = $repo->getBySlugAndVersion($slug, $version);
if (!$theme) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'THEME_NOT_FOUND', 'message' => 'Tema bulunamadı']);
    exit;
}
// Tema zaten aktif olsa da yayin devam eder: panelden "Yayinla" calismali.
// Eskiden burada erken cikiyordu ve site yeniden uretilmiyordu.
if (($theme['status'] ?? '') === 'active') {
    audit('theme.activate_already_active', $slug . ' ' . $version . ' (yayin yine de calisti)');
}

$publicDir = $config['paths']['public'] ?? (__DIR__ . '/../../public');
$publisher = new ThemePublisher(
    $pdo,
    $publicDir,
    $config['paths']['releases_dir'] ?? __DIR__ . '/../../storage/releases',
    new ThemeRenderer((string)$theme['storage_path']),
    $repo,
    $config
);

// Hedef tema acik parametre: publish(slug, version).
$result = $publisher->publish($slug, $version);
if (!$result['ok']) {
    audit('theme.activate_failed', $slug . ' ' . $version . ' ' . ($result['error'] ?? ''));
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $result['error'] ?? 'PUBLISH_FAILED',
        'message' => $result['message'] ?? 'Yayınlama başarısız',
    ]);
    exit;
}

audit('theme.activate', $slug . ' ' . $version . ' ' . ($result['release'] ?? ''));
try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    \Onboarding::mark($pdo, 'theme');
} catch (Throwable $e) {
    error_log('theme onboarding: ' . $e->getMessage());
}
// Etkinlesen temanin medyasi kutuphaneye entegre edilir (ortak adim).
require_once __DIR__ . '/../lib/ThemeMediaSync.php';
$sync = ThemeMediaSync::sync($pdo, (string)($config['paths']['uploads_dir'] ?? ''), (string)$theme['storage_path'], $slug);
audit('theme.media_import', $slug . ' ' . $version . ': ' . $sync['imported'] . ' yeni, ' . $sync['skipped'] . ' mevcut');
$themeManifest = json_decode((string)($theme['manifest_json'] ?? ''), true);
if (is_array($themeManifest) && !empty($themeManifest['php_enabled'])) {
    audit('theme.php_trust', $slug . ' ' . $version . ' etkinlestirildi (tema PHP calistiriyor)');
}
echo json_encode([
    'ok' => true,
    'message' => 'Tema etkinleştirildi ve site yeniden üretildi',
    'release' => $result['release'],
    'theme' => ['slug' => $slug, 'version' => $version, 'name' => $theme['name']],
]);
