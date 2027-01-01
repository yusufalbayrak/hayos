<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Icerik denetimi: LinkChecker (ic baglanti + kaynak + yonlendirme) ------
require_once dirname(__DIR__, 2) . '/admin/lib/LinkChecker.php';
$__lkDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-lk-' . bin2hex(random_bytes(4));
@mkdir($__lkDir . '/assets/css', 0777, true);
@mkdir($__lkDir . '/kategori', 0777, true);
file_put_contents($__lkDir . '/assets/css/site.css', 'body{color:#111}');
file_put_contents($__lkDir . '/assets/favicon.png', 'PNG');
file_put_contents($__lkDir . '/index.html', '<!doctype html><html lang="tr"><head><title>t</title>'
    . '<link rel="stylesheet" href="/assets/css/site.css?v=1"><link rel="icon" href="assets/favicon.png"></head><body>'
    . '<a href="/hizmetler">h</a><a href="hakkimizda">a</a><a href="kategori/icgoru">k</a><a href="/notlar#bolum">n</a>'
    . '<a href="https://external.example/x">e</a><a href="mailto:a@b.c">m</a><a href="tel:+900">t</a>'
    . '<a href="javascript:void(0)">j</a><a href="#main">m</a>'
    . '<a href="http://example.test/hizmetler?x=1">abs</a><a href="//example.test/notlar">pr</a>'
    . '<img src="/assets/css/site.css" alt="x"></body></html>');
file_put_contents($__lkDir . '/hizmetler.html', '<html><body><a href="eski-sayfa">1</a><a href="eski-sayfa/">2</a>'
    . '<a href="/zincir-a">3</a><a href="/dongu-a">4</a><a href="/hedefsiz">5</a></body></html>');
file_put_contents($__lkDir . '/hakkimizda.html', '<html><body><a href="../yok">x</a></body></html>');
file_put_contents($__lkDir . '/notlar.html', '<html><body><a href="/hizmetler.html">html</a><a href="/eski-yonlendirilmemis">y</a></body></html>');
file_put_contents($__lkDir . '/kategori/icgoru.html', '<html><body><a href="../hizmetler">u</a><img src="/assets/yok.png" alt="b"></body></html>');
file_put_contents($__lkDir . '/.redirects.json', json_encode([
    ['from' => '/eski-sayfa/', 'to' => '/hizmetler'],
    ['from' => '/zincir-a', 'to' => '/zincir-b'],
    ['from' => '/zincir-b', 'to' => '/hizmetler'],
    ['from' => '/dongu-a', 'to' => '/dongu-b'],
    ['from' => '/dongu-b', 'to' => '/dongu-a'],
    ['from' => '/hedefsiz', 'to' => '/olmayan-sayfa'],
]));
$__lk = LinkChecker::checkRelease($__lkDir, 'https://example.test');
$__lks = $__lk['summary'];
t('link: ozet sayimlari dogru (sayfa/baglanti/kaynak)', $__lks['pages'] === 5 && $__lks['links'] === 13 && $__lks['assets'] === 3);
t('link: kirik baglanti + kirik kaynak ayri sayilir', $__lks['broken_links'] === 3 && $__lks['broken_assets'] === 1 && $__lks['ok'] === false);
t('link: .html / egik / kural yonlendirmeleri raporlanir', $__lks['redirected'] === 4 && $__lks['chains'] === 1 && $__lks['loops'] === 1);
$__lkBy = [];
foreach ($__lk['pages'] as $__p) foreach ($__p['issues'] as $__i) $__lkBy[$__p['file'] . '|' . $__i['code'] . '|' . $__i['target']] = $__i;
t('link: eski-sayfa iki bicimde de kurala uyar (egik duyarsiz)', isset($__lkBy['hizmetler.html|redirected|/eski-sayfa']) && isset($__lkBy['hizmetler.html|redirected|/eski-sayfa/']));
t('link: zincir / dongu / hedefsiz ayri kodlar', !isset($__lkBy['hizmetler.html|redirect_chain|/dongu-a']) && isset($__lkBy['hizmetler.html|redirect_chain|/zincir-a']) && isset($__lkBy['hizmetler.html|redirect_loop|/dongu-a']) && isset($__lkBy['hizmetler.html|redirect_target_missing|/hedefsiz']));
t('link: .html baglanti redirected, bilinmeyen adres kirik', isset($__lkBy['notlar.html|redirected|/hizmetler.html']) && isset($__lkBy['notlar.html|broken|/eski-yonlendirilmemis']));
t('link: alt dizin goreli linki (../) ve kirik kaynak yakalanir', !isset($__lkBy['kategori/icgoru.html|broken|/hizmetler']) && isset($__lkBy['kategori/icgoru.html|broken|/assets/yok.png']));
$__lkClean = $__lkDir . '-clean';
@mkdir($__lkClean, 0777, true);
file_put_contents($__lkClean . '/index.html', '<html><body><a href="hakkimizda">a</a><a href="/hakkimizda#x">b</a><a href="https://external.example">e</a><a href="mailto:x@y.z">m</a><a href="#top">t</a></body></html>');
file_put_contents($__lkClean . '/hakkimizda.html', '<html><body><a href="/">kok</a><a href="index.html">i</a></body></html>');
$__lkC = LinkChecker::checkRelease($__lkClean, 'https://example.test');
t('link: temiz site ok true, sorun listesi bos', $__lkC['summary']['ok'] === true && $__lkC['summary']['broken_links'] === 0 && $__lkC['summary']['redirected'] === 0 && $__lkC['pages'] === []);
$__lkStore = $__lkDir . '-store';
@mkdir($__lkStore, 0777, true);
LinkChecker::saveReport($__lk, $__lkStore);
$__lkLoaded = LinkChecker::loadReport($__lkStore);
t('link: rapor kaydedilir ve geri okunur', is_array($__lkLoaded) && ($__lkLoaded['summary']['broken_links'] ?? -1) === 3 && ($__lkLoaded['version'] ?? 0) === 1);
$__lkPub = (string)themePublisherSource();
$__lkDash = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/SeoDashboard.php');
t('link: yayin akisina ve panoya bagli', str_contains($__lkPub, 'LinkChecker::checkRelease($releasePath') && str_contains($__lkPub, 'LinkChecker::saveReport') && str_contains($__lkDash, 'LinkChecker::loadReport') && str_contains($__lkDash, "'links' =>"));
array_map('unlink', glob($__lkDir . '/assets/css/*') ?: []);
array_map('unlink', glob($__lkDir . '/assets/*.*') ?: []);
array_map('unlink', glob($__lkDir . '/kategori/*') ?: []);
foreach (['index.html', 'hizmetler.html', 'hakkimizda.html', 'notlar.html', '.redirects.json'] as $__f) @unlink($__lkDir . '/' . $__f);
@rmdir($__lkDir . '/assets/css'); @rmdir($__lkDir . '/assets'); @rmdir($__lkDir . '/kategori'); @rmdir($__lkDir);
foreach (['index.html', 'hakkimizda.html'] as $__f) @unlink($__lkClean . '/' . $__f);
@rmdir($__lkClean);
@unlink($__lkStore . '/seo/links-latest.json'); @rmdir($__lkStore . '/seo'); @rmdir($__lkStore);

// --- Icerik linki normalizasyonu: a[href] ".html" -> temiz URL --------------
$__nhDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-nh-' . bin2hex(random_bytes(4));
@mkdir($__nhDir . '/kategori', 0777, true);
@mkdir($__nhDir . '/assets/css', 0777, true);
foreach (['hizmetler.html', 'hakkimizda.html', 'notlar.html', 'galeri.html'] as $__f) file_put_contents($__nhDir . '/' . $__f, '<html><body>x</body></html>');
file_put_contents($__nhDir . '/kategori/alt.html', '<html><body>a</body></html>');
file_put_contents($__nhDir . '/assets/css/site.css', 'body{color:#111}');
file_put_contents($__nhDir . '/index.html', '<!doctype html><html lang="tr"><head><link rel="canonical" href="https://example.test/index.html"></head><body>'
    . '<a href="hizmetler.html">A</a><a href="hizmetler.html#sss">B</a><a href="hizmetler.html?x=1&amp;y=2">C</a>'
    . '<a href="/hakkimizda.html">D</a><a href="https://example.test/notlar.html">E</a><a href="https://external.example/x.html">F</a>'
    . '<a href="yok.html">G</a><a href="index.html">H</a><a href="/index.html">I</a><a href="tel:+900.html">J</a>'
    . '<a href="#bolum">K</a><a href="assets/css/site.css">L</a><a href=\'galeri.html\'>M</a><a href=notlar.html>N</a>'
    . '</body></html>');
file_put_contents($__nhDir . '/kategori/icgoru.html', '<html><body><a href="../hizmetler.html">U</a><a href="alt.html">V</a><a href="../index.html">W</a></body></html>');
$__nhPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__nhM = new ReflectionMethod('ThemePublisher', 'normalizeHtmlLinks');
$__nhCount = $__nhM->invoke($__nhPub, $__nhDir, 'https://example.test');
$__nhIdx = (string)file_get_contents($__nhDir . '/index.html');
$__nhKat = (string)file_get_contents($__nhDir . '/kategori/icgoru.html');
t('link normalize: sayim (index 9 + kategori 3)', $__nhCount === 12);
t('link normalize: goreli/kok-mutlak/tam adres .html temizlenir', str_contains($__nhIdx, 'href="hizmetler"') && str_contains($__nhIdx, 'href="/hakkimizda"') && str_contains($__nhIdx, 'href="https://example.test/notlar"'));
t('link normalize: cubuk ve sorgu korunur', str_contains($__nhIdx, 'href="hizmetler#sss"') && str_contains($__nhIdx, 'href="hizmetler?x=1&amp;y=2"'));
t('link normalize: tirnak tipleri korunur', str_contains($__nhIdx, "href='galeri'") && str_contains($__nhIdx, 'href=notlar>'));
t('link normalize: index.html kok/./../ olur', str_contains($__nhIdx, 'href="./"') && str_contains($__nhIdx, 'href="/"') && str_contains($__nhKat, 'href="../"'));
t('link normalize: alt dizin goreli linki../ korunur', str_contains($__nhKat, 'href="../hizmetler"') && str_contains($__nhKat, 'href="alt"'));
t('link normalize: harici / kirik / sema disi / canonical dokunulmaz', str_contains($__nhIdx, 'href="https://external.example/x.html"') && str_contains($__nhIdx, 'href="yok.html"') && str_contains($__nhIdx, 'href="tel:+900.html"') && str_contains($__nhIdx, 'href="#bolum"') && str_contains($__nhIdx, 'href="assets/css/site.css"') && str_contains($__nhIdx, 'rel="canonical" href="https://example.test/index.html"'));
$__nhCount2 = $__nhM->invoke($__nhPub, $__nhDir, 'https://example.test');
t('link normalize: idempotent (ikinci gecis 0)', $__nhCount2 === 0 && (string)file_get_contents($__nhDir . '/index.html') === $__nhIdx);
$__nh2 = rtrim(sys_get_temp_dir(), '/') . '/hayos-nh2-' . bin2hex(random_bytes(4));
@mkdir($__nh2 . '/kategori', 0777, true);
file_put_contents($__nh2 . '/hizmetler.html', '<html><body>h</body></html>');
file_put_contents($__nh2 . '/randevu-al.html', '<html><body>r</body></html>');
file_put_contents($__nh2 . '/kategori/icgoru.html', '<html><body>i</body></html>');
file_put_contents($__nh2 . '/index.html', '<!doctype html><html lang="tr"><head><title>t</title></head><body>'
    . '<a href="/randevu-al/">1</a><a href="hizmetler/">2</a><a href="kategori/icgoru/">3</a>'
    . '<a href="/eski-sayfa/">4</a><a href="/eski-zincir">5</a><a href="https://example.test/eski-sayfa/#bolum">6</a>'
    . '<a href="/hedefsiz">7</a><a href="https://external.example/x/">8</a><a href="/">9</a>'
    . '</body></html>');
file_put_contents($__nh2 . '/.redirects.json', json_encode([
    ['from' => '/eski-sayfa/', 'to' => '/hizmetler'],
    ['from' => '/eski-zincir', 'to' => '/eski-sayfa'],
    ['from' => '/hedefsiz', 'to' => '/olmayan-sayfa'],
]));
$__nh2c = $__nhM->invoke($__nhPub, $__nh2, 'https://example.test');
$__nh2h = (string)file_get_contents($__nh2 . '/index.html');
t('link normalize: kuyruk egik + kural + zincir temiz URL olur', $__nh2c === 6 && str_contains($__nh2h, 'href="/randevu-al"') && str_contains($__nh2h, 'href="hizmetler"') && str_contains($__nh2h, 'href="kategori/icgoru"') && str_contains($__nh2h, 'href="/hizmetler"') && str_contains($__nh2h, 'href="https://example.test/hizmetler#bolum"') && !str_contains($__nh2h, 'eski-sayfa') && !str_contains($__nh2h, 'eski-zincir'));
t('link normalize: hedefsiz kural, harici ve kok dokunulmaz', str_contains($__nh2h, 'href="/hedefsiz"') && str_contains($__nh2h, 'href="https://external.example/x/"') && str_contains($__nh2h, 'href="/"'));
foreach (['index.html', 'hizmetler.html', 'randevu-al.html', '.redirects.json'] as $__f) @unlink($__nh2 . '/' . $__f);
@unlink($__nh2 . '/kategori/icgoru.html'); @rmdir($__nh2 . '/kategori'); @rmdir($__nh2);

// Kategori arsivi aciklamasi (kisa "X kategorisindeki yazilar." -> 70-155 araligi)
$__catDescM = new ReflectionMethod('ThemePublisher', 'categoryDescription');
$__catPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__cd1 = (string)$__catDescM->invoke($__catPub, 'Genel', 'Örnek Optik ve Lens', '');
$__cd2 = (string)$__catDescM->invoke($__catPub, str_repeat('K', 60), '', '');
t('kategori aciklamasi: hedef aralikta ve kategori adini icerir', mb_strlen($__cd1) >= 70 && mb_strlen($__cd1) <= 155 && str_contains($__cd1, 'Genel'));
t('kategori aciklamasi: uzun ad da aralikta kalir', mb_strlen($__cd2) >= 70 && mb_strlen($__cd2) <= 155);
$__nhPubSrc = (string)themePublisherSource();
t('link normalize: yayin akisina bagli', str_contains($__nhPubSrc, '$this->normalizeHtmlLinks($releasePath') && str_contains($__nhPubSrc, 'private function normalizeHtmlLinks('));
array_map('unlink', glob($__nhDir . '/kategori/*') ?: []);
array_map('unlink', glob($__nhDir . '/*.html') ?: []);
array_map('unlink', glob($__nhDir . '/assets/css/*') ?: []);
@rmdir($__nhDir . '/kategori'); @rmdir($__nhDir . '/assets/css'); @rmdir($__nhDir . '/assets'); @rmdir($__nhDir);



// --- Cekirdek platform: eklenti yonetimi (manifest, kurulum, ayarlar, yetki) ---
require_once dirname(__DIR__, 2) . '/admin/lib/PluginManager.php';
$__pmGood = [
    'schema_version' => 1, 'slug' => 'ornek', 'name' => 'Ornek Eklenti', 'version' => '1.2.0', 'author' => 'Elif',
    'description' => 'Deneme', 'entry' => 'plugin.php', 'capabilities' => ['hooks', 'settings'],
    'settings' => [
        ['key' => 'api_url', 'type' => 'url', 'label' => 'API Adresi', 'default' => ''],
        ['key' => 'adet', 'type' => 'number', 'label' => 'Adet', 'default' => 3],
        ['key' => 'acik', 'type' => 'toggle', 'label' => 'Acik', 'default' => true],
        ['key' => 'renk', 'type' => 'select', 'label' => 'Renk', 'options' => ['kirmizi', 'mavi'], 'default' => 'kirmizi'],
        ['key' => 'eposta', 'type' => 'email', 'label' => 'E-posta', 'default' => ''],
    ],
];
$__pmN = PluginManager::normalizeManifest('ornek', $__pmGood);
t('eklenti: gecerli manifest normalize edilir', $__pmN['ok'] === true && $__pmN['manifest']['capabilities'] === ['hooks', 'settings'] && count($__pmN['manifest']['settings']) === 5 && $__pmN['manifest']['settings'][1]['default'] === 3);
t('eklenti: slug klasorle uyusmazsa reddedilir', PluginManager::normalizeManifest('baska', $__pmGood)['ok'] === false);
$__pmBad = $__pmGood; $__pmBad['capabilities'] = ['hooks', 'shell.exec'];
t('eklenti: bilinmeyen yetenek reddedilir', PluginManager::normalizeManifest('ornek', $__pmBad)['ok'] === false);
$__pmBad2 = $__pmGood; $__pmBad2['settings'] = [['key' => 'x', 'type' => 'select', 'label' => 'X', 'options' => []]];
t('eklenti: secenekless select reddedilir', PluginManager::normalizeManifest('ornek', $__pmBad2)['ok'] === false);
$__pmBad3 = $__pmGood; $__pmBad3['entry'] = '../evil.php';
t('eklenti: entry yol kacisi reddedilir', PluginManager::normalizeManifest('ornek', $__pmBad3)['ok'] === false);
t('eklenti: slug ve ayar bicimi sabitleri', PluginManager::slugValid('ornek-eklenti') && !PluginManager::slugValid('../kacis') && in_array('hooks', PluginManager::CAPABILITIES, true));

// Hooks yetenek kapisi (DB'siz)
MiniCms\Support\Hooks::reset();
$__hk = 0;
MiniCms\Support\Hooks::setContext('yetkisiz', ['settings']);
MiniCms\Support\Hooks::addAction('zz.hook', function () use (&$__hk) { $__hk += 1; });
MiniCms\Support\Hooks::setContext('yetkili', ['hooks']);
MiniCms\Support\Hooks::addAction('zz.hook', function () use (&$__hk) { $__hk += 10; });
MiniCms\Support\Hooks::doAction('zz.hook');
t('eklenti: hooks yetkisi olmayan dinleyici kaydolmaz', $__hk === 10 && MiniCms\Support\Hooks::contextSlug() === 'yetkili');
MiniCms\Support\Hooks::reset();

try {
    $__pmPdo = isset($__pdo035) ? $__pdo035 : new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    PluginManager::ensure($__pmPdo);
    $__pmPdo->exec("DELETE FROM plugins WHERE slug LIKE 'zztest-%'");
    $__pmBaseDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-plugins-' . bin2hex(random_bytes(4));
    $__pmDir = $__pmBaseDir . '/plugins';
    mkdir($__pmDir, 0777, true);
    $__mk = static function (string $dir, string $slug, array $manifest, string $code) : void {
        mkdir($dir . '/' . $slug, 0777, true);
        file_put_contents($dir . '/' . $slug . '/plugin.json', json_encode($manifest, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/' . $slug . '/plugin.php', $code);
    };
    $__pmBase = ['schema_version' => 1, 'name' => 'Test', 'version' => '1.0.0', 'capabilities' => ['hooks'], 'entry' => 'plugin.php'];
    $__mk($__pmDir, 'zztest-a', $__pmBase + ['slug' => 'zztest-a'], "<?php\nMiniCms\\Support\\Hooks::addAction('zz.test', function (\$v) { \$GLOBALS['zz_plugin_hits'][] = 'a:' . \$v; });\n");
    $__mk($__pmDir, 'zztest-b', ['capabilities' => ['settings']] + $__pmBase + ['slug' => 'zztest-b'], "<?php\nMiniCms\\Support\\Hooks::addAction('zz.test', function (\$v) { \$GLOBALS['zz_plugin_hits'][] = 'b:' . \$v; });\n");
    mkdir($__pmDir . '/zztest-bad', 0777, true);
    file_put_contents($__pmDir . '/zztest-bad/plugin.json', '{bozuk');
    $__pm = new PluginManager($__pmPdo, $__pmDir);
    $__pmN = $__pm->sync();
    $__pmList = [];
    foreach ($__pm->listPlugins() as $__pl) $__pmList[$__pl['slug']] = $__pl;
    t('eklenti: sync diskteki paketleri kaydeder, bozuk manifest hata isaretlenir', $__pmN === 3 && isset($__pmList['zztest-a'], $__pmList['zztest-b'], $__pmList['zztest-bad']) && $__pmList['zztest-bad']['status'] === 'error' && $__pmList['zztest-a']['enabled'] === false);
    $__pm->enable('zztest-a');
    $__pm->enable('zztest-b');
    MiniCms\Support\Hooks::reset();
    MiniCms\Support\Plugins::resetBootCache();
    $GLOBALS['zz_plugin_hits'] = [];
    $__loaded = MiniCms\Support\Plugins::boot($__pmPdo, $__pmBaseDir);
    MiniCms\Support\Hooks::doAction('zz.test', 'x');
    // boot storageDir bekliyor: storageDir.'/plugins' -> ust dizin olarak $__pmDir kullaniliyor
    t('eklenti: boot etkin eklentileri yukler, yetkisiz hooks calismaz', $__loaded === 2 && ($GLOBALS['zz_plugin_hits'] ?? []) === ['a:x']);
    $__pmRowA = $__pm->get('zztest-a');
    t('eklenti: enable sonrasi durum active', $__pmRowA !== null && $__pmRowA['enabled'] === true && $__pmRowA['status'] === 'active');
    // Ayarlar: manifest'e ekle + kaydet
    $__mkSettings = $__pmGood;
    $__mkSettings['slug'] = 'zztest-c';
    $__pmCdir = $__pmDir . '/zztest-c';
    mkdir($__pmCdir, 0777, true);
    file_put_contents($__pmCdir . '/plugin.json', json_encode($__mkSettings, JSON_UNESCAPED_UNICODE));
    file_put_contents($__pmCdir . '/plugin.php', "<?php\n");
    $__pm->sync();
    $__pmSaved = $__pm->saveSettings('zztest-c', ['api_url' => 'https://ornek.com/a', 'adet' => '7', 'acik' => 0, 'renk' => 'mavi', 'eposta' => 'a@b.co', 'bilinmeyen' => 'yok']);
    t('eklenti: ayarlar tipe cevrilir, bilinmeyen anahtar atilir', $__pmSaved === ['api_url' => 'https://ornek.com/a', 'adet' => 7, 'acik' => false, 'renk' => 'mavi', 'eposta' => 'a@b.co'] && $__pm->get('zztest-c')['settings']['adet'] === 7);
    $__pmErr = '';
    try { $__pm->saveSettings('zztest-c', ['eposta' => 'bozuk', 'renk' => 'yesil']); } catch (Throwable $e) { $__pmErr = $e->getMessage(); }
    t('eklenti: gecersiz ayar degeri reddedilir', str_contains($__pmErr, 'eposta') || str_contains($__pmErr, 'renk'));
    // Hata veren eklenti: boot status error yazar
    $__mk($__pmDir, 'zztest-crash', $__pmBase + ['slug' => 'zztest-crash'], "<?php\nthrow new RuntimeException('boom-eklenti');\n");
    $__pm->sync();
    $__pm->enable('zztest-crash');
    MiniCms\Support\Hooks::reset();
    MiniCms\Support\Plugins::resetBootCache();
    MiniCms\Support\Plugins::boot($__pmPdo, $__pmBaseDir);
    $__pmCrash = $__pm->get('zztest-crash');
    t('eklenti: yuklenirken hata veren eklenti error durumuna duser', $__pmCrash !== null && $__pmCrash['status'] === 'error' && str_contains($__pmCrash['error_message'], 'boom-eklenti'));
    $__pm->disable('zztest-a');
    t('eklenti: disable sonrasi enabled false', $__pm->get('zztest-a')['enabled'] === false && $__pm->get('zztest-a')['status'] === 'disabled');
    // ZIP kurulum
    $__zipPath = sys_get_temp_dir() . '/hayos-plg-' . bin2hex(random_bytes(4)) . '.zip';
    $__zip = new ZipArchive();
    $__zip->open($__zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $__zip->addFromString('zztest-zip/plugin.json', json_encode(['schema_version' => 1, 'slug' => 'zztest-zip', 'name' => 'Zip Test', 'version' => '2.0.0', 'capabilities' => ['hooks']], JSON_UNESCAPED_UNICODE));
    $__zip->addFromString('zztest-zip/plugin.php', "<?php\n// zip test\n");
    $__zip->close();
    $__pmInst = $__pm->installZip($__zipPath, 'zztest-zip.zip');
    t('eklenti: ZIP kurulumu klasoru acar, kayit pasif gelir', ($__pmInst['slug'] ?? '') === 'zztest-zip' && $__pmInst['enabled'] === false && is_file($__pmDir . '/zztest-zip/plugin.php'));
    $__pmZipErr = '';
    try { $__pm->installZip($__zipPath, 'zztest-zip.zip'); } catch (Throwable $e) { $__pmZipErr = $e->getMessage(); }
    t('eklenti: ayni slug ikinci kez kurulamaz', str_contains($__pmZipErr, 'zaten kurulu'));
    // Zip Slip
    $__evilZip = sys_get_temp_dir() . '/hayos-plg-evil-' . bin2hex(random_bytes(4)) . '.zip';
    $__z2 = new ZipArchive();
    $__z2->open($__evilZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $__z2->addFromString('../kacis.php', '<?php echo 1;');
    $__z2->addFromString('plugin.json', json_encode(['slug' => 'zztest-evil', 'name' => 'E', 'version' => '1.0.0']));
    $__z2->close();
    $__evilErr = '';
    try { $__pm->installZip($__evilZip, 'evil.zip'); } catch (Throwable $e) { $__evilErr = $e->getMessage(); }
    t('eklenti: Zip Slip paketi reddedilir', str_contains($__evilErr, 'guvensiz') || str_contains($__evilErr, 'plugin.json'));
    $__pm->uninstall('zztest-zip');
    $__pm->uninstall('zztest-crash');
    t('eklenti: uninstall klasoru ve kaydi siler', !is_dir($__pmDir . '/zztest-zip') && $__pm->get('zztest-zip') === null);
    $__pm->sync();
    $__pmMiss = $__pm->get('zztest-a');
    // diskten silinen klasor missing olur
    $__pmPdo->prepare("DELETE FROM plugins WHERE slug LIKE 'zztest-%'")->execute();
    foreach (glob($__pmDir . '/*') ?: [] as $f) { if (is_dir($f)) { array_map('unlink', glob($f . '/*') ?: []); @rmdir($f); } else @unlink($f); }
    @rmdir($__pmDir); @rmdir($__pmBaseDir); @unlink($__zipPath); @unlink($__evilZip);
} catch (Throwable $e) {
    echo 'SKIP eklenti db testleri: ' . $e->getMessage() . "\n";
}

// Eklenti modulu kablolamasi
$__plgFiles = [
    'database/migrations/063_plugins.php', 'admin/lib/PluginManager.php', 'admin/api/plugins.php', 'public/admin/api/plugins.php',
    'src/features/operations/plugins-page.tsx', 'docs/PLUGINS.md',
];
$__plgMissing = array_values(array_filter($__plgFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
t('eklenti: modul dosyalari tam', $__plgMissing === []);
$__modsSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__mlSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__routerSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
$__bootSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/bootstrap.php');
t('eklenti: panel menusu, rota, bootstrap ve lists ayarli', str_contains($__modsSrc, "'plugins' =>") && str_contains($__modsSrc, "Eklentiler") && str_contains($__mlSrc, "'plugins'") && str_contains($__mlSrc, "'plugins' => 'admin'") && str_contains($__routerSrc, "path: 'plugins'") && str_contains($__bootSrc, 'Plugins::boot('));



