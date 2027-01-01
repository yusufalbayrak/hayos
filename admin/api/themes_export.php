<?php
// Tema veri yedegi (disa aktarim): temas satiri + theme_blocks + duzenlenmis
// dosyalarin GUNCEL icerigi. Yedek JSON'u kurulmus bir temaya geri yuklenebilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';
requireRole('admin');

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'themes_export', 30, 60);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') fail('method', 405);

$id = (int)($_GET['id'] ?? 0);
if ($id < 1) fail('required', 422);
$stmt = $pdo->prepare('SELECT * FROM themes WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$theme = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$theme) fail('not_found', 404);

$root = realpath((string)($theme['storage_path'] ?? ''));
$files = [];
if ($root !== false && is_dir($root)) {
    // Duzenlendigine isaret eden dosya yollari: theme_edits gecmisi + manifest blok yollari.
    $paths = [];
    $st = $pdo->prepare('SELECT DISTINCT path FROM theme_edits WHERE theme_id = ?');
    $st->execute([$id]);
    while (($row = $st->fetchColumn()) !== false) $paths[(string)$row] = true;
    $manifest = json_decode((string)($theme['manifest_json'] ?? ''), true);
    if (is_array($manifest) && isset($manifest['blocks']) && is_array($manifest['blocks'])) {
        foreach ($manifest['blocks'] as $rel) if (is_string($rel) && $rel !== '') $paths[$rel] = true;
    }
    $bytes = 0;
    foreach (array_keys($paths) as $rel) {
        if (count($files) >= 128 || $bytes > 8 * 1024 * 1024) break;
        $full = ThemeEditor::resolveSafePath($root, (string)$rel);
        if ($full === '' || !is_file($full)) continue;
        $content = (string)file_get_contents($full);
        $bytes += strlen($content);
        if (strlen($content) > 1024 * 1024) continue; // tek dosya siniri (onceki yedeklerde dev metin)
        $files[] = ['path' => $rel, 'content' => $content];
    }
}

$blocksSt = $pdo->prepare('SELECT role, content, checksum FROM theme_blocks WHERE theme_id = ?');
$blocksSt->execute([$id]);
$blocks = $blocksSt->fetchAll(PDO::FETCH_ASSOC);

out(['ok' => true, 'export' => [
    'app' => 'hayos',
    'schema_version' => 1,
    'exported_at' => gmdate('c'),
    'theme' => [
        'slug' => $theme['slug'],
        'name' => $theme['name'] ?? $theme['slug'],
        'version' => $theme['version'],
        'description' => $theme['description'] ?? '',
        'engine' => $theme['engine'] ?? 'mustache',
        'manifest_json' => $theme['manifest_json'] ?? '',
    ],
    'blocks' => $blocks,
    'files' => $files,
]]);