<?php
// Authenticated, read-only theme assets for sandboxed previews.
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
requireAuth();
require_once __DIR__ . '/lib/ThemeRepository.php';

$slug = (string)($_GET['slug'] ?? '');
$version = (string)($_GET['version'] ?? '');
$path = rawurldecode((string)($_GET['path'] ?? ''));
if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
    || !preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)
    || $path === '' || str_contains($path, "\0") || str_contains($path, '..') || str_starts_with($path, '/')) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

$allowed = [
    'css' => 'text/css; charset=utf-8',
    'js' => 'text/javascript; charset=utf-8',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
    'woff' => 'font/woff', 'woff2' => 'font/woff2',
    // Logolar dahil tum gorseller SVG; haricada kalinca tema onizlemesi
    // canli site ile ayrilirdi. Betik iceren SVG icin sertifika asagida.
    'svg' => 'image/svg+xml',
];
$ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
if (!isset($allowed[$ext])) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

$repo = new ThemeRepository($pdo, (string)$config['paths']['themes_dir']);
$theme = $repo->getBySlugAndVersion($slug, $version);
$base = $theme ? realpath((string)$theme['storage_path']) : false;
$file = $base !== false ? realpath($base . '/' . $path) : false;
if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

header('Content-Type: ' . $allowed[$ext]);
header('X-Content-Type-Options: nosniff');
// SVG icinde <script> olabilir; bu yol admin origin'indedir. Gorsel calissin
// ama betik calismasin.
if ($ext === 'svg') {
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
}
header('Cache-Control: private, max-age=300');
readfile($file);
