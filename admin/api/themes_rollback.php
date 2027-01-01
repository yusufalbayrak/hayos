<?php
/**
 * POST /admin/api/themes_rollback.php
 * Onceki temaya donus. Gercek slug/version/release dondurur. CSRF + audit.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeRollbackService.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$rollback = new ThemeRollbackService(
    $pdo,
    $config['paths']['public'] ?? (__DIR__ . '/../../public'),
    $config['paths']['releases_dir'] ?? __DIR__ . '/../../storage/releases',
    $repo
);

try {
    $result = $rollback->rollback();
} catch (Throwable $e) {
    error_log('theme rollback: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'ROLLBACK_FAILED', 'message' => 'Geri alma başarısız (ERR_ROLLBACK_FAILED)']);
    exit;
}

if (!$result['ok']) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $result['error'] ?? 'ROLLBACK_FAILED',
        'message' => $result['message'] ?? 'Geri alma başarısız',
    ]);
    exit;
}

audit('theme.rollback', (string)($result['slug'] ?? '') . ' ' . (string)($result['version'] ?? '') . ' ' . (string)($result['release'] ?? ''));
echo json_encode([
    'ok' => true,
    'message' => $result['message'],
    'theme' => [
        'slug' => $result['slug'],
        'version' => $result['version'],
    ],
    'release' => $result['release'] ?? null,
]);
