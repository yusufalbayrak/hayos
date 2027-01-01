<?php
/**
 * GET /admin/api/themes_files.php
 * Aktif temanın düzenlenebilir dosyalarını listele (html/css/js + şablon rolleri).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';

header('Content-Type: application/json; charset=utf-8');

requireAuth();
global $pdo, $config;

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
$root = $active ? realpath((string)$active['storage_path']) : false;
// Self-healing: etkin tema yoksa ya da dizini diskte yoksa başlangıç temasını
// kurup yeniden dene (boş düzenleyici yerine çalışan bir tema listesi dön).
if (!$active || $root === false || !is_dir($root)) {
    try {
        require_once __DIR__ . '/../../app/Services/ThemeProvisioner.php';
        $provisioner = new \MiniCms\Services\ThemeProvisioner($pdo, [
            'themes_dir' => $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes',
            'releases_dir' => $config['paths']['releases_dir'] ?? __DIR__ . '/../../storage/releases',
            'public' => $config['paths']['public'] ?? __DIR__ . '/../../public',
        ]);
        $result = $provisioner->ensure();
        if (!empty($result['ok'])) {
            $active = $repo->getActive();
            $root = $active ? realpath((string)$active['storage_path']) : false;
        }
    } catch (Throwable $ignored) {
    }
}
if (!$active) {
    echo json_encode(['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'Etkin tema yok', 'theme' => null, 'files' => []]);
    exit;
}

$root = $root !== false ? $root : realpath((string)$active['storage_path']);
if ($root === false || !is_dir($root)) {
    echo json_encode(['ok' => false, 'error' => 'THEME_MISSING', 'message' => 'Tema dosyaları bulunamadı', 'theme' => ['slug' => $active['slug'], 'version' => $active['version'], 'name' => $active['name']], 'files' => []]);
    exit;
}

$manifest = json_decode((string)$active['manifest_json'], true);
if (!is_array($manifest)) $manifest = [];

$templates = array_map('strval', (array)($manifest['templates'] ?? []));
$roles = array_flip($templates);
$label = static function (string $path) use ($roles): string {
    $slug = $roles[$path] ?? '';
    $map = ['home' => 'Anasayfa', 'posts' => 'Yazılar listesi', 'post' => 'Yazı şablonu', 'not_found' => '404'];
    if (isset($map[$slug])) return $map[$slug];
    if (isset($roles[$path])) return 'Şablon';
    return (string)basename($path);
};

$files = [];
foreach (ThemeEditor::listEditableFiles($root, $manifest) as $path) {
    $files[] = [
        'path' => $path,
        'label' => $label($path),
        'role' => $roles[$path] ?? null,
        'size' => (int)@filesize($root . '/' . $path),
    ];
}

echo json_encode([
    'ok' => true,
    'theme' => [
        'slug' => $active['slug'],
        'version' => $active['version'],
        'name' => $active['name'],
        'engine' => $manifest['engine'] ?? 'mustache',
        'scripts_enabled' => !empty($manifest['scripts_enabled']),
        'php_enabled' => !empty($manifest['php_enabled']),
    ],
    'files' => $files,
]);