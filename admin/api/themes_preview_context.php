<?php
// Tema editorunun acilis sablonu (yayinda anasayfa icin kullanilan dosya).
//
// Neden var: editor, duzenledigi sablonu ISTEMCI tarafinda basiyordu
// (src/lib/theme-preview.ts). Bu yuzden paneldeki onizleme ile canli site
// iki ayri motor + iki ayri veri kaynagi kullaniyordu. Artik render tek
// hattan (ThemeRenderService) sunucuda yapildigi icin istemciye kapsam
// gondermeye gerek yok; yalnizca hangi dosyayi acmamiz gerektigi soylenir.
// Deger ThemePublisher::homeContext() ile yayinin okudugu yerden gelir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
require_once __DIR__ . '/../lib/ThemeRenderService.php';

// themes_files.php ile ayni yetki modeli: tema editorune erisebilen her
// panel kullaniciyi kapsam okuyabilir. requireRole('admin') burada tema
// editorunu admin'e daraltirdi.
requireAuth();

global $pdo, $config;

$slug = (string)($_GET['slug'] ?? $_GET['theme'] ?? '');
$version = (string)($_GET['version'] ?? '');
if ($slug === '' || $version === '') fail('params', 400);

$repo = new ThemeRepository($pdo, (string)($config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes'));
$theme = $repo->getBySlugAndVersion($slug, $version);
if (!$theme) fail('notfound', 404);

$manifest = json_decode((string)($theme['manifest_json'] ?? '{}'), true);
if (!is_array($manifest)) fail('manifest', 422);
$themePath = (string)$theme['storage_path'];

$service = new ThemeRenderService($pdo, $config, $repo);
$template = $service->homeTemplate($themePath, $manifest);

// Yayinla ayni sablon secimi; dosya temada yoksa manifest varsayilani.
$known = ThemeEditor::listEditableFiles($themePath, $manifest);
if (!in_array($template, $known, true)) {
    $template = (string)($manifest['templates']['home'] ?? 'index.html');
    if (!in_array($template, $known, true)) $template = $known[0] ?? '';
}

out([
    'ok' => true,
    'template' => $template,
]);
