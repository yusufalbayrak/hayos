<?php
// Tasinabilir icerik ice aktar: multipart JSON dosya (admin only).
// POST action=preview -> dogrula + sayim (yazmaz). action=import -> uygula + audit.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'transfer:import', 10, 600);

use MiniCms\Services\TransferService;
use MiniCms\Services\WordPressWxrImporter;
use MiniCms\Services\ThemeCapture;

$action = (string)($_POST['action'] ?? '');
if (!in_array($action, ['preview', 'import'], true)) fail('action', 400);
if (!isset($_FILES['transfer']) || !is_array($_FILES['transfer']) || (int)$_FILES['transfer']['error'] !== UPLOAD_ERR_OK) {
    fail('file', 422);
}
$tmp = (string)$_FILES['transfer']['tmp_name'];
if (!is_uploaded_file($tmp) || (int)$_FILES['transfer']['size'] > WordPressWxrImporter::MAX_BYTES) fail('file', 422);
$raw = file_get_contents($tmp);
if (!is_string($raw) || $raw === '') fail('file', 422);
$data = json_decode($raw, true);
$wxr = false;
if (!is_array($data)) {
    if (!WordPressWxrImporter::isWxr($raw)) fail('bad_json', 400);
    $wxr = true;
    try {
        $resolver = $action === 'import'
            ? WordPressWxrImporter::mediaResolver((string)$config['paths']['uploads_dir'])
            : null;
        $data = WordPressWxrImporter::toTransfer($raw, $resolver);
    } catch (RuntimeException $e) {
        fail('invalid_wxr', 422, ['message' => $e->getMessage()]);
    }
}
$errors = TransferService::validate($data);
if ($errors !== []) fail('invalid', 422, ['issues' => array_slice($errors, 0, 10)]);
if ($action === 'preview') {
    $warnings = is_array($data['notes']['warnings'] ?? null) ? $data['notes']['warnings'] : [];
    out(['ok' => true, 'counts' => TransferService::preview($pdo, $data), 'warnings' => $warnings]);
}
try {
    $counts = TransferService::apply($pdo, $data);
} catch (RuntimeException $e) {
    fail('invalid', 422);
}
$warnings = is_array($data['notes']['warnings'] ?? null) ? $data['notes']['warnings'] : [];
$themeCapture = null;
$sourceUrl = trim((string)($_POST['source_url'] ?? ''));
if ($wxr && $sourceUrl !== '') {
    @set_time_limit(900);
    try {
        $host = (string)parse_url($sourceUrl, PHP_URL_HOST);
        if ($host === '' || !preg_match('#^https?://#i', $sourceUrl)) throw new RuntimeException('Invalid source site address.');
        $themeSlug = 'captured-' . trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($host)), '-');
        $themeSlug = substr($themeSlug, 0, 48);
        $themesDir = (string)($config['paths']['themes_dir'] ?? (__DIR__ . '/../../storage/themes'));
        $capturePaths = [];
        foreach (($data['tables']['pages'] ?? []) as $row) {
            $s = trim((string)($row['slug'] ?? ''));
            if ($s !== '') $capturePaths[$s] = true;
        }
        foreach (($data['tables']['posts'] ?? []) as $row) {
            $s = trim((string)($row['slug'] ?? ''));
            if ($s !== '') $capturePaths[$s] = true;
        }
        $captured = (new ThemeCapture())->capture($sourceUrl, $themeSlug, $themesDir, array_keys($capturePaths));
        $manifestPath = $captured['theme_dir'] . '/theme.json';
        $manifest = json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) throw new RuntimeException('Theme manifest could not be read.');
        require_once __DIR__ . '/../lib/ThemeRepository.php';
        $repo = new ThemeRepository($pdo, $themesDir);
        $themeData = [
            'slug' => (string)$captured['slug'],
            'name' => (string)$captured['name'],
            'version' => (string)$captured['version'],
            'author' => (string)($manifest['author'] ?? ''),
            'description' => (string)($manifest['description'] ?? ''),
            'manifest' => $manifest,
            'storage_path' => (string)$captured['theme_dir'],
            'checksum' => hash('sha256', (string)file_get_contents($manifestPath)),
        ];
        $existing = $repo->getBySlugAndVersion((string)$captured['slug'], (string)$captured['version']);
        if ($existing) {
            $themeId = (int)$existing['id'];
            $repo->replace($themeId, $themeData);
        } else {
            $themeId = $repo->create($themeData + ['status' => 'installed']);
        }
        $repo->updateStatus($themeId, 'active');
        // Rendered content snapshot: WPBakery/Elementor gibi shortcode tabanli
        // temalarda sayfa govdesini canli rendered HTML ile degistir.
        $homeId = $pdo->query("SELECT id FROM pages WHERE status = 'published' AND (purpose = 'home' OR slug = 'home' OR slug = 'sesduy-isitme-merkezi') ORDER BY (purpose = 'home') DESC, id ASC LIMIT 1")->fetchColumn();
        if (empty($captured['astra_adapter']) && !empty($captured['content_dir']) && is_dir((string)$captured['content_dir'])) {
            $updatedBodies = 0;
            foreach (glob(rtrim((string)$captured['content_dir'], '/') . '/*.html') ?: [] as $cf) {
                $slug = basename($cf, '.html');
                $html = (string)@file_get_contents($cf);
                if ($slug === '' || $html === '') continue;
                if ($slug === 'home' && $homeId) {
                    $st = $pdo->prepare('UPDATE pages SET body = ? WHERE id = ?'); $st->execute([$html, (int)$homeId]); $updatedBodies += $st->rowCount(); continue;
                }
                foreach (['pages', 'posts'] as $tbl) {
                    $st = $pdo->prepare("UPDATE {$tbl} SET body = ? WHERE slug = ?");
                    $st->execute([$html, $slug]);
                    $updatedBodies += $st->rowCount();
                }
            }
            if ($updatedBodies > 0) $warnings[] = $updatedBodies . ' page/post updated with the rendered HTML.';
        }
        if ($homeId) {
            $pdo->prepare("INSERT INTO settings (k, v) VALUES ('static_page_home', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([(string)(int)$homeId]);
        }
        $themeCapture = [
            'ok' => true,
            'slug' => $captured['slug'],
            'name' => $captured['name'],
            'version' => $captured['version'],
            'theme_dir' => $captured['theme_dir'],
            'astra_adapter' => $captured['astra_adapter'] ?? false,
            'stylesheets' => $captured['stylesheets'] ?? 0,
            'assets' => $captured['assets'] ?? 0,
            'warnings' => $captured['warnings'] ?? [],
        ];
        foreach (($captured['warnings'] ?? []) as $cw) { if (is_string($cw) && $cw !== '') $warnings[] = $cw; }
        audit('transfer_theme_capture', $captured['slug'] . ' ' . $captured['version']);
    } catch (Throwable $e) {
        $themeCapture = ['ok' => false, 'error' => $e->getMessage()];
        $warnings[] = 'Theme capture skipped: ' . $e->getMessage();
        audit('transfer_theme_capture_failed', mb_substr($e->getMessage(), 0, 200));
    }
}
$publication = site_rebuild();
$visualDiff = null;
if (is_array($themeCapture) && ($themeCapture['ok'] ?? false) && $sourceUrl !== '') {
    try {
        $domain = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn());
        $candidateUrl = trim((string)getenv('HAYOS_SITE_URL'));
        if ($candidateUrl === '' && $domain !== '') {
            $scheme = (str_starts_with($domain, '127.0.0.1') || str_starts_with($domain, 'localhost')) ? 'http' : 'https';
            $candidateUrl = $scheme . '://' . $domain . '/';
        }
        if ($candidateUrl === '') throw new RuntimeException('Target site address (domain setting) not found.');
        $visualDiff = (new \MiniCms\Services\ThemeVisualVerifier())->verify($sourceUrl, $candidateUrl, [
            'max_changed_pct' => (float)(getenv('HAYOS_VISUAL_DIFF_MAX_PCT') ?: 2.5),
            'threshold' => (int)(getenv('HAYOS_VISUAL_DIFF_THRESHOLD') ?: 25),
            'report_dir' => (string)(($config['paths']['storage'] ?? (__DIR__ . '/../../storage')) . '/cache/visual-diff'),
        ]);
        if (($visualDiff['skipped'] ?? false) === true) {
            $warnings[] = 'Pixel diff atlandi: ' . (string)($visualDiff['error'] ?? 'no runner');
        } elseif (($visualDiff['pass'] ?? false) !== true) {
            $warnings[] = 'Pixel diff esigi asildi: %' . (string)($visualDiff['changed_pct'] ?? '?');
        }
        audit('transfer_visual_diff', ($visualDiff['pass'] ?? false) ? 'pass' : 'fail/skip');
    } catch (Throwable $e) {
        $visualDiff = ['ok' => false, 'skipped' => true, 'error' => $e->getMessage()];
        $warnings[] = 'Pixel diff atlandi: ' . $e->getMessage();
    }
}
audit('transfer_import', json_encode(array_map(static function ($c) { return $c['insert'] ?? 0; }, $counts), JSON_UNESCAPED_UNICODE));
out_with_publication(['counts' => $counts, 'warnings' => array_values(array_unique($warnings)), 'theme_capture' => $themeCapture, 'visual_diff' => $visualDiff], $publication);
