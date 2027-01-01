<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Faz 2: medya responsive varyantlari + PerfGate --------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/PerfGate.php';
require_once dirname(__DIR__, 2) . '/app/Services/MediaService.php';
$__mvDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-media-' . bin2hex(random_bytes(4));
@mkdir($__mvDir, 0777, true);
$__mvSrc = $__mvDir . '/kaynak.png';
$__mvIm = imagecreatetruecolor(1400, 900);
imagefilledrectangle($__mvIm, 0, 0, 1399, 899, imagecolorallocate($__mvIm, 30, 90, 200));
imagepng($__mvIm, $__mvSrc);
imagedestroy($__mvIm);
$__mvSvc = new \MiniCms\Services\MediaService($__mvDir);
$__mvRes = $__mvSvc->import($__mvSrc, 'foto');
t('media: boyutlar kaydedilir', $__mvRes['width'] === 1400 && $__mvRes['height'] === 900);
t('media: uc responsive varyant uretilir', count($__mvRes['variants']) === 3);
$__mvNames = $__mvRes['variants'];
t('media: varyant adlari 600/900/1200', str_contains($__mvNames[0] ?? '', '-600.webp') && str_contains($__mvNames[1] ?? '', '-900.webp') && str_contains($__mvNames[2] ?? '', '-1200.webp'));
$__mvInfo = @getimagesize($__mvDir . '/' . ($__mvNames[0] ?? ''));
t('media: 600 varyant olcusu oranli', is_array($__mvInfo) && $__mvInfo[0] === 600 && (int)round($__mvInfo[1]) === 386);
$__mvInfo2 = @getimagesize($__mvDir . '/' . ($__mvNames[2] ?? ''));
t('media: varyant webp', is_array($__mvInfo2) && ($__mvInfo2['mime'] ?? '') === 'image/webp');
$__mvSmall = $__mvDir . '/kucuk.png';
$__mvIm2 = imagecreatetruecolor(500, 300);
imagepng($__mvIm2, $__mvSmall);
imagedestroy($__mvIm2);
$__mvRes2 = $__mvSvc->import($__mvSmall, 'kucuk');
t('media: kucuk gorselde upscale varyanti yok', $__mvRes2['variants'] === []);
array_map('unlink', glob($__mvDir . '/*') ?: []);
@rmdir($__mvDir);

$__pfDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-perf-' . bin2hex(random_bytes(4));
@mkdir($__pfDir . '/assets', 0777, true);
file_put_contents($__pfDir . '/assets/a.css', '@font-face{font-family:X;src:url(f1.woff2) format("woff2");font-display:swap}body{color:#111;font-family:X,sans-serif}');
file_put_contents($__pfDir . '/assets/b.css', 'p{margin:0}');
file_put_contents($__pfDir . '/assets/c.css', 'h1{font-size:2rem}');
$__pfGood = '<!doctype html><html><head><link rel="stylesheet" href="assets/a.css"><link rel="preload" as="image" href="assets/g.webp"><link rel="preload" as="font" type="font/woff2" href="assets/f1.woff2" crossorigin></head><body><img src="assets/g.webp" alt="g" width="600" height="400" srcset="assets/g-600.webp 600w"></body></html>';
$__pfGoodRes = PerfGate::checkHtml('iyi.html', $__pfGood, $__pfDir);
t('perf: temiz sayfa uyarisiz', $__pfGoodRes['warnings'] === []);
$__pfBad = '<!doctype html><html><head><link rel="stylesheet" href="assets/a.css"><link rel="stylesheet" href="assets/b.css"><link rel="stylesheet" href="assets/c.css"><link rel="stylesheet" href="assets/a.css"><style>@font-face{font-family:Y;src:url(f2.woff2)}.x{background:url(f1.woff2)}.y{background:url(f2.woff2)}.z{background:url(f3.woff2)}.q{background:url(f4.woff2)}.r{background:url(f5.woff2)}.s{background:url(f6.woff2)}.t{background:url(f7.woff2)}.u{background:url(f8.woff2)}.v{background:url(f9.woff2)}</style></head><body><img src="x.png" alt="x"></body></html>';
$__pfBadRes = PerfGate::checkHtml('kotu.html', $__pfBad, $__pfDir);
$__pfCodes = array_column($__pfBadRes['warnings'], 'code');
t('perf: 3 blocking css uyarilir (tekrar sayilmaz)', $__pfBadRes['metrics']['css_files'] === 3 && in_array('css_blocking', $__pfCodes, true));
t('perf: font sayisi sinir asimi', $__pfBadRes['metrics']['fonts'] === 9 && in_array('font_count', $__pfCodes, true));
t('perf: font-display eksigi uyarilir', in_array('font_display', $__pfCodes, true));
t('perf: fontsuz preload uyarisi', in_array('font_preload', $__pfCodes, true));
t('perf: gorsel width/height + srcset eksigi', in_array('img_dimensions', $__pfCodes, true) && in_array('img_srcset', $__pfCodes, true));
t('perf: LCP ipucu yoksa uyarilir', in_array('lcp_preload', $__pfCodes, true));
$__pfLogo = PerfGate::checkHtml('logo.html', '<!doctype html><html><head><link rel="stylesheet" href="assets/a.css"></head><body><img src="assets/logo.png" alt="logo" width="90" height="36" srcset="assets/logo.png 1x"><img alt=""></body></html>', $__pfDir);
t('perf: yalniz logo + srcsiz yer tutucu uyari vermez', !in_array('lcp_preload', array_column($__pfLogo['warnings'], 'code'), true) && !in_array('img_dimensions', array_column($__pfLogo['warnings'], 'code'), true) && $__pfLogo['metrics']['images'] === 0);
$__pfUi = PerfGate::checkHtml('ui.html', '<!doctype html><html><head><link rel="stylesheet" href="assets/a.css"></head><body><img src="assets/icon-192.png" alt="Marka logo" width="192" height="192"><img src="assets/u-480.webp" alt="" width="48" height="48" aria-hidden="true" srcset="assets/u-480.webp 480w"><img src="assets/strip.webp" alt="banner" width="1200" height="72"><img src="assets/clip.mp4" width="780"></body></html>', $__pfDir);
$__pfUiCodes = array_column($__pfUi['warnings'], 'code');
t('perf: alt logosu ve aria-hidden avatari icerik gorseli sayilmaz', $__pfUi['metrics']['images'] === 0 && !in_array('img_srcset', $__pfUiCodes, true) && !in_array('lcp_preload', $__pfUiCodes, true));
file_put_contents($__pfDir . '/assets/big.js', base64_encode(random_bytes(60000)));
$__pfJsHtml = '<!doctype html><html><head><link rel="stylesheet" href="assets/a.css"></head><body><script src="assets/big.js"></script></body></html>';
$__pfJsRes = PerfGate::checkHtml('js.html', $__pfJsHtml, $__pfDir);
t('perf: JS gzip butcesi asilirsa uyari', $__pfJsRes['metrics']['js_kb'] > 30 && in_array('js_size', array_column($__pfJsRes['warnings'], 'code'), true));
file_put_contents($__pfDir . '/assets/data.css', '.x{src:url(data:font/woff2;base64,' . base64_encode(random_bytes(20000)) . ')}');
$__pfDataHtml = '<!doctype html><html><head><link rel="stylesheet" href="assets/data.css"></head><body><p>x</p></body></html>';
$__pfDataRes = PerfGate::checkHtml('data.html', $__pfDataHtml, $__pfDir);
t('perf: 20KB ustu data-URI font uyarilir', in_array('font_data_uri', array_column($__pfDataRes['warnings'], 'code'), true));
file_put_contents($__pfDir . '/iyi.html', $__pfGood);
file_put_contents($__pfDir . '/kotu.html', $__pfBad);
$__pfRep = PerfGate::checkRelease($__pfDir, 'https://x.test');
t('perf: release raporu sayfalari sayar', $__pfRep['summary']['pages'] === 2 && $__pfRep['summary']['warnings'] > 0 && empty($__pfRep['ok']));
$__pfStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-perf-store-' . bin2hex(random_bytes(4));
$__pfPath = PerfGate::saveReport($__pfRep, $__pfStore);
t('perf: rapor kaydedilir ve okunur', is_file($__pfPath) && str_contains($__pfPath, 'perf-latest.json') && (PerfGate::loadReport($__pfStore)['summary']['pages'] ?? 0) === 2);
array_map('unlink', glob($__pfDir . '/assets/*') ?: []);
array_map('unlink', glob($__pfDir . '/*.html') ?: []);
@rmdir($__pfDir . '/assets'); @rmdir($__pfDir);
array_map('unlink', glob($__pfStore . '/seo/*') ?: []);
@rmdir($__pfStore . '/seo'); @rmdir($__pfStore);
t('wiring: perf kapisi yayinda ve APIde', str_contains((string)themePublisherSource(), 'PerfGate::checkRelease')
    && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/seo_gate.php'), 'PerfGate::loadReport')
    && is_file(dirname(__DIR__, 2) . '/database/migrations/061_media_variants.php'));


// --- Şablon görsel helper'ı (ImageHelper) + yayın optimizeImages --------------
require_once dirname(__DIR__, 2) . '/admin/lib/ImageHelper.php';
t('img: stemPath -600 / -1200 ekini atar', ImageHelper::stemPath('/assets/img/x-1200.webp') === '/assets/img/x' && ImageHelper::stemPath('/assets/img/x-600.webp') === '/assets/img/x');
t('img: stemPath düz ad korur', ImageHelper::stemPath('uploads/foto-abc.webp') === 'uploads/foto-abc');
t('img: variantPath iki konvansiyon', ImageHelper::variantPath('/assets/img/x-1200.webp', 600) === '/assets/img/x-600.webp' && ImageHelper::variantPath('uploads/foto-abc.webp', 900) === 'uploads/foto-abc-900.webp');
$__ihResolve = static fn(string $p): ?int => match ($p) {
    '/a/foto-600.webp' => 600,
    '/a/foto-900.webp' => 900,
    default => null,
};
t('img: srcset var olan varyantlardan kurulur (artan)', ImageHelper::srcset('/a/foto.webp', 1200, $__ihResolve) === '/a/foto-600.webp 600w, /a/foto-900.webp 900w, /a/foto.webp 1200w');
t('img: tek aday kalırsa srcset yok', ImageHelper::srcset('/a/foto.webp', 0, static fn(string $p): ?int => $p === '/a/foto-600.webp' ? 600 : null) === '');
t('img: -1200 ana dosya kendini tekrar etmez', ImageHelper::srcset('/a/foto-1200.webp', 1200, static fn(string $p): ?int => $p === '/a/foto-600.webp' ? 600 : null) === '/a/foto-600.webp 600w, /a/foto-1200.webp 1200w');
t('img: addAttr var olanı ezmez', ImageHelper::addAttr('<img src="a.webp" width="10">', ['width' => '99', 'height' => '20']) === '<img src="a.webp" width="10" height="20">');
t('img: normalizeRelative ../ çözer', ImageHelper::normalizeRelative('kategori/', '../assets/x.webp') === 'assets/x.webp' && ImageHelper::normalizeRelative('kategori/', '../../x.webp') === '');
t('img: klasörden varyant genişlikleri bulunur', ImageHelper::widthsFromNames('assets/foto-1200.webp', ['foto-480.webp', 'foto-720.webp', 'foto-1200.webp', 'logo.png', 'baska-600.webp']) === [480, 720, 1200]);
// Ana ad sayi ile bitebilir: varyantlar tam kokle adlandirilmis olur.
t('img: -1 ile biten ana adin varyantlari bulunur', ImageHelper::widthsFromNames('assets/foto-1.webp', ['foto-1-480.webp', 'foto-1-720.webp', 'foto.webp', 'foto-600.webp']) === [480, 720]);
t('img: -1\'li ana gorsel srcset tam kok varyantlarla kurulur', ImageHelper::srcset('/a/foto-1.webp', 1000, static fn(string $p): ?int => match ($p) { '/a/foto-1-480.webp' => 480, '/a/foto-1-720.webp' => 720, default => null }, [480, 720]) === '/a/foto-1-480.webp 480w, /a/foto-1-720.webp 720w, /a/foto-1.webp 1000w');
t('img: bulunan genişlikle srcset kurulur', ImageHelper::srcset('/a/foto.webp', 1600, static fn(string $p): ?int => match ($p) {
    '/a/foto-480.webp' => 480,
    '/a/foto-720.webp' => 720,
    default => null,
}, [480, 720]) === '/a/foto-480.webp 480w, /a/foto-720.webp 720w, /a/foto.webp 1600w');

// optimizeImages: gerçek dosyalarla yayın HTML'ini zenginleştirir.
$__oiDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-oi-' . bin2hex(random_bytes(4));
@mkdir($__oiDir . '/assets', 0777, true);
@mkdir($__oiDir . '/kategori', 0777, true);
$__oiMain = $__oiDir . '/assets/foto.webp';
$__oiIm = imagecreatetruecolor(1400, 800);
imagewebp($__oiIm, $__oiMain, 80);
foreach ([600, 900, 1200] as $__w) {
    $__sc = imagescale($__oiIm, $__w, (int)round(800 * $__w / 1400));
    imagewebp($__sc, $__oiDir . '/assets/foto-' . $__w . '.webp', 80);
}
imagedestroy($__oiIm);
$__oiHtml = '<!doctype html><html><head></head><body>'
    . '<img src="assets/foto.webp" alt="bir">'
    . '<img src="assets/foto.webp" alt="iki" width="10" height="10" srcset="assets/foto-600.webp 600w" loading="eager">'
    . '<img src="https://cdn.x.test/a.jpg" alt="uzak">'
    . '</body></html>';
file_put_contents($__oiDir . '/sayfa.html', $__oiHtml);
file_put_contents($__oiDir . '/kategori/alt.html', '<!doctype html><html><head></head><body><img src="../assets/foto.webp" alt="alt"></body></html>');
$__oiPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__oiCfg = new ReflectionProperty('ThemePublisher', 'config');
$__oiCfg->setValue($__oiPub, ['paths' => ['uploads_dir' => $__oiDir . '/uploads']]);
$__oiRel = new ReflectionProperty('ThemePublisher', 'releasesDir');
$__oiRel->setValue($__oiPub, $__oiDir . '/releases');
$__oiChanged = (new ReflectionMethod('ThemePublisher', 'optimizeImages'))->invoke($__oiPub, $__oiDir);
$__oiOut = (string)file_get_contents($__oiDir . '/sayfa.html');
t('optimize: iki dosya degisti', $__oiChanged === 2);
t('optimize: width/height gercek olcu eklendi', str_contains($__oiOut, '<img src="assets/foto.webp" alt="bir" width="1400" height="800"'));
t('optimize: varyantlardan srcset eklendi', str_contains($__oiOut, 'srcset="assets/foto-600.webp 600w, assets/foto-900.webp 900w, assets/foto-1200.webp 1200w, assets/foto.webp 1400w"'));
t('optimize: lazy + async eklendi', preg_match('#<img src="assets/foto\.webp" alt="bir"[^>]*loading="lazy"#', $__oiOut) === 1 && str_contains($__oiOut, 'decoding="async"'));
t('optimize: var olan oznitelik korunur', str_contains($__oiOut, 'width="10" height="10" srcset="assets/foto-600.webp 600w" loading="eager"') && !preg_match('#alt="iki"[^>]*loading="lazy"#', $__oiOut));
t('optimize: uzak gorsel degismez', str_contains($__oiOut, '<img src="https://cdn.x.test/a.jpg" alt="uzak">'));
$__oiNested = (string)file_get_contents($__oiDir . '/kategori/alt.html');
t('optimize: alt dizinde ../ gorsel cozulur', str_contains($__oiNested, 'width="1400" height="800"') && str_contains($__oiNested, 'srcset="../assets/foto-600.webp 600w'));
// -WxH adli varyant gorseller (tema dogrudan -1536x768.webp src yapar) kardesleriyle srcset alir.
$__oiWxDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-oi-wx-' . bin2hex(random_bytes(4));
@mkdir($__oiWxDir . '/assets', 0777, true);
$__oiWxIm = imagecreatetruecolor(1536, 768);
imagewebp($__oiWxIm, $__oiWxDir . '/assets/genis-1536x768.webp', 80);
foreach ([[1152, 768], [768, 512]] as [$__ww, $__wh]) {
    $__sc = imagescale($__oiWxIm, $__ww, $__wh);
    imagewebp($__sc, $__oiWxDir . '/assets/genis-' . $__ww . 'x' . $__wh . '.webp', 80);
}
imagedestroy($__oiWxIm);
file_put_contents($__oiWxDir . '/sayfa.html', '<!doctype html><html><head></head><body><img src="assets/genis-1536x768.webp" alt="genis" width="1536" height="768"></body></html>');
$__oiWxPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__oiWxPub, ['paths' => ['uploads_dir' => $__oiWxDir . '/uploads']]);
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__oiWxPub, $__oiWxDir . '/releases');
(new ReflectionMethod('ThemePublisher', 'optimizeImages'))->invoke($__oiWxPub, $__oiWxDir);
$__oiWxOut = (string)file_get_contents($__oiWxDir . '/sayfa.html');
t('optimize: -WxH varyantli gorsel kardesleriyle srcset alir', str_contains($__oiWxOut, 'srcset="assets/genis-768x512.webp 768w, assets/genis-1152x768.webp 1152w, assets/genis-1536x768.webp 1536w"'));
array_map('unlink', glob($__oiWxDir . '/assets/*') ?: []); @unlink($__oiWxDir . '/sayfa.html'); @rmdir($__oiWxDir . '/assets'); @rmdir($__oiWxDir);
// Tek dosya kalan tema gorseli icin yayinda kucuk WebP varyantlari uretilir.
$__oiGenDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-oi-gen-' . bin2hex(random_bytes(4));
@mkdir($__oiGenDir . '/assets', 0777, true);
$__oiGenIm = imagecreatetruecolor(250, 250);
imagewebp($__oiGenIm, $__oiGenDir . '/assets/vaka.webp', 80);
imagedestroy($__oiGenIm);
file_put_contents($__oiGenDir . '/sayfa.html', '<!doctype html><html><head></head><body><img src="assets/vaka.webp" alt="vaka" width="250" height="250"></body></html>');
$__oiGenPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__oiGenPub, ['paths' => ['uploads_dir' => $__oiGenDir . '/uploads']]);
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__oiGenPub, $__oiGenDir . '/releases');
(new ReflectionMethod('ThemePublisher', 'optimizeImages'))->invoke($__oiGenPub, $__oiGenDir);
$__oiGenOut = (string)file_get_contents($__oiGenDir . '/sayfa.html');
t('optimize: tek dosya gorsel icin kucuk webp varyantlari uretilir ve srcset alir', str_contains($__oiGenOut, 'srcset="assets/vaka-125.webp 125w, assets/vaka-188.webp 188w, assets/vaka.webp 250w"') && is_file($__oiGenDir . '/assets/vaka-125.webp') && is_file($__oiGenDir . '/assets/vaka-188.webp'));
array_map('unlink', glob($__oiGenDir . '/assets/*') ?: []); @unlink($__oiGenDir . '/sayfa.html'); @rmdir($__oiGenDir . '/assets'); @rmdir($__oiGenDir);
// Alt dizindeki sayfalara da LCP preload eklenir.
$__hpDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-hp-' . bin2hex(random_bytes(4));
@mkdir($__hpDir . '/en', 0777, true);
file_put_contents($__hpDir . '/index.html', '<!doctype html><html><head><title>Ana</title></head><body><img src="assets/g.webp" alt="g"></body></html>');
file_put_contents($__hpDir . '/en/about.html', '<!doctype html><html><head><title>About</title></head><body><img src="/assets/about.webp" alt="about" loading="lazy" width="800" height="600"></body></html>');
$__hpPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__hpAdded = (new ReflectionMethod('ThemePublisher', 'injectHeroPreloads'))->invoke($__hpPub, $__hpDir);
$__hpNested = (string)file_get_contents($__hpDir . '/en/about.html');
t('lcp: alt dizin sayfasina da preload ve fetchpriority eklenir', $__hpAdded === 2 && str_contains($__hpNested, 'rel="preload" as="image" href="/assets/about.webp"') && str_contains($__hpNested, 'fetchpriority="high"'));
array_map('unlink', glob($__hpDir . '/*.html') ?: []); array_map('unlink', glob($__hpDir . '/en/*.html') ?: []); @rmdir($__hpDir . '/en'); @rmdir($__hpDir);
array_map('unlink', glob($__oiDir . '/assets/*') ?: []);
array_map('unlink', glob($__oiDir . '/*.html') ?: []);
array_map('unlink', glob($__oiDir . '/kategori/*') ?: []);
@rmdir($__oiDir . '/assets'); @rmdir($__oiDir . '/kategori'); @rmdir($__oiDir);
$__pubSrc3 = (string)themePublisherSource();
t('wiring: sablon tokenlari ve optimize asaması', str_contains($__pubSrc3, "'cover_width' =>") && str_contains($__pubSrc3, "'cover_srcset' =>") && str_contains($__pubSrc3, '$this->optimizeImages($releasePath)'));


// --- Faz 2: FontPipeline (font analizi + kritik preload) ---------------------
require_once dirname(__DIR__, 2) . '/admin/lib/FontPipeline.php';
$__fCss = "@font-face{font-family:'Inter';font-style:normal;font-weight:400 600;font-display:swap;src:url('/assets/fonts/inter-latin.woff2') format('woff2')}\n"
    . "@font-face{font-family:'Manrope';font-weight:400 800;src:url(manrope-latin.woff2) format('woff2')}\n"
    . "@font-face{font-family:'Poppins';font-weight:400;src:url(data:font/woff2;base64,AAAA)}\n"
    . "@font-face{font-family:'EskiYazi';font-weight:700;font-display:swap;src:url('/assets/fonts/eski-700.woff2')}\n"
    . "body{font-family:'Inter',sans-serif} h2{font-family:Manrope;font-weight:800}";
$__fFaces = FontPipeline::parseFaces($__fCss);
t('font: dort yuz ayristirilir', count($__fFaces) === 4 && strtolower($__fFaces[0]['family']) === 'inter');
t('font: degisken agirlik araligi', $__fFaces[0]['weight_min'] === 400 && $__fFaces[0]['weight_max'] === 600 && $__fFaces[1]['weight_max'] === 800);
t('font: font-display + data-URI bayragi', $__fFaces[0]['display'] === true && $__fFaces[1]['display'] === false && $__fFaces[2]['srcs'][0]['data'] === true && $__fFaces[0]['srcs'][0]['data'] === false);
// CSS degiskeni ile verilen aile (font-family: var(--f-body)) cozulmeli; aksi
// halde aile adi 'var(--f-body)' sanilir, Poppins yuzleri 'kullanilmiyor' gorunur.
$__fpVarCss = ":root{--f-body:'Poppins',sans-serif}\n@font-face{font-family:'Poppins';font-weight:400;font-display:swap;src:url('/a.woff2')}\n@font-face{font-family:'Poppins';font-weight:700;font-display:swap;src:url('/b.woff2')}\n.x{color:red}body{font-family:var(--f-body);font-weight:700}.icon{font-family:Flaticon}";
$__fpVar = FontPipeline::analyze($__fpVarCss);
$__fpVarUse = FontPipeline::usage($__fpVarCss);
t('font: var() cozulup aile ve kok aile bulunur', in_array('poppins', $__fpVarUse['families'], true) && $__fpVarUse['root_family'] === 'poppins' && !in_array('var(--f-body)', $__fpVarUse['families'], true));
t('font: var() ile kullanilan yuzler unused sayilmaz', $__fpVar['unused'] === [] && count($__fpVar['faces']) === 2);
$__fUse = FontPipeline::usage($__fCss);
t('font: kullanim ailesi/agirligi/kok ailesi', in_array('inter', $__fUse['families'], true) && in_array('manrope', $__fUse['families'], true) && in_array(800, $__fUse['weights'], true) && $__fUse['root_family'] === 'inter');
$__fAna = FontPipeline::analyze($__fCss);
$__fUnusedFam = array_map(static fn(array $f): string => $f['family'], $__fAna['unused']);
t('font: kullanilmayan yuzler bulunur', $__fAna['unused'] !== [] && in_array('Poppins', $__fUnusedFam, true) && in_array('EskiYazi', $__fUnusedFam, true) && !in_array('Inter', $__fUnusedFam, true));
$__fCrit = FontPipeline::criticalFile($__fFaces, $__fUse, static fn(string $u): string => str_starts_with($u, '/') ? ltrim($u, '/') : 'assets/fonts/' . $u);
t('font: kritik font kok aileden secilir', $__fCrit === 'assets/fonts/inter-latin.woff2');
$__fCss2 = "@font-face{font-family:'Inter';font-weight:400;src:url('/assets/fonts/inter-latin.woff2')}\n@font-face{font-family:'Inter';font-weight:400;src:url('/assets/fonts/inter-latinext.woff2')}\nbody{font-family:Inter,sans-serif}";
t('font: latin-ext dosyasi tercih edilir', FontPipeline::criticalFile(FontPipeline::parseFaces($__fCss2), FontPipeline::usage($__fCss2), static fn(string $u): string => ltrim($u, '/')) === 'assets/fonts/inter-latinext.woff2');
t('font: varsayilan karakter seti Turkce icerir', str_contains(FontPipeline::defaultCharset(), 'ğ') && str_contains(FontPipeline::defaultCharset(), 'İ'));
t('font: charset benzersiz siralar', count(mb_str_split(FontPipeline::charset('abca'))) === 3);
$__fmCss = "@font-face{font-family:'Poppins';src:url(p.woff2)}:root{--the7-h1-font-family:\"Poppins\",Helvetica,sans-serif}.logo{font-family:'Poppins',var(--font-d)}.m{font:normal 700 18px / 22px \"Poppins\",sans-serif}.x{font-family:\"Roboto\",sans-serif}";
$__fmOut = FontPipeline::applyFamilyMap($__fmCss, ['Poppins' => 'Plus Jakarta Sans']);
t('font: aile eslemesi @font-face disinda font-family degerlerini degistirir', str_contains($__fmOut, "@font-face{font-family:'Poppins'") && str_contains($__fmOut, '--the7-h1-font-family:\'Plus Jakarta Sans\',Helvetica,sans-serif') && str_contains($__fmOut, ".logo{font-family:'Plus Jakarta Sans',var(--font-d)}") && str_contains($__fmOut, ".m{font:normal 700 18px / 22px 'Plus Jakarta Sans',sans-serif}") && str_contains($__fmOut, 'font-family:"Roboto",sans-serif') && !str_contains($__fmOut, ".logo{font-family:'Poppins'"));

$__fhRoot = rtrim(sys_get_temp_dir(), '/') . '/hayos-font-map-html-' . bin2hex(random_bytes(4));
@mkdir($__fhRoot, 0777, true);
file_put_contents($__fhRoot . '/index.html', '<!doctype html><html><head><style>.a{font-family:Roboto,sans-serif}</style></head><body><div style="font-family: Roboto; color:red">x</div><span style="font-family:&quot;Roboto Condensed&quot;;">y</span></body></html>');
$__fhPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__fhPdo = new PDO('sqlite::memory:');
$__fhPdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__fhPdo->prepare('INSERT INTO settings (k,v) VALUES (?,?)')->execute(['font_family_map', json_encode(['Roboto' => 'Poppins', 'Roboto Condensed' => 'Poppins'])]);
(new ReflectionProperty('ThemePublisher', 'pdo'))->setValue($__fhPub, $__fhPdo);
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__fhPub, ['paths' => ['storage' => $__fhRoot]]);
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__fhPub, $__fhRoot);
(new ReflectionMethod('ThemePublisher', 'applyFontFamilyMapToHtml'))->invoke($__fhPub, $__fhRoot);
$__fhHtml = (string)file_get_contents($__fhRoot . '/index.html');
t('font map: HTML inline style ve style blogu cevrilir', substr_count($__fhHtml, 'Poppins') === 3 && !str_contains($__fhHtml, 'Roboto'));
@unlink($__fhRoot . '/index.html'); @rmdir($__fhRoot);

// applyIconSprite: ikon fontlari SVG sprite'a cevirir ve font ailelerini CSS'ten temizler.
$__isRoot = rtrim(sys_get_temp_dir(), '/') . '/hayos-icon-sprite-' . bin2hex(random_bytes(4));
mkdir($__isRoot . '/storage', 0777, true);
mkdir($__isRoot . '/release/assets', 0777, true);
file_put_contents($__isRoot . '/storage/icon-sprite.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="sym-a" viewBox="0 0 10 10"><path d="M0 0h10v10H0z"/></symbol><symbol id="fa-phone" viewBox="0 0 10 10"><path d="M0 0h10v10H0z"/></symbol><symbol id="soc-fb" viewBox="0 0 10 10"><path d="M0 0h10v10H0z"/></symbol></svg>');
file_put_contents($__isRoot . '/storage/icon-sprite.css', '.hi-icon{display:inline-flex}.hi-icon>svg{width:1em;height:1em;fill:currentColor}');
file_put_contents($__isRoot . '/storage/icon-sprite.json', json_encode([
    'sprite_url' => '/assets/icons-sprite.svg', 'css_url' => '/assets/icons-sprite.css',
    'classes' => ['icon-a' => 'sym-a'],
    'fa' => ['fa-phone' => ['free' => 'fa-phone', 'brands' => 'fa-phone']],
    'fa_bases' => ['fas' => 'Font Awesome 6 Free', 'fab' => 'Font Awesome 6 Brands'],
    'contexts' => [['class' => 'soc', 'parent' => 'facebook', 'symbol' => 'soc-fb']],
    'drop_families' => ['IconFont'],
]));
file_put_contents($__isRoot . '/release/assets/site.css', '@font-face{font-family:IconFont;src:url(x.woff)}.icon-a:before{content:"\\f101";font-family:IconFont}body{color:#111}');
file_put_contents($__isRoot . '/release/index.html', '<!doctype html><html><head><style>.icon-a:before{font-family:IconFont;content:"\\f101"}</style></head><body><i class="icon-a"></i><i class="fas fa-phone"></i><a class="facebook"><span class="soc"></span></a></body></html>');
$__isPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__isPub, ['paths' => ['storage' => $__isRoot . '/storage']]);
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__isPub, $__isRoot . '/release');
(new ReflectionMethod('ThemePublisher', 'applyIconSprite'))->invoke($__isPub, $__isRoot . '/release', false);
(new ReflectionMethod('ThemePublisher', 'applyIconSprite'))->invoke($__isPub, $__isRoot . '/release', true);
$__isHtml = (string)file_get_contents($__isRoot . '/release/index.html');
$__isCss = (string)file_get_contents($__isRoot . '/release/assets/site.css');
t('icon sprite: ikonlar svg use ile degisir, font ailesi CSS ve @font-face temizlenir', substr_count($__isHtml, '<use href="/assets/icons-sprite.svg#') === 3 && str_contains($__isHtml, '#sym-a') && str_contains($__isHtml, '#fa-phone') && str_contains($__isHtml, '#soc-fb') && str_contains($__isHtml, 'icons-sprite.css') && !str_contains($__isCss, 'IconFont') && is_file($__isRoot . '/release/assets/icons-sprite.svg') && is_file($__isRoot . '/release/assets/icons-sprite.css'));
array_map('unlink', glob($__isRoot . '/storage/*') ?: []); array_map('unlink', glob($__isRoot . '/release/assets/*') ?: []); @unlink($__isRoot . '/release/index.html'); @rmdir($__isRoot . '/storage'); @rmdir($__isRoot . '/release/assets'); @rmdir($__isRoot . '/release'); @rmdir($__isRoot);


// injectFontPreloads: gercek dosyalar + CSS ile preload enjeksiyonu
$__fpDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-fp-' . bin2hex(random_bytes(4));
@mkdir($__fpDir . '/assets/css', 0777, true);
@mkdir($__fpDir . '/assets/fonts', 0777, true);
@mkdir($__fpDir . '/kategori', 0777, true);
file_put_contents($__fpDir . '/assets/fonts/inter-latin.woff2', 'woff2-bytes');
file_put_contents($__fpDir . '/assets/css/site.css', "@font-face{font-family:'Inter';font-weight:400 600;font-display:swap;src:url('/assets/fonts/inter-latin.woff2') format('woff2')}body{font-family:Inter,sans-serif}");
file_put_contents($__fpDir . '/assets/css/data.css', "@font-face{font-family:'Poppins';font-weight:400;font-display:swap;src:url(data:font/woff2;base64,AAAA)}body{font-family:Poppins,sans-serif}");
file_put_contents($__fpDir . '/index.html', '<!doctype html><html><head><title>T</title><link rel="stylesheet" href="assets/css/site.css"></head><body>x</body></html>');
file_put_contents($__fpDir . '/kategori/alt.html', '<!doctype html><html><head><title>A</title><link rel="stylesheet" href="../assets/css/site.css"></head><body>x</body></html>');
file_put_contents($__fpDir . '/hazir.html', '<!doctype html><html><head><title>H</title><link rel="preload" as="font" type="font/woff2" href="assets/fonts/inter-latin.woff2" crossorigin><link rel="stylesheet" href="assets/css/site.css"></head><body>x</body></html>');
file_put_contents($__fpDir . '/data.html', '<!doctype html><html><head><title>D</title><link rel="stylesheet" href="assets/css/data.css"></head><body>x</body></html>');
$__fpPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__fpRel = new ReflectionProperty('ThemePublisher', 'releasesDir');
$__fpRel->setValue($__fpPub, $__fpDir . '/releases');
$__fpCfg = new ReflectionProperty('ThemePublisher', 'config');
$__fpCfg->setValue($__fpPub, ['paths' => ['uploads_dir' => $__fpDir . '/uploads']]);
$__fpChanged = (new ReflectionMethod('ThemePublisher', 'injectFontPreloads'))->invoke($__fpPub, $__fpDir);
$__fpIdx = (string)file_get_contents($__fpDir . '/index.html');
$__fpNested = (string)file_get_contents($__fpDir . '/kategori/alt.html');
t('font-preload: iki sayfaya eklendi, hazir/data atlandi', $__fpChanged === 2);
t('font-preload: kok-goreli href + crossorigin + type', str_contains($__fpIdx, '<link rel="preload" href="/assets/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin>'));
t('font-preload: alt dizin sayfasinda da calisir', str_contains($__fpNested, 'href="/assets/fonts/inter-latin.woff2"') && strpos($__fpIdx, 'rel="preload" href="/assets/fonts') < strpos($__fpIdx, 'rel="stylesheet"'));
t('font-preload: tema preloadu olan sayfada tekrar eklenmez', substr_count((string)file_get_contents($__fpDir . '/hazir.html'), 'as="font"') === 1);
t('font-preload: data-URI font sayfasina eklenmez', !str_contains((string)file_get_contents($__fpDir . '/data.html'), 'as="font"'));
array_map('unlink', glob($__fpDir . '/assets/fonts/*') ?: []);
array_map('unlink', glob($__fpDir . '/assets/css/*') ?: []);
array_map('unlink', glob($__fpDir . '/*.html') ?: []);
array_map('unlink', glob($__fpDir . '/kategori/*') ?: []);
@rmdir($__fpDir . '/assets/fonts'); @rmdir($__fpDir . '/assets/css'); @rmdir($__fpDir . '/kategori'); @rmdir($__fpDir);
$__pubSrc4 = (string)themePublisherSource();
t('wiring: font preload asamasi ve CLI', str_contains($__pubSrc4, '$this->injectFontPreloads($releasePath)') && is_file(dirname(__DIR__, 2) . '/scripts/font-subset.py'));


// --- Faz 2: CssPipeline (minify + @font-face budama + data-URI denetimi) -----
require_once dirname(__DIR__, 2) . '/admin/lib/CssPipeline.php';
$__cMin = CssPipeline::minify("/* yorum */\n.a , .b > .c {\n  color: red ;\n  width: calc(100% - 1rem);\n  content: \"a  b\" ;\n}\n/* x */\n.d :hover { margin: 0 0 ; }\n");
t('css: minify yorum ve bosluklari atar', str_contains($__cMin, '.a,.b > .c{color:red;width:calc(100% - 1rem);content:"a  b"}') && str_contains($__cMin, '.d :hover{margin:0 0}'));
t('css: calc boslugu ve string korunur', str_contains($__cMin, 'calc(100% - 1rem)') && str_contains($__cMin, '"a  b"'));
t('css: secici torun boslugu korunur', !str_contains($__cMin, '.d:hover') && str_contains($__cMin, '.d :hover'));
$__cCss = "@font-face{font-family:'Inter';font-weight:400;src:url(/f/i.woff2)}\n@font-face{font-family:'Hayalet';font-weight:400;src:url(/f/h.woff2)}\nbody{font-family:'Inter',sans-serif}";
$__cPr = CssPipeline::pruneUnusedFontFaces($__cCss, $__cCss . '<p>metin</p>');
t('css: kullanilmayan font yuzu budanir', $__cPr['removed'] === 1 && !str_contains($__cPr['css'], 'Hayalet') && str_contains($__cPr['css'], "font-family:'Inter'"));
$__cDu = CssPipeline::dataUriFonts(".a{src:url(data:font/woff2;base64,AAAA)} .b{src:url('data:application/font-woff;base64,BBBB')} .c{background:url(logo.png)}");
t('css: data-URI font sayimi', $__cDu['count'] === 2 && $__cDu['bytes'] > 40);
$__pfSd = rtrim(sys_get_temp_dir(), '/') . '/hayos-pfsd-' . bin2hex(random_bytes(4));
@mkdir($__pfSd . '/assets', 0777, true);
file_put_contents($__pfSd . '/assets/small-data.css', "@font-face{font-family:X;src:url(data:font/woff2;base64,AAAA);font-display:swap}body{font-family:X}");
$__pfSmall = '<!doctype html><html><head><link rel="stylesheet" href="assets/small-data.css"><link rel="preload" as="font" href="assets/f.woff2"></head><body>x</body></html>';
$__pfSmallRes = PerfGate::checkHtml('kucukdata.html', $__pfSmall, $__pfSd);
t('perf: kucuk data-URI font da uyarilir', in_array('font_data_uri', array_column($__pfSmallRes['warnings'], 'code'), true));
@unlink($__pfSd . '/assets/small-data.css'); @rmdir($__pfSd . '/assets'); @rmdir($__pfSd);

// optimizeCss: geçici yayın diziniyle minify + budama + rapor
$__cpDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-cp-' . bin2hex(random_bytes(4));
@mkdir($__cpDir . '/assets/css', 0777, true);
$__cpCss = "/* aciklama */\n@font-face {\n  font-family: 'Inter';\n  font-weight: 400;\n  src: url('/assets/fonts/i.woff2');\n}\n@font-face {\n  font-family: 'Hayalet';\n  font-weight: 400;\n  src: url('/assets/fonts/h.woff2');\n}\nbody {\n  font-family: 'Inter', sans-serif;\n  color: #111 ;\n}\n";
file_put_contents($__cpDir . '/assets/css/site.css', $__cpCss);
file_put_contents($__cpDir . '/assets/css/embed.css', ".x{background:url(data:font/woff2;base64,AAAA)}");
file_put_contents($__cpDir . '/index.html', '<!doctype html><html><body><p>x</p></body></html>');
$__cpPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__cpRel = new ReflectionProperty('ThemePublisher', 'releasesDir');
$__cpRel->setValue($__cpPub, $__cpDir . '/releases');
$__cpCfg = new ReflectionProperty('ThemePublisher', 'config');
$__cpCfg->setValue($__cpPub, ['paths' => ['uploads_dir' => $__cpDir . '/uploads']]);
$__cpRep = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__cpPub, $__cpDir);
$__cpOut = (string)file_get_contents($__cpDir . '/assets/css/site.css');
t('css: optimizeCss raporu (dosya, budama, kazanc, data-URI)', $__cpRep['files'] === 2 && $__cpRep['removed_faces'] === 1 && $__cpRep['saved_bytes'] > 0 && count($__cpRep['data_uri_fonts']) === 1 && $__cpRep['data_uri_fonts'][0]['file'] === 'assets/css/embed.css');
t('css: optimizeCss kucultur ve kullanilmayani budar', !str_contains($__cpOut, 'Hayalet') && str_contains($__cpOut, "body{font-family:'Inter',sans-serif;color:#111}") && strlen($__cpOut) < strlen($__cpCss));
$__cpRep2 = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__cpPub, $__cpDir);
t('css: ikinci calistirma kayip uretmez (idempotent)', $__cpRep2['saved_bytes'] === 0 && !str_contains((string)file_get_contents($__cpDir . '/assets/css/site.css'), 'Hayalet'));
array_map('unlink', glob($__cpDir . '/assets/css/*') ?: []);
@unlink($__cpDir . '/index.html');
@rmdir($__cpDir . '/assets/css'); @rmdir($__cpDir . '/assets'); @rmdir($__cpDir);
$__pubSrc5 = (string)themePublisherSource();
t('wiring: css asaması bagli ve rapor yazilir', str_contains($__pubSrc5, '$this->optimizeCss($releasePath)') && str_contains($__pubSrc5, 'CssPipeline::saveReport'));


// --- Faz 2b: CssPipeline gomulu (data-URI) font cikarma ----------------------
$__efDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-ef-' . bin2hex(random_bytes(4));
@mkdir($__efDir . '/assets/css', 0777, true);
$__efFont = "wOF2" . str_repeat("\x01\x02\x03\x04", 20);
$__efB64 = base64_encode($__efFont);
$__efHash = substr(sha1($__efFont), 0, 12);
$__efFile = 'assets/fonts/font-' . $__efHash . '.woff2';
$__efCss = "@font-face{font-family:'Gomulu';font-weight:400;src:url(data:font/woff2;base64," . $__efB64 . ") format(\"woff2\")}body{font-family:'Gomulu',sans-serif}";
$__ef = CssPipeline::extractDataUriFonts($__efCss, 'assets/css/site.css', $__efDir);
t('css font cikarma: data-URI yerine goreli dosya yolu + dosya yazimi', $__ef['replaced'] === 1 && str_contains($__ef['css'], 'url("../fonts/font-' . $__efHash . '.woff2")') && !str_contains($__ef['css'], 'data:font') && $__ef['files'][0]['file'] === $__efFile && $__ef['files'][0]['mime'] === 'font/woff2' && is_file($__efDir . '/' . $__efFile) && file_get_contents($__efDir . '/' . $__efFile) === $__efFont && $__ef['files'][0]['bytes'] === strlen($__efFont));
t('css font cikarma: font-display yoksa swap eklenir', str_contains($__ef['css'], 'font-display:swap}'));
$__ef2 = CssPipeline::extractDataUriFonts($__ef['css'], 'assets/css/site.css', $__efDir);
t('css font cikarma: idempotent (ikinci gecis no-op)', $__ef2['replaced'] === 0 && $__ef2['css'] === $__ef['css'] && $__ef2['files'] === []);
$__efNested = CssPipeline::extractDataUriFonts($__efCss, 'assets/css/sub/x.css', $__efDir);
t('css font cikarma: alt dizindeki CSS goreli yolu dogru (../../fonts/)', $__efNested['replaced'] === 1 && str_contains($__efNested['css'], 'url("../../fonts/font-' . $__efHash . '.woff2")'));
$__efWoff = "wOFF" . str_repeat("z", 24);
$__efOct = CssPipeline::extractDataUriFonts('@font-face{font-family:O;src:url(data:application/octet-stream;base64,' . base64_encode($__efWoff) . ')}', 'assets/css/site.css', $__efDir);
t('css font cikarma: octet-stream MIME sihirli baytla woff olur', $__efOct['replaced'] === 1 && str_ends_with($__efOct['files'][0]['file'], '.woff') && is_file($__efDir . '/' . $__efOct['files'][0]['file']));
$__efKeep = CssPipeline::extractDataUriFonts("@font-face{font-family:'Blok';src:url(data:font/woff2;base64," . $__efB64 . ");font-display:block}", 'assets/css/site.css', $__efDir);
t('css font cikarma: mevcut font-display degeri korunur', str_contains($__efKeep['css'], 'font-display:block') && !str_contains($__efKeep['css'], 'font-display:swap'));
$__efImg = CssPipeline::extractDataUriFonts("@font-face{font-family:X;src:url(data:image/png;base64,AAAA)}", 'assets/css/site.css', $__efDir);
t('css font cikarma: font olmayan data-URI dokunulmaz', $__efImg['replaced'] === 0 && $__efImg['skipped'] === 1 && str_contains($__efImg['css'], 'data:image/png'));
$__efBad = CssPipeline::extractDataUriFonts('@font-face{font-family:X;src:url(data:font/woff2;base64,AAA)}', 'assets/css/site.css', $__efDir);
t('css font cikarma: bozuk/kisa base64 atlanir', $__efBad['replaced'] === 0 && $__efBad['skipped'] === 1 && str_contains($__efBad['css'], 'data:font/woff2'));
$__efBg = CssPipeline::extractDataUriFonts('.x{background:url(data:font/woff2;base64,' . $__efB64 . ')}', 'assets/css/site.css', $__efDir);
t('css font cikarma: @font-face disi data-URI font dokunulmaz (butce raporunda kalir)', $__efBg['replaced'] === 0 && str_contains($__efBg['css'], 'data:font'));

// optimizeCss entegrasyonu: gomulu font cikarilir, rapor yazar, PerfGate susar
$__efD2 = rtrim(sys_get_temp_dir(), '/') . '/hayos-efo-' . bin2hex(random_bytes(4));
@mkdir($__efD2 . '/assets/css', 0777, true);
file_put_contents($__efD2 . '/assets/css/site.css', "@font-face{font-family:'Gomulu';font-weight:400;src:url(data:font/woff2;base64," . $__efB64 . ") format(\"woff2\")}body{font-family:'Gomulu',sans-serif;color:#111}");
file_put_contents($__efD2 . '/index.html', '<!doctype html><html lang="tr"><head><title>t</title><link rel="stylesheet" href="assets/css/site.css"></head><body><p>Gomulu</p></body></html>');
$__efoPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__efoPub, $__efD2 . '/releases');
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__efoPub, ['paths' => ['uploads_dir' => $__efD2 . '/uploads']]);
$__efoRep = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__efoPub, $__efD2);
$__efoOut = (string)file_get_contents($__efD2 . '/assets/css/site.css');
t('css font cikarma: optimizeCss raporu + CSS kuculur', $__efoRep['extracted_count'] === 1 && count($__efoRep['extracted_fonts']) === 1 && $__efoRep['extracted_fonts'][0]['file'] === $__efFile && $__efoRep['data_uri_fonts'] === [] && !str_contains($__efoOut, 'data:font') && str_contains($__efoOut, 'url("../fonts/font-' . $__efHash . '.woff2")') && $__efoRep['saved_bytes'] > 0 && is_file($__efD2 . '/' . $__efFile));
$__efoPerf = PerfGate::checkHtml('i.html', (string)file_get_contents($__efD2 . '/index.html'), $__efD2);
$__efoCodes = array_column($__efoPerf['warnings'], 'code');
t('css font cikarma: cikarilmis fontta font_data_uri uyarisi susar', !in_array('font_data_uri', $__efoCodes, true) && !in_array('font_display', $__efoCodes, true));
$__efoRep2 = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__efoPub, $__efD2);
t('css font cikarma: optimizeCss ikinci gecis idempotent', $__efoRep2['extracted_count'] === 0 && $__efoRep2['extracted_fonts'] === [] && $__efoRep2['saved_bytes'] === 0);
array_map('unlink', glob($__efD2 . '/assets/fonts/*') ?: []);
array_map('unlink', glob($__efD2 . '/assets/css/*') ?: []);
@unlink($__efD2 . '/index.html');
@rmdir($__efD2 . '/assets/fonts'); @rmdir($__efD2 . '/assets/css'); @rmdir($__efD2 . '/assets'); @rmdir($__efD2);
array_map('unlink', glob($__efDir . '/assets/fonts/*') ?: []);
@rmdir($__efDir . '/assets/fonts'); @rmdir($__efDir . '/assets/css'); @rmdir($__efDir . '/assets'); @rmdir($__efDir);


// --- Faz 2c: CssUsage + kullanilmayan kural budama (pruneUnused) -------------
$__puHtml = '<!doctype html><html><body class="home page"><header class="site-head"><h1 class="logo">X</h1></header>'
    . '<a class="btn btn-ghost" data-role="cta" href="#">Git</a>'
    . '<ul class="menu"><li class="item">a</li><li class="item">b</li></ul></body></html>';
$__puUsage = new CssUsage([$__puHtml], 'btn.classList.add("owl-item")');
t('css budama: sinif sayfada varsa eslesir', $__puUsage->matches('.btn') === true);
t('css budama: olmayan sinif eslesmez', $__puUsage->matches('.woocommerce-cart') === false);
t('css budama: atasi olmayan torun secici eslesmez', $__puUsage->matches('.sidebar .menu') === false);
t('css budama: ata + torun birlikte eslesir', $__puUsage->matches('.home .menu') === true && $__puUsage->matches('.home > .menu') === true);
t('css budama: dinamik pseudo-sinif eslesmeyi bozmaz', $__puUsage->matches('.btn:hover') === true && $__puUsage->matches('.yok:hover') === false);
t('css budama: pseudo-element temizlenir', $__puUsage->matches('.btn::before') === true);
t('css budama: ozellik secicisi', $__puUsage->matches('a[data-role="cta"]') === true && $__puUsage->matches('a[data-role="yok"]') === false);
t('css budama: :not() destegi', $__puUsage->matches('a:not(.zzz)') === true && $__puUsage->matches('a:not(.btn)') === false);
t('css budama: :nth-child', $__puUsage->matches('.item:nth-child(2)') === true && $__puUsage->matches('.item:nth-child(7)') === false);
t('css budama: JS metnindeki sinif korunur', $__puUsage->matches('.owl-item') === true);
t('css budama: cevrilemeyen secici null doner (kural tutulur)', $__puUsage->matches('.a:is(.b,.c)') === null && $__puUsage->matches('svg|a') === null);

$__puCss = '.btn{color:red;animation:fadeIn 1s}.ghost{color:blue}.menu .yok{padding:0}'
    . '@media (max-width:600px){.yok{display:none}}@media (min-width:900px){.btn{font-size:14px}}'
    . '@keyframes fadeIn{from{opacity:0}to{opacity:1}}@keyframes kayip{from{opacity:1}to{opacity:0}}'
    . '@font-face{font-family:X;src:url(x.woff2)}.btn,.yok{background:#000}';
$__puPr = CssPipeline::pruneUnused($__puCss, $__puUsage);
t('css budama: kullanilmayan kural silinir', !str_contains($__puPr['css'], '.ghost') && !str_contains($__puPr['css'], '.menu .yok'));
t('css budama: kullanilan kural kalir', str_contains($__puPr['css'], '.btn{color:red;animation:fadeIn 1s}'));
t('css budama: secici listesi kismen budanir', str_contains($__puPr['css'], '.btn{background:#000}') && !str_contains($__puPr['css'], '.btn,.yok'));
t('css budama: bosalan @media duser, dolu kalan korunur', !str_contains($__puPr['css'], 'max-width:600px') && str_contains($__puPr['css'], '@media (min-width:900px){.btn{font-size:14px}}'));
t('css budama: kullanilmayan keyframes duser, kullanilan kalir', !str_contains($__puPr['css'], '@keyframes kayip') && str_contains($__puPr['css'], '@keyframes fadeIn'));
t('css budama: @font-face korunur ve rapor sayim verir', str_contains($__puPr['css'], '@font-face{font-family:X;src:url(x.woff2)}') && $__puPr['removed'] > 0 && $__puPr['kept'] > 0 && $__puPr['removed_bytes'] > 0);
$__puPr2 = CssPipeline::pruneUnused($__puPr['css'], $__puUsage);
t('css budama: idempotent (ikinci gecis kayip uretmez)', $__puPr2['removed'] === 0 && $__puPr2['removed_bytes'] === 0);

// optimizeCss entegrasyonu: sayfa CSS'leri dogru kapsamla budanir, kullanilmayan sayfa CSS'i silinir
$__puDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-pu-' . bin2hex(random_bytes(4));
@mkdir($__puDir . '/assets/css/pages', 0777, true);
@mkdir($__puDir . '/assets/js', 0777, true);
file_put_contents($__puDir . '/assets/css/site.css', '.btn{color:red}.ghost{color:blue}');
file_put_contents($__puDir . '/assets/css/pages/sheet-used.css', '.btn{margin:0}.dead-inner{color:pink}');
file_put_contents($__puDir . '/assets/css/pages/sheet-dead.css', '.dead{color:red}');
file_put_contents($__puDir . '/index.html', '<!doctype html><html><head><link rel="stylesheet" href="assets/css/site.css"></head><body><a class="btn">x</a></body></html>');
file_put_contents($__puDir . '/assets/js/capture.js', 'var pageAssets = {"home":["/assets/css/pages/sheet-used.css"]};');
$__puPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__puPub, $__puDir . '/releases');
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__puPub, ['paths' => ['uploads_dir' => $__puDir . '/uploads']]);
$__puRep = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__puPub, $__puDir);
t('css budama: optimizeCss site.css budar', !str_contains((string)file_get_contents($__puDir . '/assets/css/site.css'), '.ghost') && str_contains((string)file_get_contents($__puDir . '/assets/css/site.css'), '.btn{color:red}'));
t('css budama: optimizeCss JS haritasindaki sayfa CSS budar', !str_contains((string)file_get_contents($__puDir . '/assets/css/pages/sheet-used.css'), '.dead-inner') && str_contains((string)file_get_contents($__puDir . '/assets/css/pages/sheet-used.css'), '.btn{margin:0}'));
t('css budama: optimizeCss kullanilmayan sayfa CSS dosyasini siler', $__puRep['dead_css']['files'] === 1 && !is_file($__puDir . '/assets/css/pages/sheet-dead.css') && is_file($__puDir . '/assets/css/pages/sheet-used.css'));
t('css budama: optimizeCss raporu prune alanlari', $__puRep['prune']['files'] === 2 && $__puRep['prune']['removed_rules'] >= 2 && $__puRep['prune']['removed_bytes'] > 0);
array_map('unlink', glob($__puDir . '/assets/css/pages/*') ?: []);
array_map('unlink', glob($__puDir . '/assets/css/*') ?: []);
array_map('unlink', glob($__puDir . '/assets/js/*') ?: []);
@unlink($__puDir . '/index.html');
@rmdir($__puDir . '/assets/css/pages'); @rmdir($__puDir . '/assets/css'); @rmdir($__puDir . '/assets/js'); @rmdir($__puDir . '/assets'); @rmdir($__puDir);

// --- Faz 2d: font hatti (@font-face ince ayar: display, unicode-range, format) ---
require_once dirname(__DIR__, 2) . '/admin/lib/FontPipeline.php';
$__fu = FontPipeline::usage(".t{font-family:'Defaults'!important;font-weight:600}.u{font-family:'ikon' !important}");
t('font: usage !important ve tirnaki temizler', in_array('defaults', $__fu['families'], true) && in_array('ikon', $__fu['families'], true) && in_array(600, $__fu['weights'], true));
$__cp = CssPipeline::textCodepoints('abc çğıöşü İ');
t('font: textCodepoints ASCII + Turkce karakterleri toplar', isset($__cp[97]) && isset($__cp[0x15F]) && isset($__cp[0x11F]) && isset($__cp[0x131]) && isset($__cp[0x130]));

$__foCss = "@font-face{font-family:'Poppins';src:url(/f/lat.woff2) format('woff2');unicode-range:U+0000-00FF,U+2000-206F}"
    . "@font-face{font-family:'Poppins';src:url(/f/cyr.woff2) format('woff2');unicode-range:U+0400-045F}"
    . "@font-face{font-family:'Eski';src:url(/f/x.eot);src:url(/f/x.woff2) format('woff2'),url(/f/x.ttf) format('truetype'),url(/f/x.woff) format('woff')}"
    . "@font-face{font-family:'Kullanilmayan';src:url(/f/k.woff2)}"
    . "@font-face{font-family:'Poppins';font-weight:900;src:url(/f/p900.woff2)}";
$__foUse = ['families' => ['poppins', 'eski'], 'weights' => [400]];
$__fo = CssPipeline::optimizeFontFaces($__foCss, $__cp, $__foUse);
t('font: unicode-range Kiril alt kumesi duser, latin kalir', !str_contains($__fo['css'], 'cyr.woff2') && str_contains($__fo['css'], 'lat.woff2') && $__fo['removed_unicode'] === 1);
t('font: kullanilmayan aile ve agirlik yuzu duser', !str_contains($__fo['css'], 'Kullanilmayan') && !str_contains($__fo['css'], 'p900.woff2') && $__fo['removed_unused'] === 2);
t('font: woff2 varken eot/ttf/woff kaynaklari atilir', str_contains($__fo['css'], 'x.woff2') && !str_contains($__fo['css'], 'x.eot') && !str_contains($__fo['css'], 'x.ttf') && !str_contains($__fo['css'], '/f/x.woff)') && $__fo['sources_trimmed'] === 1);
t('font: eksik font-display:swap eklenir', substr_count($__fo['css'], 'font-display:swap') === 2 && $__fo['display_added'] === 2 && substr_count($__fo['css'], '@font-face') === 2);
$__foUsesiz = CssPipeline::optimizeFontFaces($__foCss, $__cp, []);
t('font: usage verilmezse aile/agirlik elemesi yapilmaz', substr_count($__foUsesiz['css'], '@font-face') === 4 && str_contains($__foUsesiz['css'], 'Kullanilmayan'));
$__foNoW2 = "@font-face{font-family:'Ikon';src:url(/f/i.eot);src:url(/f/i.ttf) format('truetype'),url(/f/i.woff) format('woff'),url(/f/i.svg) format('svg')}";
$__fo2 = CssPipeline::optimizeFontFaces($__foNoW2, $__cp, []);
t('font: woff2 yoksa woff tercih edilir, ttf/svg/eot atilir', str_contains($__fo2['css'], 'i.woff') && !str_contains($__fo2['css'], 'i.ttf') && !str_contains($__fo2['css'], 'i.svg') && !str_contains($__fo2['css'], 'i.eot'));

// --- Faz 2e: stylesheet birleştirme (css_blocking) + ../ göreli yol -----------
$__mgDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-mg-' . bin2hex(random_bytes(4));
@mkdir($__mgDir . '/assets/css', 0777, true);
@mkdir($__mgDir . '/kategori', 0777, true);
file_put_contents($__mgDir . '/assets/css/a.css', '.a{color:red}');
file_put_contents($__mgDir . '/assets/css/b.css', '.b{color:blue}');
file_put_contents($__mgDir . '/assets/css/c.css', '.c{color:green}');
file_put_contents($__mgDir . '/index.html', '<!doctype html><html><head><link rel="stylesheet" href="assets/css/a.css"><link rel="stylesheet" href="assets/css/b.css"><link rel="stylesheet" href="assets/css/c.css"></head><body class="a b c">x</body></html>');
file_put_contents($__mgDir . '/kategori/x.html', '<!doctype html><html><head><link rel="stylesheet" href="../assets/css/a.css"><link rel="stylesheet" href="../assets/css/b.css"><link rel="stylesheet" href="../assets/css/c.css"></head><body class="a b c">y</body></html>');
$__mgPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionProperty('ThemePublisher', 'releasesDir'))->setValue($__mgPub, $__mgDir . '/releases');
(new ReflectionProperty('ThemePublisher', 'config'))->setValue($__mgPub, ['paths' => ['uploads_dir' => $__mgDir . '/uploads']]);
$__mgRep = (new ReflectionMethod('ThemePublisher', 'optimizeCss'))->invoke($__mgPub, $__mgDir);
$__mgIdx = (string)file_get_contents($__mgDir . '/index.html');
$__mgKat = (string)file_get_contents($__mgDir . '/kategori/x.html');
$__mgBundle = (string)file_get_contents($__mgDir . '/assets/css/a.css');
t('css birlesme: ayni dizindeki linkler tek dosyada toplanir', $__mgRep['merged_css']['pages'] === 2 && $__mgRep['merged_css']['bundles'] === 1 && $__mgRep['merged_css']['files_removed'] === 2);
t('css birlesme: ilk link bundle olur, diger linkler ve dosyalar duser', substr_count($__mgIdx, 'stylesheet') === 1 && str_contains($__mgIdx, 'a.css') && !str_contains($__mgIdx, 'b.css') && !is_file($__mgDir . '/assets/css/b.css') && !is_file($__mgDir . '/assets/css/c.css'));
t('css birlesme: icerik link sirasini korur', strpos($__mgBundle, '.a{color:red}') < strpos($__mgBundle, '.b{color:blue}') && strpos($__mgBundle, '.b{color:blue}') < strpos($__mgBundle, '.c{color:green}'));
t('css birlesme: ../ goreli yol cozulur (kategori sayfasi da birlesir)', substr_count($__mgKat, 'stylesheet') === 1 && str_contains($__mgKat, '../assets/css/a.css'));
array_map('unlink', glob($__mgDir . '/assets/css/*') ?: []);
@unlink($__mgDir . '/index.html'); @unlink($__mgDir . '/kategori/x.html');
@rmdir($__mgDir . '/kategori'); @rmdir($__mgDir . '/assets/css'); @rmdir($__mgDir . '/assets'); @rmdir($__mgDir);

// --- Faz 2f: aile bazlı font ağırlığı kullanımı ------------------------------
$__fwCss = ".a{font-family:'Poppins',Arial}"
    . ".a{font-weight:600}"
    . ".b{font:500 15px / 19px \"Roboto\",Arial}"
    . ".c{font:600 / \"Poppins\",Arial}"
    . ".d{font-weight:900}"
    . ".e{font-family:\"Font Awesome 6 Free\"}"
    . ".e{font-weight:900}";
$__fw = FontPipeline::familyWeights($__fwCss);
t('font: ayni secicideki font-weight ayri bloktan birlesir', isset($__fw['poppins'][600]) && !isset($__fw['poppins'][400]) && !isset($__fw['poppins'][500]));
t('font: font: kisayolu agirlik ve aileyi verir', isset($__fw['roboto'][500]) && !isset($__fw['roboto'][400]));
t('font: gecersiz font: kisayolu (boyutsuz) yok sayilir', !isset($__fw['arial']));
t('font: ikon ailesi yalniz kendi agirligini tasir', isset($__fw['font awesome 6 free'][900]) && !isset($__fw['font awesome 6 free'][400]));

$__fwFaces = "@font-face{font-family:'Font Awesome 6 Free';font-weight:400;src:url(/f/fa-regular.woff2) format('woff2')}"
    . "@font-face{font-family:'Font Awesome 6 Free';font-weight:900;src:url(/f/fa-solid.woff2) format('woff2')}"
    . "@font-face{font-family:'Poppins';font-weight:400;src:url(/f/p400.woff2) format('woff2')}"
    . "@font-face{font-family:'Poppins';font-weight:600;src:url(/f/p600.woff2) format('woff2')}";
$__fwOpt = CssPipeline::optimizeFontFaces($__fwFaces, $__cp, [
    'families' => ['font awesome 6 free', 'poppins'],
    'weights' => [400, 600, 900],
    'family_weights' => ['font awesome 6 free' => [900 => true], 'poppins' => [600 => true]],
]);
t('font: aile bazli agirlik haritasi kullanilmayan yuzu siler', !str_contains($__fwOpt['css'], 'fa-regular.woff2') && str_contains($__fwOpt['css'], 'fa-solid.woff2') && !str_contains($__fwOpt['css'], 'p400.woff2') && str_contains($__fwOpt['css'], 'p600.woff2') && $__fwOpt['removed_unused'] === 2);

// --- Faz 3: ikon fontu -> SVG sprite (IconSpritePipeline) ---------------------
require_once dirname(__DIR__, 2) . '/admin/lib/IconSpritePipeline.php';
$__isDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-icon-' . bin2hex(random_bytes(4));
@mkdir($__isDir . '/assets/css', 0777, true);
@mkdir($__isDir . '/assets/fonts', 0777, true);
copy(dirname(__DIR__) . '/fixtures/icon-test.ttf', $__isDir . '/assets/fonts/icon-test.ttf');
$__isCss = '@font-face{font-family:\'TestIkon\';src:url(../fonts/icon-test.ttf) format(\'truetype\')}'
    . '[class^="ti-"]{font-family:"TestIkon"!important}'
    . '.ti-square:before{content:"\e900"}'
    . '.ti-triangle:before{content:"\e901"}';
$__isHtml = '<!doctype html><html><head><link rel="stylesheet" href="assets/css/site.css">'
    . '<link rel="preload" as="font" href="/assets/fonts/icon-test.ttf" crossorigin></head>'
    . '<body><i class="ti-square"></i><i class="ti-triangle"></i></body></html>';
file_put_contents($__isDir . '/assets/css/site.css', $__isCss);
file_put_contents($__isDir . '/index.html', $__isHtml);
$__isCssTexts = ['assets/css/site.css' => $__isCss];
$__isHtmlDocs = ['index.html' => $__isHtml];
$__isHtmlPaths = ['index.html' => $__isDir . '/index.html'];
$__isStats = IconSpritePipeline::convert($__isDir, $__isCssTexts, $__isHtmlDocs, $__isHtmlPaths);
if (($__isStats['skipped'] ?? '') === '') {
    $__isOutCss = $__isCssTexts['assets/css/site.css'];
    $__isSprite = (string)@file_get_contents($__isDir . '/assets/icons/sprite.svg');
    t('ikon sprite: ikon fontu cevrilir (1 aile, 2 kural)', $__isStats['families'] === 1 && $__isStats['rules'] === 2 && $__isStats['glyphs'] === 2);
    t('ikon sprite: css mask kurali yazar, @font-face kalkar', str_contains($__isOutCss, 'mask:url(../icons/sprite.svg#ic-testikon-e900)') && !str_contains($__isOutCss, '@font-face') && str_contains($__isOutCss, 'content:""'));
    t('ikon sprite: svg view stack glif icerir', str_contains($__isSprite, '<view id="ic-testikon-e900"') && str_contains($__isSprite, '<path') && str_contains($__isSprite, '<view id="ic-testikon-e901"'));
    t('ikon sprite: font dosyasi ve preload linki silinir', !is_file($__isDir . '/assets/fonts/icon-test.ttf') && !str_contains($__isHtmlDocs['index.html'], 'preload'));
} else {
    t('ikon sprite: python/fontTools yok, cevrim atlandi (' . $__isStats['skipped'] . ')', true);
}
@unlink($__isDir . '/assets/icons/sprite.svg'); @rmdir($__isDir . '/assets/icons');
@unlink($__isDir . '/assets/css/site.css'); @rmdir($__isDir . '/assets/css');
@unlink($__isDir . '/assets/fonts/icon-test.ttf'); @rmdir($__isDir . '/assets/fonts');
@unlink($__isDir . '/index.html'); @rmdir($__isDir);

// --- Alt metni: süs görselleri alt="" + aria-hidden, içerik görsellerine öneri --
require_once dirname(__DIR__, 2) . '/admin/lib/ImageHelper.php';
$__altPoly = '<img src="/uploads/revslider/art-poly-slider.png?v=1" class="tp-rs-img rs-lazyload">';
t('alt: slider katmani / desen gorseli sus sayilir', ImageHelper::looksDecorative($__altPoly, '/uploads/revslider/art-poly-slider.png?v=1') && ImageHelper::looksDecorative('<img src="/uploads/bg-pattern.svg">', '/uploads/bg-pattern.svg'));
t('alt: icerik gorseli sus sayilmaz', !ImageHelper::looksDecorative('<img src="/uploads/hizmetlerimiz-web-tasarim.jpg">', '/uploads/hizmetlerimiz-web-tasarim.jpg') && !ImageHelper::looksDecorative('<img src="/uploads/hero.webp">', '/uploads/hero.webp'));
$__altA = ImageHelper::altAttrs($__altPoly, '/uploads/revslider/art-poly-slider.png?v=1', 'Kurumsal Web');
t('alt: sus gorsele alt="" + aria-hidden eklenir', ($__altA['alt'] ?? null) === '' && ($__altA['aria-hidden'] ?? '') === 'true' && str_contains(ImageHelper::addAttr($__altPoly, $__altA), 'alt=""') && str_contains(ImageHelper::addAttr($__altPoly, $__altA), 'aria-hidden="true"'));
$__altB = ImageHelper::altAttrs('<img src="/uploads/hizmetlerimiz-web-tasarim.jpg">', '/uploads/hizmetlerimiz-web-tasarim.jpg', 'Kurumsal Web');
t('alt: icerik gorseline dosya adindan alt uretilir', ($__altB['alt'] ?? '') === 'Hizmetlerimiz web tasarim' && !isset($__altB['aria-hidden']));
t('alt: title varsa o kullanilir, dosya adi anlamsizsa sayfa basligi', (ImageHelper::altAttrs('<img src="/uploads/x.jpg" title="Ekibimiz">', '/uploads/x.jpg', 'Kurumsal')['alt'] ?? '') === 'Ekibimiz' && (ImageHelper::altAttrs('<img src="/uploads/IMG_1234.jpg">', '/uploads/IMG_1234.jpg', 'Kurumsal Web Tasarım')['alt'] ?? '') === 'Kurumsal Web Tasarım');
t('alt: alt="" olup aria-hidden yoksa aria-hidden eklenir, alt\'i dolu olana dokunulmaz', (ImageHelper::altAttrs('<img src="/a.png" alt="">', '/a.png')['aria-hidden'] ?? '') === 'true' && ImageHelper::altAttrs('<img src="/a.png" alt="Gerçek açıklama">', '/a.png') === []);
t('alt: addAttr bos degerli oznitelik ekler (alt="")', str_contains(ImageHelper::addAttr('<img src="/a.png">', ['alt' => '', 'aria-hidden' => 'true']), 'alt="" aria-hidden="true"'));
t('alt: temizleme tirnak/etiket kaçırır, 120 karakterde kelime sınırından keser', ImageHelper::cleanAlt('<b>"Merhaba"</b>   dünya') === '"Merhaba" dünya' && mb_strlen(ImageHelper::cleanAlt(str_repeat('kelime ', 40))) <= 120 && !str_ends_with(ImageHelper::cleanAlt(str_repeat('kelime ', 40)), ' '));

// pruneRedundantScripts: icerigi baska scriptte bulunan ya da tekrar eden script etiketi kaldirilir.
$__rsRoot = rtrim(sys_get_temp_dir(), '/') . '/hayos-red-script-' . bin2hex(random_bytes(4));
@mkdir($__rsRoot . '/assets/js', 0777, true);
$__rsA = 'window.A="' . str_repeat('a', 220) . '";';
$__rsB = $__rsA . 'window.B=2;';
file_put_contents($__rsRoot . '/assets/js/a.js', $__rsA);
file_put_contents($__rsRoot . '/assets/js/b.js', $__rsB);
file_put_contents($__rsRoot . '/index.html', '<!doctype html><html><head><script src="assets/js/a.js"></script><script src="assets/js/b.js"></script><script src="assets/js/b.js"></script></head><body>x</body></html>');
$__rsPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
(new ReflectionMethod('ThemePublisher', 'pruneRedundantScripts'))->invoke($__rsPub, $__rsRoot);
$__rsHtml = (string)file_get_contents($__rsRoot . '/index.html');
t('js: icerigi kapsanan ve tekrar eden script etiketi kaldirilir', !str_contains($__rsHtml, 'a.js') && substr_count($__rsHtml, 'assets/js/b.js') === 1);
array_map('unlink', glob($__rsRoot . '/assets/js/*') ?: []); @unlink($__rsRoot . '/index.html'); @rmdir($__rsRoot . '/assets/js'); @rmdir($__rsRoot . '/assets'); @rmdir($__rsRoot);

// CssPipeline::dedupe: ayni kural / @font-face / @media tekrarlarini temizler.
$__ddCss = '.a{color:red}.b{x:1}.a{color:red}@media(max-width:600px){.c{display:none}.c{display:none}}@font-face{font-family:A;src:url(a.woff2)}@font-face{font-family:A;src:url(a.woff2)}';
$__ddOut = CssPipeline::dedupe($__ddCss);
t('css: tekrar eden kural, @font-face ve @media temizlenir', substr_count($__ddOut, '.a{color:red}') === 1 && substr_count($__ddOut, '.c{display:none}') === 1 && substr_count($__ddOut, '@font-face') === 1 && substr_count($__ddOut, '@media') === 1 && str_contains($__ddOut, '.b{x:1}'));
