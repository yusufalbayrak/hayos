<?php
/**
 * POST /admin/api/themes_delete.php
 * Tema silme (aktif olmayan temalar icin). CSRF + audit.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

// Davranis: canonical body() kullanilir (1MB sinir + bad_json reddi).
$input = body();
$id = (int)($input['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'MISSING_ID', 'message' => 'Theme ID is required']);
    exit;
}

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$stmt = $pdo->prepare('SELECT * FROM themes WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$theme = $stmt->fetch();
if (!$theme) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'THEME_NOT_FOUND', 'message' => 'Theme not found']);
    exit;
}
if (($theme['status'] ?? '') === 'active') {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'ACTIVE_THEME_DELETE', 'message' => 'The active theme cannot be deleted. Activate another theme first.']);
    exit;
}

// Once DB'den sil (release FK SET NULL), sonra dosyalari kaldir.
$deleted = $repo->delete($id);
if (!$deleted) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DELETE_FAILED', 'message' => 'Could not be deleted from the database']);
    exit;
}
$path = (string)($theme['storage_path'] ?? '');
$base = realpath($config['paths']['themes_dir'] ?? (__DIR__ . '/../../storage/themes'));
$real = $path !== '' ? realpath($path) : false;
if ($real !== false && $base !== false && $real !== $base && str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
    $cleanup = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($cleanup as $file) {
        if ($file->isLink()) unlink($file->getPathname());
        elseif ($file->isDir()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    @rmdir($real);
}
audit('theme.delete', (string)$theme['slug'] . ' ' . (string)$theme['version']);
echo json_encode(['ok' => true, 'message' => 'Theme deleted']);
