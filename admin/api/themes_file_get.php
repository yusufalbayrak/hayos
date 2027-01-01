<?php
/**
 * GET /admin/api/themes_file_get.php?path=...
 * Aktif temadaki bir html/css/js dosyasının içeriğini getir.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

$path = (string)($_GET['path'] ?? '');
$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$active = $repo->getActive();
if (!$active) {
    echo json_encode(['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'No active theme']);
    exit;
}

$full = ThemeEditor::resolveSafePath((string)$active['storage_path'], $path);
if ($full === '') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'NOT_FOUND', 'message' => 'File cannot be edited or was not found']);
    exit;
}

$content = file_get_contents($full);
if ($content === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'READ_FAILED', 'message' => 'File could not be read']);
    exit;
}

// Yayin kaynagi DB olan dosyalarda (aynı slug'da sayfa) yayin `pages.body`
// govdesini basar, tema dosyasini atlar. Editorde bayat temayi gostermek
// "kaydettim ama site degismedi" durumunu uretirdi; gercek kaynagi goster.
$backing = ThemeEditor::backingPage($pdo, (string)$active['storage_path'], $path);
$backingSlug = null;
if ($backing !== null) {
    $replaced = false;
    if (preg_match('#<main\b[^>]*>.*?</main\s*>#is', $content)) {
        $content = (string)preg_replace_callback(
            '#(<main\b[^>]*>).*?(</main\s*>)#is',
            static fn(array $m): string => $m[1] . $backing['body'] . $m[2],
            $content,
            1
        );
        $replaced = true;
    }
    $backingSlug = $backing['slug'];
    if (!$replaced) {
        // Govde isareti yoksa (sade etiket, vb.) dosyayi oldugu gibi birak;
        // yazma tarafi zaten bu durumu reddediyor.
        $backingSlug = $backing['slug'];
    }
}

// Bozuk kodlamali icerik json_encode'u sessizce bosaltir (istemcide bos
// editor + hayalet kirli); acikca 500 don.
$payload = ['ok' => true, 'path' => $path, 'content' => $content];
if ($backingSlug !== null) $payload['page_backed'] = $backingSlug;
$out = json_encode($payload);
if ($out === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'ENCODING', 'message' => 'File content could not be encoded (encoding problem).']);
    exit;
}
echo $out;