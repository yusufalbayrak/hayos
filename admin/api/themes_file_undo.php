<?php
/**
 * POST /admin/api/themes_file_undo.php
 * Aktif temadaki bir dosyanın son kaydedilen halini geri al.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$b = body();
$path = (string)($b['path'] ?? '');
$snapshotId = (int)($b['id'] ?? 0);
if ($path === '' || $snapshotId < 0) {
    fail('required', 422);
}

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if (!$active) {
    fail('no_active_theme', 404);
}
$root = realpath((string)$active['storage_path']);
if ($root === false || !is_dir($root)) {
    fail('theme_missing', 404);
}
$full = ThemeEditor::resolveSafePath((string)$active['storage_path'], $path);
if ($full === '') {
    fail('not_found', 404);
}

if ($snapshotId !== 0) {
    $snap = $pdo->prepare('SELECT id, content_before FROM theme_edits WHERE id = ? AND theme_id = ? AND path = ?');
    $snap->execute([$snapshotId, (int)$active['id'], $path]);
} else {
    $snap = $pdo->prepare('SELECT id, content_before FROM theme_edits WHERE theme_id = ? AND path = ? ORDER BY id DESC LIMIT 1');
    $snap->execute([(int)$active['id'], $path]);
}
$row = $snap->fetch();
if (!$row) {
    fail('no_history', 404);
}

$restored = (string)$row['content_before'];
$manifest = json_decode((string)$active['manifest_json'], true);
if (!is_array($manifest)) $manifest = [];
$scriptsOff = empty($manifest['scripts_enabled']);
$phpOff = empty($manifest['php_enabled']);

$validation = ThemeEditor::validateContent($path, $restored, $scriptsOff, $phpOff);
if (!$validation['ok']) {
    fail('invalid_restore', 422, ['issues' => array_slice($validation['errors'], 0, 12)]);
}

$written = file_put_contents($full, $restored, LOCK_EX);
if ($written === false) {
    fail('write_failed', 500);
}
$pdo->prepare('DELETE FROM theme_edits WHERE id = ?')->execute([(int)$row['id']]);

$pdo->prepare('UPDATE themes SET checksum = ?, error_code = NULL, error_message = \'\' WHERE id = ?')
    ->execute([ThemeEditor::checksum($root), (int)$active['id']]);

audit('theme.undo', $path . ' @ ' . ($active['slug'] ?? '') . ' ' . ($active['version'] ?? ''));

$publication = site_rebuild();
if (empty($publication['ok'])) {
    out(['ok' => false, 'error' => 'publish_failed', 'saved' => true, 'message' => 'File restored but the site could not be rebuilt.', 'publication' => $publication], 500);
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'message' => 'File restored to the previous version and the site was rebuilt', 'publication' => $publication]);