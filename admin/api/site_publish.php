<?php
/**
 * POST /admin/api/site_publish.php
 *
 * Aktif temayı yeniden yayinlar. Tema "zaten aktif" olsa da calisir;
 * panelden "Yayinla" dediginde site dogrudan uretilir.
 *
 * Yanit: {ok:true, release:"...", message:"..."}
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';

header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$slug = (string)(body()['slug'] ?? '');
$version = (string)(body()['version'] ?? '');

// slug/version verilmezse aktif temayi kullan
if ($slug === '') {
    $row = $pdo->query("SELECT slug, version FROM themes WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'No active theme']);
        exit;
    }
    $slug = (string)$row['slug'];
    $version = (string)$row['version'];
}

if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || $version === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'MISSING_PARAMS', 'message' => 'slug and version are required']);
    exit;
}

$themesDir = $config['paths']['themes_dir'] ?? (__DIR__ . '/../../storage/themes');
$repo = new ThemeRepository($pdo, $themesDir);
$theme = $repo->getBySlugAndVersion($slug, $version);
if (!$theme) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'THEME_NOT_FOUND', 'message' => 'Theme not found']);
    exit;
}

$publicDir = $config['paths']['public'] ?? (__DIR__ . '/../../public');
$publisher = new ThemePublisher(
    $pdo,
    $publicDir,
    $config['paths']['releases_dir'] ?? (__DIR__ . '/../../storage/releases'),
    new ThemeRenderer((string)$theme['storage_path']),
    $repo,
    $config
);

/* ---------------------------------------------------------------
 * DOCUMENT_ROOT tespiti: app/site_dir.txt (yayin hedefi)
 * --------------------------------------------------------------- */
$siteDir = '';
$siteDirFile = dirname(__DIR__, 2) . '/app/site_dir.txt';
if (is_file($siteDirFile)) {
    $siteDir = rtrim(trim((string)@file_get_contents($siteDirFile)), '/');
}
if ($siteDir === '' || !is_dir($siteDir)) {
    $siteDir = rtrim($publicDir, '/') . '/site';
}

/* ---------------------------------------------------------------
 * KORU: uygulama klasörleri + .htaccess yayından ayrılır.
 * DOCUMENT_ROOT site dosyalarıyla paylaşılıyorsa (panel, admin,
 * app, storage, api) yayınla birlikte silinmiyorlar.
 * --------------------------------------------------------------- */
$korunacak = ['panel', 'admin', 'app', 'storage', 'api'];
$ayrilan = [];
$koruKok = rtrim($config['paths']['releases_dir'] ?? (dirname(__DIR__, 2) . '/storage/releases'), '/');
if (!is_dir($koruKok)) @mkdir($koruKok, 0775, true);

foreach ($korunacak as $k) {
    $kaynak = $siteDir . '/' . $k;
    if (!is_dir($kaynak) && !is_link($kaynak)) continue;
    $hedef = $koruKok . '/.koru_' . bin2hex(random_bytes(4)) . '_' . $k;
    // rename çapraz mount'ta başarısız olabilir; kopyala+sil güvenli
    if (@mkdir($hedef, 0775, true) && _site_publish_kopyala($kaynak, $hedef)) {
        _site_publish_sil($kaynak);
        $ayrilan[$k] = $hedef;
    }
}

$htaccessYedek = null;
$htaccessKaynak = $siteDir . '/.htaccess';
if (is_file($htaccessKaynak)) {
    $htaccessYedek = $koruKok . '/.htaccess_' . bin2hex(random_bytes(3));
    @copy($htaccessKaynak, $htaccessYedek);
}

try {
    $result = $publisher->publish($slug, $version);
} finally {
    // KORU: geri koy (hata olsa da)
    foreach ($ayrilan as $k => $v) {
        $hedef = $siteDir . '/' . $k;
        if (is_link($v)) {
            if (!file_exists($hedef) && !is_link($hedef)) @rename($v, $hedef);
            continue;
        }
        if (!is_dir($hedef)) {
            @mkdir($hedef, 0775, true);
            _site_publish_kopyala($v, $hedef);
            _site_publish_sil($v);
        }
    }
    if ($htaccessYedek && is_file($htaccessYedek)) {
        @copy($htaccessYedek, $siteDir . '/.htaccess');
    }
}

if (!$result['ok']) {
    audit('site.publish_failed', $slug . ' ' . $version . ' ' . ($result['error'] ?? ''));
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $result['error'] ?? 'PUBLISH_FAILED',
        'message' => $result['message'] ?? 'Publishing failed',
    ]);
    exit;
}

audit('site.publish', $slug . ' ' . $version . ' ' . ($result['release'] ?? ''));
try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    require_once __DIR__ . '/../lib/FirstRunMetrics.php';
    \Onboarding::mark($pdo, 'publish');
    \FirstRunMetrics::markPublished($pdo);
} catch (Throwable $e) {
    error_log('site publish metrics: ' . $e->getMessage());
}

echo json_encode([
    'ok' => true,
    'message' => 'Site published',
    'release' => $result['release'],
    'theme' => ['slug' => $slug, 'version' => $version, 'name' => $theme['name']],
]);

/* ---------------------------------------------------------------
 * Yardımcılar: kopyala + sil (rename'a bağımlı değil)
 * --------------------------------------------------------------- */
function _site_publish_kopyala(string $kaynak, string $hedef): bool
{
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($kaynak, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $f) {
        $gid = $hedef . '/' . $it->getSubPathname();
        if ($f->isDir()) {
            if (!is_dir($gid)) @mkdir($gid, 0775, true);
            continue;
        }
        if (!is_dir(dirname($gid))) @mkdir(dirname($gid), 0775, true);
        @copy($f->getPathname(), $gid);
        @chmod($gid, 0644);
    }
    return true;
}

function _site_publish_sil(string $yol): void
{
    if (!is_dir($yol)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($yol, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        if ($f->isDir()) @rmdir($f->getPathname());
        else @unlink($f->getPathname());
    }
    @rmdir($yol);
}
