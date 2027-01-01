<?php
/**
 * POST/GET /admin/api/themes_live_frame.php
 * Scriptli temalar icin canli onizleme cercevesi (Faz: JS entegrasyonu).
 *
 * TEK RENDER HATTI: bu endpoint artik istemciden HAZIR HTML almaz. Istemci
 * yalnizca {path, drafts} gonderir; render ThemeRenderService ile sunucuda,
 * yayinla birebir ayni motor/veri/blok kompozisyonuyla yapilir. Onceki
 * duzende tarayici `src/lib/theme-preview.ts` icinde yeniden yazilmis bir
 * Mustache + ORNEK veriyle HTML uretiliyordu; bu yuzden panel onizlemesi
 * canli siteyle asla birebir olamiyordu (ayri bir "tema" gibi gorunuyordu).
 *
 * Scriptsiz temalar istemcide srcdoc ile onizlenir; admin CSP mirasindan
 * dolayi srcdoc icinde tema JS'i calisamaz. Bu endpoint kendi CSP basliklariyla
 * belge dondurur, boylece tema JS'i calisir.
 *
 * Guvenlik:
 * - Auth zorunlu; yalnizca manifest scripts_enabled olan aktif temada calisir.
 * - Gelen taslaklar ThemeEditor::validateContent ile taranir (XSS kurallari +
 *   UNSAFE_JS); kalanlar 422 ile reddedilir. Yollar tema kokune hapsedilir.
 * - Asset'ler (logo/gorsel/font) jeton-kapsamli `?t=&f=` ucundan sunulur:
 *   iframe opaque origin oldugundan auth'li theme-assets calismaz; jeton
 *   15dk gecerli, yalnizca uretildigi temaya okur, HTML/PHP sunulmaz.
 * - Belge, frontend'de sandbox="allow-scripts" (allow-same-origin YOK) ile
 *   acilir: opaque origin; admin DOM'una, cookie'ye erisemez, ust cerceveye
 *   cikamaz. Inline draft JS bu yuzden burada guvenle calisir.
 * - Token dosyalari 15 dakika gecerli (preview-view.php deseni).
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/ThemeRepository.php';
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/ThemePublisher.php';
require_once __DIR__ . '/../lib/ThemeRenderService.php';

global $pdo, $config;

use MiniCms\Security\RateLimit;

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$tParam = (string)($_GET['t'] ?? '');
// Jetonlu GET capability-URL'dir (96-bit rastgele + 15dk TTL): iframe
// opaque origin oldugunda cookie gelmez, bu yuzden session auth aranmaz.
// Jeton dosyanin kendisi asagida dogrulanir; gecersizse 404 doner.
// POST ve diger tum erisimler auth ister.
if (!($method === 'GET' && preg_match('/^[a-f0-9]{24}$/', $tParam))) {
    requireAuth();
}

$storage = (string)($config['paths']['storage'] ?? (__DIR__ . '/../../storage'));
$cacheDir = $storage . '/cache/previews';
if (!is_dir($cacheDir)) mkdir($cacheDir, 0755, true);

/**
 * Cerceve ici baglantilarin jeton tabaninda kalmasini garanti eder.
 * KOK neden: yayin temiz URL'leri (/notlar, /kategori/x) uzantisizdir ve
 * onceki kalip yalnizca .html + /assets/ kapsiyordu; boylece cerceve
 * YAYINLANMIS siteye atliyor, orada inspector.js bulunmadigi icin "Incele"
 * modu oluyordu (tiklama secim yerine gezinmeye donusuyordu). Buradaki yol
 * kumesi yayin yonlendirmesinin (router.php) uzantisiz -> .html
 * normalizasyonuyla birebir ayni; jeton tabaniyla birlestirilince gecerli
 * kalir. /admin (base + inspector.js), /api, /assets, /uploads, #kanca ve
 * harici adresler dokunulmadan kalir.
 *
 * $prefix verilirse SAYFA baglantilari goreli degil jeton kokunden mutlak
 * yazilir. Gerekce: alt dizinli sayfalarda (kategori/<slug>) taban kendi
 * dizinindedir; goreli sayfa baglantisi "kategori/..." onekini iki kez
 * alirdi. Asset baglantilari goreli kalir (dizin tabaniyla dogru cozulur).
 */
$relativizePreviewLinks = static function (string $doc, string $prefix = ''): string {
    $doc = (string)preg_replace(
        '/\b(href|src)\s*=\s*(["\'])\/(assets\/[^"\']+|[A-Za-z0-9._-]+\.html)(\?[^"\']*)?\2/i',
        '$1=$2$3$4$2',
        $doc
    );
    $doc = (string)preg_replace(
        '/\bhref\s*=\s*(["\'])\/(?!admin\/|api\/|assets\/|uploads\/)([a-z0-9-]+(?:\/[a-z0-9-]+)?)((?:\?[^"\']*)?(?:#[^"\']*)?)\1/i',
        'href=$1' . $prefix . '$2$3$1',
        $doc
    );
    // Kok baglanti ("/") anasayfadir; cerceve disi kalmasin diye ana
    // sablonun adina yonlendirilir (yayinda / -> index.html).
    return (string)preg_replace(
        '/\bhref\s*=\s*(["\'])\/(?!admin\/|api\/|assets\/|uploads\/)((?:\?[^"\']*)?(?:#[^"\']*)?)\1/i',
        'href=$1' . $prefix . 'index.html$2$1',
        $doc
    );
};

/**
 * Kaydedilmemis CSS/JS taslaklarini belgeye inline gomer.
 * ONEMLI: hem ilk POST belgesinde hem cerceve icinde gezilen sayfada
 * cagrilir. Sadece POST'ta cagrilirsa, kullanici cercevi yol-tabanli
 * jeton adresine gecince (CSS kaydi / sayfa dosyasi degisimi) taslak
 * stiller gomulmez ve onizleme KAYDEDILMEMIS css'i gostermez.
 * Asset ucu diskteki dosyayi sunar; kaydedilmemis CSS/JS yalnizca
 * bu yolla cerceveye girer.
 */
$inlineDraftAssets = static function (string $html, array $clean): string {
    foreach ($clean as $assetPath => $code) {
        $ext = strtolower((string)pathinfo((string)$assetPath, PATHINFO_EXTENSION));
        if ($ext !== 'css' && $ext !== 'js') continue;
        if (strlen((string)$code) > 300000) fail('too_large', 413);
        $quoted = preg_quote(ltrim((string)$assetPath, '/'), '/');
        // Yayinda asset adlari "?v=<hash>" ile damgalanir (stampAssetVersions);
        // esleme bu sorgu dizesini de yutmali, aksi halde hicbir taslak CSS/JS
        // cerceveye giremez.
        $q = '(?:\?[^"\'#]*)?(?:#[^"\']*)?';
        if ($ext === 'js') {
            // </script> kacamagi: inline kodun belgeyi kirmasini engelle.
            $inline = '<script>' . str_replace('</script', '<\\/script', (string)$code) . '</script>';
            $html = (string)preg_replace(
                '/<script\b[^>]*\bsrc\s*=\s*["\'][^"\']*' . $quoted . $q . '["\'][^>]*>\s*<\/script\s*>/i',
                $inline,
                $html
            );
        } else {
            // </style> kacamagi + HTML cikis izni: inline CSS, belgenin
            // geri kalanıyla ayni guvenlik sinirlarini paylasir.
            $safe = str_replace(['</style', '<!--', '-->'], ['<\\/style', '', ''], (string)$code);
            $html = (string)preg_replace(
                '/<link\b[^>]*\bhref\s*=\s*["\'][^"\']*' . $quoted . $q . '["\'][^>]*\/?>/i',
                '<style>' . $safe . '</style>',
                $html
            );
        }
    }
    return $html;
};

if ($method === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    // Davranis: canli cerceve uretimi hiz sinirlidir (kotuye kullanim onlenir).
    // NOT: duzenleyicide her duraklamada bir istek uretilir; aktif duzenlemede
    // saatte 60 cabuk dolar ve onizleme 429 ile dururdu. 900/saat (ort. 4 sn'de
    // bir) yazim/format temposunu kesmez, agir render maliyetini sinirli tutar;
    // kucuk kovalar (240/saat) yogun yazimda dolup onizlemeyi beyaz ekrana
    // ceviriyordu.
    RateLimit::check($pdo, 'live_frame', 900, 3600, RateLimit::trustedProxies());
    $b = body();
    $path = (string)($b['path'] ?? '');
    $drafts = $b['drafts'] ?? [];
    if (!is_array($drafts)) $drafts = [];

    $repo = new ThemeRepository($pdo, $config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes');
    $active = $repo->getActive();
    if (!$active) fail('no_active_theme', 404);
    $manifest = json_decode((string)$active['manifest_json'], true);
    if (!is_array($manifest)) {
        fail('invalid', 422, ['message' => 'Theme manifest could not be read.']);
    }
    // Betiksiz temalar da bu uctan gecer: onizleme icin tek render hatti
    // sart (kaydetme/srcdoc ayrimi motor farki yaratirdi). Betikler CSP ile
    // kapanir (yayinla ayni).
    $themeRoot = realpath((string)$active['storage_path']);
    $phpAllowed = !empty($manifest['php_enabled']) && ($config['features']['theme_php'] ?? false);
    if ($themeRoot === false) fail('no_active_theme', 404);

    // Basılacak sablon aktif temanin duzenlenebilir dosyalari arasinda olmali.
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($path === '' || ThemeEditor::resolveSafePath($themeRoot, $path) === '') {
        fail('invalid', 422, ['message' => 'Invalid template path.']);
    }

    // Taslak katmani: kaydedilmemis dosyalar. Dogrulama kaydetme yolunun
    // kendisiyle ayni (ThemeEditor::validateContent) -> onizleme, kaydedilemeyen
    // bir degisikligi gosteremez.
    $clean = [];
    $total = 0;
    if (count($drafts) > 80) fail('too_many', 422, ['message' => 'Too many draft files (max 80).']);
    foreach ($drafts as $k => $v) {
        // API tipi tutarsizligi: istemci array, sunucu bazen harita bekliyor.
        // Liste halinde gonderilirse ["path"=>..., "content"=>...] veya [0=>["path"=>...], ...]
        if (is_array($v)) {
            $rel = ltrim(str_replace('\\', '/', (string)($v['path'] ?? '')), '/');
            $content = (string)($v['content'] ?? ($v['value'] ?? ''));
        } else {
            $rel = ltrim(str_replace('\\', '/', (string)$k), '/');
            $content = (string)$v;
        }
        // Yeni dosya da olabilir; bu yuzden resolveSafePath (dosya var mi diye
        // bakar) yerine yol sekli + kok hapsi dogrulanir.
        if (!themePathIsSafe($themeRoot, $rel)) continue;
        $total += strlen($content);
        if ($total > 2500000) fail('too_large', 413, ['message' => 'Drafts are too large (max ~2.5 MB).']);
        $check = ThemeEditor::validateContent($rel, $content, false, !$phpAllowed);
        if (!$check['ok']) {
            fail('invalid', 422, [
                'issues' => array_slice($check['errors'], 0, 12),
                'message' => 'Validation blocked it: ' . implode(' ', array_slice($check['errors'], 0, 3)),
            ]);
        }
        $clean[$rel] = $content;
    }

    // TEK RENDER: gercek DB verisi + taslak katmani, yayinla ayni servis.
    $service = new ThemeRenderService($pdo, $config, $repo);
    $rendered = $service->renderTemplate($themeRoot, $path, $clean, $manifest, (int)$active['id']);
    if (!$rendered['ok']) fail('render_failed', 422, ['message' => $rendered['error']]);
    $html = $rendered['html'];
    if ($html === '' || strlen($html) > 900000) {
        fail('required', 422, ['message' => 'The document to preview is empty or too large (max ~900 KB).']);
    }

    // Asset taslaklarini (CSS/JS) eslesen <link>/<script src> etiketine inline
    // olarak gom. Asset ucu diskteki dosyayi sunar; kaydedilmemis CSS/JS
    // yalnizca bu yolla cerceveye girer. Sablon ve blok dosyalari ise
    // yukarida overlay ile dogrudan cozuldu.
    // NOT: limit 20'den 60'a cikarildi; auto vendor inline-*.js ureten temalar
    // (or. 24 JS dosya) yoksa haksiz yere 422 yiyordu. Tek dosya 300 KB +
    // govde 1 MB sinirlari aynen durur (derinlik savunmasi).
    $html = $inlineDraftAssets($html, $clean);

    // Tum <base> kopyalarini soyup aktif tema icin tek guvenli base enjekte
    // et: kullanicinin <base target=_blank / harici href> kacamagi yayin
    // onizlemesine sizamaz; asset'ler jeton-kapsamli uctan cozulur.
    // NOT: iframe sandbox="allow-scripts" (opaque origin) oldugundan auth'li
    // /admin/theme-assets calismaz (cookie yok) ve CSP 'self' eslesmez.
    // Base yol-tabanlidir (/admin/api/live/<JETON>/): <base href="?t=&f=">
    // tarayicida ise yaramaz cunku goreceli URL cozunurlugu sorgu dizesini
    // atar (beyaz ekran nedeni). Yol-tabanli tabanda link/asset/JS-fetch
    // dogal cozulur. Eski ?t=&f= giris bicimi calismaya devam eder.
    $slugSafe = (string)($manifest['slug'] ?? $active['slug'] ?? '');
    $verSafe = (string)($manifest['version'] ?? $active['version'] ?? '');
    $assetBase = '';
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slugSafe)
        && preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $verSafe)) {
        $html = (string)preg_replace('/<base\b[^>]*>/i', '', $html);
        $assetBase = '/admin/theme-assets/' . rawurlencode($slugSafe) . '/' . rawurlencode($verSafe) . '/';
        // Denetci betigi panel araci; belgeye kaydedilmez/yayinlanmaz. Onceki
        // duzende istemci HTML'e ekliyordu, simdi render sunucuda oldugu icin
        // burada eklenir. Betikler kapali temada CSP zaten engeller.
        $inspector = !empty($manifest['scripts_enabled'])
            ? '<script src="/admin/inspector.js" data-hayos-inspect></script>'
            : '';
        $html = (string)preg_replace('/<head(\s[^>]*)?>/i', '$0<base href="' . htmlspecialchars($assetBase, ENT_QUOTES, 'UTF-8') . '">' . $inspector, $html, 1);
    }

    // Jeton, baglanti yeniden-yazimindan ONCE uretilir: sayfa baglantilari
    // jeton kokuyle mutlastirilir (alt dizinli sayfalarda goreli yol
    // cift onek alirdi).
    $token = bin2hex(random_bytes(12));

    // Önizleme içi gezinme (beyaz ekran + denetçi koruması): kök-mutlak
    // tema bağlantıları çerçeve dışına kaçarsa yayınlanmamış yola 404 verir
    // ya da (daha kötüsü) yayınlanmış siteye gidip inspector.js'i kaybeder.
    // Harici (http/https) bağlantılar yeni sekmede açılır; korumalı
    // (frame-ancestors/XFO) sayfaya çerçeve içi gidilince beyaz ekran olur.
    $html = $relativizePreviewLinks($html, '/admin/api/live/' . $token . '/');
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

    // Suresi dolmus jetonlari temizle (TTL 15dk her ikisinde; preview.php ile esit).
    foreach ((array)glob($cacheDir . '/live-*.json') as $old) {
        if (is_file($old) && filemtime($old) < time() - 900) @unlink($old);
    }

    // Base + absolute theme-assets URL'lerini jeton-kapsamli yol-tabanli uca cevir:
    // <base href="/admin/api/live/JETON/"> altinda relative asset/link/fetch dogru cozulur.
    if ($assetBase !== '' && $themeRoot !== false) {
        $frameBase = '/admin/api/live/' . $token . '/';
        $html = str_replace($assetBase, $frameBase, $html);
        // Istemci ham slug/version ile de yazmis olabilir (encode'suz varyant).
        $rawBase = '/admin/theme-assets/' . $slugSafe . '/' . $verSafe . '/';
        if ($rawBase !== $assetBase) $html = str_replace($rawBase, $frameBase, $html);
    }
    // TTL 15dk her ikisinde (preview.php ile esit; exp alani + dosya zamani birlikte).
    // theme: jeton yalnizca uretildigi temanin dosyalarini acar (tema degisiminde sizma yok).
    // sess: jetonu ureten admin oturumunun karmasi. iframe opaque origin
    // oldugundan cookie tasimaz (anonim erisim calismaya devam eder), ancak
    // sizmis jeton baska bir oturumla kullanilamaz.
    $sessHash = session_id() !== '' ? hash('sha256', session_id()) : '';
    // drafts: cerceve ici sayfa gezinmesi de ayni taslak katmani + gercek veri
    // ile render edilsin diye saklanir (odur sayfa, odur sablon).
    $wrote = file_put_contents($cacheDir . '/live-' . $token . '.json', json_encode([
        'html' => $html,
        'exp' => time() + 900,
        'theme' => $themeRoot !== false ? $themeRoot : '',
        'php' => $phpAllowed,
        'sess' => $sessHash,
        'drafts' => $clean,
        'path' => $path,
        'themeId' => (int)$active['id'],
        'manifest' => $manifest,
        'scripts' => !empty($manifest['scripts_enabled']),
    ]), LOCK_EX);
    if ($wrote === false) fail('write_failed', 500, ['message' => 'Preview file could not be written (storage/cache/previews must be writable).']);
    echo json_encode(['ok' => true, 'token' => $token]);
    exit;
}

// GET ?t=: belgeyi kendi CSP basliklariyla dondur.
// GET ?t=&f=: jeton-kapsamli tema asset'i (logo/gorsel/font; HTML/PHP asla).
$token = (string)($_GET['t'] ?? '');
if (!preg_match('/^[a-f0-9]{24}$/', $token)) {
    http_response_code(404);
    exit('Preview not found.');
}
// Jeton tahminine karsi IP bazli fren (96-bit zaten tahmin edilemez;
// bu, sizinti sonrasi toplu yoklamayi yavaslatir). Yalnizca belge isteklerine
// uygulanir; asset/gezinme istekleri (f=) IP kovalarini tuketmez. Aksi halde
// agir bir onizleme (css+js+font+gorsel + sayfa gecisleri) saatte ~600
// istegi kolayca asar ve tum canli onizleme beyaz ekrana doner (429).
$f = (string)($_GET['f'] ?? '');
if ($f === '') {
    RateLimit::check($pdo, 'live_frame_get', 600, 3600, RateLimit::trustedProxies());
}
$file = $cacheDir . '/live-' . $token . '.json';
$data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
if (!is_array($data) || ($data['exp'] ?? 0) < time() || !isset($data['html'])) {
    // Davranis: suresi dolmus/bozuk jeton dosyasi tuketimde silinir (diskte cop kalmaz).
    if (is_file($file)) @unlink($file);
    http_response_code(404);
    exit('The preview has expired.');
}
// Oturum bagi: jeton baska bir admin oturumuyla kullanilamaz. Cookie'siz
// iframe (anonim) erisime devam eder; ayni oturum yeni sekmede de acar.
if (!empty($data['sess']) && isset($_SESSION['admin_id']) && !hash_equals((string)$data['sess'], session_id() !== '' ? hash('sha256', session_id()) : '')) {
    http_response_code(404);
    exit('Preview not found.');
}

$frameHost = (string)($_SERVER['HTTP_HOST'] ?? '');
$frameNonce = bin2hex(random_bytes(16));
// Betiksiz temada yayin CSP'si de script-src 'none' verir
// (ThemePolicy::siteCsp(false)); onizleme ayni kilidi takmalidir, yoksa
// panel "calisiyor" gosterirken canli site calistirmaz.
$frameScriptsOn = !empty($data['scripts']) || !empty($data['php']);
$frameSrc = "'none'";
$assetSrc = '';
if ($frameScriptsOn && preg_match('/^[A-Za-z0-9.\-:\[\]]{1,253}$/', $frameHost)) {
    $frameScheme = \MiniCms\Http\Request::isSecure(RateLimit::trustedProxies()) ? 'https' : 'http';
    // Inline script'ler nonce ile izinli (unsafe-inline YOK); denetci betigi
    // ve tema JS'i bu yolla calisir.
    $frameSrc = "'self' {$frameScheme}://{$frameHost} 'nonce-{$frameNonce}'";
    // Opaque origin'de 'self' eslesmez; jeton-kapsamli asset hostu acikca yazilir.
    $assetSrc = " {$frameScheme}://{$frameHost}";
} elseif (preg_match('/^[A-Za-z0-9.\-:\[\]]{1,253}$/', $frameHost)) {
    // Betik kapali: gorsel/font gibi kaynaklar yine ayni hosttan gelmeli.
    $frameScheme = \MiniCms\Http\Request::isSecure(RateLimit::trustedProxies()) ? 'https' : 'http';
    $assetSrc = " {$frameScheme}://{$frameHost}";
}
$frameCsp = "default-src 'none'; script-src {$frameSrc}; style-src 'self' 'unsafe-inline'{$assetSrc}; img-src 'self' data: https:{$assetSrc}; font-src 'self' data:{$assetSrc}; connect-src 'self'{$assetSrc}; form-action 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'";

// Belgedeki her <script> etiketine nonce ekle (harici src'ye nonce zararsiz,
// inline JS ve JSON-LD engellenmez).
$applyNonce = static function (string $html, string $nonce): string {
    return (string)preg_replace_callback('/<script\b([^>]*)>/i', static function ($m) use ($nonce) {
        if (preg_match('/\snonce\s*=/i', $m[1])) return $m[0];
        return '<script' . $m[1] . ' nonce="' . $nonce . '">';
    }, $html);
};

// Jeton-kapsamli asset sunumu (auth'suz iframe icinden erisim icin).
// Not: detay baglantilarindaki ?id= gibi sorgular dosya cozumu disi birakilir;
// statik onizleme sorgudan bagimsiz ayni belgeyi sunar (beyaz 404 korumasi).
$f = (string)($_GET['f'] ?? '');
$fPath = (string)explode('#', (string)explode('?', $f, 2)[0], 2)[0];
if ($f !== '') {
    $ok = !str_contains($fPath, "\0") && !str_contains($fPath, '..')
        && preg_match('#^[A-Za-z0-9._/-]{1,180}$#', $fPath) === 1
        && !str_starts_with($fPath, '/');
    $themeRoot = isset($data['theme']) && is_string($data['theme']) ? realpath($data['theme']) : false;
    // Yayin temiz URL normalizasyonuyla ayni: uzantısız yol once dogrudan
    // denenir, dosya yoksa .html'e bir kez eklenerek tekrar denenir
    // (/notlar -> notlar.html). Yayindaki tek fark sunucudan .html gelmesi.
    $candidates = [$fPath];
    if ($ok && !str_contains(basename($fPath), '.')
        && preg_match('#^[a-z0-9-]+(?:/[a-z0-9-]+)?$#', $fPath) === 1) {
        $candidates[] = $fPath . '.html';
    }
    $target = false;
    $resolved = $fPath;
    foreach ($candidates as $candidate) {
        if (!$ok || $themeRoot === false) break;
        $t = realpath($themeRoot . '/' . $candidate);
        if ($t === false || !str_starts_with($t, $themeRoot . DIRECTORY_SEPARATOR)
            || !is_file($t) || is_link($t)) {
            continue;
        }
        $target = $t;
        $resolved = $candidate;
        break;
    }
    $ext = strtolower((string)pathinfo($resolved, PATHINFO_EXTENSION));
    if ($target === false || $themeRoot === false) {
        http_response_code(404);
        exit('Not found.');
    }
    // Tema ici sayfa gezinmesi (iframe ici linkler): ayni render hatti.
    // Onceki duzende ORNEK veriyle basiliyordu; artik gercek DB verisi +
    // ayni taslak katmani kullanilir, yani cerceve icinde tiklanan sayfa
    // canli sitenin goruntusuyle birebir ayni olur.
    if ($ext === 'html') {
        $liveManifest = is_array($data['manifest'] ?? null) ? $data['manifest'] : [];
        $liveDrafts = is_array($data['drafts'] ?? null) ? $data['drafts'] : [];
        $liveThemeId = (int)($data['themeId'] ?? 0);
        try {
            $liveService = new ThemeRenderService($pdo, $config, new ThemeRepository(
                $pdo,
                (string)($config['paths']['themes_dir'] ?? __DIR__ . '/../../storage/themes')
            ));
            // populateBlocks DB-oncelikli oldugu icin {{{ blocks.header }}} dolu
            // gelir; doldurulmazsa header/footer kaybolurdu.
            // Anasayfa ("/" -> index.html) yayinin kendi yolunu kullanir:
            // sablonu yayin secer (static_page_home varsa page.html) ve
            // homeContext DB govdesini baglar.
            $page = $resolved === 'index.html'
                ? $liveService->renderRole($themeRoot, 'home', $liveDrafts, $liveManifest, $liveThemeId)
                : $liveService->renderTemplate($themeRoot, $resolved, $liveDrafts, $liveManifest, $liveThemeId);
            if (!$page['ok']) throw new RuntimeException($page['error']);
            $pageHtml = $page['html'];
        } catch (Throwable $e) {
            error_log('live_frame page: ' . $e->getMessage());
            http_response_code(404);
            exit('Not found.');
        }
        // Gezilen sayfanin baglantilari da ayni kurala tabidir; aksi halde
        // ikinci tiklamada cerceve yine yayinlanmis siteye kacardi.
        // Sayfa baglantilari jeton kokunden MUTLAK: alt dizinli sayfada
        // taban kendi dizininde oldugu icin goreli yol cift onek alirdi.
        $pageHtml = $relativizePreviewLinks($pageHtml, '/admin/api/live/' . $token . '/');
        // Gezilen sayfaya da taslak CSS/JS gomulur; aksi halde cerceve
        // yol-tabanli uca gectiginde kaydedilmemis stiller kaybolur
        // (kullanici CSS duzenlerken gosterim aniden geri alinirdi).
        $pageHtml = $inlineDraftAssets($pageHtml, $liveDrafts);
        $pageHtml = (string)preg_replace('/<base\b[^>]*>/i', '', $pageHtml);
        // Alt dizinli sayfalarda (kategori/<slug>) taban kendi dizininde
        // olmali; aksi halde goreli asset'ler bir seviye fazla cozulur.
        $pageDir = trim(str_replace('\\', '/', dirname($resolved)), '/');
        $selfBase = '/admin/api/live/' . $token . '/'
            . ($pageDir !== '' && $pageDir !== '.' ? $pageDir . '/' : '');
        $inspector = '<script src="/admin/inspector.js" data-hayos-inspect></script>';
        $pageHtml = (string)preg_replace('/<head(\s[^>]*)?>/i', '$0<base href="' . htmlspecialchars($selfBase, ENT_QUOTES, 'UTF-8') . '">' . $inspector, $pageHtml, 1);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Content-Security-Policy: ' . $frameCsp);
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: no-store, max-age=0');
        echo $applyNonce($pageHtml, $frameNonce);
        exit;
    }
    $allowedAsset = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2',
    ];
    if (!isset($allowedAsset[$ext])) {
        http_response_code(404);
        exit('Not found.');
    }
    header('Content-Type: ' . $allowedAsset[$ext]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, max-age=0');
    readfile($target);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Content-Security-Policy: ' . $frameCsp);
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store, max-age=0');
echo $applyNonce((string)$data['html'], $frameNonce);

/**
 * Taslak yolu guvenli mi: tema-relative, kok hapsinde, izinli uzantida.
 * Dosyanin diskte VAR olmasi aranmaz (editor yeni dosya da onleyebilir).
 */
function themePathIsSafe(string $themeRoot, string $rel): bool
{
    if ($rel === '' || str_contains($rel, "\0") || str_contains($rel, '\\')) return false;
    if (str_starts_with($rel, '/') || preg_match('/^[a-z]:/i', $rel) === 1) return false;
    foreach (explode('/', $rel) as $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..' || str_starts_with($seg, '.')) return false;
    }
    $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
    if (!in_array($ext, ['html', 'css', 'js', 'php'], true)) return false;
    $base = realpath($themeRoot);
    if ($base === false) return false;
    $full = $base . '/' . $rel;
    $real = realpath($full);
    // Var olan dosya: link veya kok disi olmamali.
    if ($real !== false) {
        if (is_link($real) || !is_file($real)) return false;
        if ($real !== $base && !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) return false;
    }
    // Var olmayan dosya: en yakin var olan ust dizin kok icinde mi?
    $dir = realpath(dirname($full));
    return $dir !== false && ($dir === $base || str_starts_with($dir, $base . DIRECTORY_SEPARATOR));
}
