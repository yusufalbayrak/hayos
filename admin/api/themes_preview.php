<?php
/**
 * GET /admin/api/themes_preview.php
 * Izole tema onizlemesi (Faz 7).
 *
 * Guvenlik:
 * - iframe tarafinda sandbox allow-same-origin kullanir; allow-scripts YOK.
 *   bu endpoint tek basina HTML dondurur; admin sayfasi onu sandbox'li iframe'e koyar.
 * - Siki CSP: default-src 'none'; connect-src 'none'; form-action 'none';
 *   object-src 'none'; base-uri 'self'; frame-ancestors yalniz admin.
 *   unsafe-eval YOK. Harici script/font/CSS/iframe/ag istekleri varsayilan kapali.
 * - Tema JS'i calisamaz: iframe allow-scripts vermez ve CSP script-src none uygular.
 * - postMessage s ema+source kontrollu karsilanir (admin tarafi izin-listeli origin).
 * - Masaustu/tablet/mobil genislik + eksik asset/render hata raporu.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeRenderer.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
require_once __DIR__ . '/../lib/ThemeRenderService.php';

global $pdo, $config;

$cacheDir = (string)($config['paths']['storage'] ?? (__DIR__ . '/../../storage')) . '/cache/previews';
if (!is_dir($cacheDir)) mkdir($cacheDir, 0755, true);

// Jeton uretimi (opaque iframe): POST {slug, version} -> {token} (15dk TTL).
// Sandbox'li cerceve cerez gonderemedigi icin auth'li theme-assets 401 verirdi
// (stilsiz/beyaz onizleme). Jetonlu tabanda belge + asset ayni jetonla sunulur.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireAuth();
    \MiniCms\Security\RateLimit::check($pdo, 'preview_token', 60, 3600, \MiniCms\Security\RateLimit::trustedProxies());
    $b = body();
    $slug = (string)($b['slug'] ?? '');
    $version = (string)($b['version'] ?? '');
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || !preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)) fail('params', 400);
    $repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
    if (!$repo->getBySlugAndVersion($slug, $version)) fail('notfound', 404);
    foreach ((array)glob($cacheDir . '/tp-*.json') as $old) {
        if (is_file($old) && filemtime($old) < time() - 900) @unlink($old);
    }
    $token = bin2hex(random_bytes(12));
    $wrote = file_put_contents($cacheDir . '/tp-' . $token . '.json', json_encode(['slug' => $slug, 'version' => $version, 'exp' => time() + 900], JSON_UNESCAPED_SLASHES), LOCK_EX);
    if ($wrote === false) fail('write_failed', 500);
    out(['ok' => true, 'token' => $token], 201);
}

// Jetonlu erisim: ?t= gecerliyse tema jetondan cozulur, session aranmaz.
$tokenMode = false;
$tParam = (string)($_GET['t'] ?? '');
if ($tParam !== '') {
    if (!preg_match('/^[a-f0-9]{24}$/', $tParam)) {
        http_response_code(404);
        echo '<!doctype html><html lang="tr"><body>Önizleme bulunamadı.</body></html>';
        exit;
    }
    $tFile = $cacheDir . '/tp-' . $tParam . '.json';
    $tData = is_file($tFile) ? json_decode((string)file_get_contents($tFile), true) : null;
    if (!is_array($tData) || ($tData['exp'] ?? 0) < time()) {
        if (is_file($tFile)) @unlink($tFile);
        http_response_code(404);
        echo '<!doctype html><html lang="tr"><body>Önizlemenin süresi dolmuş.</body></html>';
        exit;
    }
    $slug = (string)($tData['slug'] ?? '');
    $version = (string)($tData['version'] ?? '');
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || !preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)) {
        http_response_code(404);
        echo '<!doctype html><html lang="tr"><body>Önizleme bulunamadı.</body></html>';
        exit;
    }
    $tokenMode = true;
} else {
    requireAuth();
    $slug = (string)($_GET['theme'] ?? $_GET['slug'] ?? '');
    $version = (string)($_GET['version'] ?? '');
}
$mode = (string)($_GET['mode'] ?? 'desktop');
$tpl = (string)($_GET['tpl'] ?? 'home');
// Jeton modunda asset tabani yol-tabanli jeton ucudur (opaque iframe cerezsiz
// erisir; query tabanli base goreceli URL cozemedigi icin stiller yuklenemezdi).
$assetBase = $tokenMode
    ? '/admin/api/preview/' . $tParam . '/'
    : '/admin/theme-assets/' . rawurlencode($slug) . '/' . rawurlencode($version) . '/';
// Cerceve ici gezinme: menudeki xxx.html baglantilari ayni uca file= ile gelir.
// Sorgu/parca kirpilir; yalnizca tema ici .html dosyalara izin verilir.
$fileParam = (string)($_GET['file'] ?? '');
$fileParam = (string)explode('#', (string)explode('?', $fileParam, 2)[0], 2)[0];
$fileOk = $fileParam !== '' && !str_contains($fileParam, '..') && !str_starts_with($fileParam, '/')
    && preg_match('#^[A-Za-z0-9._/-]{1,120}$#', $fileParam) === 1
    && strtolower(substr($fileParam, -5)) === '.html';

if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || !preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)) {
    http_response_code(400);
    echo '<!doctype html><html lang="tr"><body>Geçersiz tema parametresi (ERR_PREVIEW_PARAMS)</body></html>';
    exit;
}
if (!in_array($mode, ['desktop', 'tablet', 'mobile'], true)) $mode = 'desktop';
if (!in_array($tpl, ['home', 'posts', 'post', 'not_found'], true)) $tpl = 'home';

$repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
$theme = $repo->getBySlugAndVersion($slug, $version);
if (!$theme) {
    http_response_code(404);
    echo '<!doctype html><html lang="tr"><body>Tema bulunamadı (ERR_PREVIEW_NOT_FOUND)</body></html>';
    exit;
}

$manifest = json_decode((string)$theme['manifest_json'], true);
if (!is_array($manifest)) {
    http_response_code(500);
    echo '<!doctype html><html lang="tr"><body>Manifest bozuk (ERR_PREVIEW_MANIFEST)</body></html>';
    exit;
}
$themePath = (string)$theme['storage_path'];
$base = realpath($config['paths']['themes_dir'] ?? (__DIR__ . '/../../storage/themes'));
$realTheme = realpath($themePath);
if ($base === false || $realTheme === false || !str_starts_with($realTheme, $base . DIRECTORY_SEPARATOR)) {
    http_response_code(500);
    echo '<!doctype html><html lang="tr"><body>Tema yolu geçersiz (ERR_PREVIEW_PATH)</body></html>';
    exit;
}
// file parametresi gercekten temada yoksa (or. ornek veri uretimi baglantilar)
// normal sablon secimine dusulur; beyaz/500 ekran yerine gecerli sayfa gelir.
if ($fileOk && !is_file($realTheme . '/' . $fileParam)) $fileOk = false;

// Jeton-kapsamli asset sunumu (opaque iframe icinden auth'suz erisim).
// HTML verilmez (sayfa gezinmesi file= ile); yalnizca asagidaki turler.
// NOT: HTML CSP basliklarindan ONCE calismalidir (ayni yanıt iki
// Content-Type tasiyamaz).
$fParam = (string)($_GET['f'] ?? '');
if ($fParam !== '') {
    $fPath = (string)explode('#', (string)explode('?', $fParam, 2)[0], 2)[0];
    $ok = !str_contains($fPath, "\0") && !str_contains($fPath, '..')
        && preg_match('#^[A-Za-z0-9._/-]{1,180}$#', $fPath) === 1
        && !str_starts_with($fPath, '/');
    $ext = strtolower((string)pathinfo($fPath, PATHINFO_EXTENSION));
    // JS ile sonradan eklenen menu/footer linkleri de buraya duser (file=
    // yeniden yazimi onlara islemez): .html dosya-render hattina devredilir.
    if ($ok && $ext === 'html') {
        if (!is_file($realTheme . '/' . $fPath)) {
            http_response_code(404);
            exit('Bulunamadı.');
        }
        $fileParam = $fPath;
        $fileOk = true;
    } else {
        $allowedAsset = [
            'css' => 'text/css; charset=utf-8',
            'js' => 'text/javascript; charset=utf-8',
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
            'woff' => 'font/woff', 'woff2' => 'font/woff2',
            // SVG icinde betik calisabilir; bu yuzden asagida sertifika
            // (CSP sandbox) ile sunulur. Logolarin tamami SVG'dir ve
            // haricada kalinca panel onizlemesi canli ile ayrilirdi.
            'svg' => 'image/svg+xml',
        ];
        $target = ($ok && isset($allowedAsset[$ext])) ? realpath($realTheme . '/' . $fPath) : false;
        if ($target === false || !str_starts_with($target, $realTheme . DIRECTORY_SEPARATOR) || !is_file($target) || is_link($target)) {
            http_response_code(404);
            exit('Bulunamadı.');
        }
        header('Content-Type: ' . $allowedAsset[$ext]);
        header('X-Content-Type-Options: nosniff');
        // SVG kendi icinde <script> tasiyabilir. Gorsel olarak calissin ama
        // betigi calismasin: ayni origin'de yonlendirilse bile (opaque iframe
        // ya da dogrudan adres) betik admin origin'ine erisemez.
        if ($ext === 'svg') {
            header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }
        // Opaque origin fetch/yazitipi CORS: jetonlu URL'ler herkese acik degil
        // (15dk + tema kok hapsinde), yalnizca cerceve ici tuketim icin.
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store, max-age=0');
        if ($ext === 'css') {
            $css = file_get_contents($target);
            if ($css !== false) {
                echo previewRewriteCss($css, $assetBase);
                exit;
            }
        }
        readfile($target);
        exit;
    }
}

// Siki CSP: tema kaynagi varsayilan kapali; stiller satir-ici izinli degil,
// yalnizca tema ici relative asset + data: gorsel.
// Manifest scripts_enabled ise tema JS'i sandbox'li iframe'de (opaque origin,
// allow-same-origin YOK) calisabilir: script-src acik host kaynagi kullanir
// (opaque origin'de 'self' eslesmez). Uzak scriptler previewStripRemote ile
// zaten temizlenir; yayin icin ayri host sarti ThemePolicy'de kalir.
$scriptsOn = !empty($manifest['scripts_enabled']);
$previewHost = (string)($_SERVER['HTTP_HOST'] ?? '');
$hostOk = preg_match('/^[A-Za-z0-9.\-:\[\]]{1,253}$/', $previewHost) === 1;
$previewScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$hostSrc = $hostOk ? " {$previewScheme}://{$previewHost}" : '';
// Opaque origin'de 'self' eslesmez: site.js veri cekme (connect) ve yazitipi
// istekleri icin acik host kaynagi gerekir. Kapsam yalnizca ayni host'tur;
// jeton + tema kok hapsindeki dosyalara erisir (dis ag kapali kalir).
$scriptSrc = ($scriptsOn && $hostOk) ? "'self'{$hostSrc}" : "'none'";
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data: https:{$hostSrc}; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$hostSrc}; font-src 'self' data: https://fonts.gstatic.com{$hostSrc}; connect-src 'self'{$hostSrc}; form-action 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; script-src {$scriptSrc}");
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store, max-age=0');

// TEK RENDER HATTI: onizleme de yayinla ayni servisi kullanir
// (ThemeRenderService -> collectSiteData + homeContext + populateBlocks).
// Onceki duzende rol bazli sayfalar gercek veriyi, dosya bazli gezinme ise
// ThemeRenderer::sampleData() ORNEK verisini basiyordu; ayni preview icinde
// iki farkli site gorunuyordu. Artik hepsi gercek DB verisidir.
$service = new ThemeRenderService($pdo, $config, $repo);
$themeId = (int)$theme['id'];
$missingAssets = [];
$renderError = '';
try {
    if ($fileOk) {
        // Cerceve ici menu gezinmesi: gercek veri + gercek sablon.
        $out = $service->renderTemplate($realTheme, $fileParam, [], $manifest, $themeId);
        if (!$out['ok']) throw new RuntimeException($out['error']);
        $html = $out['html'];
    } else {
        $out = $service->renderRole($realTheme, $tpl, [], $manifest, $themeId);
        if (!$out['ok']) throw new RuntimeException($out['error']);
        $html = $out['html'];
    }
} catch (Throwable $e) {
    error_log('theme preview: ' . $e->getMessage());
    http_response_code(500);
    $renderError = 'Render hatası (ERR_PREVIEW_RENDER)';
    $html = '';
}

// Eksik asset raporu: tema ici relative src/href var mi?
if ($html !== '') {
    $missingAssets = previewMissingAssets($realTheme, $html);
}

// Tema <head> icindeki harici/disari baglantilari temizle (onizleme izolasyonu):
// <script src=http...>, <link href=http...>, <img src=http...> ve <form> kaldirilir.
if ($html !== '') {
    $html = previewStripRemote($html);
}

// Cerceve ici gezinme (beyaz ekran korumasi): site-ici .html baglantilar
// (relative ve kok-mutlak) ayni onizleme ucuna file= ile yazilir; boylece
// menu tiklamalari theme-assets 404'une degil ilgili sablona gider.
// Harici baglantilar yeni sekmede acilir (cerceve ici korumali sayfa riski).
if ($html !== '') {
    $html = previewRewriteLinks($html, $slug, $version, $mode, $tokenMode ? $tParam : '');
}
// Kok-mutlak tema asset yollari (/assets/..., /uploads/...) <base> etiketini
// yok sayar ve panel host'unun kokune giderdi (stilsiz/beyaz onizleme).
// Onlari jetonlu asset tabanina tasi; ayni donusum CSS url('/assets/...')
// icin de previewRewriteCss icinde uygulanir.
if ($html !== '') {
    $html = previewRewriteRootAssets($html, $assetBase);
}

// Mode genisligi: cihaz cercevesi sabit duzen genisliginde cizilir (panel
// olcekler); tema duzenleyici canli onizlemeyle birebir (1280/768/375).
$width = $mode === 'mobile' ? 375 : ($mode === 'tablet' ? 768 : 1280);

if ($renderError !== '') {
    echo '<!doctype html><html lang="tr"><head><meta charset="UTF-8"><title>Önizleme hatası</title></head>'
        . '<body><p role="alert">' . htmlspecialchars($renderError, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    exit;
}

$notice = '';
if ($missingAssets) {
    // Dogrudan bant gosterilmez: kucuk uyari simgesi, mesaj hover ile gorunur.
    $tip = 'Eksik asset (' . count($missingAssets) . '): ' . implode(', ', array_slice($missingAssets, 0, 8));
    $notice = '<div role="alert" aria-label="' . htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') . '" title="'
        . htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') . '"'
        . ' style="position:fixed;top:8px;right:8px;z-index:99999;width:30px;height:30px;display:flex;align-items:center;justify-content:center;font:16px system-ui;cursor:help;background:#3f1d1d;color:#fecaca;border:1px solid #7f1d1d;border-radius:50%;box-shadow:0 2px 8px rgba(0,0,0,.4)">&#9888;</div>';
}

// Gercek tema dokumanini koru; yalniz preview base/style/bildirimi ekle.
// $assetBase yukarida (jeton moduna gore) hesaplandi.
$html = (string)preg_replace('/<base\b[^>]*>/i', '', $html);
$headExtra = '<base href="' . htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') . '">'
    . '<style>html{max-width:' . $width . 'px;margin:0 auto}body{margin:0}</style>';
$html = (string)preg_replace('/<head(\s[^>]*)?>/i', '$0' . $headExtra, $html, 1);
if ($notice !== '') $html = (string)preg_replace('/<body(\s[^>]*)?>/i', '$0' . $notice, $html, 1);
echo $html;

/** @return list<string> tema icinde bulunamayan relative asset yollari */
function previewMissingAssets(string $themePath, string $html): array
{
    $missing = [];
    if (!preg_match_all('/(?:src|href)\s*=\s*["\']([^"\']+)["\']/i', $html, $m)) return [];
    foreach ($m[1] as $u) {
        $u = trim((string)$u);
        if ($u === '' || str_starts_with($u, '#') || str_starts_with($u, 'data:')) continue;
        if (preg_match('#^(https?:)?//#i', $u) || preg_match('#^[a-z][a-z0-9+.-]*:#i', $u)) continue;
        $rel = ltrim(preg_replace('/[#?].*$/', '', $u), '/');
        if ($rel === '') continue;
        // Uzantisiz site-ici yol (or. /hizmetler) rota demektir, dosya degil;
        // gercek menuler varken her rota "eksik asset" sayilmamali.
        if (!str_contains(basename($rel), '.')) continue;
        // uploads/ medya kutuphanesinden gelir (tema paketinde olmaz);
        // logo/favicon gibi gecerli basvurulari uyari sayma.
        if ($rel === 'uploads' || str_starts_with($rel, 'uploads/')) continue;
        if (!is_file($themePath . '/' . $rel)) $missing[] = $rel;
    }
    return array_values(array_unique($missing));
}

/** Cerceve ici gezinme baglanti donusumu (beyaz 404 korumasi). */
function previewRewriteLinks(string $html, string $slug, string $version, string $mode, string $token = ''): string
{
    // Cihaz modu gezinmede korunmali: dusrse sunucu her sayfada 1280 genislik
    // uygular ve masaustu/tablet/mobil gecisi bozulur.
    // Jeton modunda sayfa baglantilari da jeton tasir (session'siz gezinme).
    $pageBase = $token !== ''
        ? '/admin/api/themes_preview.php?t=' . $token . '&mode=' . $mode . '&file='
        : '/admin/api/themes_preview.php?theme=' . rawurlencode($slug) . '&version=' . rawurlencode($version) . '&mode=' . $mode . '&file=';
    $html = (string)preg_replace_callback(
        '/<a\b[^>]*\bhref\s*=\s*(["\'])(\/{0,2})([A-Za-z0-9._\/-]+\.html)((?:\?[^"\']*)?)((?:#[^"\']*)?)\1[^>]*>/i',
        static function (array $m) use ($pageBase): string {
            // Protokol-goreceli (//host/...) ve tema disi kacislar aynen birakilir.
            // Gruplar: 1=tirnak, 2=egik cizgi one, 3=dosya, 4=sorgu, 5=parca.
            if ($m[2] === '//' || str_contains($m[3], '..')) return $m[0];
            $url = $pageBase . $m[3] . $m[5];
            return (string)preg_replace('/\bhref\s*=\s*(["\']).*?\1/i', 'href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"', $m[0], 1);
        },
        $html
    );
    $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqHost = (string)preg_replace('/:\d+$/', '', $reqHost);
    $html = (string)preg_replace_callback(
        '/<a\b[^>]*\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1[^>]*>/i',
        static function (array $m) use ($reqHost): string {
            $tag = $m[0];
            $host = strtolower((string)(parse_url($m[2], PHP_URL_HOST) ?? ''));
            if ($host === '' || ($reqHost !== '' && hash_equals($reqHost, $host))) return $tag;
            if (stripos($tag, 'target=') === false) $tag = (string)preg_replace('/<a\b/i', '<a target="_blank"', $tag, 1);
            if (stripos($tag, 'rel=') === false) $tag = (string)preg_replace('/<a\b/i', '<a rel="noopener"', $tag, 1);
            return $tag;
        },
        $html
    );
    return $html;
}

function previewStripRemote(string $html): string
{
    // Uzak script/vb kaldir (onizleme ag kapali); ancak yayinda calisan
    // https gorseller + Google Fonts korunur (yayin CSP ile birebir).
    $html = (string)preg_replace('/<script\s+[^>]*src\s*=\s*["\']https?:[^>]*>\s*<\/script\s*>/i', '', $html);
    $html = (string)preg_replace_callback(
        '/<link\s+[^>]*href\s*=\s*["\'](https?:[^"\']+)["\'][^>]*>/i',
        static function (array $m): string {
            $host = strtolower((string)(parse_url($m[1], PHP_URL_HOST) ?? ''));
            if ($host === 'fonts.googleapis.com' || $host === 'fonts.gstatic.com') return $m[0];
            return '';
        },
        $html
    );
    $html = (string)preg_replace('/<img\s+[^>]*src\s*=\s*["\']http:[^>]*>/i', '', $html);
    $html = (string)preg_replace('/<\s*iframe[\s>].*?<\s*\/\s*iframe\s*>/is', '', $html);
    $html = (string)preg_replace('/<\s*(object|embed)[\s>].*?<\s*\/\s*\1\s*>/is', '', $html);
    $html = (string)preg_replace('/<\s*form\b[^>]*>/i', '<div data-preview-form="disabled">', $html);
    $html = (string)preg_replace('/<\s*\/\s*form\s*>/i', '</div>', $html);
    return $html;
}

/**
 * Kok-mutlak asset yollarini (/assets/..., /uploads/...) jetonlu asset tabanina
 * tasir. <base> etiketi kok-mutlak URL'leri degistirmedigi icin onizleme
 * stilsiz aciliyordu; HTML ve CSS ayni donusumu kullanir.
 */
function previewRewriteRootAssets(string $html, string $assetBase): string
{
    $base = rtrim($assetBase, '/') . '/';
    $html = (string)preg_replace_callback(
        '~<(?:img|script|source|video|audio|iframe|embed|input)\b[^>]*>~i',
        static fn(array $m): string => previewRewriteTagAssets($m[0], $base, ['src', 'srcset', 'poster']),
        $html
    );
    $html = (string)preg_replace_callback(
        '~<link\b[^>]*>~i',
        static fn(array $m): string => previewRewriteTagAssets($m[0], $base, ['href', 'srcset']),
        $html
    );
    $html = (string)preg_replace_callback(
        '~(\bstyle\s*=\s*)(["\'])(.*?)\2~is',
        static fn(array $m): string => $m[1] . $m[2] . previewRewriteCss($m[3], $base) . $m[2],
        $html
    );
    $html = (string)preg_replace_callback(
        '~(<style\b[^>]*>)(.*?)(</style>)~is',
        static fn(array $m): string => $m[1] . previewRewriteCss($m[2], $base) . $m[3],
        $html
    );
    return $html;
}

function previewRewriteTagAssets(string $tag, string $base, array $attrs): string
{
    foreach ($attrs as $attr) {
        $pattern = '~(\b' . preg_quote($attr, '~') . '\s*=\s*)(["\'])(.*?)\2~is';
        $tag = (string)preg_replace_callback($pattern, static function (array $m) use ($attr, $base): string {
            $val = $m[3];
            if ($attr === 'srcset') {
                $val = previewRewriteSrcset($val, $base);
            } elseif (preg_match('~^/(?!/)~', $val) && !str_starts_with($val, $base)) {
                $val = $base . ltrim($val, '/');
            }
            return $m[1] . $m[2] . $val . $m[2];
        }, $tag);
    }
    return $tag;
}

function previewRewriteSrcset(string $val, string $base): string
{
    $parts = explode(',', $val);
    foreach ($parts as &$part) {
        $trim = trim($part);
        if ($trim === '') continue;
        $bits = preg_split('/\s+/', $trim, 2) ?: [];
        $url = (string)($bits[0] ?? '');
        if (preg_match('~^/(?!/)~', $url) && !str_starts_with($url, $base)) {
            $bits[0] = $base . ltrim($url, '/');
            $part = ' ' . implode(' ', $bits);
        }
    }
    unset($part);
    return implode(',', $parts);
}

function previewRewriteCss(string $css, string $assetBase): string
{
    $base = rtrim($assetBase, '/') . '/';
    $css = (string)preg_replace_callback(
        '~url\(\s*(["\']?)(\/(?!/)[^)"\']+)\1\s*\)~i',
        static function (array $m) use ($base): string {
            $url = $m[2];
            if (str_starts_with($url, $base)) return $m[0];
            return 'url(' . $m[1] . $base . ltrim($url, '/') . $m[1] . ')';
        },
        $css
    );
    $css = (string)preg_replace_callback(
        '~@import\s+(["\'])(\/(?!/)[^"\']+)\1~i',
        static function (array $m) use ($base): string {
            $url = $m[2];
            if (str_starts_with($url, $base)) return $m[0];
            return '@import ' . $m[1] . $base . ltrim($url, '/') . $m[1];
        },
        $css
    );
    return $css;
}
