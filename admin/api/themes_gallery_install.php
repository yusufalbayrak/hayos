<?php
/**
 * POST /admin/api/themes_gallery_install.php
 * Resmi tema klasorunu ZIPleyip dogrular ve kurar.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/OfficialThemes.php';

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'themes_gallery_install', 20, 60);

$input = body();
$folder = (string)($input['slug'] ?? '');
if ($folder === '') fail('required', 422);

$result = OfficialThemes::install($pdo, $config, $folder);
if (!$result['ok']) {
    $status = match ($result['error'] ?? '') {
        'not_found' => 404,
        'theme_dir_exists' => 409,
        'validation_failed' => 400,
        default => 500,
    };
    http_response_code($status);
    echo json_encode($result);
    exit;
}

try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    \Onboarding::mark($pdo, 'theme');
} catch (Throwable $e) {
    error_log('theme onboarding: ' . $e->getMessage());
}
audit('theme.gallery_install_request', $folder . ' ' . (($result['already_installed'] ?? false) ? 'already' : 'new'));
echo json_encode($result);
