<?php
/**
 * POST /admin/api/themes_file_save.php
 * Aktif temadaki bir html/css/js dosyasını kaydet: doğrula + snapshot + yaz + yeniden yayınla.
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
$content = (string)($b['content'] ?? '');
if ($path === '') {
    fail('required', 422);
}
// NOT: bos icerik bilerek kaydedilebilir (blok temizleme). Guvence: yazma
// oncesi snapshot + Gecmis/undo ile geri alma. Dogrulama bosu gecerli sayar.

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
if (strlen($content) > 900000) {
    fail('too_large', 413);
}

$manifest = json_decode((string)$active['manifest_json'], true);
if (!is_array($manifest)) $manifest = [];
$scriptsOff = empty($manifest['scripts_enabled']);
$phpOff = empty($manifest['php_enabled']);

// AI iletisim formu (method=post, action=*.php) dogrulamadan once
// cekirdek /api/contact ucuna baglanir.
$rw = ThemeEditor::rewritePhpFormAction($content);
if ($rw['rewrote']) $content = $rw['content'];

$validation = ThemeEditor::validateContent($path, $content, $scriptsOff, $phpOff);
if (!$validation['ok']) {
    fail('invalid', 422, [
        'issues' => array_slice($validation['errors'], 0, 12),
        'message' => 'Doğrulama engelledi: ' . implode(' ', array_slice($validation['errors'], 0, 3)),
    ]);
}

$before = (string)file_get_contents($full);
if ($before === $content) {
    echo json_encode(['ok' => true, 'unchanged' => true, 'message' => 'Değişiklik yok']);
    exit;
}

ThemeEditor::snapshot($pdo, (int)$active['id'], $path, $before);
$written = file_put_contents($full, $content, LOCK_EX);
if ($written === false) {
    fail('write_failed', 500);
}

// Yayin kaynagi DB ise (editorde duzenlenen dosya, ayni slug'da bir sayfaya
// karsi) govdeyi pages.body'ye de yaz. Aksi halde yayin, bu dosyayi
// pageBases kuraliyla atlayip DB govdesini basar ve duzenleme kaybolur.
$backing = ThemeEditor::backingPage($pdo, $root, $path);
$backingSynced = false;
if ($backing !== null) {
    $newBody = ThemeEditor::extractBody($content);
    if ($newBody === null) {
        out(['ok' => false, 'error' => 'invalid', 'saved' => true, 'message' => 'Sayfa gövdesi bulunamadı. Bu sayfa panelden yönetiliyor; içeriği <main id="main">…</main> arasında tutun.'], 422);
    }
    if ($newBody !== $backing['body']) {
        $upd = $pdo->prepare('UPDATE pages SET body = ?, updated_at = NOW() WHERE id = ?');
        $upd->execute([$newBody, $backing['id']]);
        $backingSynced = true;
        audit('page.edit', $backing['slug'] . ' (tema editorunden)');
    }
}

// Checksum guncelle: tema elle duzenlendi.
$pdo->prepare('UPDATE themes SET checksum = ?, error_code = NULL, error_message = \'\' WHERE id = ?')
    ->execute([ThemeEditor::checksum($root), (int)$active['id']]);

audit('theme.edit', $path . ' @ ' . ($active['slug'] ?? '') . ' ' . ($active['version'] ?? ''));

$publication = site_rebuild();
if (empty($publication['ok'])) {
    out(['ok' => false, 'error' => 'publish_failed', 'saved' => true, 'message' => 'Dosya kaydedildi fakat site yeniden üretilemedi.', 'publication' => $publication], 500);
}
header('Content-Type: application/json; charset=utf-8');
$message = $backing !== null
    ? 'Dosya kaydedildi ve sayfa yayınlandı'
    : 'Dosya kaydedildi ve site yeniden üretildi';
echo json_encode([
    'ok' => true,
    'message' => $message,
    'page_synced' => $backing !== null,
    'publication' => $publication,
]);
