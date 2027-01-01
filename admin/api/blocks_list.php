<?php
/**
 * GET /admin/api/blocks_list.php
 * Aktif temadaki blokları listele (Faz 1+3).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';

header('Content-Type: application/json; charset=utf-8');

requireAuth();
global $pdo, $config;

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if (!$active) {
    echo json_encode(['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'No active theme', 'blocks' => []]);
    exit;
}

$root = $active ? realpath((string)$active['storage_path']) : false;
if ($root === false || !is_dir($root)) {
    echo json_encode(['ok' => true, 'blocks' => []]);
    exit;
}

$manifest = json_decode((string)$active['manifest_json'], true);
if (!is_array($manifest)) $manifest = [];

$blocks = $manifest['blocks'] ?? [];
if (!is_array($blocks) || $blocks === []) {
    echo json_encode(['ok' => true, 'blocks' => []]);
    exit;
}

// Blok içeriklerini oku ve durum bilgisini ekle
$out = [];
foreach ($blocks as $role => $relPath) {
    $full = $root . '/' . $relPath;
    $exists = is_file($full);
    $content = $exists ? file_get_contents($full) : false;
    $out[] = [
        'role' => $role,
        'path' => $relPath,
        'exists' => $exists,
        'size' => $exists ? filesize($full) : 0,
        'content' => $content !== false ? $content : '',
        'has_mustache' => $content !== false && str_contains($content, '{{'),
    ];
}

echo json_encode([
    'ok' => true,
    'engine' => $manifest['engine'] ?? 'mustache',
    'blocks' => $out,
]);
