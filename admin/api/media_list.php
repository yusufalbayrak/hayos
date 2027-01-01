<?php
// Medya listesi + kullanim yeri + bozuk referans taramasi + tema gorselleri.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Repositories\MediaRepository;

require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/MediaSchema.php';

MediaSchema::ensureTags($pdo);
MediaSchema::ensureThemePath($pdo);
$stmt = $pdo->query('SELECT id, filename, orig_name, folder, theme_path, mime, size_kb, width, height, alt, caption, description, tags, created_at FROM media ORDER BY created_at DESC');
$media = $stmt->fetchAll();
$repo = new MediaRepository($pdo);
$tagCounts = [];
$siteDir = rtrim((string)($config['paths']['public'] ?? __DIR__ . '/../../public'), '/') . '/site';
// Etkin tema koku: hem kullanim denetimi hem altaki tema listesi kullanir.
$themeRoot = '';
try {
    $themeRepo = new ThemeRepository($pdo, (string)($config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes'));
    $activeTheme = $themeRepo->getActive();
    $resolved = $activeTheme ? realpath((string)$activeTheme['storage_path']) : false;
    if ($resolved !== false) $themeRoot = $resolved;
} catch (Throwable $e) {
    error_log('media_list theme_root: ' . $e->getMessage());
}
foreach ($media as &$m) {
    $used = $repo->usedInPosts((string)$m['filename']);
    $m['used_count'] = count($used);
    $m['used_in'] = $used;
    $m['on_site'] = $repo->themePathInTheme((string)($m['theme_path'] ?? ''), $themeRoot)
        || $repo->themePathOnSite((string)($m['theme_path'] ?? ''), $siteDir)
        || $repo->uploadOnSite((string)$m['filename'], $siteDir);
    $tags = array_values(array_filter(array_map('trim', explode(',', (string)($m['tags'] ?? ''))), static fn(string $t): bool => $t !== ''));
    $m['tags'] = $tags;
    foreach ($tags as $t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
}
unset($m);
ksort($tagCounts, SORT_NATURAL | SORT_FLAG_CASE);
$tags = [];
foreach ($tagCounts as $name => $total) $tags[] = ['name' => (string)$name, 'total' => $total];
$folders = $pdo->query('SELECT f.name, COUNT(m.id) AS total FROM media_folders f LEFT JOIN media m ON m.folder = f.name GROUP BY f.id, f.name ORDER BY f.name ASC')->fetchAll();
foreach ($folders as &$f) {
    $f['total'] = (int)$f['total'];
}
unset($f);
$upDir = (string)$config['paths']['uploads_dir'];
try {
    $broken = $repo->brokenRefs($upDir);
} catch (Throwable $e) {
    error_log('media_list brokenRefs: ' . $e->getMessage());
    fail('media_scan_failed', 500, ['message' => 'Kırık referans taraması başarısız (DB hatası); sonuçlar eksik olabilir.']);
}
// Aktif tema gorselleri (salt-okunur; secicide/yazida `assets/...` olarak kullanilir).
// Kutuphaneye aktarilmis olanlar listelenmez: ayni gorsel iki kez gorunmesin.
// Eslesme degismez theme_path alaniyla yapilir (baslik duzenlense bile bozulmaz).
$themeAssets = [];
$importedPaths = [];
foreach ($media as $m) {
    $tp = (string)($m['theme_path'] ?? '');
    if ($tp !== '') $importedPaths[$tp] = true;
}
try {
    if ($themeRoot !== '') {
        $slug = (string)($activeTheme['slug'] ?? '');
        $version = (string)($activeTheme['version'] ?? '');
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($themeRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $file) {
            if (count($themeAssets) >= 100) break;
            if (!$file->isFile() || $file->isLink()) continue;
            $rel = substr($file->getPathname(), strlen($themeRoot) + 1);
            if ($rel === false || $rel === '' || str_starts_with(basename($rel), '.')) continue;
            $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico'], true)) continue;
            $segments = array_map('rawurlencode', explode('/', $rel));
            if (isset($importedPaths[$rel])) continue;
            $themeAssets[] = [
                'path' => $rel,
                'url' => '/admin/theme-assets/' . rawurlencode($slug) . '/' . rawurlencode($version) . '/' . implode('/', $segments),
                'size_kb' => (int)round((int)$file->getSize() / 1024),
            ];
        }
        sort($themeAssets);
    }
} catch (Throwable $e) {
    error_log('media_list theme_assets: ' . $e->getMessage());
    $themeAssets = [];
}
out(['ok' => true, 'media' => $media, 'folders' => $folders, 'tags' => $tags, 'unsorted' => (int)$pdo->query("SELECT COUNT(*) FROM media WHERE folder = ''")->fetchColumn(), 'broken' => $broken ?? [], 'theme_assets' => $themeAssets]);
