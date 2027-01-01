<?php
/**
 * GET /admin/api/themes_gallery.php
 * Resmi tema galerisi listesi; ?preview=<klasor> ise tasarim sistemi onizlemesi (HTML).
 */
declare(strict_types=1);

// Galeri onizlemesinin CSS/gorsel/font asset'leri: bootstrap'tan once hafif
// yol. Boylece oturum dosyasi kilidi ve DB baglantisi acilmaz; sandbox iframe
// ayni anda onlarca gorsel istediginde istekler kuyruga girip 500 uretmez.
if (isset($_GET['preview_asset'])) {
    require_once __DIR__ . '/../../app/autoload.php';
    require_once __DIR__ . '/../lib/OfficialThemes.php';
    OfficialThemes::serveAsset((string)$_GET['preview_asset'], (string)($_GET['path'] ?? ''), []);
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/OfficialThemes.php';

global $pdo, $config;
requireRole('admin');

if (isset($_GET['preview'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo OfficialThemes::previewHtml((string)$_GET['preview'], $config);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'themes' => OfficialThemes::withInstallState($pdo, $config),
]);
