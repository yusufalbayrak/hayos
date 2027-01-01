<?php
/**
 * GET /admin/api/themes_file_history.php?path=...
 * Aktif temadaki bir dosyanin kayit gecmisini listeler (en yeni basta).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

$path = (string)($_GET['path'] ?? '');
if ($path === '') {
    fail('required', 422);
}

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if (!$active) {
    fail('no_active_theme', 404);
}

echo json_encode([
    'ok' => true,
    'path' => $path,
    'history' => ThemeEditor::listSnapshots($pdo, (int)$active['id'], $path),
]);