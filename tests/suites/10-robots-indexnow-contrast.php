<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Faz 3: robots.txt AI tarayici politikasi --------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/RobotsPolicy.php';
$__rpDef = RobotsPolicy::render('https://ornek.test/', '');
t('robots: varsayilan acik, botlar acikca Allow', str_contains($__rpDef, "User-agent: *\nAllow: /\n") && str_contains($__rpDef, 'User-agent: GPTBot') && str_contains($__rpDef, 'User-agent: PerplexityBot') && !str_contains($__rpDef, 'Disallow: /'));
t('robots: sitemap satiri sonda', str_ends_with($__rpDef, "Sitemap: https://ornek.test/sitemap.xml\n"));
$__rpBlk = RobotsPolicy::render('https://ornek.test', 'ccbot, bytespider');
t('robots: engellenenler tek Disallow grubunda', str_contains($__rpBlk, "User-agent: CCBot\nUser-agent: Bytespider\nDisallow: /\n"));
$__rpAllowPart = explode('# AI tarayicilari: engelli', $__rpBlk)[0];
t('robots: engellenmeyenler Allow grubunda', str_contains($__rpAllowPart, 'User-agent: GPTBot') && str_contains($__rpAllowPart, 'Allow: /') && !str_contains($__rpAllowPart, 'Disallow: /') && !str_contains($__rpAllowPart, 'CCBot'));
t('robots: parse bilinmeyeni atar, sira BOTS', RobotsPolicy::parseDisallow(' CCBot , bilinmeyen , bytespider ') === ['ccbot', 'bytespider'] && RobotsPolicy::toCsv(['bytespider', 'ccbot']) === 'ccbot,bytespider');
t('robots: dogrulama bilinmeyen botu reddeder', RobotsPolicy::isValidDisallow('ccbot,zzz') === false && RobotsPolicy::isValidDisallow('') === true && RobotsPolicy::isValidDisallow('CCBot, gptbot') === true);
t('robots: arama kapaliyken tumu engelli', RobotsPolicy::render('https://ornek.test', 'ccbot', true) === "User-agent: *\nDisallow: /\n");
$__rpPubSrc = (string)themePublisherSource();
$__rpSaveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
$__rpUiSrc = (string)settingsPageSource();
t('wiring: robots politikasi yayinda, ayarda ve panelde', str_contains($__rpPubSrc, 'RobotsPolicy::render(') && str_contains($__rpSaveSrc, "'seo_ai_disallow'") && str_contains($__rpUiSrc, 'AI_BOTS') && str_contains($__rpUiSrc, 'seo_ai_disallow'));


// --- Faz 3: IndexNow bildirimi ------------------------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/IndexNow.php';
$__inKey = IndexNow::newKey();
t('indexnow: anahtar 32 karakter ve gecerli', strlen($__inKey) === 32 && IndexNow::isValidKey($__inKey));
t('indexnow: gecersiz anahtar reddedilir', !IndexNow::isValidKey('kisa') && !IndexNow::isValidKey(str_repeat('a', 129)) && !IndexNow::isValidKey('bosluk var'));
t('indexnow: host ayiklar', IndexNow::host('https://ibayboya.com:8443/yol?x=1') === 'ibayboya.com' && IndexNow::host('ornek.com') === 'ornek.com');
t('indexnow: yerel/test alan adlari atlanir', !IndexNow::shouldPing('http://localhost:8090', true) && !IndexNow::shouldPing('x.test', true) && !IndexNow::shouldPing('site.example.com', true) && !IndexNow::shouldPing('127.0.0.1', true));
t('indexnow: gercek alan adi ve ayar anahtari', IndexNow::shouldPing('https://ibayboya.com', true) === true && IndexNow::shouldPing('https://ibayboya.com', false) === false);
putenv('HAYOS_INDEXNOW=0');
t('indexnow: ortam anahtari kapatir', IndexNow::shouldPing('https://ibayboya.com', true) === false);
putenv('HAYOS_INDEXNOW');
$__inPay = IndexNow::payload('ibayboya.com', $__inKey, ['https://ibayboya.com/', 'https://ibayboya.com/', 'https://baska.com/x', 'http://ibayboya.com/a', 'ftp://ibayboya.com/b', '']);
t('indexnow: govde temizlenir (host filtresi + tekilleştirme)', $__inPay['host'] === 'ibayboya.com' && $__inPay['keyLocation'] === 'https://ibayboya.com/' . $__inKey . '.txt' && $__inPay['urlList'] === ['https://ibayboya.com/', 'http://ibayboya.com/a']);
$__inMany = [];
for ($__i = 0; $__i < 10005; $__i++) $__inMany[] = 'https://ibayboya.com/s' . $__i;
t('indexnow: 10.000 URL siniri', count(IndexNow::payload('ibayboya.com', $__inKey, $__inMany)['urlList']) === 10000);
t('indexnow: bos liste gonderilmez', IndexNow::send('http://127.0.0.1:9/x', IndexNow::payload('ibayboya.com', $__inKey, []))['ok'] === false);
$__inFail = IndexNow::send('http://127.0.0.1:9/indexnow', IndexNow::payload('ibayboya.com', $__inKey, ['https://ibayboya.com/']), 2);
t('indexnow: ulasilamayan uca hata doner (istisna yok)', $__inFail['ok'] === false && $__inFail['status'] === 0);

// changedSitemapUrls: onceki release ile karsilastirma
$__inRoot = rtrim(sys_get_temp_dir(), '/') . '/hayos-in-' . bin2hex(random_bytes(4));
@mkdir($__inRoot . '/yeni', 0777, true);
@mkdir($__inRoot . '/eski', 0777, true);
file_put_contents($__inRoot . '/yeni/sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?><urlset><url><loc>https://ibayboya.com/</loc></url><url><loc>https://ibayboya.com/a</loc></url><url><loc>https://ibayboya.com/b</loc></url></urlset>');
file_put_contents($__inRoot . '/yeni/index.html', 'ayni');
file_put_contents($__inRoot . '/yeni/a.html', 'ayni');
file_put_contents($__inRoot . '/yeni/b.html', 'yeni icerik');
file_put_contents($__inRoot . '/eski/index.html', 'ayni');
file_put_contents($__inRoot . '/eski/a.html', 'ayni');
file_put_contents($__inRoot . '/eski/b.html', 'eski icerik');
$__inPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__inRel = new ReflectionProperty('ThemePublisher', 'releasesDir');
$__inRel->setValue($__inPub, $__inRoot);
$__inChanged = (new ReflectionMethod('ThemePublisher', 'changedSitemapUrls'))->invoke($__inPub, $__inRoot . '/yeni', $__inRoot . '/eski');
t('indexnow: yalniz degisen URL bildirilir', $__inChanged === ['https://ibayboya.com/b']);
$__inAll = (new ReflectionMethod('ThemePublisher', 'changedSitemapUrls'))->invoke($__inPub, $__inRoot . '/yeni', $__inRoot . '/yok');
t('indexnow: onceki release yoksa tum URLler', count($__inAll) === 3 && in_array('https://ibayboya.com/', $__inAll, true));
$__inUrls = (new ReflectionMethod('ThemePublisher', 'sitemapUrls'))->invoke($__inPub, $__inRoot . '/yeni');
t('indexnow: sitemap URLleri okunur', count($__inUrls) === 3);
array_map('unlink', glob($__inRoot . '/yeni/*') ?: []);
array_map('unlink', glob($__inRoot . '/eski/*') ?: []);
@rmdir($__inRoot . '/yeni'); @rmdir($__inRoot . '/eski'); @rmdir($__inRoot);

$__inPubSrc = (string)themePublisherSource();
$__inSaveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
$__inUiSrc = (string)settingsPageSource();
$__inGateSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/seo_gate.php');
t('wiring: indexnow yayinda, ayarda, panelde, raporda', str_contains($__inPubSrc, '$this->pingIndexNow(') && str_contains($__inPubSrc, 'IndexNow::send(') && str_contains($__inPubSrc, '$this->writeIndexNowKey(') && str_contains($__inSaveSrc, "'indexnow_enabled'") && str_contains($__inUiSrc, "indexnow_enabled") && str_contains($__inGateSrc, 'IndexNow::loadReport'));


// --- Faz 3: arama motoru dogrulama dosyalari (GSC / Bing) ---------------------
require_once dirname(__DIR__, 2) . '/admin/lib/VerificationFiles.php';
$__vfG = 'google1a2b3c4d5e6f7a8b.html';
t('verify: ad deseni (google / Bing)', VerificationFiles::engine($__vfG) === 'google' && VerificationFiles::engine('BingSiteAuth.xml') === 'bing' && VerificationFiles::engine('index.html') === '' && VerificationFiles::isAllowedName($__vfG) && !VerificationFiles::isAllowedName('evil.php') && !VerificationFiles::isAllowedName('robots.txt'));
$__vfGContent = 'google-site-verification: google1a2b3c4d5e6f7a8b.html';
t('verify: google icerigi dogrulanir', VerificationFiles::validate($__vfG, $__vfGContent) === '' && VerificationFiles::validate($__vfG, 'yanlis icerik') === 'content' && VerificationFiles::validate($__vfG, 'google-site-verification: googleffffffffffffffff.html') === 'content');
$__vfBing = '<?xml version="1.0"?><users><user>ABC123</user></users>';
t('verify: bing XML dogrulanir', VerificationFiles::validate('BingSiteAuth.xml', $__vfBing) === '' && VerificationFiles::validate('BingSiteAuth.xml', '<users></users>') === 'content' && VerificationFiles::validate('BingSiteAuth.xml', 'bozuk <xml') === 'content');
t('verify: yandex adi ve icerigi dogrulanir', VerificationFiles::engine('yandex_151826d6cff960f5.html') === 'yandex' && VerificationFiles::validate('yandex_151826d6cff960f5.html', '<html><body>Verification: 151826d6cff960f5</body></html>') === '' && VerificationFiles::validate('yandex_151826d6cff960f5.html', 'Verification: baska') === 'content' && VerificationFiles::validate('yandex_xyz.html', 'x') === 'name');
t('verify: bilinmeyen ad reddedilir', VerificationFiles::validate('robots.txt', 'User-agent: *') === 'name' && VerificationFiles::validate($__vfG, str_repeat('a', VerificationFiles::MAX_BYTES + 1)) !== '');
$__vfRoot = rtrim(sys_get_temp_dir(), '/') . '/hayos-vf-' . bin2hex(random_bytes(4));
@mkdir($__vfRoot . '/ver', 0777, true);
@mkdir($__vfRoot . '/rel', 0777, true);
$__vfStorage = $__vfRoot . '/ver';
$__vfRel = $__vfRoot . '/rel';
t('verify: gecerli dosyalar kaydedilir', VerificationFiles::save($__vfStorage, $__vfG, $__vfGContent) && VerificationFiles::save($__vfStorage, 'bingsiteauth.xml', $__vfBing));
t('verify: gecersiz icerik kaydedilmez', !VerificationFiles::save($__vfStorage, $__vfG, 'yanlis') && !file_exists($__vfStorage . '/kotu.php'));
$__vfList = VerificationFiles::listFiles($__vfStorage);
t('verify: liste motor + boyut doner', count($__vfList) === 2 && $__vfList[0]['name'] === 'BingSiteAuth.xml' && $__vfList[0]['engine'] === 'bing' && $__vfList[1]['name'] === $__vfG && $__vfList[1]['size'] > 0);
$__vfSynced = VerificationFiles::syncToRelease($__vfStorage, $__vfRel);
t('verify: yayin kokune kopyalanir', $__vfSynced === 2 && is_file($__vfRel . '/' . $__vfG) && is_file($__vfRel . '/BingSiteAuth.xml'));
file_put_contents($__vfStorage . '/kotu.php', '<?php echo 1;');
t('verify: izin disi dosya koke kopyalanmaz', VerificationFiles::syncToRelease($__vfStorage, $__vfRel) === 2 && !file_exists($__vfRel . '/kotu.php'));
t('verify: silme calisir, bilinmeyen reddedilir', VerificationFiles::delete($__vfStorage, 'BingSiteAuth.xml') && !is_file($__vfStorage . '/BingSiteAuth.xml') && !VerificationFiles::delete($__vfStorage, 'kotu.php'));
array_map('unlink', glob($__vfStorage . '/*') ?: []);
array_map('unlink', glob($__vfRel . '/*') ?: []);
@rmdir($__vfStorage); @rmdir($__vfRel); @rmdir($__vfRoot);
$__vfPubSrc = (string)themePublisherSource();
$__vfRtrSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php');
$__vfUiSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/seo-page.tsx');
t('wiring: dogrulama yayinda, routerda, htaccessde, panelde', str_contains($__vfPubSrc, 'VerificationFiles::syncToRelease') && str_contains($__vfPubSrc, 'google[0-9a-f]{8,64}') && str_contains($__vfRtrSrc, '__isGoogleVerify') && str_contains($__vfUiSrc, 'VerificationCard') && is_file(dirname(__DIR__, 2) . '/admin/api/verification.php') && is_file(dirname(__DIR__, 2) . '/public/admin/api/verification.php'));
t('wiring: dogrulama dosyasi kapilarda sayfa sayilmaz', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/SeoGate.php'), 'VerificationFiles::engine') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/PerfGate.php'), 'VerificationFiles::engine') && str_contains((string)themePublisherSource(), 'VerificationFiles::engine'));


// --- Faz 3: ContrastChecker (token + WCAG kontrast kurallari) -----------------
require_once dirname(__DIR__, 2) . '/admin/lib/ContrastChecker.php';
t('kontrast: renk ayristirma (hex/rgb/hsl/isim)', ContrastChecker::parse('#fff') === ['r' => 255, 'g' => 255, 'b' => 255, 'a' => 1.0] && ContrastChecker::parse('rgb(10, 20, 30)')['r'] === 10 && ContrastChecker::parse('rgba(255,255,255,.25)')['a'] === 0.25 && ContrastChecker::parse('hsl(0, 100%, 50%)')['r'] === 255 && ContrastChecker::parse('white')['r'] === 255 && ContrastChecker::parse('kirmizi') === null);
t('kontrast: siyah-beyaz orani 21', ContrastChecker::ratio(ContrastChecker::parse('#000000'), ContrastChecker::parse('#ffffff')) === 21.0);
$__ccWhite = ContrastChecker::parse('#ffffff');
t('kontrast: AA esigi (#767676 gecer, #777 alti)', ContrastChecker::ratio(ContrastChecker::parse('#767676'), $__ccWhite) >= 4.5 && ContrastChecker::ratio(ContrastChecker::parse('#777777'), $__ccWhite) < 4.5);
t('kontrast: yari saydam bindirme', ContrastChecker::blend(ContrastChecker::parse('rgba(0,0,0,0.5)'), $__ccWhite)['r'] === 128);
$__ccTok = ContrastChecker::collectTokens(':root{--bg:#fff;--acc:var(--accb);--accb:#1e88d8;--ink:#111}' . "\n" . ':root{--ink:#222}');
t('kontrast: token toplama + sonraki override', $__ccTok['--bg'] === '#fff' && $__ccTok['--ink'] === '#222' && $__ccTok['--acc'] === 'var(--accb)');
$__ccRole = ContrastChecker::roleColor($__ccTok, ContrastChecker::ROLES['brand']);
t('kontrast: var() zinciri cozulur', $__ccRole !== null && $__ccRole[0] === '--acc' && ContrastChecker::hex($__ccRole[1]) === '#1e88d8');
$__ccGood = ContrastChecker::analyze(':root{--bg:#ffffff;--surface:#ffffff;--ink:#111111;--muted:#4b5563;--brand:#1d4ed8;--line:#d1d5db}body{color:var(--ink)}');
t('kontrast: yuksek kontrastli tema uyarisiz', $__ccGood['warnings'] === [] && $__ccGood['ratios']['text_on_bg'] >= 4.5);
$__ccBad = ContrastChecker::analyze(':root{--bg:#ffffff;--surface:#ffffff;--ink:#e5e5e5;--muted:#cccccc;--brand:#fef08a;--line:#eeeeee}');
$__ccCodes = array_column($__ccBad['warnings'], 'code');
t('kontrast: dusuk kontrastlar uyarilir', in_array('CONTRAST_TEXT', $__ccCodes, true) && in_array('CONTRAST_MUTED', $__ccCodes, true) && in_array('CONTRAST_BRAND', $__ccCodes, true));
$__ccMissing = ContrastChecker::analyze('body{color:#000}');
t('kontrast: eksik token rolleri raporlanir', count(array_filter($__ccMissing['warnings'], static fn($w) => $w['code'] === 'MISSING_TOKEN')) >= 5);
$__ccIbay = ContrastChecker::analyze(':root{--bg:#0a0c0f;--bg2:#10141a;--card:#141920;--ink:#eceef0;--mut:#98a0aa;--line:rgba(255,255,255,.1);--accb:#1e88d8;--acc:var(--accb)}');
t('kontrast: ibay tokenlari taninir, otomatik en iyi metin secilir', $__ccIbay['ratios']['text_on_bg'] > 10 && $__ccIbay['ratios']['on_brand'] >= 4.5 && $__ccIbay['warnings'] === []);
$__ccOnBad = ContrastChecker::analyze(':root{--bg:#0a0c0f;--surface:#10141a;--ink:#eceef0;--muted:#98a0aa;--brand:#1e88d8;--brand-ink:#ffffff;--line:rgba(255,255,255,.1)}');
t('kontrast: marka uzeri beyaz metin dusukse uyarilir', in_array('CONTRAST_ON_BRAND', array_column($__ccOnBad['warnings'], 'code'), true) && $__ccOnBad['ratios']['on_brand'] < 4.5);

// ThemeValidator entegrasyonu: paket dogrulamasinda kontrast uyarilari
$__ccBadFiles = $goodTheme;
$__ccBadFiles['assets/css/style.css'] = ':root{--bg:#ffffff;--surface:#ffffff;--ink:#e5e5e5;--muted:#cccccc;--brand:#fef08a;--line:#eeeeee}body{color:var(--ink);background:var(--bg)}';
$__ccVal = new ThemeValidator();
$__ccRes = $__ccVal->validate(themeZip($__ccBadFiles));
$__ccWarnCodes = array_column($__ccRes['warnings'], 'code');
t('tasarim: kontrast uyarilari paket dogrulamasinda gorunur', $__ccRes['ok'] === true && in_array('CONTRAST_TEXT', $__ccWarnCodes, true) && in_array('CONTRAST_MUTED', $__ccWarnCodes, true) && in_array('CONTRAST_BRAND', $__ccWarnCodes, true));
if (!empty($__ccRes['extract_path']) && is_dir($__ccRes['extract_path'])) $__ccVal->cleanup();
$__ccGoodFiles = $goodTheme;
$__ccGoodFiles['assets/css/style.css'] = ':root{--bg:#ffffff;--surface:#ffffff;--ink:#111111;--muted:#4b5563;--brand:#1d4ed8;--line:#d1d5db}body{color:var(--ink)}';
$__ccVal2 = new ThemeValidator();
$__ccRes2 = $__ccVal2->validate(themeZip($__ccGoodFiles));
$__ccWarn2 = array_column($__ccRes2['warnings'], 'code');
t('tasarim: iyi tokenli paket kontrast/missing uyarisi almaz', $__ccRes2['ok'] === true && !in_array('CONTRAST_TEXT', $__ccWarn2, true) && !in_array('MISSING_TOKEN', $__ccWarn2, true));
if (!empty($__ccRes2['extract_path']) && is_dir($__ccRes2['extract_path'])) $__ccVal2->cleanup();
t('wiring: validator kontrast denetimini cagirir', str_contains((string)themeValidatorSource(), 'ContrastChecker::analyze'));


// --- Faz 3: Mustache partial destegi ({{> header }}) --------------------------
require_once dirname(__DIR__, 2) . '/app/Theme/MustacheLite.php';
$__ml = new \MiniCms\Theme\MustacheLite();
$__mlOut = $__ml->render('<header>{{> header }}</header><main>{{ title }}</main>', ['title' => 'Merhaba <b>'], ['header' => '<h1>{{ title }}</h1><nav>{{> nav }}</nav>', 'nav' => '<a href="/">{{ title }}</a>']);
t('partial: ic ice partial + escape', str_contains($__mlOut, '<header><h1>Merhaba &lt;b&gt;</h1><nav><a href="/">Merhaba &lt;b&gt;</a></nav></header>') && str_contains($__mlOut, '<main>Merhaba &lt;b&gt;</main>'));
$__mlInd = $__ml->render("body {\n  {{> blok }}\n}\n", [], ['blok' => "a\nb"]);
t('partial: bagimsiz satir girintisi korunur', $__mlInd === "body {\n  a\n  b\n}\n");
t('partial: tanimsiz partial bos doner', $__ml->render('[{{> yok }}]', [], []) === '[]');
$__mlCycle = $__ml->render('{{> a }}', [], ['a' => 'A{{> b }}', 'b' => 'B{{> a }}']);
t('partial: dongu derinlik siniriyla durur', str_contains($__mlCycle, 'A') && strlen($__mlCycle) < 200);
t('partial: ad normalizasyonu', \MiniCms\Theme\MustacheLite::normalizePartialName('partials/header.html') === 'header' && \MiniCms\Theme\MustacheLite::normalizePartialName('nav/menu') === 'nav/menu');

$__prDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-pr-' . bin2hex(random_bytes(4));
@mkdir($__prDir . '/partials', 0777, true);
file_put_contents($__prDir . '/partials/header.html', '<header>{{ site.name }}</header>');
file_put_contents($__prDir . '/partials/nav.html', '{{#navigation}}<a>{{ label }}</a>{{/navigation}}');
file_put_contents($__prDir . '/index.html', '<!doctype html><html><body>{{> header }}<main>{{ page.title }}</main></body></html>');
file_put_contents($__prDir . '/page2.html', '<div>{{> nav }}</div>');
$__prR = new ThemeRenderer($__prDir);
$__prR->setData(['site' => ['name' => 'Deneme'], 'page' => ['title' => 'Ana Sayfa']]);
$__prOut = $__prR->render('index.html');
t('partial: ThemeRenderer partials/ klasorunden okur', str_contains($__prOut, '<header>Deneme</header>') && str_contains($__prOut, '<main>Ana Sayfa</main>'));
$__prR2 = new ThemeRenderer($__prDir, null, ['partials/header.html' => '<header>Taslak {{ site.name }}</header>']);
$__prR2->setData(['site' => ['name' => 'Deneme'], 'page' => ['title' => 'X']]);
t('partial: taslak katmani partiali ezer', str_contains($__prR2->render('index.html'), '<header>Taslak Deneme</header>'));
$__prR->setData(['navigation' => [['label' => 'Giris'], ['label' => 'Iletisim']]]);
t('partial: partial icindeki dongu islenir', $__prR->render('page2.html') === '<div><a>Giris</a><a>Iletisim</a></div>');
array_map('unlink', glob($__prDir . '/partials/*') ?: []);
array_map('unlink', glob($__prDir . '/*.html') ?: []);
@rmdir($__prDir . '/partials'); @rmdir($__prDir);

$__prGood = $goodTheme;
$__prGood['partials/header.html'] = '<header>{{ site.name }}</header>';
$__prGood['index.html'] = '<!doctype html><html><body>{{> header }}<main>{{ site.name }}</main></body></html>';
$__prV = new ThemeValidator();
$__prRes = $__prV->validate(themeZip($__prGood));
t('partial: tanimli partial dogrulamada uyari vermez', $__prRes['ok'] === true && !in_array('MISSING_PARTIAL', array_column($__prRes['warnings'], 'code'), true));
if (!empty($__prRes['extract_path']) && is_dir($__prRes['extract_path'])) $__prV->cleanup();
$__prBad = $goodTheme;
$__prBad['index.html'] = '<!doctype html><html><body>{{> footer }}</body></html>';
$__prV2 = new ThemeValidator();
$__prRes2 = $__prV2->validate(themeZip($__prBad));
t('partial: tanimsiz partial uyarilir', $__prRes2['ok'] === true && in_array('MISSING_PARTIAL', array_column($__prRes2['warnings'], 'code'), true));
if (!empty($__prRes2['extract_path']) && is_dir($__prRes2['extract_path'])) $__prV2->cleanup();
t('wiring: renderer partiallari motora verir', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemeRenderer.php'), '$this->partials()') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/app/Theme/MustacheLite.php'), 'expandPartials') && str_contains((string)themeValidatorSource(), 'MISSING_PARTIAL'));


// --- Faz 4: GscClient (Search Console) + SeoDashboard -------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/GscClient.php';
require_once dirname(__DIR__, 2) . '/admin/lib/SeoDashboard.php';
t('gsc: property bicimi', GscClient::property('ibayboya.com') === 'https://ibayboya.com/' && GscClient::property('ibayboya.com', 'sc-domain:ibayboya.com') === 'sc-domain:ibayboya.com' && GscClient::property('', '') === '');
$__gscPkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$__gscPem = '';
openssl_pkey_export($__gscPkey, $__gscPem);
$__gscPub = (string)openssl_pkey_get_details($__gscPkey)['key'];
$__gscCred = ['type' => 'service_account', 'client_email' => 'bot@proje.iam.gserviceaccount.com', 'private_key' => $__gscPem, 'token_uri' => 'https://oauth2.googleapis.com/token'];
$__gscJson = json_encode($__gscCred);
t('gsc: servis hesabi dogrulanir', GscClient::validateServiceAccount((string)$__gscJson) !== null && GscClient::validateServiceAccount('{"type":"x"}') === null && GscClient::validateServiceAccount('bozuk') === null);
$__gscJwt = GscClient::jwt($__gscCred, 1700000000);
$__gscParts = explode('.', $__gscJwt);
$__gscHdr = json_decode((string)base64_decode(strtr($__gscParts[0] ?? '', '-_', '+/')), true);
$__gscCl = json_decode((string)base64_decode(strtr($__gscParts[1] ?? '', '-_', '+/')), true);
$__gscSig = base64_decode(strtr($__gscParts[2] ?? '', '-_', '+/'));
t('gsc: JWT RS256 imzali ve talepler dogru', count($__gscParts) === 3 && ($__gscHdr['alg'] ?? '') === 'RS256' && ($__gscCl['iss'] ?? '') === 'bot@proje.iam.gserviceaccount.com' && ($__gscCl['scope'] ?? '') === GscClient::SCOPE && ($__gscCl['exp'] ?? 0) - ($__gscCl['iat'] ?? 0) === 3600 && openssl_verify($__gscParts[0] . '.' . $__gscParts[1], $__gscSig, $__gscPub, OPENSSL_ALGO_SHA256) === 1);
$__gscSum = GscClient::summarize([
    ['keys' => ['k1'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 2.5],
    ['keys' => ['k2'], 'clicks' => 5, 'impressions' => 50, 'ctr' => 0.1, 'position' => 4.5],
]);
t('gsc: ozet toplam ve agirlikli pozisyon', $__gscSum['total']['clicks'] === 15 && $__gscSum['total']['impressions'] === 150 && $__gscSum['total']['ctr'] === 0.1 && $__gscSum['total']['position'] === 3.2 && $__gscSum['rows'][0]['key'] === 'k1');

$__gscDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-gsc-' . bin2hex(random_bytes(4));
@mkdir($__gscDir, 0777, true);
t('gsc: baglanti yoksa fetch not_connected', (GscClient::fetch($__gscDir, 'ibayboya.com')['error'] ?? '') === 'not_connected');
t('gsc: anahtar kaydedilir (0600) + durum', GscClient::saveCredential($__gscDir, (string)$__gscJson) && (GscClient::status($__gscDir, 'ibayboya.com')['connected'] ?? false) === true && (GscClient::status($__gscDir, 'ibayboya.com')['email'] ?? '') === 'bot@proje.iam.gserviceaccount.com');
$__gscHttp = static function (string $method, string $url, array $headers, string $body): array {
    if (str_contains($url, 'oauth2.googleapis.com/token')) {
        return ['status' => 200, 'body' => json_encode(['access_token' => 'tok-123', 'expires_in' => 3600])];
    }
    $payload = json_decode($body, true);
    $dims = $payload['dimensions'] ?? [];
    if ($dims === ['query']) {
        return ['status' => 200, 'body' => json_encode(['rows' => [['keys' => ['toz boya'], 'clicks' => 40, 'impressions' => 400, 'ctr' => 0.1, 'position' => 3.2]]])];
    }
    if ($dims === ['page']) {
        return ['status' => 200, 'body' => json_encode(['rows' => [['keys' => ['https://ibayboya.com/'], 'clicks' => 50, 'impressions' => 500, 'ctr' => 0.1, 'position' => 2.1]]])];
    }
    return ['status' => 200, 'body' => json_encode(['rows' => [['clicks' => 50, 'impressions' => 500, 'ctr' => 0.1, 'position' => 2.4]]])];
};
$__gscRes = GscClient::fetch($__gscDir, 'ibayboya.com', '', 28, $__gscHttp);
t('gsc: fetch raporu uretir (enjekte http)', !empty($__gscRes['ok']) && ($__gscRes['report']['totals']['clicks'] ?? 0) === 50 && ($__gscRes['report']['top_queries'][0]['key'] ?? '') === 'toz boya' && ($__gscRes['report']['top_pages'][0]['key'] ?? '') === 'https://ibayboya.com/' && is_file($__gscDir . '/seo/gsc-latest.json') && is_file($__gscDir . '/gsc/token.json'));
t('gsc: durum son raporu dondurur', (GscClient::status($__gscDir, 'ibayboya.com')['last']['totals']['clicks'] ?? 0) === 50);
t('gsc: baglanti kaldirilir', GscClient::removeCredential($__gscDir) && !is_file($__gscDir . '/gsc/service-account.json') && (GscClient::status($__gscDir, 'ibayboya.com')['connected'] ?? true) === false);

// SeoDashboard: rapor dosyalarindan ozet + eksik listesi
$__sdDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-sd-' . bin2hex(random_bytes(4));
@mkdir($__sdDir . '/seo', 0777, true);
@mkdir($__sdDir . '/verification', 0777, true);
@mkdir($__sdDir . '/site', 0777, true);
file_put_contents($__sdDir . '/seo/gate-latest.json', json_encode([
    'ok' => false, 'generated_at' => '2026-12-27T10:00:00+00:00',
    'summary' => ['pages' => 2, 'errors' => 1, 'warnings' => 2, 'failing_pages' => 1],
    'pages' => [
        ['file' => 'a.html', 'errors' => [['code' => 'noindex_unexpected', 'message' => 'x']], 'warnings' => [['code' => 'desc_len', 'message' => 'y']], 'error_count' => 1, 'warning_count' => 1],
        ['file' => 'b.html', 'errors' => [], 'warnings' => [['code' => 'desc_len', 'message' => 'y']], 'error_count' => 0, 'warning_count' => 1],
    ],
]));
file_put_contents($__sdDir . '/seo/perf-latest.json', json_encode([
    'ok' => false, 'generated_at' => '2026-12-27T10:00:00+00:00',
    'summary' => ['pages' => 2, 'warnings' => 1, 'breaching_pages' => 1],
    'pages' => [
        ['file' => 'a.html', 'metrics' => [], 'warnings' => [['code' => 'img_srcset', 'message' => 'z']]],
    ],
]));
file_put_contents($__sdDir . '/seo/css-latest.json', json_encode(['files' => 2, 'saved_bytes' => 1000, 'removed_faces' => 0, 'data_uri_fonts' => []]));
file_put_contents($__sdDir . '/seo/indexnow-latest.json', json_encode(['status' => 'sent', 'reason' => '', 'urls' => 5, 'http' => 200, 'generated_at' => '2026-12-27T10:00:00+00:00']));
file_put_contents($__sdDir . '/site/sitemap.xml', '<?xml version="1.0"?><urlset><url><loc>https://ibayboya.com/</loc></url><url><loc>https://ibayboya.com/a</loc></url><url><loc>https://ibayboya.com/b</loc></url></urlset>');
file_put_contents($__sdDir . '/verification/google1a2b3c4d5e6f7a8b.html', 'google-site-verification: google1a2b3c4d5e6f7a8b.html');
$__sd = SeoDashboard::build($__sdDir, ['domain' => 'ibayboya.com', 'seo_robots' => '1', 'seo_ai_disallow' => 'ccbot,bytespider', 'indexnow_enabled' => '1'], $__sdDir . '/site', $__sdDir . '/verification');
t('panosu: kartlar dogru (gate/perf/indexnow/robots/dogrulama/sitemap)', $__sd['cards']['gate']['errors'] === 1 && $__sd['cards']['gate']['warnings'] === 2 && $__sd['cards']['perf']['warnings'] === 1 && $__sd['cards']['indexnow']['status'] === 'sent' && $__sd['cards']['robots']['blocked'] === 2 && $__sd['cards']['robots']['allowed'] === 6 && $__sd['cards']['verification']['count'] === 1 && $__sd['cards']['sitemap']['urls'] === 3 && $__sd['cards']['gsc']['connected'] === false);
$__sdIssueMap = [];
foreach ($__sd['issues'] as $it) $__sdIssueMap[$it['source'] . '|' . $it['code']] = $it;
t('panosu: eksik listesi kod bazinda toplanir', ($__sdIssueMap['gate_warning|desc_len']['count'] ?? 0) === 2 && count($__sdIssueMap['gate_warning|desc_len']['pages'] ?? []) === 2 && ($__sdIssueMap['gate_error|noindex_unexpected']['count'] ?? 0) === 1 && ($__sdIssueMap['perf|img_srcset']['count'] ?? 0) === 1);
t('panosu: en eksikli sayfa basta', ($__sd['pages'][0]['file'] ?? '') === 'a.html' && ($__sd['pages'][0]['errors'] ?? 0) === 1 && ($__sd['pages'][0]['perf'] ?? 0) === 1);
t('wiring: panosu ucu, gsc ucu, menu ve sayfa bagli', is_file(dirname(__DIR__, 2) . '/admin/api/seo_dashboard.php') && is_file(dirname(__DIR__, 2) . '/admin/api/gsc.php') && is_file(dirname(__DIR__, 2) . '/public/admin/api/seo_dashboard.php') && is_file(dirname(__DIR__, 2) . '/public/admin/api/gsc.php') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx'), 'seo-panosu') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php'), "'seo_panosu'") && str_contains((string)seoDashboardPageSource(), 'seo_dashboard.php'));
array_map('unlink', glob($__sdDir . '/seo/*') ?: []);
@unlink($__sdDir . '/verification/google1a2b3c4d5e6f7a8b.html');
@unlink($__sdDir . '/site/sitemap.xml');
@rmdir($__sdDir . '/seo'); @rmdir($__sdDir . '/verification'); @rmdir($__sdDir . '/site'); @rmdir($__sdDir);
array_map('unlink', glob($__gscDir . '/gsc/*') ?: []);
array_map('unlink', glob($__gscDir . '/seo/*') ?: []);
@rmdir($__gscDir . '/gsc'); @rmdir($__gscDir . '/seo'); @rmdir($__gscDir);


// --- Faz 4: GeoStore (GEO soru seti + aylik kayit ozeti) ---------------------
require_once dirname(__DIR__, 2) . '/admin/lib/GeoStore.php';
t('geo: varsayilan set 20 soru, kategorili', count(GeoStore::defaultPrompts()) === 20 && count(array_unique(array_column(GeoStore::defaultPrompts(), 1))) >= 5);
t('geo: {marka} yer tutucusu degisir', GeoStore::renderText('{marka} nedir?', 'Ibay Boya') === 'Ibay Boya nedir?' && GeoStore::renderText('{marka} nedir?', '') === 'Marka nedir?');
t('geo: kesif sorulari marka adi icermez, {sektor} kullanir', count(GeoStore::defaultOpenPrompts()) === 5 && count(array_filter(GeoStore::defaultOpenPrompts(), static fn($p) => str_contains((string)$p[0], '{marka}'))) === 0 && count(array_filter(GeoStore::defaultOpenPrompts(), static fn($p) => str_contains((string)$p[0], '{sektor}'))) === 5);
t('geo: {sektor} doldurulur, sektor yoksa kesif sorusu bos doner', GeoStore::renderText('{sektor} firmalari?', 'X', 'işitme cihazları') === 'işitme cihazları firmalari?' && GeoStore::renderText('{sektor} firmalari?', 'X', '') === '' && GeoStore::renderText('{marka} nedir?', 'X', 'işitme') === 'X nedir?');
$__geoTests = [
    ['prompts' => [['id' => 1, 'active' => true], ['id' => 2, 'active' => true], ['id' => 3, 'active' => false]],
     'runs' => [
         ['prompt_id' => 1, 'mentioned' => true, 'source_url' => 'https://a.com'],
         ['prompt_id' => 1, 'mentioned' => true, 'source_url' => 'https://a.com'],
         ['prompt_id' => 2, 'mentioned' => false, 'source_url' => 'https://b.com'],
         ['prompt_id' => 3, 'mentioned' => true, 'source_url' => ''],
     ]],
];
$__gs = GeoStore::stats($__geoTests[0]['prompts'], $__geoTests[0]['runs']);
t('geo: istatistik (aktif/kayit/kapsam/kaynak)', $__gs['prompts'] === 3 && $__gs['active'] === 2 && $__gs['runs'] === 4 && $__gs['mentioned_prompts'] === 1 && $__gs['coverage'] === 0.5 && $__gs['sources'][0] === ['url' => 'https://a.com', 'count' => 2]);
t('wiring: geo modulu (migration, api, menu, sayfa)', is_file(dirname(__DIR__, 2) . '/database/migrations/062_geo.php') && is_file(dirname(__DIR__, 2) . '/admin/api/geo.php') && is_file(dirname(__DIR__, 2) . '/public/admin/api/geo.php') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php'), "'geo'") && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php'), "'geo'") && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx'), "path: 'geo'") && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/geo-page.tsx'), 'geo.php'));


// --- Kalite tabani baslangic temasi (examples/minimal-theme) ----------------
$__mt = dirname(__DIR__, 2) . '/examples/minimal-theme';
$__mtCss = (string)file_get_contents($__mt . '/assets/css/style.css');
$__mtIdx = (string)file_get_contents($__mt . '/index.html');
$__mtPost = (string)file_get_contents($__mt . '/post.html');
$__mtList = (string)file_get_contents($__mt . '/posts.html');
$__mt404 = (string)file_get_contents($__mt . '/404.html');
t('minimal-theme: partial\'li header/footer her sayfada', str_contains($__mtIdx, '{{> header }}') && str_contains($__mtIdx, '{{> footer }}') && str_contains($__mtPost, '{{> header }}') && str_contains($__mtList, '{{> header }}') && str_contains($__mt404, '{{> header }}') && is_file($__mt . '/partials/header.html') && is_file($__mt . '/partials/footer.html'));
t('minimal-theme: erisilebilirlik (skip link, main id, lang, viewport)', (bool)preg_match('/<a class="skip-link" href="#main"/', (string)file_get_contents($__mt . '/partials/header.html')) && substr_count($__mtIdx . $__mtPost . $__mtList . $__mt404, 'id="main"') === 4 && substr_count($__mtIdx . $__mtPost . $__mtList . $__mt404, '<main') === 4 && str_contains($__mtIdx, '<html lang="{{ site.language }}">'));
t('minimal-theme: token seti kanonik adlarda, eski ad kalmadi', str_contains($__mtCss, '--bg:') && str_contains($__mtCss, '--surface:') && str_contains($__mtCss, '--ink:') && str_contains($__mtCss, '--muted:') && str_contains($__mtCss, '--brand:') && str_contains($__mtCss, '--brand-ink:') && str_contains($__mtCss, '--line:') && !str_contains($__mtCss, '--fg-muted') && !str_contains($__mtCss, '--bg2'));
$__mtContrast = ContrastChecker::analyze($__mtCss);
t('minimal-theme: kontrast kapisi uyarisiz (token seti AA)', $__mtContrast['warnings'] === [] && ($__mtContrast['ratios']['text_on_bg'] ?? 0) >= 7 && ($__mtContrast['ratios']['muted_on_bg'] ?? 0) >= 4.5 && ($__mtContrast['ratios']['on_brand'] ?? 0) >= 4.5);
$__mtHtml = (string)file_get_contents($__mt . '/index.html');
t('minimal-theme: SEO/GEO kancalari (canonical, og, json_ld, faq, details)', str_contains($__mtHtml, '<link rel="canonical" href="{{ page.canonical }}">') && str_contains($__mtHtml, 'property="og:title"') && str_contains($__mtPost, '{{{ post.json_ld }}}') && str_contains($__mtPost, '{{#post.faq_html}}') && str_contains($__mtPost, '{{#page.hreflangs}}') && str_contains($__mtPost, '{{#has_related_posts}}'));
t('minimal-theme: posts baglantisi dinamik site.posts_url', str_contains($__mtIdx, '{{ site.posts_url }}') && str_contains($__mt404, '{{ site.posts_url }}') && !str_contains($__mtIdx . $__mtPost . $__mtList, 'notes.html') && !str_contains($__mtIdx . $__mt404, '/notlar'));
t('minimal-theme: varsayilan paylasim gorseli asset olarak var, sablon og fallback yazmaz (seo_default_image calisir)', is_file($__mt . '/assets/og-default.png') && !str_contains($__mtHtml, '{{^site.logo}}<meta property="og:image"') && !str_contains($__mtPost, 'og-default.png'));
t('minimal-theme: sifir yazida da tek H1 (fallback hero)', str_contains($__mtIdx, '{{^posts}}') && str_contains($__mtIdx, '<h1 id="hero-title" class="hero-title">{{ site.name }}</h1>'));
t('perf: logo gorseli srcset butcesine girmez', (function () {
    $dir = sys_get_temp_dir() . '/hayos-plogo-' . bin2hex(random_bytes(4));
    mkdir($dir . '/assets/css', 0777, true);
    file_put_contents($dir . '/assets/css/style.css', 'body{color:#111}');
    file_put_contents($dir . '/index.html', '<!doctype html><html lang="tr"><head><title>x</title><link rel="stylesheet" href="assets/css/style.css"></head><body><img src="assets/logo.png" alt="" width="32" height="32"><img src="assets/foto.webp" alt="a" width="800" height="450" srcset="a.webp 1x"></body></html>');
    $r = PerfGate::checkRelease($dir, 'https://e.example');
    $codes = array_column($r['pages'][0]['warnings'] ?? [], 'code');
    return !in_array('img_srcset', $codes, true) && ($r['pages'][0]['metrics']['images'] ?? 1) === 1;
})());

