<?php
// public/ icin tek giris (front controller): ziyaretci sitesini sunar.
// - / -> public/site/index.html (yoksa 503 + kurulum ipucu)
// - /<yol> -> public/site/<yol> (yalnizca guvenli statik uzantilar; traversal yok)
// - /admin/api/<dosya>.php -> admin/api/<dosya>.php (API; auth/CSRF uctan)
// - /admin/login.php, /admin/ -> public/admin girisleri
// - /admin/install.php -> admin/install.php (kilitli kurucu; bitince 403)
// ADMIN AYRIMI: yayinlanan site ile admin ayni origin'de olsa bile bu dosya
// site alanina (/site/ disi) yazmaz; tema publish yalnizca public/site/ altina yazar.
declare(strict_types=1);

// Uygulama koku: varsayilan bu dosyanin ust dizini. Panel ayri bir docroot'tan
// (or. public_html/panel) calisip uygulama baska bir yerdeyse bu dosyanin yanina
// app_root.txt konur (mutlak ya da bu dizine goreli yol); boylece ayni router
// hem site hem panel host'unda ayni uygulamayi bulur.
$__appRoot = dirname(__DIR__);
$__appRootFile = __DIR__ . '/app_root.txt';
if (is_file($__appRootFile)) {
    $__cand = trim((string)@file_get_contents($__appRootFile));
    if ($__cand !== '') {
        if ($__cand[0] !== '/') $__cand = __DIR__ . '/' . $__cand; // router dosyasina goreli (panel dizini)
        if (is_dir($__cand)) $__appRoot = rtrim($__cand, '/');
    }
}
require_once $__appRoot . '/app/autoload.php';
require_once $__appRoot . '/app/Support/LogDir.php';

// Bakım modu kontrolü (admin istekleri hariç)
$maintenanceFile = $__appRoot . '/storage/.maintenance.json';
if (is_file($maintenanceFile)) {
    $cfg = json_decode(file_get_contents($maintenanceFile), true);
    if (is_array($cfg) && !empty($cfg['enabled'])) {
        $uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $isAdmin = $uri === '/admin' || str_starts_with($uri, '/admin/');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $allowed = array_filter(array_map('trim', (array)($cfg['allowed_ips'] ?? [])));
        if (!$isAdmin && !in_array($ip, $allowed, true)) {
            http_response_code(503);
            header('Retry-After: 300');
            header('Content-Type: text/html; charset=utf-8');
            $msg = htmlspecialchars($cfg['message'] ?? 'We are doing a short maintenance. We will be back shortly.');
            echo "<!DOCTYPE html><html lang='en'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>Maintenance Mode</title><style>body{font-family:-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f5f5f5;color:#333}.box{max-width:400px;text-align:center;padding:40px}h1{font-size:24px;margin:0 0 12px}p{color:#666;line-height:1.5}</style></head><body><div class='box'>&#9881; <h1>Maintenance Mode</h1><p>$msg</p></div></body></html>";
            exit;
        }
    }
}

use MiniCms\Security\ThemePolicy;

$PUBLIC = __DIR__;
$ROOT = $__appRoot;

// Site dizini: test izolasyonu icin HAYOS_SITE_DIR env'i onceliklidir
// (theme publish de ayni hedefe HAYOS_PUBLIC_DIR ile yazar). Varsayilan
// dokuman kokundeki public/site.
$_envSite = getenv('HAYOS_SITE_DIR');
if ($_envSite !== false && $_envSite !== '') {
    $SITE = rtrim($_envSite, '/');
} else {
    // Yayinci ile ayni kural: app/site_dir.txt varsa o, yoksa public/site.
    $_siteFile = $ROOT . '/app/site_dir.txt';
    $_siteFromFile = is_file($_siteFile) ? trim((string)@file_get_contents($_siteFile)) : '';
    $SITE = $_siteFromFile !== '' ? rtrim($_siteFromFile, '/') : $PUBLIC . '/site';
}

// --- Gorunum (tema) tercihi: SUNUCUDA tutulur ---------------------------
// Neden script tarafinda tutulmuyor: scriptli tema tek hostta CSP sandbox
// ile sunulur (opaque origin) ve localStorage/cookie erisimi SecurityError
// ile kapanir; window.name ise tarayiciya gore (WebKit capraz origin
// gezinmede siliyor) guvenilir degil. Bu yuzden ziyaretcinin secimi
// cookie'de durur ve sayfa ciktisina ISLENIR: ilk boyamada dogru palet,
// JS gerekmez, sekme/ziyaretci degismez.
// Sozlesme temadan gelir: publish, manifest'teki appearance kaydini
// .hayos-theme.json olarak yazar. Dosya yoksa HICBIR yol degismez
// (diger temalarda maliyet sifir, davranis aynen eski).
$appearance = null;
$appearanceFile = $SITE . '/.hayos-theme.json';
if (is_file($appearanceFile)) {
    $appearanceRaw = json_decode((string)@file_get_contents($appearanceFile), true);
    if (is_array($appearanceRaw)
        && preg_match('/^[A-Za-z0-9_]{1,32}$/', (string)($appearanceRaw['cookie'] ?? ''))
        && preg_match('/^data-[a-z0-9-]{1,32}$/', (string)($appearanceRaw['attr'] ?? ''))
        && is_array($appearanceRaw['values'] ?? null) && $appearanceRaw['values'] !== []) {
        // Degerler sadece oz-nitik ("" = oznitigi kaldir) veya kisa bir
        // dize olabilir; tirnak/bolme karakteri HTML'e yazilamaz.
        $appearanceValues = [];
        foreach ($appearanceRaw['values'] as $appearanceKey => $appearanceValue) {
            $appearanceValue = is_scalar($appearanceValue) ? (string)$appearanceValue : '';
            if (!is_string($appearanceKey) || !preg_match('/^[a-z0-9-]{1,32}$/', $appearanceKey)) continue;
            if ($appearanceValue !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $appearanceValue)) continue;
            $appearanceValues[$appearanceKey] = $appearanceValue;
        }
        if ($appearanceValues !== []) {
            $appearance = [
                'cookie' => (string)$appearanceRaw['cookie'],
                'attr' => (string)$appearanceRaw['attr'],
                'values' => $appearanceValues,
            ];
        }
    }
}
$themePref = '';
if ($appearance !== null) {
    $themeCookie = (string)($_COOKIE[$appearance['cookie']] ?? '');
    if (array_key_exists($themeCookie, $appearance['values'])) $themePref = $themeCookie;
}

$uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($uri === '' || $uri[0] !== '/') $uri = '/';

// Tema yazarı / AI sözleşmesi herkese açık uçlar (giriş gerekmez).
// /llms.txt yalnız panel hostunda tema sözleşmesini döner; site hostunda
// GeoAssets'in ürettiği site llms.txt dosyasına dokunmaz.
if (in_array($uri, ['/theme-contract.json', '/theme-llms.txt'], true)
    || ($uri === '/llms.txt' && ThemePolicy::requestMatches('admin'))) {
    require_once $__appRoot . '/admin/lib/ThemeContract.php';
    $isJson = $uri === '/theme-contract.json';
    $body = $isJson ? ThemeContract::json() : ThemeContract::llms();
    header('Content-Type: ' . ($isJson ? 'application/json; charset=utf-8' : 'text/plain; charset=utf-8'));
    header('Content-Disposition: inline; filename="' . ($isJson ? 'theme-contract.json' : 'llms.txt') . '"');
    header('Content-Length: ' . strlen($body));
    header('Cache-Control: public, max-age=300');
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    echo $body;
    exit;
}
if ($uri === '/theme-example.zip') {
    require_once $__appRoot . '/admin/lib/ThemeExample.php';
    try {
        $zipPath = ThemeExample::createZip();
    } catch (Throwable $e) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'The sample theme package cannot be prepared right now.';
        exit;
    }
    $size = (int)filesize($zipPath);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="hayos-sample-theme.zip"');
    header('Content-Length: ' . $size);
    header('Cache-Control: public, max-age=300');
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    readfile($zipPath);
    @unlink($zipPath);
    exit;
}

$adminRequest = $uri === '/admin' || str_starts_with($uri, '/admin/');
if ($adminRequest && !ThemePolicy::requestMatches('admin')) {
    // Admin yanlis hostta acildiysa (ornegin site hostu uzerinden /admin/),
    // JSON "resource" hatasi yerine PANEL HOSTUNA yonlendir. Aksi halde
    // panel acilir ama tum API cagrilari 404 "resource" doner: kullanici
    // "temalar yuklenmiyor" görur, sebep host ayrimi oldugunu anlayamaz.
    // Yonlendirme yalnizca hedef host yapilandirilmis ve farkliysa yapilir
    // (dongu yok: hedef host artik eslesir).
    $adminHost = method_exists(ThemePolicy::class, 'adminHost') ? (string)ThemePolicy::adminHost() : '';
    $currentHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $currentName = strtolower((string)parse_url('http://' . $currentHost, PHP_URL_HOST));
    if ($adminHost !== '' && $currentName !== '' && strcasecmp($currentName, $adminHost) !== 0) {
        $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        $scheme = $https ? 'https' : 'http';
        // Port korunur: yerel gelistirmede site ve panel ayni portta calisir
        // (127.0.0.1:8090 -> panel.localhost:8090). Portu atarsak tarayici
        // 80/443'e gider ve baglanti kurulamaz.
        $port = (string)parse_url('http://' . $currentHost, PHP_URL_PORT);
        $hostPart = $adminHost . ($port !== '' ? ':' . $port : '');
        $target = $scheme . '://' . $hostPart . ($_SERVER['REQUEST_URI'] ?? '/admin/');
        header('Location: ' . $target, true, 302);
        header('Cache-Control: no-store');
        exit;
    }
    // Admin assetleri (login.js, login.css) VE admin giriş sayfaları host kontrolünden muaf
    $isAdminAsset = str_starts_with($uri, '/admin/assets/');
    $isAdminEntry = in_array($uri, ['/admin/login.php', '/admin/login', '/admin/index.php', '/admin/index', '/admin', '/admin/'], true);
    if ($isAdminAsset || $isAdminEntry) {
        if ($isAdminAsset) {
            $asset = realpath($PUBLIC . $uri);
            $assetRoot = realpath($PUBLIC . '/admin/assets');
            if ($asset !== false && $assetRoot !== false && str_starts_with($asset, $assetRoot . DIRECTORY_SEPARATOR) && is_file($asset)) {
                $ext = strtolower((string)pathinfo($asset, PATHINFO_EXTENSION));
                $mime = [
                    'js' => 'text/javascript; charset=utf-8',
                    'mjs' => 'text/javascript; charset=utf-8',
                    'css' => 'text/css; charset=utf-8',
                    'woff2' => 'font/woff2',
                    'woff' => 'font/woff',
                    'png' => 'image/png',
                    'jpg' => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    'svg' => 'image/svg+xml',
                ];
                header('Content-Type: ' . ($mime[$ext] ?? 'application/octet-stream'));
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: public, max-age=31536000, immutable');
                readfile($asset);
                exit;
            }
        } else {
            // Admin giriş sayfaları (login.php, index.php) - host kontrolü olmadan sun
            $file = ($uri === '/admin/login.php' || $uri === '/admin/login') ? 'login.php' : (is_file($PUBLIC . '/admin/index.php') ? 'index.php' : 'login.php');
            $adminFile = $PUBLIC . '/admin/' . $file;
            // Çalışma dizinini admin klasörüne taşı ki __DIR__ doğru çözümlensin
            $oldCwd = getcwd();
            chdir(dirname($adminFile));
            try {
                require $adminFile;
            } finally {
                chdir($oldCwd);
            }
            exit;
        }
    }
    http_response_code(404);
    header('Content-Security-Policy: ' . ThemePolicy::siteCsp(false));
    header('Content-Type: ' . (str_starts_with($uri, '/admin/api/') ? 'application/json; charset=utf-8' : 'text/plain; charset=utf-8'));
    echo str_starts_with($uri, '/admin/api/') ? json_encode(['ok' => false, 'error' => 'resource']) : 'Not found';
    exit;
}
if (!$adminRequest && ThemePolicy::adminHost() !== '' && ThemePolicy::requestMatches('admin')) {
    header('Location: /admin/', true, 302);
    exit;
}
if (!$adminRequest && !ThemePolicy::requestMatches('site')) {
    http_response_code(404);
    header('Content-Security-Policy: ' . ThemePolicy::siteCsp(false));
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

if ($uri === '/api/contact') {
    \MiniCms\Http\PublicApi::contact();
    exit;
}
if ($uri === '/api/appointment') {
    \MiniCms\Http\PublicApi::appointment();
    exit;
}
if ($uri === '/api/subscribe') {
    \MiniCms\Http\PublicApi::subscribe();
    exit;
}
if ($uri === '/api/v1/posts') {
    \MiniCms\Http\PublicApi::v1('posts');
    exit;
}
if ($uri === '/api/v1/pages') {
    \MiniCms\Http\PublicApi::v1('pages');
    exit;
}
if ($uri === '/api/comments') {
    \MiniCms\Http\PublicApi::comments();
    exit;
}
if ($uri === '/api/forms') {
    \MiniCms\Http\PublicApi::forms();
    exit;
}
// Tema gorunum tercihi (cookie). Sandbox'ta yalnizca TOP-LEVEL gezinme
// cookie yazabiliyor: subresource/fetch/beacon yanitlarindaki Set-Cookie
// opaque origin'de dusuruluyor. Tema JS'i butona tiklaninca buraya GET ile
// gider (sayfa yeniden yuklenir, ilk boyamada dogru palet gelir) ve next
// adresine 303 doner. Gecersiz deger/next yalnizca geri doner, hicbir sey
// yazilmaz (acik redirect ve header injection korumasi).
if ($uri === '/api/theme') {
    $themeNext = (string)($_GET['next'] ?? $_POST['next'] ?? '/');
    if (!preg_match('#^/(?!/)[^\s\\\\]{0,1024}$#', $themeNext)) $themeNext = '/';
    $themeValue = (string)($_GET['t'] ?? $_POST['t'] ?? '');
    if ($appearance !== null && array_key_exists($themeValue, $appearance['values'])) {
        setcookie($appearance['cookie'], $themeValue, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    header('Location: ' . $themeNext, true, 303);
    header('Cache-Control: no-store, must-revalidate');
    exit;
}

// PHP gelistirme sunucusu router scriptini her istekte calistirir. Yalnizca
// derlenmis admin assetlerini kendi statik sunucusuna birak; PHP ve site
// dosyalari her zaman asagidaki politikalardan gecer.
if (PHP_SAPI === 'cli-server' && str_starts_with($uri, '/admin/assets/')) {
    $asset = realpath($PUBLIC . $uri);
    $assetRoot = realpath($PUBLIC . '/admin/assets');
    if ($asset !== false && $assetRoot !== false && str_starts_with($asset, $assetRoot . DIRECTORY_SEPARATOR) && is_file($asset)) {
        return false;
    }
}

// --- Canli onizleme denetcisi: /admin/inspector.js ---
// Tema editör canli onizlemesine gomulen tek statik JS (incele + kaydirma
// takibi). Sandbox'li iframe opaque origin oldugundan cookie/oturum tasimaz;
// bu yuzden kimlik dogrulamasi aranmaz. Yalnizca belirli host'ta acilir:
// iframe admin sayfasinin origininde yasadigindan inspector istegi de ayni
// hostu tasir ve yukaridaki admin host kontrolunden gecer (dev'de config yoksa
// kisit yoktur). Front controller disinda (nginx/apache statik) bu dosya zaten
// direkt sunulur; bu dal php -S/router ortamini kapatir.
if ($uri === '/admin/inspector.js') {
    $__inspector = $PUBLIC . '/admin/inspector.js';
    if (is_file($__inspector)) {
        header('Content-Type: text/javascript; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=86400');
        readfile($__inspector);
        exit;
    }
    http_response_code(404);
    exit('Not found');
}

// --- Canli cerceve yol-tabanli jeton: /admin/api/live/<TOKEN>/<yol> ---
// Neden yol-tabanli: <base href="?t=&f="> tarayicida ise yaramaz; goreceli URL
// cozunurlugu sorgu dizesini atar (beyaz ekran nedeni). Yol-tabanli tabanda
// relative link/asset/JS-fetch dogal cozulur. Eski ?t=&f= bicimi de calisir.
if (preg_match('#^/admin/api/live/([a-f0-9]{24})/(.*)$#', $uri, $liveMatch)) {
    $_GET['t'] = $liveMatch[1];
    $_GET['f'] = $liveMatch[2];
    chdir($ROOT);
    require $ROOT . '/admin/api/themes_live_frame.php';
    exit;
}

// --- Tema onizleme yol-tabanli jeton assetleri: /admin/api/preview/<TOKEN>/<yol> ---
// Ayni gerekce (query tabanli base goreceli assetleri cozemedi; stiller
// yuklenemezdi). Sayfa gezinmesi ?t=&file= ile surer (mutlak adres calisir).
if (preg_match('#^/admin/api/preview/([a-f0-9]{24})/(.*)$#', $uri, $previewMatch)) {
    $_GET['t'] = $previewMatch[1];
    $_GET['f'] = $previewMatch[2];
    chdir($ROOT);
    require $ROOT . '/admin/api/themes_preview.php';
    exit;
}

// --- API: /admin/api/<dosya>.php (+ query korunur) ---
if (str_starts_with($uri, '/admin/api/')) {
    $rest = substr($uri, strlen('/admin/api/'));
    // Sadece tek duzey dosya adi + .php (traversal/altdizin yok).
    if (!preg_match('#^[A-Za-z0-9_]+\.php$#', $rest)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'resource']);
        exit;
    }
    $target = $ROOT . '/admin/api/' . $rest;
    // Acik blok listesi: dogrudan cagrilmamasi gereken ic dosyalar.
    if ($rest === 'bootstrap.php' || $rest === 'index.php' || !is_file($target)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'resource']);
        exit;
    }
    // Calisma dizini API'nin bekledigi kokte kalsin; SCRIPT_NAME front controller'i gosterir.
    chdir($ROOT);
    require $target;
    exit;
}

// Sandboxed tema onizlemesinin CSS/JS/gorsel/font dosyalari. HTML verilmez;
// istek yine admin oturumu gerektirir.
if (preg_match('#^/admin/theme-assets/([a-z0-9]+(?:-[a-z0-9]+)*)/([^/]+)/(.+)$#', $uri, $themeAsset)) {
    $_GET['slug'] = $themeAsset[1];
    $_GET['version'] = rawurldecode($themeAsset[2]);
    $_GET['path'] = $themeAsset[3];
    chdir($ROOT);
    require $ROOT . '/admin/theme-asset.php';
    exit;
}

// --- Satici portali ---
if ($uri === '/admin/seller.css') {
    $sellerCss = $PUBLIC . '/admin/seller.css';
    if (is_file($sellerCss)) {
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($sellerCss);
        exit;
    }
}
if ($uri === '/admin/seller.php' || $uri === '/admin/seller') {
    chdir($ROOT);
    require $PUBLIC . '/admin/seller.php';
    exit;
}

// --- Admin girisleri ---
if ($uri === '/admin/login.php' || $uri === '/admin/login'
    || $uri === '/admin/index.php' || $uri === '/admin/index'
    || $uri === '/admin' || $uri === '/admin/') {
    $file = ($uri === '/admin/login.php' || $uri === '/admin/login') ? 'login.php' : (is_file($PUBLIC . '/admin/index.php') ? 'index.php' : 'login.php');
    // /admin/ session yoksa index.php kendisi login.php'ye 302 yapar.
    chdir($ROOT);
    require $PUBLIC . '/admin/' . $file;
    exit;
}

if ($uri === '/admin/preview-view.php') {
    chdir($ROOT);
    require $ROOT . '/admin/preview-view.php';
    exit;
}

// --- Token ile draft paylasim onizlemesi (auth gerektirmez; HMAC-token) ---
if ($uri === '/admin/preview.php') {
    chdir($ROOT);
    require $ROOT . '/admin/preview.php';
    exit;
}

// --- Kurucu: /admin/install.php (kontrollu public entry; bitince 403) ---
if ($uri === '/admin/install.php' || $uri === '/admin/install') {
    chdir($ROOT);
    require $ROOT . '/admin/install.php';
    exit;
}

// --- Fleet agent (sema hostu; X-Fleet-Key dogrulamali) ---
if ($uri === '/api/fleet/agent') {
    chdir($ROOT);
    require $PUBLIC . '/fleet-agent.php';
    exit;
}

// --- Magaza katalogu + paket indirme (herkese acik) ---
if ($uri === '/store/catalog.json') {
    chdir($ROOT);
    require $PUBLIC . '/store-catalog.php';
    exit;
}
if (preg_match('#^/store/download/([a-z0-9][a-z0-9_-]{0,63})$#', $uri, $storeSlug)) {
    $_GET['slug'] = $storeSlug[1];
    chdir($ROOT);
    require $PUBLIC . '/store-download.php';
    exit;
}

// Yeniden kodlanmis medya dosyalari storage'da kalir; yalnizca guvenli medya
// adlari /uploads/<dosya> uzerinden okunur. PHP ve genel storage asla acilmaz.
// Gorsel + pdf + ses + video; ses/video icin Range (206) destegi ile akis.
if (preg_match('#^/uploads/([a-z0-9][a-z0-9.-]{0,180}\.(?:jpe?g|png|webp|gif|pdf|mp3|m4a|ogg|wav|ogv|mp4|webm|mov))$#i', $uri, $mediaMatch)) {
    $media = $ROOT . '/storage/uploads/' . basename($mediaMatch[1]);
    $realUploads = realpath($ROOT . '/storage/uploads');
    $realMedia = realpath($media);
    if ($realUploads === false || $realMedia === false || !str_starts_with($realMedia, $realUploads . DIRECTORY_SEPARATOR) || is_link($media) || !is_file($realMedia)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not found';
        exit;
    }
    $mediaTypes = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'pdf' => 'application/pdf', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav',
        'ogv' => 'video/ogg', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
    ];
    $mediaExt = strtolower((string)pathinfo($realMedia, PATHINFO_EXTENSION));
    if (!isset($mediaTypes[$mediaExt])) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not found';
        exit;
    }
    $size = (int)filesize($realMedia);
    header('Content-Type: ' . $mediaTypes[$mediaExt]);
    header('X-Content-Type-Options: nosniff');
    // Ayni dosya adi "degistir" ile guncellenebildigi icin uzun max-age YERINE
    // revalidate: tarayici onbellege alir, ETag ile 304 alir; degisince tazelenir.
    header('Cache-Control: public, max-age=0, must-revalidate');
    header('Accept-Ranges: bytes');
    $mtime = (int)filemtime($realMedia);
    $etag = 'W/"' . dechex($mtime) . '-' . dechex($size) . '"';
    header('ETag: ' . $etag);
    // Range: ses/video oynaticilarda ileri/geri sarma icin sart (PDF ve gorselde de zararsiz).
    $range = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
    if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $rm)) {
        $start = $rm[1] === '' ? 0 : (int)$rm[1];
        $end = $rm[2] === '' ? $size - 1 : min((int)$rm[2], $size - 1);
        if ($size === 0 || $start > $end || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        header('Content-Length: ' . ($end - $start + 1));
        $fh = fopen($realMedia, 'rb');
        if ($fh !== false) {
            fseek($fh, $start);
            $remaining = $end - $start + 1;
            while ($remaining > 0 && !feof($fh)) {
                $chunk = fread($fh, min(8192, $remaining));
                if ($chunk === false || $chunk === '') break;
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($fh);
        }
        exit;
    }
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . $size);
    readfile($realMedia);
    exit;
}

// --- Ziyaretci sitesi: yalnizca public/site/ alani ---
// P1: yayinlanan tum site cevaplari PHP katmaninda CSP alir (Apache/nginx'den
// bagimsiz; .htaccess'e guvenilmez cunku tum site trafigi bu front
// controller'dan gecer). script-src YOK: scriptsiz modda script zaten yok,
// riskli modda bile ayni-origin keyfi JS calismaz.
$policyFile = $SITE . '/.hayos-policy.json';
$scriptsEnabled = false;
if (is_file($policyFile)) {
    $sitePolicy = json_decode((string)file_get_contents($policyFile), true);
    $scriptsEnabled = is_array($sitePolicy) && !empty($sitePolicy['scripts_enabled']);
}
if ($scriptsEnabled && !ThemePolicy::scriptsMayRun()) {
    // Tek hostta scriptli tema: sandbox'li yayin (opaque origin). Tema JS'i
    // calisir; admin oturumu ve kimlikli API'ler erisilemez.
    // Host poisoning'e karsi config site_host tercih edilir, yoksa istek hostu.
    $configuredSite = ThemePolicy::siteHost();
    $reqHost = $configuredSite !== '' ? $configuredSite : (string)($_SERVER['HTTP_HOST'] ?? '');
    $reqScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    header('Content-Security-Policy: ' . ThemePolicy::sandboxedSiteCsp($reqHost, $reqScheme));
} else {
    header('Content-Security-Policy: ' . ThemePolicy::siteCsp($scriptsEnabled));
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
// Sandbox (opaque origin) altinda font istekleri CORS moduna girer ve
// ACAO olmadan bloklanir (CssPipeline @font-face'leri dosyaya cikarir).
// Fontlar public varlik: ACAO * guvenli ve yuklenmeyi geri getirir.
$__hayosReqPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '');
if (preg_match('/\.(?:woff2?|ttf|otf)$/i', $__hayosReqPath)) {
    header('Access-Control-Allow-Origin: *');
}
$siteDir = $SITE;
// 404 sayaci: gizlilik dostu (yol + gun; IP/UA yok), 500 satir rotasyonlu.
$log404 = static function (string $path) use ($ROOT): void {
    if (strlen($path) > 180 || str_contains($path, "\n")) return;
    $dir = hayos_log_dir();
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . '/404.log';
    $line = date('Y-m-d') . ' /' . ltrim($path, '/') . "\n";
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    if (is_file($file) && filesize($file) > 65536) {
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) @file_put_contents($file, implode("\n", array_slice($lines, -500)) . "\n", LOCK_EX);
    }
};
// HTML ciktisini ziyaretci gorunum tercihine gore isler. Sozlesme yoksa
// ($appearance === null) dosya OLDUGU GIBI sunulur: ek bellek, ek is, ayni
// ETag. Sozlesme varsa:
//  - cookie'deki tercih <html> kancasina islenir (deger "" ise oznitik kaldirilir)
//  - <head> icine meta: tema JS'i senkronizasyon ucunu buradan ogrenir
//    (yayin .htaccess ile sunulan statik kopyada meta yoktur -> JS o
//    kurulumda yalnizca localStorage/window.name yolunu kullanir).
// ETag cikti ozetinden uretilir: iki palet ayni dosyadan turedigi icin
// birbirinin 304'unu yemesin. Bilerek Vary: Cookie YOK: HTML zaten
// no-cache+must-revalidate, yani her kullanimda kaynak dogrulanir; Vary
// eklemek paylasimli onbellekleri her istekte bosuna bosar (asiri isik
// saldirisi riski) ve hicbir seyi kazandirmaz.
$applyAppearance = function (string $html) use ($appearance, $themePref): string {
    if ($appearance === null) return $html;
    if ($themePref !== '' && !str_contains($html, 'name="hayos-theme-sync"')) {
        $attr = $appearance['attr'];
        $attrRe = '#\s' . preg_quote($attr, '#') . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i';
        $value = (string)$appearance['values'][$themePref];
        $html = preg_replace_callback('#<html\b[^>]*>#i', static function (array $m) use ($attrRe, $attr, $value): string {
            if ($value === '') return (string)preg_replace($attrRe, '', $m[0], 1);
            if (preg_match($attrRe, $m[0])) return (string)preg_replace($attrRe, ' ' . $attr . '="' . $value . '"', $m[0], 1);
            return substr($m[0], 0, -1) . ' ' . $attr . '="' . $value . '">';
        }, $html, 1) ?? $html;
    }
    if (str_contains($html, 'name="hayos-theme-sync"')) return $html;
    return preg_replace('#(<head\b[^>]*>)#i', '$1' . "\n" . '<meta name="hayos-theme-sync" content="/api/theme">', $html, 1) ?? $html;
};
$serveHtml = static function (string $file, int $status = 200, string $cacheControl = 'no-cache, must-revalidate') use ($appearance, $applyAppearance): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $mtime = (int)filemtime($file);
    if ($appearance !== null) {
        $body = $applyAppearance((string)file_get_contents($file));
        $etag = 'W/"' . dechex($mtime) . '-' . dechex(strlen($body)) . '-' . substr(sha1($body), 0, 12) . '"';
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('Cache-Control: ' . $cacheControl);
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            http_response_code(304);
            exit;
        }
        echo $body;
        exit;
    }
    $etag = 'W/"' . dechex($mtime) . '-' . dechex((int)filesize($file)) . '"';
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Cache-Control: ' . $cacheControl);
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    readfile($file);
    exit;
};
// Markali 404: temada 404.html varsa o sunulur (gercek 404 statu korunur).
// Uzantısız bilinmeyen yollar (ve silinmis varliklar) buradan gecmeli;
// aksi halde tema 404'u hic kullanilmaz, ziyaretci cumle gecer.
$notFoundPage = static function (bool $withTheme) use ($siteDir, $serveHtml): void {
    if ($withTheme) {
        $theme404 = $siteDir . '/404.html';
        if (is_file($theme404)) {
            $serveHtml($theme404, 404, 'no-store, must-revalidate');
        }
    }
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, must-revalidate');
    echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>Not found</title></head><body><p>Page not found.</p></body></html>';
    exit;
};
$rel = ltrim($uri, '/');
// Kuyruk eğik ("/hakkimizda/") kanonik olmayan bicimdir: ayni sayfa
// "/hakkimizda" altinda sunulur. 301 ile tek adrese toplamak sart; aksi
// halde kanonik etiketin gosterdigi adres 404 verir (arama motoru kanonigi
// olu sayfaya domain edebilir).
if ($rel !== '' && str_ends_with($rel, '/')) {
    $trimmed = rtrim($rel, '/');
    $qs = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY);
    // NOT: ayni adli bir klasor de olabilir (or. /hizmetlerimiz/ klasoru +
    // hizmetlerimiz.html sayfasi). is_file sarti tek basina yeterli: klasor
    // var diye kural atlaninca "/hizmetlerimiz/" 404 veriyordu.
    if ($trimmed !== '' && is_file($siteDir . '/' . $trimmed . '.html')) {
        header('Location: /' . $trimmed . ($qs !== '' ? '?' . $qs : ''), true, 301);
        header('Cache-Control: public, max-age=3600');
        exit;
    }
}
// .html uzantili adresler kanonik degildir: temiz adrese 301.
// Apache ciktisinda (.htaccess) bu kural var; PHP router'da YOKTU ve
// "/hakkimizda.html" 200 donuyordu. Iki sunucu farkli davranirsa
// kanonik etiket ile gercek davranis celisir (arama motoru iki adresi
// ayri sayfa sanir). index.html -> "/" (kok).
// Google Search Console HTML dogrulama dosyasi (google<hex>.html) koke konur
// ve 200 donmelidir; temiz adres 301'ine takilmaz.
$__isGoogleVerify = (bool)preg_match('/^(?:google[0-9a-f]{8,64}|yandex_[0-9a-f]{8,64})\.html$/i', basename($rel));
if ($rel !== '' && $rel !== 'index.html' && !$__isGoogleVerify && str_ends_with(strtolower($rel), '.html') && is_file($siteDir . '/' . $rel)) {
    $qsHtml = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY);
    $clean = '/' . substr($rel, 0, -5);
    header('Location: ' . $clean . ($qsHtml !== '' ? '?' . $qsHtml : ''), true, 301);
    header('Cache-Control: public, max-age=86400');
    exit;
}
// 301 yonlendirmeler (.redirects.json yayinda uretilir; DB'siz dosya okuma).
// Not-found sayaci ayri tutulur (gizlilik: IP/UA loglanmaz, yalnizca yol).
// ONEMLI: bu kontrol uzantısiz -> .html normalizasyonundan ONCE gelmeli.
// Aksi halde "/notlar" once "notlar.html" olur, "/notlar.html -> /notlar"
// kurali tutar, temiz URL tekrar ayni kurala takilir: 301 dongusu.
if ($rel !== '' && $rel !== 'index.html') {
    $redirFile = $siteDir . '/.redirects.json';
    if (is_file($redirFile)) {
        $redirRaw = @file_get_contents($redirFile);
        $redirList = is_string($redirRaw) ? json_decode($redirRaw, true) : null;
        if (is_array($redirList)) {
            // Karsilastirma kuyruk egigi duyarsizdir: .htaccess kurali
            // `^eski(?:/|[.]html)?$` yazar, ayni kural burada da gecerli olsun.
            // (Yoksa "/eski" ile "/eski/" farkli sonuc verir: biri 404.)
            $lookup = rtrim(strtolower('/' . $rel), '/');
            foreach ($redirList as $rule) {
                if (!is_array($rule)) continue;
                if (rtrim(strtolower((string)($rule['from'] ?? '')), '/') === $lookup) {
                    $dest = (string)($rule['to'] ?? '');
                    if ($dest !== '') {
                        header('Location: ' . $dest, true, 301);
                        header('Cache-Control: public, max-age=86400');
                        exit;
                    }
                }
            }
        }
    }
}
// Uzantisiz SEO URL'si: /kurslar -> public/site/kurslar.html.
// Tek parcali yol (kok sayfalar) ve alt dizinli yol (kategori/reklam)
// desteklenir; nokta iceren ve ayni adli fiziksel dosya oncelikli kalir.
if ($rel !== '' && !str_contains($rel, '.') && !str_contains($rel, '..')
    && preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)?$#', $rel)
    && !is_file($siteDir . '/' . $rel) && is_file($siteDir . '/' . $rel . '.html')) {
    $rel .= '.html';
}
if ($rel === '' || $rel === 'index.html') {
    $f = $siteDir . '/index.html';
    if (is_file($f)) {
        $serveHtml($f);
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    // Crash kurtarma: switch yarida kaldiysa yedegi yerine koyup sayfayi sun.
    $storageEnv = (string)(getenv('MINICMS_STORAGE') ?: '');
    $releasesDir = $storageEnv !== '' ? rtrim($storageEnv, '/') . '/releases' : $ROOT . '/storage/releases';
    if (!is_dir($siteDir)) {
        $best = null;
        $bestTime = 0;
        foreach (glob($releasesDir . '/.site_backup_*') ?: [] as $c) {
            if (!is_dir($c)) continue;
            $t = (int)filemtime($c);
            if ($t >= $bestTime) {
                $bestTime = $t;
                $best = $c;
            }
        }
        if ($best !== null && @rename($best, $siteDir) && is_file($siteDir . '/index.html')) {
            http_response_code(200);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-cache, must-revalidate');
            readfile($siteDir . '/index.html');
            exit;
        }
    }
    echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>Site not ready - HayOS</title></head>'
        . '<body><p>The site has not been generated yet. If you are the admin, <a href="/admin/login.php">log in to the panel</a> and publish a theme.</p></body></html>';
    exit;
}
// Guvenli statik dosya: traversal yok, uzanti allowlist, gizli dosya yok.
// .htaccess/.htpasswd gibi sunucu dosyalari ASLA sunulmaz (Apache'de zaten
// engelli; router/php -S katmaninda da bloklanir - derinlik savunmasi).
if (str_contains($rel, '..') || str_contains($rel, "\0") || str_starts_with(basename($rel), '.')) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>Not found</title></head><body><p>Page not found.</p></body></html>';
    exit;
}
if (preg_match('/(^|\/)\.ht(access|passwd)$/i', $rel)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>Not found</title></head><body><p>Page not found.</p></body></html>';
    exit;
}
$ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
$mime = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
    'mjs' => 'text/javascript; charset=utf-8', 'json' => 'application/json; charset=utf-8',
    'xml' => 'application/xml; charset=utf-8', 'txt' => 'text/plain; charset=utf-8',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
    'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
    'webmanifest' => 'application/manifest+json',
];
if (!isset($mime[$ext])) {
    // Bilinmeyen temiz URL (/olmayan-sayfa) veya bilinmeyen uzantili yol:
    // markali 404 + sayac. Onceki hali her ikisinde de cumle gonderiyordu.
    if ($rel !== '' && !str_contains($rel, '..') && !str_starts_with(basename($rel), '.')) $log404($rel);
    $notFoundPage(true);
}
$target = $siteDir . '/' . $rel;
$realSite = realpath($siteDir);
$realTarget = realpath($target);
if ($realSite === false || $realTarget === false || !str_starts_with($realTarget, $realSite . DIRECTORY_SEPARATOR) || !is_file($realTarget)) {
    $log404($rel);
    $notFoundPage(true);
}
// HTML: ziyaretci gorunum tercihi islenir (sozlesme varsa), diger turler
// oldugu gibi dosyadan sunulur.
if ($ext === 'html' || $ext === 'htm') {
    // /404.html DOĞRUDAN istenirse gerçek 404 durumuyla sunulur. 200 dönmesi
    // arama motoruna "bulunamayan sayfa 200 veriyor" izlenimi verir; ayni
    // dosya bilinmeyen adreslerde zaten 404 ile gidiyor (notFoundPage).
    $serveHtml($realTarget, basename($rel) === '404.html' ? 404 : 200);
}
header('Content-Type: ' . $mime[$ext]);
header('X-Content-Type-Options: nosniff');
$mtime = (int)filemtime($realTarget);
$etag = 'W/"' . dechex($mtime) . '-' . dechex((int)filesize($realTarget)) . '"';
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
// Ic pagametni basilan adresler (?v=<sha256>) sabit sayilir: ayni adres
// her zaman ayni icerigi dondurur, yayin yeni adrese basilir. Bu yuzden
// 1 yil immutable verilebilir. Pamela "Degistir" ayni yolu guncelledigi
// icin pamasiz adresler revalidate eder.
$stampQuery = (string)($_SERVER['QUERY_STRING'] ?? '');
$isStamped = preg_match('/(?:^|&)v=[a-f0-9]{8,}(?:&|$)/i', $stampQuery) === 1;
if ($isStamped) {
    header('Cache-Control: public, max-age=31536000, immutable');
} else {
    $noCacheExt = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico', 'svg'];
    header($ext === 'html' ? 'Cache-Control: no-cache, must-revalidate' : (in_array($ext, $noCacheExt, true) ? 'Cache-Control: public, max-age=0, must-revalidate' : 'Cache-Control: public, max-age=300, stale-while-revalidate=60'));
}
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
readfile($realTarget);
