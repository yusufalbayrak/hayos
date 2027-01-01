<?php
/**
 * GET /admin/api/themes_list.php
 * Yuklu temalari listele (manifest + surum + checksum + hata + rollback bilgisi).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';

header('Content-Type: application/json; charset=utf-8');

requireAuth();
global $pdo, $config;

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$themes = $repo->getAll();
$active = $repo->getActive();
$previous = $repo->getPreviousActive();
$previousExists = false;

$list = [];
foreach ($themes as $t) {
    $manifest = json_decode((string)$t['manifest_json'], true);
    if (!is_array($manifest)) $manifest = [];
    $list[] = [
        'id' => (int)$t['id'],
        'slug' => $t['slug'],
        'name' => $t['name'],
        'version' => $t['version'],
        'author' => $t['author'],
        'description' => $t['description'] ?? ($manifest['description'] ?? ''),
        'status' => $t['status'],
        'error_code' => $t['error_code'] ?? null,
        'error_message' => $t['error_message'] ?? '',
        'checksum' => $t['checksum'],
        'scripts_enabled' => (bool)($manifest['scripts_enabled'] ?? false),
        'php_enabled' => (bool)($manifest['php_enabled'] ?? false),
        'engine' => (string)($manifest['engine'] ?? 'mustache'),
        'supports' => array_values((array)($manifest['supports'] ?? ['home'])),
        'blocks' => count((array)($manifest['blocks'] ?? [])),
        'tags' => array_values(array_filter(array_map('strval', (array)($manifest['tags'] ?? [])))),
        'preview_url' => '/admin/api/themes_preview.php?theme=' . rawurlencode((string)$t['slug']) . '&version=' . rawurlencode((string)$t['version']) . '&mode=desktop',
        'php_warning' => !empty($manifest['php_enabled'])
            ? 'Bu tema sunucuda PHP kodu çalıştırır; yalnızca güvendiğiniz temaları yükleyin.'
            : null,
        'manifest' => [
            'schema_version' => $manifest['schema_version'] ?? null,
            'engine' => $manifest['engine'] ?? 'mustache',
            'templates' => $manifest['templates'] ?? new stdClass(),
            'blocks' => $manifest['blocks'] ?? new stdClass(),
            'assets' => $manifest['assets'] ?? [],
            'preview_image' => $manifest['preview_image'] ?? '',
        ],
        'is_active' => $active && (int)$active['id'] === (int)$t['id'],
        'is_previous' => $previous && ($previous['slug'] ?? '') === $t['slug'] && ($previous['version'] ?? '') === $t['version'],
        'installed_at' => $t['installed_at'],
        'activated_at' => $t['activated_at'],
    ];
    if ($previous && ($previous['slug'] ?? '') === $t['slug'] && ($previous['version'] ?? '') === $t['version']) {
        $previousExists = true;
    }
}

echo json_encode([
    'ok' => true,
    'themes' => $list,
    'active_slug' => $active['slug'] ?? '',
    'active_version' => $active['version'] ?? '',
    'can_rollback' => $previousExists,
    'rollback' => $previousExists ? $previous : null,
    'script_isolation_ready' => \MiniCms\Security\ThemePolicy::scriptsMayRun(),
]);
