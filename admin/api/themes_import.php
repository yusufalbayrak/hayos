<?php
// Tema veri yedegi (içe aktarim): kurulmus bir temaya theme_blocks + duzenlenmis
// dosya icerikleri geri yuklenir. Hedef tema slug ile bulunur (id'ler ortamlar
// arasi farkli olabilir). Aktif temaysa yayin yeniden yapilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
requireRole('admin');

use MiniCms\Security\RateLimit;

global $pdo, $config;
RateLimit::check($pdo, 'themes_import', 20, 60);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$input = body();
$slug = (string)($input['slug'] ?? '');
$export = $input['export'] ?? null;
if ($slug === '' || !is_array($export) || ($export['schema_version'] ?? null) !== 1) fail('required', 422);

$stmt = $pdo->prepare('SELECT * FROM themes WHERE slug = ? LIMIT 1');
$stmt->execute([$slug]);
$theme = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$theme) fail('not_found', 404);

$root = realpath((string)($theme['storage_path'] ?? ''));
if ($root === false || !is_dir($root)) fail('theme_missing', 409);

$manifest = json_decode((string)($theme['manifest_json'] ?? ''), true);
if (!is_array($manifest)) $manifest = [];
$provided = (array)($export['theme'] ?? []);
$engine = (string)($provided['engine'] ?? ($manifest['engine'] ?? ($theme['engine'] ?? 'mustache')));
$scriptsOff = empty($manifest['scripts_enabled']);
$phpOff = empty($manifest['php_enabled']);

$blocks = is_array($export['blocks'] ?? null) ? $export['blocks'] : [];
$files = is_array($export['files'] ?? null) ? $export['files'] : [];
$allowedRoles = ['header', 'hero', 'features', 'content', 'cta', 'testimonials', 'contact', 'footer'];

$importedBlocks = 0;
foreach ($blocks as $block) {
    if (!is_array($block)) continue;
    $role = (string)($block['role'] ?? '');
    $content = (string)($block['content'] ?? '');
    if (!in_array($role, $allowedRoles, true) || $content === '') continue;
    $validation = ThemeEditor::validateContent($role . '.html', $content, $scriptsOff, $phpOff);
    if (!$validation['ok']) continue;
    $checksum = hash('sha256', $content);
    $pdo->prepare('INSERT INTO theme_blocks (theme_id, role, content, checksum) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE content = ?, checksum = ?')
        ->execute([$theme['id'], $role, $content, $checksum, $content, $checksum]);
    $importedBlocks++;
}

$importedFiles = 0;
foreach ($files as $file) {
    if (!is_array($file)) continue;
    $relPath = (string)($file['path'] ?? '');
    $content = (string)($file['content'] ?? '');
    if ($relPath === '' || str_contains($relPath, "\0") || str_starts_with($relPath, '/') || str_starts_with($relPath, '\\')
        || preg_match('~(^|[/\\\\])\.\.($|[/\\\\])~', $relPath)) continue;
    $validation = ThemeEditor::validateContent($relPath, $content, $scriptsOff, $phpOff);
    if (!$validation['ok']) continue;
    $full = ThemeEditor::resolveSafePath($root, $relPath);
    if ($full === '') {
        $dir = $root . '/' . dirname($relPath);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) continue;
        $full = $root . '/' . $relPath;
    }
    $before = is_file($full) ? file_get_contents($full) : '';
    if (file_put_contents($full, $content, LOCK_EX) === false) continue;
    ThemeEditor::snapshot($pdo, (int)$theme['id'], $relPath, $before !== false ? $before : '');
    $importedFiles++;
}

// Hedef tema etkin temaysa yayini yenile.
$publication = ['skipped' => true];
$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if ($active && isset($active['slug'], $active['version']) && (string)$active['slug'] === $slug) {
    try {
        $publisher = new ThemePublisher(
            $pdo,
            $config['paths']['public'] ?? __DIR__ . '/../../public',
            $config['paths']['releases_dir'] ?? __DIR__ . '/../../storage/releases',
            new ThemeRenderer((string)$active['storage_path']),
            $repo,
            $config
        );
        $publication = $publisher->publish($slug, (string)$active['version']);
    } catch (Throwable $e) {
        $publication = ['ok' => false, 'message' => 'Publish error: ' . $e->getMessage()];
    }
}

audit('theme.import', $slug . ' blocks:' . $importedBlocks . ' files:' . $importedFiles);
out(['ok' => true, 'imported' => ['blocks' => $importedBlocks, 'files' => $importedFiles], 'publication' => $publication]);