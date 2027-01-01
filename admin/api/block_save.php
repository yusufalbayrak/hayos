<?php
/**
 * POST /admin/api/block_save.php
 * Tek bloğu kaydet ve siteyi yeniden yayınla (Faz 3).
 * 
 * Body: { role: string, content: string }
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$input = body();
$role = (string)($input['role'] ?? '');
$content = (string)($input['content'] ?? '');

if ($role === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'MISSING_ROLE', 'message' => 'Block role is required']);
    exit;
}

$allowedRoles = ['header', 'hero', 'features', 'content', 'cta', 'testimonials', 'contact', 'footer'];
if (!in_array($role, $allowedRoles, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'INVALID_ROLE', 'message' => 'Invalid block role: ' . $role]);
    exit;
}

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if (!$active) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'No active theme']);
    exit;
}

$root = realpath((string)$active['storage_path']);
if ($root === false || !is_dir($root)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'THEME_MISSING', 'message' => 'Theme files not found']);
    exit;
}

$manifest = json_decode((string)$active['manifest_json'], true);
if (!is_array($manifest)) $manifest = [];

$blocks = $manifest['blocks'] ?? [];
if (!is_array($blocks) || !isset($blocks[$role])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'BLOCK_NOT_FOUND', 'message' => 'Bu temada "' . $role . '" role has no block defined']);
    exit;
}

$relPath = $blocks[$role];
// Manifest `blocks` yollari ThemeValidator::validateManifest tarafindan
// dogrulanmaz; buraya yalnizca guvenli goreli yollar girebilir. Aksi halde
// fallback olusturma dali $root ile birlesince tema koku disina dosya
// yazabilir (.. traversal). Mutlak yol, koparma (\) ve NUL da yasak.
if (!is_string($relPath) || $relPath === '' || str_contains($relPath, "\0")
    || str_starts_with($relPath, '/') || str_starts_with($relPath, '\\')
    || preg_match('~(^|[/\\\\])\.\.($|[/\\\\])~', $relPath)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'PATH_TRAVERSAL', 'message' => 'Block path cannot escape the theme']);
    exit;
}
$full = ThemeEditor::resolveSafePath($root, $relPath);
if ($full === '') {
    // Blok dosyası henüz yok; oluştur
    $dir = $root . '/' . dirname($relPath);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'CREATE_FAILED', 'message' => 'Block folder could not be created']);
        exit;
    }
    $full = $root . '/' . $relPath;
}

// Güvenlik ve motor uygunluğu kontrolü
$engine = $manifest['engine'] ?? 'mustache';
$scriptsOff = empty($manifest['scripts_enabled']);
$phpOff = empty($manifest['php_enabled']);

$validation = ThemeEditor::validateContent($relPath, $content, $scriptsOff, $phpOff);
if (!$validation['ok']) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'VALIDATION_FAILED', 'message' => 'Block content failed validation', 'issues' => $validation['errors']]);
    exit;
}

// Snapshot al ve kaydet
$before = is_file($full) ? file_get_contents($full) : '';
$written = file_put_contents($full, $content, LOCK_EX);
if ($written === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'WRITE_FAILED', 'message' => 'Block file could not be written', 'issues' => []]);
    exit;
}
ThemeEditor::snapshot($pdo, (int)$active['id'], $relPath, $before !== false ? $before : '');

// theme_blocks tablosuna da kaydet (Faz 1)
$checksum = hash('sha256', $content);
$pdo->prepare("
    INSERT INTO theme_blocks (theme_id, role, content, checksum) VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE content = ?, checksum = ?
")->execute([(int)$active['id'], $role, $content, $checksum, $content, $checksum]);

audit('theme.block_save', $active['slug'] . ' v' . $active['version'] . ' block:' . $role);

// Siteyi yeniden yayınla
$publication = null;
try {
    $publisher = new ThemePublisher(
        $pdo,
        $config['paths']['public'] ?? __DIR__ . '/../../public',
        $config['paths']['releases_dir'] ?? __DIR__ . '/../../storage/releases',
        new ThemeRenderer((string)$active['storage_path']),
        $repo,
        $config
    );
    $publication = $publisher->publish($active['slug'], $active['version']);
} catch (Throwable $e) {
    $publication = ['ok' => false, 'message' => 'Publish error: ' . $e->getMessage()];
}

if (empty($publication['ok'])) {
    error_log('block save publish failed: ' . ($publication['message'] ?? 'unknown'));
    echo json_encode([
        'ok' => true,
        'saved' => true,
        'publication' => $publication,
        'message' => 'Block saved but the site could not be published.',
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'saved' => true,
    'publication' => $publication,
    'message' => 'Block saved and the site was republished.',
]);
