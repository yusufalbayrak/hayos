<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Cekirdek platform: imzali guncelleme kanali ---
require_once dirname(__DIR__, 2) . '/admin/lib/UpdateChannel.php';
use MiniCms\Services\UpdateService as US;

t('guncelleme: kanal kurali (stable yalniz stable, beta ikisini de)', US::channelAllows('stable', 'stable') && !US::channelAllows('stable', 'beta') && US::channelAllows('beta', 'stable') && US::channelAllows('beta', 'beta') && !US::channelAllows('gece', 'stable'));
t('guncelleme: beta surum dosya adi ayristirilir', US::parseVersion('hayos-v0.3.0-beta.1.zip') === '0.3.0-beta.1' && US::parseVersion('hayos-v0.2.0.zip') === '0.2.0');

$__ucKp = sodium_crypto_sign_keypair();
$__ucPub = base64_encode(sodium_crypto_sign_publickey($__ucKp));
$__ucSec = base64_encode(sodium_crypto_sign_secretkey($__ucKp));
$__ucRel = ['version' => '0.2.0', 'channel' => 'stable', 'released_at' => '2027-01-15', 'notes' => 'Test surumu', 'zip_url' => 'https://dl.ornek.com/hayos-v0.2.0.zip', 'sha256' => str_repeat('a', 64), 'size' => 1234];
t('guncelleme: gecerli release dogrulanir', US::validateRelease($__ucRel) === null && US::publicKeyValid($__ucPub) && !US::publicKeyValid('bozuk-anahtar'));
$__ucRel['signature'] = US::signRelease($__ucRel, $__ucSec);
t('guncelleme: Ed25519 imza dogrulanir', US::verifyRelease($__ucRel, $__ucPub));
$__ucTamper = $__ucRel; $__ucTamper['sha256'] = str_repeat('b', 64);
$__ucNoSig = $__ucRel; unset($__ucNoSig['signature']);
t('guncelleme: degistirilmis paket veya imzasiz release reddedilir', !US::verifyRelease($__ucTamper, $__ucPub) && !US::verifyRelease($__ucNoSig, $__ucPub) && !US::verifyRelease($__ucRel, base64_encode(random_bytes(32))));
$__ucBad = $__ucRel; $__ucBad['zip_url'] = 'https://dl.ornek.com/hayos-v0.9.9.zip';
$__ucBad2 = $__ucRel; $__ucBad2['zip_url'] = 'http://dl.ornek.com/hayos-v0.2.0.zip';
$__ucBad3 = $__ucRel; $__ucBad3['sha256'] = 'kisa';
$__ucBad4 = $__ucRel; $__ucBad4['version'] = 'x';
t('guncelleme: release alan dogrulamasi (surum uyumu, https, sha)', US::validateRelease($__ucBad) !== null && US::validateRelease($__ucBad2) !== null && US::validateRelease($__ucBad3) !== null && US::validateRelease($__ucBad4) !== null);

$__ucBeta = ['version' => '0.3.0-beta.1', 'channel' => 'beta', 'zip_url' => 'https://dl.ornek.com/hayos-v0.3.0-beta.1.zip', 'sha256' => str_repeat('c', 64)];
$__ucOld = ['version' => '0.1.5', 'channel' => 'stable', 'zip_url' => 'https://dl.ornek.com/hayos-v0.1.5.zip', 'sha256' => str_repeat('d', 64)];
$__ucFeed = ['schema_version' => 1, 'releases' => [$__ucOld, $__ucRel, $__ucBeta, ['version' => '9.9.9', 'channel' => 'stable', 'zip_url' => 'http://kotu/hayos-v9.9.9.zip', 'sha256' => 'x']]];
$__ucPickStable = US::pickRelease($__ucFeed, 'stable', '0.1.0');
$__ucPickBeta = US::pickRelease($__ucFeed, 'beta', '0.1.0');
$__ucPickNone = US::pickRelease($__ucFeed, 'stable', '0.2.0');
t('guncelleme: kanala gore en yeni gecerli surum secilir', ($__ucPickStable['version'] ?? '') === '0.2.0' && ($__ucPickBeta['version'] ?? '') === '0.3.0-beta.1' && $__ucPickNone === null);

try {
    $__ucPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__ucPdo->exec("DELETE FROM settings WHERE k IN ('update_feed_url','update_channel','update_public_key')");
    $__ucStorage = rtrim(sys_get_temp_dir(), '/') . '/hayos-upd-' . bin2hex(random_bytes(4));
    mkdir($__ucStorage, 0777, true);
    $__uc = new UpdateChannel($__ucPdo, $__ucStorage);
    $__ucSaved = $__uc->saveConfig(['feed_url' => 'https://dl.ornek.com/feed.json', 'channel' => 'stable', 'public_key' => $__ucPub]);
    t('guncelleme: kanal ayarlari kaydedilir', $__ucSaved['feed_url'] === 'https://dl.ornek.com/feed.json' && $__ucSaved['channel'] === 'stable' && $__ucSaved['public_key'] === $__ucPub && $__uc->config()['channel'] === 'stable');
    $__ucErr = '';
    try { $__uc->saveConfig(['channel' => 'gece']); } catch (Throwable $e) { $__ucErr = $e->getMessage(); }
    $__ucErr2 = '';
    try { $__uc->saveConfig(['feed_url' => 'http://dl.ornek.com/feed.json']); } catch (Throwable $e) { $__ucErr2 = $e->getMessage(); }
    t('guncelleme: gecersiz kanal veya http feed reddedilir', $__ucErr !== '' && $__ucErr2 !== '');
    $__ucCheck = $__uc->check('0.1.0', $__ucFeed);
    t('guncelleme: imzali feed kontrolu surumu bulur ve onbellege yazar', $__ucCheck['update_available'] === true && $__ucCheck['release']['version'] === '0.2.0' && $__ucCheck['release']['signed'] === true && is_file($__ucStorage . '/updates/check-latest.json') && $__uc->lastCheck()['release']['version'] === '0.2.0');
    $__ucCached = $__uc->verifiedCachedRelease('0.1.0');
    t('guncelleme: onbellekteki imzali surum uygulama oncesi dogrulanir', $__ucCached['version'] === '0.2.0');
    // Kurcalanmis onbellek
    $__ucCacheFile = $__ucStorage . '/updates/check-latest.json';
    $__ucCache = json_decode((string)file_get_contents($__ucCacheFile), true);
    $__ucGoodCache = $__ucCache;
    $__ucCache['release']['sha256'] = str_repeat('e', 64);
    file_put_contents($__ucCacheFile, json_encode($__ucCache));
    $__ucTamperErr = '';
    try { $__uc->verifiedCachedRelease('0.1.0'); } catch (Throwable $e) { $__ucTamperErr = $e->getMessage(); }
    $__ucCache = $__ucGoodCache;
    $__ucCache['release']['signature'] = base64_encode(random_bytes(64));
    file_put_contents($__ucCacheFile, json_encode($__ucCache));
    $__ucTamperErr2 = '';
    try { $__uc->verifiedCachedRelease('0.1.0'); } catch (Throwable $e) { $__ucTamperErr2 = $e->getMessage(); }
    t('guncelleme: kurcalanmis onbellek reddedilir', $__ucTamperErr !== '' && $__ucTamperErr2 !== '');
    file_put_contents($__ucCacheFile, json_encode($__ucGoodCache));
    // Imzasiz feed reddi
    $__ucUnsigned = $__ucFeed; $__ucUnsigned['releases'] = [$__ucOld, array_diff_key($__ucRel, ['signature' => 1])];
    $__ucSigErr = '';
    try { $__uc->check('0.1.0', $__ucUnsigned); } catch (Throwable $e) { $__ucSigErr = $e->getMessage(); }
    t('guncelleme: imzasiz surum reddedilir', str_contains($__ucSigErr, 'imza') || str_contains($__ucSigErr, 'signature'));
    // Acik anahtar yoksa red
    $__uc->saveConfig(['public_key' => '']);
    $__ucKeyErr = '';
    try { $__uc->check('0.1.0', $__ucFeed); } catch (Throwable $e) { $__ucKeyErr = $e->getMessage(); }
    t('guncelleme: acik anahtar yoksa kontrol reddedilir', str_contains($__ucKeyErr, 'acik anahtar'));
    $__uc->appendHistory(['at' => '2027-01-15T10:00:00Z', 'from' => '0.1.0', 'version' => '0.2.0', 'channel' => 'stable', 'steps' => ['downloaded']]);
    t('guncelleme: uygulama gecmisi tutulur', count($__uc->history()) === 1 && $__uc->history()[0]['version'] === '0.2.0');
    $__ucPdo->exec("DELETE FROM settings WHERE k IN ('update_feed_url','update_channel','update_public_key')");
    foreach (glob($__ucStorage . '/*') ?: [] as $f) { is_dir($f) ? array_map('unlink', glob($f . '/*') ?: []) : null; @rmdir($f); is_file($f) ? @unlink($f) : null; }
    @rmdir($__ucStorage . '/updates'); @rmdir($__ucStorage);
} catch (Throwable $e) {
    echo 'SKIP guncelleme db testleri: ' . $e->getMessage() . "\n";
}

$__ucFiles = ['admin/lib/UpdateChannel.php', 'admin/api/update_channel.php', 'public/admin/api/update_channel.php', 'scripts/update-feed-sign.php', 'docs/UPDATES.md', 'admin/api/update_apply.php'];
$__ucMissing = array_values(array_filter($__ucFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__ucSys = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/system-page.tsx');
t('guncelleme: kanal modulu dosyalari ve panel karti tam', $__ucMissing === [] && str_contains($__ucSys, 'ChannelUpdateCard') && str_contains($__ucSys, 'update_channel.php'));



// --- Cekirdek platform: entegrasyon kasasi ---
require_once dirname(__DIR__, 2) . '/admin/lib/IntegrationVault.php';
$__ivProv = IntegrationVault::providers();
t('entegrasyon: saglayici kayit defteri tam (SEO, analitik, altyapi, iletisim)', count($__ivProv) >= 9 && isset($__ivProv['indexnow'], $__ivProv['google_search_console'], $__ivProv['google_analytics'], $__ivProv['cloudflare'], $__ivProv['smtp'], $__ivProv['resend'], $__ivProv['telegram'], $__ivProv['whatsapp']));
$__ivFieldsOk = true;
foreach ($__ivProv as $pr) foreach (($pr['fields'] ?? []) as $f) if (!isset($f['key'], $f['label'], $f['type'])) $__ivFieldsOk = false;
t('entegrasyon: her saglayici alan semasi tanimli', $__ivFieldsOk);

try {
    $__ivPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    IntegrationVault::ensure($__ivPdo);
    $__ivPdo->exec("DELETE FROM integrations WHERE provider IN ('indexnow','google_analytics','google_search_console')");
    $__ivStorage = rtrim(sys_get_temp_dir(), '/') . '/hayos-iv-' . bin2hex(random_bytes(4));
    mkdir($__ivStorage, 0777, true);
    $__iv = new IntegrationVault($__ivPdo, $__ivStorage);
    $__ivEnc = $__iv->encryptCredentials(['api_key' => 'gizli-anahtar-123']);
    t('entegrasyon: kimlik bilgileri sifrelenir, duz metin sizmaz', !str_contains($__ivEnc, 'gizli-anahtar') && $__iv->decryptCredentials($__ivEnc) === ['api_key' => 'gizli-anahtar-123'] && is_file($__ivStorage . '/integrations/.key'));
    $__ivTamper = base64_encode(substr(base64_decode($__ivEnc, true), 0, -2) . 'xx');
    t('entegrasyon: kurcalanmis sifreli veri cozulmez', $__iv->decryptCredentials($__ivTamper) === []);
    $__ivErr = '';
    try { $__iv->save('bilinmeyen-saglayici', []); } catch (Throwable $e) { $__ivErr = $e->getMessage(); }
    $__ivErr2 = '';
    try { $__iv->save('indexnow', []); } catch (Throwable $e) { $__ivErr2 = $e->getMessage(); }
    t('entegrasyon: bilinmeyen saglayici ve eksik zorunlu alan reddedilir', str_contains($__ivErr, 'Bilinmeyen') && str_contains($__ivErr2, 'API anahtari'));
    $__ivSaved = $__iv->save('indexnow', ['api_key' => 'test-indexnow-key-1234']);
    $__ivRow = null;
    foreach ($__iv->listProviders() as $item) if ($item['provider'] === 'indexnow') $__ivRow = $item;
    $__ivField = $__ivRow['fields'][0] ?? [];
    t('entegrasyon: kayit sonrasi liste sir degeri gizler, set bayragi verir', $__ivSaved['configured'] === true && $__ivSaved['status'] === 'configured' && ($__ivRow['fields'][0]['set'] ?? false) === true && ($__ivField['value'] ?? 'X') === '');
    $__iv->save('indexnow', ['api_key' => '']);
    t('entegrasyon: bos birakilan sir alani mevcut degeri korur', ($__iv->getCredentials('indexnow')['api_key'] ?? '') === 'test-indexnow-key-1234');
    $__iv->save('google_analytics', ['measurement_id' => 'G-ABC', 'api_secret' => '1234567890']);
    $__ivTestFail = $__iv->test('google_analytics');
    $__ivRowGa = null;
    foreach ($__iv->listProviders() as $item) if ($item['provider'] === 'google_analytics') $__ivRowGa = $item;
    t('entegrasyon: gecersiz bilgi testi error durumuna duser', $__ivTestFail['ok'] === false && $__ivTestFail['status'] === 'error' && $__ivRowGa['status'] === 'error' && str_contains($__ivRowGa['last_error'], 'Olcum kimligi'));
    $__iv->save('google_analytics', ['measurement_id' => 'G-ABCDE', 'api_secret' => '1234567890']);
    $__ivTestOk = $__iv->test('google_analytics');
    t('entegrasyon: gecerli bilgi testi verified yapar', $__ivTestOk['ok'] === true && $__ivTestOk['status'] === 'verified');
    $__iv->save('google_search_console', ['service_account_json' => '{"type":"x"}', 'property' => 'sc-domain:ornek.com']);
    $__ivTestGsc = $__iv->test('google_search_console');
    t('entegrasyon: GSC servis hesabi dogrulamasi calisir', $__ivTestGsc['ok'] === false && str_contains($__ivTestGsc['message'], 'JSON'));
    $__ivDel = $__iv->delete('indexnow');
    $__ivAfter = null;
    foreach ($__iv->listProviders() as $item) if ($item['provider'] === 'indexnow') $__ivAfter = $item;
    t('entegrasyon: silme kaydi ve bilgileri kaldirir', $__ivDel === true && $__ivAfter['configured'] === false && $__iv->getCredentials('indexnow') === []);
    $__ivPdo->exec("DELETE FROM integrations WHERE provider IN ('indexnow','google_analytics','google_search_console')");
    $__ivDelTree = static function (string $d): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $GLOBALS['__ivDelTreeTmp'] = $p : @unlink($p); }
    };
    foreach ([$__ivStorage . '/integrations/.key', $__ivStorage . '/integrations'] as $pth) { is_file($pth) ? @unlink($pth) : null; }
    @rmdir($__ivStorage . '/integrations'); @rmdir($__ivStorage);
} catch (Throwable $e) {
    echo 'SKIP entegrasyon db testleri: ' . $e->getMessage() . "\n";
}

$__ivFiles = ['database/migrations/064_integrations.php', 'admin/lib/IntegrationVault.php', 'admin/api/integrations.php', 'public/admin/api/integrations.php', 'src/features/operations/integrations-page.tsx'];
$__ivMissing = array_values(array_filter($__ivFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__ivMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__ivMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__ivRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('entegrasyon: modul dosyalari, menu, rota ve yetki ayarli', $__ivMissing === [] && str_contains($__ivMods, "'integrations' =>") && str_contains($__ivMods, 'Entegrasyonlar') && str_contains($__ivMl, "'integrations'") && str_contains($__ivMl, "'integrations' => 'admin'") && str_contains($__ivRouter, "path: 'integrations'"));



// --- SEO motoru: icerik + ic baglanti denetimi ---
require_once dirname(__DIR__, 2) . '/admin/lib/SeoAudit.php';
$__saDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-seo-' . bin2hex(random_bytes(4));
mkdir($__saDir . '/assets', 0777, true);
$__saGoodDesc = str_repeat('Kaliteli boya ve yüzey kaplama çözümleri ile uzman ekibimiz yanınızda oluyor. ', 2);
$__saWords = static fn(string $seed, int $n): string => trim(str_repeat($seed . ' ', $n));
$__saPage = static function (string $title, string $desc, string $body, string $head = '', string $bodyExtra = ''): string {
    return '<!doctype html><html lang="tr"><head><meta charset="utf-8">'
        . '<title>' . $title . '</title>'
        . ($desc !== '' ? '<meta name="description" content="' . htmlspecialchars($desc, ENT_QUOTES) . '">' : '')
        . $head . '</head><body>' . $body . $bodyExtra . '</body></html>';
};
$__saCanon = static fn(string $path): string => '<link rel="canonical" href="https://ornek.test' . $path . '">';
file_put_contents($__saDir . '/index.html', $__saPage(
    'Kurumsal Boya Hizmetleri ve Yüzey Çözümleri | Test',
    $__saGoodDesc,
    '<h1>Ana Başlık</h1><p>' . $__saWords('kurumsal boya hizmetleri kalite süreç yüzey kaplama', 60) . '</p><img src="/assets/a.webp" alt="Boya örneği">',
    $__saCanon('/'),
    '<a href="/sayfa-a">A sayfası</a> <a href="sayfa-b.html">B sayfası</a> <a href="/yok-boyle-sayfa">Kırık</a> <a href="/assets/style.css">CSS</a> <a href="https://external.example/x">Dış</a>'
));
file_put_contents($__saDir . '/sayfa-a.html', $__saPage(
    'Sayfa A: Uzman Rehberi ve Bilgi Notları Burada',
    $__saGoodDesc,
    '<h1>Sayfa A</h1><p>' . $__saWords('uzman rehberi bilgi notları uygulama', 70) . ' danışmanlık eğitimi kurumsal tanıtım </p>',
    $__saCanon('/sayfa-a'),
    '<a href="/sayfa-b.html">B sayfası</a>'
));
file_put_contents($__saDir . '/sayfa-b.html', $__saPage(
    'Kurumsal Boya Hizmetleri ve Yüzey Çözümleri | Test',
    $__saGoodDesc,
    '<h1>Sayfa B</h1><p>' . $__saWords('boya hizmetleri yüzey çözümleri uygulama', 70) . '</p>',
    $__saCanon('/sayfa-b')
));
file_put_contents($__saDir . '/tanitim-c.html', $__saPage(
    'Tanıtım ve Kurumsal Danışmanlık Eğitimi | Test',
    '',
    '<h1>Tanıtım</h1><p>kısa tanıtım metni kurumsal danışmanlık eğitimi</p>',
    '',
    '<img src="/assets/b.webp">'
));
file_put_contents($__saDir . '/404.html', $__saPage('Sayfa bulunamadı | Test', $__saGoodDesc, '<h1>404</h1><p>' . $__saWords('arama sayfasi bulunamadi', 60) . '</p>'));
file_put_contents($__saDir . '/partial.html', '<div>tema parçası</div>');
file_put_contents($__saDir . '/assets/style.css', 'body{}');
$__saRep = SeoAudit::run($__saDir, 'https://ornek.test');
$__saSum = $__saRep['summary'];
$__saByPath = [];
foreach ($__saRep['pages'] as $pg) $__saByPath[$pg['path']] = $pg;
t('seo denetimi: sayfalar ve sayfa puani hesaplanir', $__saSum['pages'] === 5 && $__saSum['score'] >= 0 && $__saSum['score'] <= 100 && in_array($__saSum['grade'], ['A', 'B', 'C', 'D'], true) && isset($__saByPath['/'], $__saByPath['/tanitim-c']) && !isset($__saByPath['/partial']));
t('seo denetimi: yetim ve erisilemez sayfa tespit edilir', $__saSum['orphans'] === 1 && in_array('orphan', $__saByPath['/tanitim-c']['issues'], true) && in_array('unreachable', $__saByPath['/tanitim-c']['issues'], true) && $__saSum['broken_internal_links'] === 1);
t('seo denetimi: eksik meta, ince icerik, alt metni, canonical tespit edilir', in_array('desc_missing', $__saByPath['/tanitim-c']['issues'], true) && in_array('thin_content', $__saByPath['/tanitim-c']['issues'], true) && in_array('img_alt', $__saByPath['/tanitim-c']['issues'], true) && in_array('canonical_missing', $__saByPath['/tanitim-c']['issues'], true) && $__saSum['missing_meta'] === 1);
t('seo denetimi: yinelenen baslik tespit edilir', in_array('duplicate_title', $__saByPath['/']['issues'], true) && in_array('duplicate_title', $__saByPath['/sayfa-b']['issues'], true));
t('seo denetimi: baglanti derinligi BFS ile hesaplanir', $__saByPath['/']['depth'] === 0 && $__saByPath['/sayfa-a']['depth'] === 1 && $__saByPath['/sayfa-b']['depth'] === 1 && $__saByPath['/tanitim-c']['depth'] === null && $__saByPath['/sayfa-a']['inbound'] === 1 && $__saByPath['/sayfa-b']['inbound'] === 2);
$__saSug = null;
foreach ($__saRep['suggestions'] as $sg) if ($sg['to'] === '/tanitim-c' && $sg['from'] === '/sayfa-a') $__saSug = $sg;
t('seo denetimi: yetim sayfa icin ic link onerisi uretilir', $__saSug !== null && $__saSug['score'] >= 2 && str_contains($__saSug['reason'], 'Ortak anahtar kelime'));
t('seo denetimi: sayfa listesi en dusuk puandan sirali ve etiketler var', $__saRep['pages'][0]['score'] <= $__saRep['pages'][count($__saRep['pages']) - 1]['score'] && isset($__saRep['issue_labels']['title_missing'], $__saRep['issue_labels']['orphan']));
$__saStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-seo-out-' . bin2hex(random_bytes(4));
$__saFile = SeoAudit::save($__saRep, $__saStore);
$__saLoad = SeoAudit::load($__saStore);
t('seo denetimi: rapor diske yazilir ve geri okunur', is_file($__saFile) && is_array($__saLoad) && $__saLoad['summary']['score'] === $__saSum['score']);
$__saErr = '';
try { SeoAudit::run($__saDir . '/yok-boyle-dizin'); } catch (Throwable $e) { $__saErr = $e->getMessage(); }
t('seo denetimi: yayin yoksa acik hata verir', str_contains($__saErr, 'Published site'));
foreach (glob($__saDir . '/*') ?: [] as $f) { is_dir($f) ? array_map('unlink', glob($f . '/*') ?: []) : @unlink($f); }
@rmdir($__saDir . '/assets'); @rmdir($__saDir); @unlink($__saFile); @rmdir($__saStore . '/seo'); @rmdir($__saStore);

$__saFiles = ['admin/lib/SeoAudit.php', 'admin/api/seo_audit.php', 'public/admin/api/seo_audit.php', 'src/features/operations/seo-audit-page.tsx', 'docs/SEO_AUDIT.md'];
$__saMissing = array_values(array_filter($__saFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__saMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__saMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__saRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('seo denetimi: modul dosyalari, menu, rota ve yetki ayarli', $__saMissing === [] && str_contains($__saMods, "'seo_denetimi' =>") && str_contains($__saMods, 'SEO Denetimi') && str_contains($__saMl, "'seo_denetimi'") && str_contains($__saRouter, "path: 'seo-denetimi'"));



// --- SEO skor esigi + GSC/Bing/Yandex indeks takibi ---
$__thrRep = ['summary' => ['score' => 78]];
$__thrOff = SeoAudit::thresholdCheck($__thrRep, 0);
$__thrPass = SeoAudit::thresholdCheck($__thrRep, 78);
$__thrFail = SeoAudit::thresholdCheck($__thrRep, 80);
t('seo esik: skor esigi karsilastirmasi', $__thrOff['enabled'] === false && $__thrOff['passed'] === true && $__thrPass['passed'] === true && $__thrFail['passed'] === false && $__thrFail['enabled'] === true && SeoAudit::thresholdCheck($__thrRep, 150)['min'] === 100);
$__thrDefaults = (string)file_get_contents(dirname(__DIR__, 2) . '/config/defaults.php');
$__thrSave = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
$__thrPub = (string)themePublisherSource();
$__thrUi = (string)settingsPageSource();
t('seo esik: ayar, dogrulama, yayin kapisi ve panel alani bagli', str_contains($__thrDefaults, "'seo_score_min' => '0'") && str_contains($__thrSave, "'seo_score_min'") && str_contains($__thrSave, 'SEO score threshold') && str_contains($__thrPub, 'SeoAudit::thresholdCheck') && str_contains($__thrPub, 'SEO score threshold') && str_contains($__thrUi, "seo_score_min"));

require_once dirname(__DIR__, 2) . '/admin/lib/BingClient.php';
require_once dirname(__DIR__, 2) . '/admin/lib/YandexClient.php';
require_once dirname(__DIR__, 2) . '/admin/lib/SeoIndex.php';
$__ixStorage = rtrim(sys_get_temp_dir(), '/') . '/hayos-ix-' . bin2hex(random_bytes(4));
mkdir($__ixStorage, 0777, true);
$__mockBing = static function (string $method, string $url, array $headers, string $body): array {
    if (str_contains($url, 'GetCrawlStats')) {
        return ['status' => 200, 'body' => json_encode(['d' => [
            ['Date' => '/Date(1700000000000-0700)/', 'InIndex' => 30, 'CrawledPages' => 100, 'CrawlErrorsTotal' => 5],
            ['Date' => '/Date(1700604800000-0700)/', 'InIndex' => 42, 'CrawledPages' => 150, 'CrawlErrorsTotal' => 2],
        ]])];
    }
    if (str_contains($url, 'GetQueryStats')) {
        return ['status' => 200, 'body' => json_encode(['d' => [
            ['Query' => 'toz boya', 'Clicks' => 2, 'Impressions' => 50, 'AvgImpressionPosition' => 5],
            ['Query' => 'boya', 'Clicks' => 4, 'Impressions' => 80, 'AvgImpressionPosition' => 3],
            ['Query' => 'boya', 'Clicks' => 1, 'Impressions' => 20, 'AvgImpressionPosition' => 4],
        ]])];
    }
    if (str_contains($url, 'GetUrlSubmissionQuota')) return ['status' => 200, 'body' => json_encode(['d' => ['DailyQuota' => 10, 'MonthlyQuota' => 100]])];
    return ['status' => 404, 'body' => '{}'];
};
$__bingRes = BingClient::fetch($__ixStorage, 'ornek.com', 'abcdefghijklmnop1234', $__mockBing);
$__bingRep = $__bingRes['report'] ?? [];
$__bingFirstQ = $__bingRep['top_queries'][0] ?? [];
t('indeks: Bing istemcisi crawl/query/kota verisini isler', !empty($__bingRes['ok']) && ($__bingRep['in_index'] ?? -1) === 42 && ($__bingRep['crawled_pages'] ?? -1) === 150 && ($__bingRep['totals']['clicks'] ?? -1) === 7 && ($__bingRep['totals']['impressions'] ?? -1) === 150 && ($__bingRep['quota']['daily'] ?? -1) === 10 && ($__bingFirstQ['query'] ?? '') === 'boya' && ($__bingFirstQ['clicks'] ?? -1) === 5 && is_file($__ixStorage . '/seo/bing-latest.json') && (BingClient::loadReport($__ixStorage)['in_index'] ?? -1) === 42);
t('indeks: Bing gecersiz anahtar reddedilir', (BingClient::fetch($__ixStorage, 'ornek.com', 'kisa', $__mockBing)['error'] ?? '') === 'bad_key');

$__mockYandex = static function (string $method, string $url, array $headers, string $body): array {
    if (str_ends_with($url, '/user/')) return ['status' => 200, 'body' => json_encode(['user_id' => 12345])];
    if (str_contains($url, '/hosts/') && !str_contains($url, '/indexing/') && !str_contains($url, '/search-urls/')) {
        return ['status' => 200, 'body' => json_encode(['hosts' => [['host_id' => 'https:ornek.com:443', 'ascii_host_url' => 'https:ornek.com:443', 'verified' => true]]])];
    }
    if (str_contains($url, '/search-urls/in-search/history/')) {
        return ['status' => 200, 'body' => json_encode(['history' => [['date' => '2027-01-01T00:00:00+03:00', 'value' => 100], ['date' => '2027-01-15T00:00:00+03:00', 'value' => 160]]])];
    }
    if (str_contains($url, '/indexing/history/')) {
        return ['status' => 200, 'body' => json_encode(['indicators' => ['HTTP_2XX' => [['date' => '2027-01-15', 'value' => 140]], 'HTTP_4XX' => [['date' => '2027-01-15', 'value' => 3]]]])];
    }
    return ['status' => 404, 'body' => '{}'];
};
$__yxRes = YandexClient::fetch($__ixStorage, ['token' => str_repeat('y', 28)], 'ornek.com', $__mockYandex);
$__yxRep = $__yxRes['report'] ?? [];
t('indeks: Yandex istemcisi host kesfi + aramada/indeksleme verisi', !empty($__yxRes['ok']) && ($__yxRep['user_id'] ?? '') === '12345' && ($__yxRep['host_id'] ?? '') === 'https:ornek.com:443' && ($__yxRep['in_search'] ?? -1) === 160 && ($__yxRep['indexing']['HTTP_2XX'] ?? -1) === 140 && is_file($__ixStorage . '/seo/yandex-latest.json') && (YandexClient::loadReport($__ixStorage)['in_search'] ?? -1) === 160);
t('indeks: Yandex gecersiz token reddedilir', (YandexClient::fetch($__ixStorage, ['token' => 'kisa'], 'ornek.com', $__mockYandex)['error'] ?? '') === 'bad_token');
$__mockYandexNL = static function (string $method, string $url, array $headers, string $body): array {
    if (str_ends_with($url, '/hosts/https%3Aornek.com%3A443/')) {
        return ['status' => 200, 'body' => json_encode(['host_id' => 'https:ornek.com:443', 'verified' => true, 'host_data_status' => 'NOT_LOADED'])];
    }
    return ['status' => 404, 'body' => '{}'];
};
$__yxNL = YandexClient::fetch($__ixStorage, ['token' => str_repeat('y', 28), 'user_id' => '12345', 'host_id' => 'https:ornek.com:443'], 'ornek.com', $__mockYandexNL);
t('indeks: Yandex NOT_LOADED durumu ayri hata ve aciklayici mesaj doner', ($__yxNL['error'] ?? '') === 'host_not_loaded' && str_contains((string)($__yxNL['message'] ?? ''), 'NOT_LOADED') && empty($__yxNL['ok']));

require_once dirname(__DIR__, 2) . '/admin/lib/Ga4Client.php';
$__gaDir = $__ixStorage . '/ga4vault';
mkdir($__gaDir . '/ga4', 0777, true);
file_put_contents($__gaDir . '/ga4/token.json', json_encode(['token' => 'tok', 'exp' => time() + 3600, 'scope' => Ga4Client::SCOPE]));
$__gaCred = ['type' => 'service_account', 'client_email' => 'test@example.com', 'private_key' => "-----BEGIN PRIVATE KEY-----\nFAKE\n-----END PRIVATE KEY-----\n", 'token_uri' => 'https://oauth2.googleapis.com/token'];
$__mockGa4 = static function (string $method, string $url, array $headers, string $body): array {
    if (!str_contains($url, '/properties/392817537:runReport')) return ['status' => 404, 'body' => '{}'];
    $b = json_decode($body, true);
    $dims = array_column($b['dimensions'] ?? [], 'name');
    if (in_array('pagePath', $dims, true)) return ['status' => 200, 'body' => json_encode(['rows' => [['dimensionValues' => [['value' => '/urun']], 'metricValues' => [['value' => '12']]]]])];
    if (in_array('sessionDefaultChannelGroup', $dims, true)) return ['status' => 200, 'body' => json_encode(['rows' => [['dimensionValues' => [['value' => 'Organic Search']], 'metricValues' => [['value' => '8']]]]])];
    return ['status' => 200, 'body' => json_encode(['rows' => [['metricValues' => [['value' => '9'], ['value' => '12'], ['value' => '20']]]]])];
};
$__gaRes = Ga4Client::fetch($__gaDir, '392817537', $__gaCred, 28, $__mockGa4);
t('GA4 istemcisi: toplamlar, en iyi sayfa/kanal ve rapor dosyasi', !empty($__gaRes['ok']) && ($__gaRes['report']['totals']['active_users'] ?? -1) === 9 && ($__gaRes['report']['totals']['sessions'] ?? -1) === 12 && ($__gaRes['report']['totals']['page_views'] ?? -1) === 20 && ($__gaRes['report']['top_pages'][0]['path'] ?? '') === '/urun' && ($__gaRes['report']['top_channels'][0]['channel'] ?? '') === 'Organic Search' && (Ga4Client::loadReport($__gaDir)['totals']['active_users'] ?? -1) === 9);
t('GA4 istemcisi: gecersiz property ID reddedilir', (Ga4Client::fetch($__gaDir, 'abc', $__gaCred, 28, $__mockGa4)['error'] ?? '') === 'bad_property');

$__mockGscIx = static function (string $method, string $url, array $headers, string $body) use ($__ixStorage): array {
    if (str_contains($url, 'oauth2.googleapis.com/token')) return ['status' => 200, 'body' => json_encode(['access_token' => 'tok', 'expires_in' => 3600])];
    if (str_contains($url, '/sitemaps')) {
        return ['status' => 200, 'body' => json_encode(['sitemap' => [['path' => 'https://ornek.com/sitemap.xml', 'contents' => [['type' => 'web', 'submitted' => 20, 'indexed' => 15]]]]])];
    }
    if (str_contains($url, 'searchAnalytics/query')) {
        $bodyJ = json_decode($body, true);
        if (!empty($bodyJ['dimensions'])) return ['status' => 200, 'body' => json_encode(['rows' => [['keys' => ['boya'], 'clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 4]]])];
        return ['status' => 200, 'body' => json_encode(['rows' => [['clicks' => 10, 'impressions' => 100, 'ctr' => 0.1, 'position' => 4]]])];
    }
    return ['status' => 404, 'body' => '{}'];
};
$__gscIxDir = $__ixStorage . '/gscvault';
mkdir($__gscIxDir, 0777, true);
$__gscIx = GscClient::fetchWithCredential($__gscIxDir, 'ornek.com', 'https://ornek.com/', $__gscCred, 28, $__mockGscIx, true);
t('indeks: GSC sitemap indeks sayilari rapora eklenir', !empty($__gscIx['ok']) && ($__gscIx['report']['index']['submitted'] ?? -1) === 20 && ($__gscIx['report']['index']['indexed'] ?? -1) === 15 && ($__gscIx['report']['totals']['clicks'] ?? -1) === 10);

try {
    $__ixPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__ixPdo->exec("DELETE FROM integrations WHERE provider IN ('google_search_console','bing_webmaster','yandex_webmaster')");
    $__ixVault = new IntegrationVault($__ixPdo, $__ixStorage);
    $__ixVault->save('bing_webmaster', ['api_key' => 'abcdefghijklmnop1234', 'site_url' => 'https://ornek.com/']);
    $__ixVault->save('yandex_webmaster', ['token' => str_repeat('y', 28), 'user_id' => '12345', 'host_id' => 'https:ornek.com:443']);
    $__ixTracker = new SeoIndex($__ixPdo, $__ixStorage, 'https://ornek.com');
    $__ixCfg = $__ixTracker->configured();
    $__mockAll = static function (string $method, string $url, array $headers, string $body) use ($__mockBing, $__mockYandex): array {
        if (str_contains($url, 'bing.com')) return $__mockBing($method, $url, $headers, $body);
        return $__mockYandex($method, $url, $headers, $body);
    };
    $__ixRep = $__ixTracker->run($__mockAll);
    $__ixProv = $__ixRep['providers'] ?? [];
    t('indeks: birlesik rapor GSC/Bing/Yandex durumlarini toplar', ($__ixCfg['bing'] ?? false) === true && ($__ixCfg['yandex'] ?? false) === true && ($__ixCfg['gsc'] ?? true) === false && ($__ixProv['bing']['ok'] ?? false) === true && ($__ixProv['bing']['in_index'] ?? -1) === 42 && ($__ixProv['yandex']['ok'] ?? false) === true && ($__ixProv['yandex']['in_search'] ?? -1) === 160 && ($__ixProv['google_search_console']['configured'] ?? true) === false && is_file($__ixStorage . '/seo/index-latest.json') && (SeoIndex::load($__ixStorage)['providers']['bing']['in_index'] ?? -1) === 42);
    $__ixPdo->exec("DELETE FROM integrations WHERE provider IN ('google_search_console','bing_webmaster','yandex_webmaster')");
    $__ixClear = static function (string $d) use (&$__ixClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__ixClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__ixClear($__ixStorage);
} catch (Throwable $e) {
    echo 'SKIP indeks db testleri: ' . $e->getMessage() . "\n";
}

$__ixVaultProv = IntegrationVault::providers();
t('indeks: Yandex Webmaster saglayicisi kasada tanimli', isset($__ixVaultProv['yandex_webmaster']) && count($__ixVaultProv['yandex_webmaster']['fields'] ?? []) === 3);
$__ixFiles = ['admin/lib/BingClient.php', 'admin/lib/YandexClient.php', 'admin/lib/SeoIndex.php', 'admin/api/seo_index.php', 'public/admin/api/seo_index.php', 'src/features/operations/seo-index-page.tsx'];
$__ixMissing = array_values(array_filter($__ixFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__ixMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__ixMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__ixRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('indeks: modul dosyalari, menu, rota ve yetki ayarli', $__ixMissing === [] && str_contains($__ixMods, "'seo_indeks' =>") && str_contains($__ixMods, 'İndeks Takibi') && str_contains($__ixMl, "'seo_indeks'") && str_contains($__ixMl, "'seo_indeks' => 'admin'") && str_contains($__ixRouter, "path: 'seo-indeks'"));




// --- IndexPolicy: yardımcı sayfalar ve ince arşivler noindex ------------------
require_once dirname(__DIR__, 2) . '/admin/lib/IndexPolicy.php';
t('index policy: yardimci sluglar noindex', IndexPolicy::isUtilitySlug('sepet') && IndexPolicy::isUtilitySlug('odeme') && IndexPolicy::isUtilitySlug('hesabim') && IndexPolicy::isUtilitySlug('istek-listesi') && IndexPolicy::isUtilitySlug('teklif-al') && IndexPolicy::isUtilitySlug('404-hata-sayfasi') && IndexPolicy::isUtilitySlug('blog/arama'));
t('index policy: icerik sayfalari indexli kalir', !IndexPolicy::isUtilitySlug('hakkimizda') && !IndexPolicy::isUtilitySlug('hizmetlerimiz') && !IndexPolicy::isUtilitySlug('e-ticaret-ajansi') && !IndexPolicy::isUtilitySlug('iletisim'));
t('index policy: sayfa kurali (no_index, checkout, 404 basligi)', IndexPolicy::autoNoindexPage(['slug' => 'x', 'title' => 'X', 'no_index' => 1]) && IndexPolicy::autoNoindexPage(['slug' => 'x', 'title' => 'X', 'purpose' => 'checkout']) && IndexPolicy::autoNoindexPage(['slug' => 'x', 'title' => '404 Hata Sayfası']) && !IndexPolicy::autoNoindexPage(['slug' => 'hakkimizda', 'title' => 'Hakkımızda', 'purpose' => 'normal', 'no_index' => 0]));
t('index policy: ince arsiv esigi (2 yazidan az)', IndexPolicy::isThinArchive(0) && IndexPolicy::isThinArchive(1) && !IndexPolicy::isThinArchive(2));

// --- SEO denetimi: noindex sayfa icerik cezasi almaz, puan ortalamasina girmez
$__niDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-noindex-' . bin2hex(random_bytes(4));
mkdir($__niDir, 0777, true);
$__niDesc = str_repeat('Kurumsal hizmetler ve uzman çözümler için bize ulaşabilirsiniz. ', 2);
$__niWords = trim(str_repeat('kaliteli hizmet uzman cozum rehber bilgi ', 330));
file_put_contents($__niDir . '/index.html', '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Hizmetler ve Uzman Çözümler | Test</title><meta name="description" content="' . htmlspecialchars($__niDesc, ENT_QUOTES) . '"><link rel="canonical" href="https://ornek.test/"></head><body><h1>Ana</h1><p>' . $__niWords . '</p><a href="/sepet">Sepet</a></body></html>');
file_put_contents($__niDir . '/sepet.html', '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Sepet</title><meta name="robots" content="noindex, follow"></head><body><h1>Sepet</h1><p>Sepetiniz boş.</p></body></html>');
require_once dirname(__DIR__, 2) . '/admin/lib/SeoAudit.php';
$__niRep = SeoAudit::run($__niDir, 'https://ornek.test');
$__niIdx = null; $__niSepet = null;
foreach ($__niRep['pages'] as $p) { if ($p['path'] === '/') $__niIdx = $p; if ($p['path'] === '/sepet') $__niSepet = $p; }
t('seo denetimi: noindex sayfada ince/baslik/aciklama sorunu uretilmez', $__niSepet !== null && in_array('noindex', $__niSepet['issues'], true) && !in_array('thin_content', $__niSepet['issues'], true) && !in_array('title_length', $__niSepet['issues'], true) && !in_array('desc_missing', $__niSepet['issues'], true) && ($__niRep['summary']['issues']['thin_content'] ?? 0) === 0 && ($__niRep['summary']['issues']['title_length'] ?? 0) === 0);
t('seo denetimi: noindex sayfa site puanina girmez', $__niIdx !== null && $__niRep['summary']['score'] === $__niIdx['score'] && !in_array('thin_content', $__niIdx['issues'], true));
foreach (glob($__niDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($__niDir);

// --- İçerik brifi (ContentBrief): ince/düşük puanlı sayfalar için taslak -----
require_once dirname(__DIR__, 2) . '/admin/lib/ContentBrief.php';
$__cbP = static function (string $path, string $title, int $words, int $score, array $issues, array $kw, string $text): array {
    return ['path' => $path, 'file' => ltrim($path, '/') . '.html', 'title' => $title, 'words' => $words, 'score' => $score,
        'issues' => $issues, 'keywords' => $kw, 'text_lc' => $text, 'inbound' => 0, 'outbound' => 0, 'depth' => 1, 'is_error' => false, 'h1' => 1];
};
$__cbPages = [
    $__cbP('/e-ticaret-danismanligi', 'E-Ticaret Danışmanlığı - Marka', 120, 55, ['thin_content', 'orphan'], ['ticaret', 'danismanligi', 'marka'], 'e-ticaret danismanligi magaza kurulumu'),
    $__cbP('/magaza-kurulumu', 'Mağaza Kurulumu Rehberi - Marka', 320, 88, [], ['magaza', 'kurulumu', 'rehberi', 'marka'], 'e-ticaret danismanligi ve magaza kurulumu rehberi'),
    $__cbP('/kurumsal-web', 'Kurumsal Web Sitesi - Marka', 280, 86, [], ['kurumsal', 'web', 'sitesi', 'marka'], 'kurumsal web sitesi tasarimi'),
    $__cbP('/hizmetler', 'Hizmetler - Marka', 400, 92, [], ['hizmetler', 'marka'], 'hizmetlerimiz ve cozumler'),
    $__cbP('/sepet', 'Sepet - Marka', 20, 40, ['thin_content', 'noindex'], ['sepet', 'marka'], 'sepet bos'),
    $__cbP('/404', '404 - Marka', 30, 0, ['thin_content'], ['404', 'marka'], 'sayfa yok'),
    $__cbP('/notlar-3', 'Blog - Sayfa 3 - Marka', 40, 60, ['thin_content'], ['blog', 'marka'], 'yazi listesi'),
    $__cbP('/kategori/seo', 'SEO - Marka', 45, 80, ['thin_content'], ['seo', 'marka'], 'seo yazilari'),
    $__cbP('/iletisim', 'İletişim - Marka', 50, 70, ['thin_content'], ['iletisim', 'marka'], 'iletisim bilgileri burada'),
    $__cbP('/gizlilik', 'Gizlilik - Marka', 55, 90, ['thin_content'], ['gizlilik', 'marka'], 'gizlilik metni'),
];
$__cbPages[5]['is_error'] = true;
$__cb = ContentBrief::generate($__cbPages);
t('icerik brifi: ince sayfalar icin brif uretilir, noindex/hata sayfasi haric', isset($__cb['/e-ticaret-danismanligi']) && !isset($__cb['/sepet']) && !isset($__cb['/404']) && !isset($__cb['/magaza-kurulumu']) && count($__cb) === 1);
t('icerik brifi: arsiv, kategori ve yasal/yardimci sayfalar brif hedefi olmaz', !isset($__cb['/notlar-3']) && !isset($__cb['/kategori/seo']) && !isset($__cb['/iletisim']) && !isset($__cb['/gizlilik']) && ContentBrief::isNonContentPath('/notlar') && ContentBrief::isNonContentPath('/kategori/isitme-2') && ContentBrief::isNonContentPath('/my-account') && !ContentBrief::isNonContentPath('/hizmetler') && !ContentBrief::isNonContentPath('/hakkimizda'));
$__cbB = $__cb['/e-ticaret-danismanligi'];
t('icerik brifi: marka kelimesi filtrelenir, konu basliktan gelir', $__cbB['subject'] === 'E-Ticaret Danışmanlığı' && !in_array('marka', $__cbB['keywords'], true) && in_array('ticaret', $__cbB['keywords'], true));
t('icerik brifi: baslik onerileri, SSS ve kelime hedefi uretilir', $__cbB['headings'][0] === 'E-Ticaret Danışmanlığı nedir?' && count($__cbB['faq']) === 4 && $__cbB['target_words'] === 400 && $__cbB['deficit'] === 280);
t('icerik brifi: ortak kelimeli ilgili sayfalar ic link fikri olur', count($__cbB['link_ideas']) >= 1 && $__cbB['link_ideas'][0]['path'] === '/magaza-kurulumu' && $__cbB['link_ideas'][0]['score'] === 2);
t('icerik brifi: eksik notlari (kelime acigi, gelen link yok) yazilir', (bool)array_filter($__cbB['notes'], static fn($n) => str_contains($n, 'kelime daha ekleyin')) && (bool)array_filter($__cbB['notes'], static fn($n) => str_contains($n, 'gelen iç bağlantı yok')));

// --- hreflang denetimi: x-default eksik / ayni dil kodu iki kez --------------
require_once dirname(__DIR__, 2) . '/admin/lib/SeoAudit.php';
$__hlDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-hreflang-' . bin2hex(random_bytes(4));
mkdir($__hlDir, 0777, true);
$__hlW = trim(str_repeat('kaliteli hizmet uzman cozum rehber bilgi ', 330));
$__hlCommon = '<head><meta charset="utf-8"><title>Kurumsal Hizmetler ve Uzman Çözümler | Test</title><meta name="description" content="Kurumsal web tasarım, e-ticaret ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz ve ölçülebilir sonuç sunuyoruz."><link rel="canonical" href="https://ornek.test/%FILE%">';
file_put_contents($__hlDir . '/index.html', '<!doctype html><html lang="tr">' . str_replace('%FILE%', '', $__hlCommon) . '<link rel="alternate" hreflang="tr" href="https://ornek.test/"><link rel="alternate" hreflang="en" href="https://ornek.test/en/"><link rel="alternate" hreflang="de" href="https://ornek.test/hakkinda"></head><body><h1>Ana</h1><p>' . $__hlW . '</p><a href="/hakkinda">Hakkında</a></body></html>');
file_put_contents($__hlDir . '/hakkinda.html', '<!doctype html><html lang="tr">' . str_replace('%FILE%', 'hakkinda', $__hlCommon) . '<link rel="alternate" hreflang="tr" href="https://ornek.test/hakkinda"><link rel="alternate" hreflang="tr" href="https://ornek.test/tr/hakkinda"><link rel="alternate" hreflang="x-default" href="https://ornek.test/hakkinda"></head><body><h1>Hakkında</h1><p>' . $__hlW . '</p></body></html>');
$__hlRep = SeoAudit::run($__hlDir, 'https://ornek.test');
t('hreflang: x-default eksikse uyari verilir', ($__hlRep['summary']['issues']['hreflang_no_xdefault'] ?? 0) === 1);
t('hreflang: ayni dil kodu iki kezse uyari verilir', ($__hlRep['summary']['issues']['hreflang_duplicate'] ?? 0) === 1);
$__hlIdx = null;
foreach ($__hlRep['pages'] as $pgRow) if ($pgRow['path'] === '/') $__hlIdx = $pgRow;
t('hreflang: sayfa satirinda hreflang sayisi raporlanir', $__hlIdx !== null && ($__hlIdx['hreflangs'] ?? -1) === 3 && !in_array('hreflang_duplicate', $__hlIdx['issues'], true) && in_array('hreflang_no_xdefault', $__hlIdx['issues'], true));
t('hreflang: karsilikli geri baglanti yoksa uyari verilir (hreflang_no_return)', ($__hlRep['summary']['issues']['hreflang_no_return'] ?? 0) === 1 && $__hlIdx !== null && in_array('hreflang_no_return', $__hlIdx['issues'], true));

// --- hreflang cikti: ceviri varyantlari icin alternate linkler (injectHreflangs)
$__hlRef = new ReflectionClass(ThemePublisher::class);
$__hlPub = $__hlRef->newInstanceWithoutConstructor();
$__hlInject = $__hlRef->getMethod('injectHreflangs');
$__hlHtml = '<html><head><title>X</title><link rel="canonical" href="https://ornek.test/hakkimizda"></head><body>ok</body></html>';
$__hlOut = $__hlInject->invoke($__hlPub, $__hlHtml, [
    ['lang' => 'tr', 'href' => 'https://ornek.test/hakkimizda'],
    ['lang' => 'en', 'href' => 'https://ornek.test/hakkimizda.en.html'],
    ['lang' => 'x-default', 'href' => 'https://ornek.test/hakkimizda'],
]);
t('hreflang cikti: ceviri varyantlari alternate link olarak basar', substr_count((string)$__hlOut, 'rel="alternate"') === 3 && str_contains((string)$__hlOut, 'hreflang="en"') && str_contains((string)$__hlOut, 'hreflang="x-default"'));
$__hlOut2 = $__hlInject->invoke($__hlPub, $__hlHtml, [['lang' => 'tr', 'href' => 'u'], ['lang' => 'x-default', 'href' => 'u']]);
t('hreflang cikti: cevirisi olmayan sayfaya link eklenmez', !str_contains((string)$__hlOut2, 'hreflang='));
$__hlOld = str_replace('</head>', '<link rel="alternate" hreflang="en" href="/x"></head>', $__hlHtml);
$__hlOut3 = $__hlInject->invoke($__hlPub, $__hlOld, [
    ['lang' => 'tr', 'href' => 'u1'],
    ['lang' => 'en', 'href' => 'u2'],
    ['lang' => 'x-default', 'href' => 'u1'],
]);
t('hreflang cikti: sablonun eski linki kaldirilir, tek kume kalir', substr_count((string)$__hlOut3, 'rel="alternate"') === 3 && !str_contains((string)$__hlOut3, 'href="/x"'));
foreach (glob($__hlDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($__hlDir);

// --- canonical cikti: tema basmadiysa HayOS sayfanin kendi URL'sini yazar ---
$__cnSeo = $__hlRef->getMethod('applyPageSeo');
$__cnBase = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Çocuklarda İşitme Kaybı - Test</title></head><body><h1>Başlık</h1><p>icerik</p></body></html>';
$__cnOut = (string)$__cnSeo->invoke($__hlPub, $__cnBase, ['url' => 'https://ornek.test/cocuklarda-isitme-kaybi'], '');
t('canonical cikti: canonical yoksa sayfa URL\'si basılır', substr_count($__cnOut, 'rel="canonical"') === 1 && str_contains($__cnOut, 'href="https://ornek.test/cocuklarda-isitme-kaybi"'));
$__cnKeep = $__cnSeo->invoke($__hlPub, '<html><head><title>X</title><link rel="canonical" href="https://ornek.test/ozel"></head><body>ok</body></html>', ['url' => 'https://ornek.test/baska'], '');
t('canonical cikti: mevcut canonical korunur, ikinci etiket eklenmez', substr_count((string)$__cnKeep, 'rel="canonical"') === 1 && str_contains((string)$__cnKeep, 'href="https://ornek.test/ozel"'));
$__cnNoUrl = (string)$__cnSeo->invoke($__hlPub, $__cnBase, ['description' => 'Aciklama'], '');
t('canonical cikti: URL yoksa etiket eklenmez', !str_contains($__cnNoUrl, 'rel="canonical"'));
$__gaProp = new ReflectionProperty(ThemePublisher::class, 'settingsCache');
$__gaProp->setAccessible(true);
$__gaProp->setValue($__hlPub, ['ga_id' => 'G-ABC12345', 'feature_analytics' => '1']);
$__gaOut = (string)$__cnSeo->invoke($__hlPub, $__cnBase, ['url' => 'https://ornek.test/'], '');
t('GA4 ciktisi: ga_id varsa gtag snippet head\'e eklenir', substr_count($__gaOut, 'googletagmanager.com/gtag/js?id=G-ABC12345') === 1 && str_contains($__gaOut, "gtag('config','G-ABC12345')"));
$__gaOut2 = (string)$__cnSeo->invoke($__hlPub, $__gaOut, ['url' => 'https://ornek.test/'], '');
t('GA4 ciktisi: ayni kimlik ikinci kez eklenmez', substr_count($__gaOut2, 'googletagmanager.com/gtag/js?id=G-ABC12345') === 1);
$__gaProp->setValue($__hlPub, ['ga_id' => 'G-ABC12345', 'feature_analytics' => '0']);
$__gaOff = (string)$__cnSeo->invoke($__hlPub, $__cnBase, ['url' => 'https://ornek.test/'], '');
t('GA4 ciktisi: analitik ozelligi kapaliysa snippet eklenmez', !str_contains($__gaOff, 'googletagmanager.com'));
$__gaProp->setValue($__hlPub, null);
$__ptMethod = $__hlRef->getMethod('pageType');
t('sayfa tipi: yakalanmis blog kategorileri insight (Article) olur, Hizmetler service', $__ptMethod->invoke($__hlPub, 'Sağlık') === 'insight' && $__ptMethod->invoke($__hlPub, 'SEO Çalışmaları') === 'insight' && $__ptMethod->invoke($__hlPub, 'Hizmetler') === 'service' && $__ptMethod->invoke($__hlPub, 'Sistem') === 'system' && $__ptMethod->invoke($__hlPub, 'Kurumsal') === 'page');

// --- H1 duzeni: tam 1 H1 (normalizeHeadings, applyPageSeo icinden) ----------
$__h1Doc = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kulak Çınlaması</title></head><body><main><h1 class="wd-title">Kulak Çınlaması</h1><h1>Kulak Çınlaması</h1><p>metin</p></main></body></html>';
$__h1Out = (string)$__cnSeo->invoke($__hlPub, $__h1Doc, ['url' => 'https://ornek.test/kulak-cinlamasi'], '');
t('h1 duzeni: cift H1 tek H1 kalir, fazlasi H2 olur (class korunur)', substr_count($__h1Out, '<h1') === 1 && substr_count($__h1Out, '</h1>') === 1 && str_contains($__h1Out, '<h2>Kulak Çınlaması</h2>') && str_contains($__h1Out, '<h1 class="wd-title">'));
$__h1H2 = '<!doctype html><html lang="tr"><head><title>Gizlilik</title></head><body><main><h2 class="baslik">Gizlilik Politikası</h2><h2>Veri Sorumlusu</h2></main></body></html>';
$__h1Out2 = (string)$__cnSeo->invoke($__hlPub, $__h1H2, ['url' => 'https://ornek.test/gizlilik'], '');
t('h1 duzeni: H1 yoksa ilk H2 H1 olur (class korunur), digerleri H2 kalir', substr_count($__h1Out2, '<h1') === 1 && str_contains($__h1Out2, '<h1 class="baslik">Gizlilik Politikası</h1>') && str_contains($__h1Out2, '<h2>Veri Sorumlusu</h2>'));
$__h1None = '<!doctype html><html lang="tr"><head><title>Sepet - Test</title></head><body><main><p>sepet bos</p></main></body></html>';
$__h1Out3 = (string)$__cnSeo->invoke($__hlPub, $__h1None, ['url' => 'https://ornek.test/sepet', 'title' => 'Sepet - Marka'], '');
t('h1 duzeni: hic baslik yoksa sayfa basligindan H1 eklenir', preg_match('#<main>\s*<h1>Sepet - Marka</h1>#', $__h1Out3) === 1 || (substr_count($__h1Out3, '<h1') === 1 && str_contains($__h1Out3, '>Sepet - Marka</h1>')));
$__h1Keep = '<!doctype html><html lang="tr"><head><title>X</title></head><body><main><h1>Tek Baslik</h1><h2>Alt</h2></main></body></html>';
$__h1Out4 = (string)$__cnSeo->invoke($__hlPub, $__h1Keep, ['url' => 'https://ornek.test/x', 'title' => 'Baska'], '');
t('h1 duzeni: tek H1 ve H2 yapisina dokunulmaz', substr_count($__h1Out4, '<h1') === 1 && substr_count($__h1Out4, '<h2') === 1 && str_contains($__h1Out4, '<h1>Tek Baslik</h1>') && str_contains($__h1Out4, '<h2>Alt</h2>'));

// --- OTG: eksik Open Graph alanlari tamamlanir (og:title/description/url/image) -
$__ogBase = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Web Tasarım - Test</title><meta name="description" content="Kurumsal web tasarım hizmeti."></head><body><main><h1>Kurumsal Web Tasarım</h1></main></body></html>';
$__ogOut = (string)$__cnSeo->invoke($__hlPub, $__ogBase, ['url' => 'https://ornek.test/web-tasarim', 'description' => 'Kurumsal web tasarım hizmeti.', 'og_image' => 'assets/og.png'], '');
t('og: eksik og alanlari eklenir (title, description, url, image)', str_contains($__ogOut, 'property="og:title" content="Kurumsal Web Tasarım - Test"') && str_contains($__ogOut, 'property="og:description" content="Kurumsal web tasarım hizmeti."') && str_contains($__ogOut, 'property="og:url" content="https://ornek.test/web-tasarim"') && str_contains($__ogOut, 'property="og:image" content="https://ornek.test/assets/og.png"'));
$__ogCustom = str_replace('</head>', '<meta property="og:title" content="Ozel Baslik"></head>', $__ogBase);
$__ogOut2 = (string)$__cnSeo->invoke($__hlPub, $__ogCustom, ['url' => 'https://ornek.test/x', 'description' => 'Aciklama', 'title' => 'Sayfa'], '');
t('og: mevcut dolu og:title korunur, eksikler eklenir', substr_count($__ogOut2, 'og:title') === 1 && str_contains($__ogOut2, 'content="Ozel Baslik"') && str_contains($__ogOut2, 'property="og:url"'));
$__ogOut3 = (string)$__cnSeo->invoke($__hlPub, $__ogBase, ['url' => 'https://ornek.test/y', 'description' => 'Aciklama'], '');
t('og: gorsel kaynagi yoksa og:image uydurulmaz', !str_contains($__ogOut3, 'og:image'));
$__ogBody = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kulak Çınlaması - Test</title></head><body><main><h1>Kulak Çınlaması</h1></main></body></html>';
$__ogOut4 = (string)$__cnSeo->invoke($__hlPub, $__ogBody, ['url' => 'https://ornek.test/cinlama', 'body' => '<p>Kulak çınlaması, dış ortamda ses olmadığı halde ses duyulmasıdır.</p>'], '');
t('og: aciklama alani bossa govdeden kirli ozet uretilmez (son hattı SeoDescription yazar)', !str_contains($__ogOut4, 'og:description"') && !str_contains($__ogOut4, 'property="og:description"'));
require_once dirname(__DIR__, 2) . '/admin/lib/SeoDescription.php';
$__sdDoc = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kulak Çınlaması - Test</title></head><body><main><h1>Kulak Çınlaması</h1><p>Kulak çınlaması, dış ortamda hiçbir ses kaynağı olmadığı halde kulağın içinde ya da kafanın bir bölümünde ses duyulmasıdır ve kişiyi etkiler.</p></main></body></html>';
$__sdOut = SeoDescription::applyToHtml($__sdDoc);
preg_match('#<meta name="description" content="([^"]+)">#u', $__sdOut, $__sdM);
preg_match('#<meta property="og:description" content="([^"]+)">#u', $__sdOut, $__sdO);
t('seo aciklama: meta description uretilir ve eksik og:description eklenir', isset($__sdM[1]) && isset($__sdO[1]) && $__sdM[1] === $__sdO[1] && mb_strlen($__sdM[1]) >= 70 && mb_strlen($__sdM[1]) <= 155 && str_contains($__sdM[1], 'Kulak çınlaması, dış ortamda'));

// --- SEO kapisi: noindex sayfalarda uzunluk uyarlari + markali kisa baslik ---
require_once dirname(__DIR__, 2) . '/admin/lib/SeoGate.php';
$__sgNoIdx = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Cart</title><meta name="description" content="Cart"><meta name="robots" content="noindex, nofollow"><link rel="canonical" href="https://ornek.test/cart"><script type="application/ld+json">{"@context":"https://schema.org","@type":"WebPage"}</script></head><body><main><h1>Cart</h1></main></body></html>';
$__sgRep = SeoGate::checkHtml('cart.html', $__sgNoIdx, 'https://ornek.test', ['noindex_allowed' => true, 'site_name' => 'ExampleBrand Auto']);
$__sgWarnCodes = array_column($__sgRep['warnings'], 'code');
t('seo kapisi: noindex sayfada title_len/desc_len uyarlari yok', !in_array('title_len', $__sgWarnCodes, true) && !in_array('desc_len', $__sgWarnCodes, true));
$__sgBrand = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>ExampleBrand Auto - Home</title><meta name="description" content="Kurumsal web tasarım hizmetimizle markanızın dijital büyümesini destekliyor, ölçülebilir sonuçlar sunuyoruz."><link rel="canonical" href="https://ornek.test/"><script type="application/ld+json">{"@context":"https://schema.org","@type":"WebPage"}</script></head><body><main><h1>Home</h1></main></body></html>';
$__sgRep2 = SeoGate::checkHtml('index.html', $__sgBrand, 'https://ornek.test', ['site_name' => 'ExampleBrand Auto']);
t('seo kapisi: marka tasiyan kisa baslik (15+) title_len uyarisi vermez', !in_array('title_len', array_column($__sgRep2['warnings'], 'code'), true));
$__sdShort = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Dijital Mağaza - Test</title><meta name="description" content="Tek bir sonuç gösteriliyor."></head><body><main><h1>Dijital Mağaza</h1></main></body></html>';
$__sdShortOut = SeoDescription::applyToHtml($__sdShort, ['Güncel bilgiler, hizmetler ve iletişim bilgileri.']);
preg_match('#<meta name="description" content="([^"]+)">#u', $__sdShortOut, $__sdShortM);
$__sdLong = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Yaygın Görme Problemleri - Test</title><meta name="description" content="Yaygın görme problemleri: miyop, hipermetrop, astigmat ve presbiyopi. Hangi belirti hangi kırma kusuruna işaret eder, kimler daha çok yaşar? Sade bir dille anlattık."></head><body><main><h1>Yaygın Görme Problemleri</h1></main></body></html>';
$__sdLongOut = SeoDescription::applyToHtml($__sdLong, ['Güncel bilgiler, hizmetler ve iletişim bilgileri.']);
preg_match('#<meta name="description" content="([^"]+)">#u', $__sdLongOut, $__sdLongM);
t('seo aciklama: cumleden kirpilan uzun aciklama tekrar 70+ araliga tamamlanir', isset($__sdLongM[1]) && mb_strlen($__sdLongM[1]) >= 70 && mb_strlen($__sdLongM[1]) <= 155);
t('seo aciklama: cok kisa aciklama yedek cumleyle 70+ araliga tamamlanir', isset($__sdShortM[1]) && mb_strlen($__sdShortM[1]) >= 70 && mb_strlen($__sdShortM[1]) <= 155 && str_contains($__sdShortM[1], 'Güncel bilgiler, hizmetler ve iletişim bilgileri.'));

// --- seo denetim: dogrulama dosyalari ve redirect kaynaklari sayfa sayilmaz --
$__vfDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-vf-' . bin2hex(random_bytes(4));
mkdir($__vfDir, 0777, true);
$__vfHead = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Web Tasarım ve Dijital Çözümler | Test</title><meta name="description" content="Kurumsal web tasarım, e-ticaret ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz ve ölçülebilir sonuç sunuyoruz."><link rel="canonical" href="https://ornek.test/">';
file_put_contents($__vfDir . '/index.html', $__vfHead . '</head><body><h1>Ana Sayfa</h1><p>' . $__hlW . '</p></body></html>');
file_put_contents($__vfDir . '/google7457b3bdb3075c2c.html', '<html><head><title>x</title></head><body>google-site-verification: google7457b3bdb3075c2c.html</body></html>');
file_put_contents($__vfDir . '/eski-sayfa.html', '<html><head><title>Eski</title></head><body>yonlendirildi</body></html>');
file_put_contents($__vfDir . '/.redirects.json', json_encode([['from' => '/eski-sayfa', 'to' => '/']]));
$__vfRep = SeoAudit::run($__vfDir, 'https://ornek.test');
t('seo denetim: dogrulama dosyasi ve redirect kaynagi sayfa sayilmaz', count($__vfRep['pages']) === 1 && ($__vfRep['summary']['pages'] ?? 0) === 1 && ($__vfRep['summary']['issues']['title_missing'] ?? 0) === 0);
foreach (glob($__vfDir . '/*') ?: [] as $f) @unlink($f);
@unlink($__vfDir . '/.redirects.json');
@rmdir($__vfDir);

// --- GEO SSS taslaklari (FAQ yapisi olmayan sayfalar) ------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/GeoAudit.php';
$__gdDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geodraft-' . bin2hex(random_bytes(4));
mkdir($__gdDir, 0777, true);
file_put_contents($__gdDir . '/robots.txt', "User-agent: GPTBot\nAllow: /\n");
file_put_contents($__gdDir . '/llms.txt', "# Test\n");
file_put_contents($__gdDir . '/index.html', '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Web Tasarım - Test</title><meta name="description" content="Kurumsal web tasarım hizmeti."></head><body><h1>Kurumsal Web Tasarım</h1><p>Kurumsal web tasarım hizmetimizle markanızı güçlendiriyoruz.</p></body></html>');
$__gdRep = GeoAudit::run($__gdDir);
t('geo taslak: FAQ olmayan sayfa icin SSS sorulari onerilir', count($__gdRep['faq_drafts'] ?? []) >= 1 && ($__gdRep['faq_drafts'][0]['subject'] ?? '') === 'Kurumsal Web Tasarım' && str_contains((string)($__gdRep['faq_drafts'][0]['questions'][0] ?? ''), 'nedir?') && ($__gdRep['summary']['faq_drafts'] ?? 0) === count($__gdRep['faq_drafts'] ?? []));
foreach (glob($__gdDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($__gdDir);

// --- GEO otomatik olcum (GeoProbe) -------------------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/GeoProbe.php';
t('geo probe: marka adi ve alan adi cevapta yakalanir', GeoProbe::mentioned('Grafin Medya bu alanda uzman.', 'Grafin Medya') && GeoProbe::mentioned('Kaynak: grafinmedya.com', 'Test', 'grafinmedya.com') && !GeoProbe::mentioned('Başka bir firma.', 'Grafin Medya'));
t('geo probe: cevaptaki site URLsi kaynak olarak bulunur', GeoProbe::findSource('... https://www.grafinmedya.com/seo-paketleri ve baska link', 'grafinmedya.com') === 'https://www.grafinmedya.com/seo-paketleri' && GeoProbe::findSource('kaynak yok', 'grafinmedya.com') === '');
t('geo probe: gecici hatalar tekrar denenir, yetki hatalari denenmez', GeoProbe::isRetryableError('HTTP 429') && GeoProbe::isRetryableError('HTTP 503') && GeoProbe::isRetryableError('empty response') && GeoProbe::isRetryableError('could not connect') && !GeoProbe::isRetryableError('key rejected (HTTP 401)') && !GeoProbe::isRetryableError('HTTP 400'));
try {
    $__gpPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__gpRun = GeoProbe::runDue($__gpPdo, rtrim(sys_get_temp_dir(), '/') . '/hayos-empty-storage-' . bin2hex(random_bytes(3)), 'Test Marka');
    t('geo probe: entegrasyon tanimli degilse not_configured doner', empty($__gpRun['ok']) && ($__gpRun['error'] ?? '') === 'not_configured' && ($__gpRun['asked'] ?? -1) === 0);
} catch (Throwable $e) {
    t('geo probe: veritabani testi calisir (' . $e->getMessage() . ')', false);
}


// --- Haftalik GEO otomatigi (geo-probe-due) ----------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/geo-probe-due.php';
try {
    $__gdPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__gdStorage = rtrim(sys_get_temp_dir(), '/') . '/hayos-geodue-' . bin2hex(random_bytes(3));
    mkdir($__gdStorage, 0777, true);
    $__gdSet = $__gdPdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $__gdGet = static function (string $k) use ($__gdPdo): string {
        $st = $__gdPdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
        $st->execute([$k]);
        return (string)$st->fetchColumn();
    };
    $__gdPdo->exec("DELETE FROM settings WHERE k IN ('geo_auto_weekly','geo_auto_last_run','geo_auto_last_result')");
    $__gdNow = 1_780_000_000;
    $__gd1 = hayos_geo_probe_due($__gdPdo, $__gdStorage, $__gdNow);
    t('geo haftalik: anahtar kapaliyken calismaz (disabled)', empty($__gd1['ran']) && ($__gd1['reason'] ?? '') === 'disabled');
    $__gdSet->execute(['geo_auto_weekly', '1']);
    $__gd2 = hayos_geo_probe_due($__gdPdo, $__gdStorage, $__gdNow);
    t('geo haftalik: entegrasyon yoksa not_configured doner, damga yazilmaz', empty($__gd2['ran']) && ($__gd2['reason'] ?? '') === 'not_configured' && $__gdGet('geo_auto_last_run') === '');
    $__gdSet->execute(['geo_auto_last_run', (string)$__gdNow]);
    $__gd3 = hayos_geo_probe_due($__gdPdo, $__gdStorage, $__gdNow + 3 * 86400);
    t('geo haftalik: 7 gun dolmadan tekrar calismaz (not_due + next)', empty($__gd3['ran']) && ($__gd3['reason'] ?? '') === 'not_due' && ($__gd3['next'] ?? 0) === $__gdNow + 7 * 86400);
    $__gdAuto = hayos_geo_probe_schedule($__gdPdo, 7);
    t('geo haftalik: zamanlama ozeti panel icin dogru (enabled/last/next)', $__gdAuto['enabled'] === true && $__gdAuto['interval_days'] === 7 && $__gdAuto['last_run'] === $__gdNow && $__gdAuto['next_run'] === $__gdNow + 7 * 86400);
    require_once dirname(__DIR__, 2) . '/admin/lib/GeoNotify.php';
    [$__gnSub, $__gnBody] = GeoNotify::summaryText(['period' => '2026-12', 'asked' => 12, 'mentioned' => 4, 'errors' => 1, 'engine' => 'chatgpt', 'ok' => true]);
    t('geo bildirim: ozet metni istatistikleri icerir', str_contains($__gnSub, '4/12') && str_contains($__gnBody, '2026-12') && str_contains($__gnBody, 'chatgpt') && str_contains($__gnBody, '%33'));
    $__gdPdo->exec("DELETE FROM settings WHERE k = 'geo_auto_notify'");
    t('geo bildirim: kanal secimi varsayilan kapali', GeoNotify::channels($__gdPdo) === ['telegram' => false, 'email' => false]);
    $__gnSaved = GeoNotify::saveChannels($__gdPdo, ['telegram' => true, 'email' => false]);
    t('geo bildirim: telegram kanali acilip kaydedilir', $__gnSaved === ['telegram' => true, 'email' => false] && GeoNotify::channels($__gdPdo)['telegram'] === true);
    GeoNotify::saveChannels($__gdPdo, ['telegram' => false, 'email' => true]);
    t('geo bildirim: e-posta kanali tek basina secilebilir', GeoNotify::channels($__gdPdo) === ['telegram' => false, 'email' => true]);
    // Donem trendi: sahte bir donem ekleyip oran hesabini dogrula.
    require_once dirname(__DIR__, 2) . '/admin/lib/GeoStore.php';
    $__gdPdo->exec("DELETE FROM geo_runs WHERE period = '2099-01'");
    $__gtIns = $__gdPdo->prepare('INSERT INTO geo_runs (prompt_id, period, engine, mentioned, source_url, note, recorded_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
    $__gtIns->execute([999991, '2099-01', 'other', 1, '', '']);
    $__gtIns->execute([999992, '2099-01', 'chatgpt', 0, '', '']);
    $__gtTrend = GeoStore::trend($__gdPdo, 8);
    $__gtLast = $__gtTrend !== [] ? $__gtTrend[count($__gtTrend) - 1] : null;
    t('geo trend: donem bazli oran hesaplanir (sirali, son donem sonda)', $__gtLast !== null && ($__gtLast['period'] ?? '') === '2099-01' && ($__gtLast['asked'] ?? 0) === 2 && ($__gtLast['mentioned'] ?? 0) === 1 && ($__gtLast['rate'] ?? -1) === 50 && count($__gtTrend) <= 8);
    $__gsCal = GeoStore::stats([
        ['id' => 1, 'active' => true, 'prompt' => '{sektor} alaninda onde gelen firmalar?'],
        ['id' => 2, 'active' => true, 'prompt' => '{sektor} fiyatlari nasil?'],
        ['id' => 3, 'active' => true, 'prompt' => '{marka} nedir?'],
        ['id' => 4, 'active' => true, 'prompt' => '{sektor} kapali soru?'],
    ], [
        ['prompt_id' => 1, 'mentioned' => true, 'source_url' => 'https://x.com/a'],
        ['prompt_id' => 2, 'mentioned' => false, 'source_url' => ''],
        ['prompt_id' => 3, 'mentioned' => true, 'source_url' => ''],
        ['prompt_id' => 3, 'mentioned' => true, 'source_url' => 'https://x.com/b'],
        ['prompt_id' => 3, 'mentioned' => true, 'source_url' => ''],
    ]);
    t('geo kalibrasyon: markasiz kesif sorulari ayri olculur, skor acik+atif bilesimidir', ($__gsCal['open_asked'] ?? -1) === 2 && ($__gsCal['open_mentioned'] ?? -1) === 1 && ($__gsCal['open_rate'] ?? -1) === 0.5 && ($__gsCal['branded_mentioned'] ?? -1) === 1 && ($__gsCal['cited_runs'] ?? -1) === 2 && ($__gsCal['cite_rate'] ?? -1) === 0.4 && ($__gsCal['visibility_score'] ?? -1) === 47);
    $__gdPdo->exec("DELETE FROM geo_runs WHERE period = '2099-01'");
    $__gdPdo->exec("DELETE FROM settings WHERE k IN ('geo_auto_weekly','geo_auto_last_run','geo_auto_last_result','geo_auto_notify')");
    @rmdir($__gdStorage);
} catch (Throwable $e) {
    t('geo haftalik: veritabani testi calisir (' . $e->getMessage() . ')', false);
}

// --- Gunluk SEO indeks otomatigi (seo-index-due) -----------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/seo-index-due.php';
try {
    $__siPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__siStorage = rtrim(sys_get_temp_dir(), '/') . '/hayos-seodue-' . bin2hex(random_bytes(3));
    mkdir($__siStorage, 0777, true);
    $__siSet = $__siPdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $__siGet = static function (string $k) use ($__siPdo): string {
        $st = $__siPdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
        $st->execute([$k]);
        return (string)$st->fetchColumn();
    };
    $__siPdo->exec("DELETE FROM settings WHERE k IN ('seo_index_auto_daily','seo_index_auto_last_run','seo_index_auto_last_result')");
    $__siPdo->exec("DELETE FROM integrations WHERE provider IN ('google_search_console','bing_webmaster','yandex_webmaster')");
    $__siNow = 1_790_000_000;
    $__si1 = hayos_seo_index_due($__siPdo, $__siStorage, $__siNow);
    t('seo indeks otomatik: anahtar kapaliyken calismaz (disabled)', empty($__si1['ran']) && ($__si1['reason'] ?? '') === 'disabled');
    $__siSet->execute(['seo_index_auto_daily', '1']);
    $__si2 = hayos_seo_index_due($__siPdo, $__siStorage, $__siNow);
    t('seo indeks otomatik: entegrasyon yoksa not_configured doner, damga yazilmaz', empty($__si2['ran']) && ($__si2['reason'] ?? '') === 'not_configured' && $__siGet('seo_index_auto_last_run') === '');
    $__siSet->execute(['seo_index_auto_last_run', (string)$__siNow]);
    $__si3 = hayos_seo_index_due($__siPdo, $__siStorage, $__siNow + 6 * 3600);
    t('seo indeks otomatik: 24 saat dolmadan tekrar calismaz (not_due + next)', empty($__si3['ran']) && ($__si3['reason'] ?? '') === 'not_due' && ($__si3['next'] ?? 0) === $__siNow + 86400);
    $__siAuto = hayos_seo_index_schedule($__siPdo, 24);
    t('seo indeks otomatik: zamanlama ozeti panel icin dogru (enabled/last/next)', $__siAuto['enabled'] === true && $__siAuto['interval_hours'] === 24 && $__siAuto['last_run'] === $__siNow && $__siAuto['next_run'] === $__siNow + 86400);
    $__siPdo->exec("DELETE FROM settings WHERE k IN ('seo_index_auto_daily','seo_index_auto_last_run','seo_index_auto_last_result')");
    @rmdir($__siStorage);
} catch (Throwable $e) {
    t('seo indeks otomatik: veritabani testi calisir (' . $e->getMessage() . ')', false);
}

// --- Coklu AI saglayici profilleri (GeoProviders) ---------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/GeoProviders.php';
try {
    $__gpvPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__gpvMig = require dirname(__DIR__, 2) . '/database/migrations/076_geo_providers.php';
    $__gpvMig($__gpvPdo);
    $__gpvPdo->exec("DELETE FROM geo_providers WHERE name LIKE 'Test Profil%'");
    $__gpvDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geoprov-' . bin2hex(random_bytes(3));
    mkdir($__gpvDir, 0777, true);
    $__gpvA = GeoProviders::save($__gpvPdo, ['name' => 'Test Profil A', 'engine' => 'chatgpt', 'base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-4o-mini', 'api_key' => 'sk-test-123'], $__gpvDir);
    t('geo profil: yeni profil eklenir (https zorunlu)', !empty($__gpvA['ok']) && (int)($__gpvA['id'] ?? 0) > 0 && empty(GeoProviders::save($__gpvPdo, ['name' => 'Test Profil HTTP', 'engine' => 'other', 'base_url' => 'http://ornek.test/v1', 'model' => 'm', 'api_key' => 'k'], $__gpvDir)['ok']));
    $__gpvDup = GeoProviders::save($__gpvPdo, ['name' => 'Test Profil B', 'engine' => 'chatgpt', 'base_url' => 'https://api.groq.com/openai/v1', 'model' => 'llama', 'api_key' => 'gsk-test'], $__gpvDir);
    t('geo profil: ayni motor icin ikinci aktif profil engellenir', empty($__gpvDup['ok']) && str_contains((string)($__gpvDup['error'] ?? ''), 'motor'));
    $__gpvRow = null;
    foreach (GeoProviders::list($__gpvPdo) as $__gpvR) if ((int)$__gpvR['id'] === (int)$__gpvA['id']) $__gpvRow = $__gpvR;
    t('geo profil: listede api anahtari donmez, has_key bayragi olur', $__gpvRow !== null && !array_key_exists('api_key', $__gpvRow) && $__gpvRow['has_key'] === true && $__gpvRow['active'] === true);
    $__gpvAct = GeoProviders::active($__gpvPdo, $__gpvDir);
    $__gpvFound = null;
    foreach ($__gpvAct as $__gpvS) if ($__gpvS['name'] === 'Test Profil A') $__gpvFound = $__gpvS;
    t('geo profil: aktif profil cozulmus anahtarla gelir', $__gpvFound !== null && $__gpvFound['api_key'] === 'sk-test-123' && $__gpvFound['engine'] === 'chatgpt' && $__gpvFound['base_url'] === 'https://api.openai.com/v1');
    $__gpvB = GeoProviders::save($__gpvPdo, ['name' => 'Test Profil B', 'engine' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-2.0-flash', 'api_key' => 'gm-test'], $__gpvDir);
    t('geo profil: farkli motorla ikinci profil eklenebilir', !empty($__gpvB['ok']) && count(GeoProviders::active($__gpvPdo, $__gpvDir)) >= 2);
    t('geo profil: kapatma calisir, guncellemede bos anahtar eskisini korur', GeoProviders::toggle($__gpvPdo, (int)$__gpvA['id'], false) === true && !empty(GeoProviders::save($__gpvPdo, ['id' => (int)$__gpvA['id'], 'name' => 'Test Profil A', 'engine' => 'chatgpt', 'base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-4o', 'api_key' => ''], $__gpvDir)['ok']));
    $__gpvAfter = null;
    foreach (GeoProviders::list($__gpvPdo) as $__gpvR) if ((int)$__gpvR['id'] === (int)$__gpvA['id']) $__gpvAfter = $__gpvR;
    t('geo profil: anahtar korunarak model guncellenir', $__gpvAfter !== null && $__gpvAfter['model'] === 'gpt-4o' && $__gpvAfter['has_key'] === true);
    GeoProviders::delete($__gpvPdo, (int)$__gpvA['id']);
    if (!empty($__gpvB['id'])) GeoProviders::delete($__gpvPdo, (int)$__gpvB['id']);
    $__gpvPdo->exec("DELETE FROM geo_providers WHERE name LIKE 'Test Profil%'");
    @rmdir($__gpvDir);
} catch (Throwable $e) {
    t('geo profil: veritabani testi calisir (' . $e->getMessage() . ')', false);
}

// --- Dusen sorular (GeoStore::dropped) + profil testi (GeoProbe::test) -------
try {
    $__gdrPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    GeoStore::ensure($__gdrPdo);
    GeoProviders::ensure($__gdrPdo);
    $__gdrPdo->exec("DELETE r FROM geo_runs r JOIN geo_prompts p ON p.id = r.prompt_id WHERE p.prompt LIKE 'Test dusen%'");
    $__gdrPdo->exec("DELETE FROM geo_prompts WHERE prompt LIKE 'Test dusen%'");
    $__gdrId = GeoStore::addPrompt($__gdrPdo, 'Test dusen {marka} nedir?', 'test');
    GeoStore::saveRun($__gdrPdo, $__gdrId, '2099-01', 'chatgpt', true, '', '');
    GeoStore::saveRun($__gdrPdo, $__gdrId, '2099-02', 'chatgpt', false, '', '');
    $__gdr1 = GeoStore::dropped($__gdrPdo);
    t('geo dusen soru: onceki donemde gecen, guncelde gecmeyen soru listelenir', in_array($__gdrId, array_column($__gdr1['items'], 'id'), true) && ($__gdr1['prev'] ?? '') === '2099-01' && ($__gdr1['latest'] ?? '') === '2099-02' && (int)($__gdr1['items'][array_search($__gdrId, array_column($__gdr1['items'], 'id'), true)]['prev_hits'] ?? 0) === 1);
    GeoStore::saveRun($__gdrPdo, $__gdrId, '2099-02', 'chatgpt', true, '', '');
    $__gdr2 = GeoStore::dropped($__gdrPdo);
    t('geo dusen soru: guncel donemde gecen soru listeden cikar', !in_array($__gdrId, array_column($__gdr2['items'], 'id'), true));
    $__gdrPdo->exec("DELETE r FROM geo_runs r JOIN geo_prompts p ON p.id = r.prompt_id WHERE p.prompt LIKE 'Test dusen%'");
    $__gdrPdo->exec("DELETE FROM geo_prompts WHERE prompt LIKE 'Test dusen%'");

    $__gdrDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geotest-' . bin2hex(random_bytes(3));
    mkdir($__gdrDir, 0777, true);
    $__gdrProf = GeoProviders::save($__gdrPdo, ['name' => 'Test Profil Baglanti', 'engine' => 'other', 'base_url' => 'https://127.0.0.1:9/v1', 'model' => 'm', 'api_key' => 'k-test'], $__gdrDir);
    $__gdrBefore = (int)$__gdrPdo->query('SELECT COUNT(*) FROM geo_runs')->fetchColumn();
    $__gdrTest = GeoProbe::test($__gdrPdo, $__gdrDir, (int)($__gdrProf['id'] ?? 0));
    $__gdrAfter = (int)$__gdrPdo->query('SELECT COUNT(*) FROM geo_runs')->fetchColumn();
    t('geo profil testi: baglanti hatasi anlamli doner, olcum yazilmaz', !empty($__gdrProf['ok']) && empty($__gdrTest['ok']) && ($__gdrTest['error'] ?? '') !== '' && $__gdrAfter === $__gdrBefore);
    GeoProviders::delete($__gdrPdo, (int)($__gdrProf['id'] ?? 0));
    @rmdir($__gdrDir);
} catch (Throwable $e) {
    t('geo dusen soru / profil testi calisir (' . $e->getMessage() . ')', false);
}

// --- Icerik brifi (GEO sorusundan) + profil test sonucu + kapida hreflang ----
require_once dirname(__DIR__, 2) . '/admin/lib/ContentBrief.php';
$__gbq = ContentBrief::fromGeoQuestion('{marka} garanti ve iade politikası nedir?', 'Grafin Medya');
t('geo soru brifi: marka yer tutucusu dolar, soru/sss/hedef kelime uretilir', str_contains((string)$__gbq['question'], 'Grafin Medya') && ($__gbq['faq'][0] ?? '') === $__gbq['question'] && (int)($__gbq['words'] ?? 0) === 250 && count($__gbq['h2'] ?? []) === 3 && ($__gbq['hint'] ?? '') !== '' && str_starts_with((string)$__gbq['title'], 'SSS + bölüm:'));
t('geo soru brifi: marka bosken varsayilan "Marka" kullanilir', str_contains(ContentBrief::fromGeoQuestion('{marka} nedir?')['question'], 'Marka'));

// Tek cati: GEO dusen sorulari SEO icerik brifleriyle ayni sekle cevrilir.
$__ubDrop = ['prev' => '2026-11', 'latest' => '2026-12', 'items' => [
    ['id' => 5, 'prompt' => '{marka} fiyatları nasıl?', 'category' => 'fiyat', 'prev_hits' => 2, 'asked' => 3],
]];
$__ubGeo = ContentBrief::fromGeoDropped($__ubDrop, 'Grafin Medya');
$__ubG = $__ubGeo[0] ?? [];
t('tek cati: GEO dusen sorusu sayfa brifiyle ayni alanlara sahip', ($__ubG['source'] ?? '') === 'geo' && ($__ubG['key'] ?? '') === 'geo-5' && str_contains((string)($__ubG['question'] ?? ''), 'Grafin Medya') && count((array)($__ubG['headings'] ?? [])) === 3 && count((array)($__ubG['faq'] ?? [])) === 1 && (int)($__ubG['target_words'] ?? 0) === 250 && in_array('fiyatları', (array)($__ubG['keywords'] ?? []), true) && !in_array('nasıl', (array)($__ubG['keywords'] ?? []), true));
t('tek cati: GEO sorusunda dusen donem notu bulunur', str_contains(implode(' | ', (array)($__ubG['notes'] ?? [])), '2026-11 → 2026-12') && str_contains(implode(' | ', (array)($__ubG['notes'] ?? [])), 'önceki 2 motor'));
$__ubAll = ContentBrief::unified(['/hizmetler' => ['path' => '/hizmetler', 'title' => 'Hizmetler', 'subject' => 'Hizmetler', 'words' => 120, 'target_words' => 400, 'deficit' => 280, 'keywords' => [], 'headings' => [], 'sections' => [], 'faq' => [], 'link_ideas' => [], 'notes' => []]], $__ubDrop, 'Grafin Medya');
t('tek cati: birlesik liste once sayfa brifleri (seo), sonra GEO sorulari doner', count($__ubAll) === 2 && ($__ubAll[0]['source'] ?? '') === 'seo' && ($__ubAll[0]['key'] ?? '') === 'seo-/hizmetler' && ($__ubAll[1]['source'] ?? '') === 'geo' && ($__ubAll[1]['key'] ?? '') === 'geo-5');

try {
    $__gmPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    GeoProviders::ensure($__gmPdo);
    $__gmDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-geomark-' . bin2hex(random_bytes(3));
    mkdir($__gmDir, 0777, true);
    $__gmP = GeoProviders::save($__gmPdo, ['name' => 'Test Profil TestKayit', 'engine' => 'copilot', 'base_url' => 'https://ornek.test/v1', 'model' => 'gpt-4.1-mini', 'api_key' => 'tr-test'], $__gmDir);
    $__gmId = (int)($__gmP['id'] ?? 0);
    GeoProviders::markTest($__gmPdo, $__gmId, ['ok' => true, 'ms' => 412, 'model' => 'gpt-4.1-mini']);
    $__gmRow = null;
    foreach (GeoProviders::list($__gmPdo) as $__gmR) if ((int)$__gmR['id'] === $__gmId) $__gmRow = $__gmR;
    t('geo profil: test sonucu (ms/model) profilde saklanir', $__gmRow !== null && str_contains((string)$__gmRow['last_test'], 'test ok') && str_contains((string)$__gmRow['last_test'], '412 ms') && $__gmRow['last_test_at'] !== null);
    GeoProviders::markTest($__gmPdo, $__gmId, ['ok' => false, 'error' => 'anahtar reddedildi (HTTP 401)']);
    $__gmRow2 = null;
    foreach (GeoProviders::list($__gmPdo) as $__gmR) if ((int)$__gmR['id'] === $__gmId) $__gmRow2 = $__gmR;
    t('geo profil: basarisiz test hatasiyla yazilir', $__gmRow2 !== null && str_starts_with((string)$__gmRow2['last_test'], 'test hata') && str_contains((string)$__gmRow2['last_test'], '401'));
    GeoProviders::delete($__gmPdo, $__gmId);
    @rmdir($__gmDir);
} catch (Throwable $e) {
    t('geo profil test kaydi calisir (' . $e->getMessage() . ')', false);
}

require_once dirname(__DIR__, 2) . '/admin/lib/SeoGate.php';
$__ghHtml = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Kurumsal Hizmetler ve Uzman Çözümler | Test</title><meta name="description" content="Kurumsal web tasarım, e-ticaret ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz ve ölçülebilir sonuç sunuyoruz."><link rel="canonical" href="https://ornek.test/"><link rel="alternate" hreflang="tr" href="https://ornek.test/"><link rel="alternate" hreflang="tr" href="https://ornek.test/tr/"></head><body><h1>Kurumsal Hizmetler</h1><p>' . trim(str_repeat('kaliteli hizmet uzman cozum rehber ', 60)) . '</p></body></html>';
$__ghRes = SeoGate::checkHtml('index.html', $__ghHtml, 'https://ornek.test');
$__ghCodes = array_column((array)($__ghRes['warnings'] ?? []), 'code');
t('seo kapi: hreflang x-default eksikligi ve tekrar eden kod uyari olarak doner', in_array('hreflang_xdefault', $__ghCodes, true) && in_array('hreflang_dup', $__ghCodes, true) && !in_array('hreflang', array_map(static fn(array $x): string => (string)$x['code'], (array)$__ghRes['errors']), true) && empty(array_filter((array)$__ghRes['errors'], static fn(array $x): bool => str_starts_with((string)$x['code'], 'hreflang'))));
$__ghGood = str_replace('<link rel="alternate" hreflang="tr" href="https://ornek.test/tr/">', '<link rel="alternate" hreflang="en" href="https://ornek.test/en/"><link rel="alternate" hreflang="x-default" href="https://ornek.test/">', $__ghHtml);
$__ghCodes2 = array_column((array)(SeoGate::checkHtml('index.html', $__ghGood, 'https://ornek.test')['warnings'] ?? []), 'code');
t('seo kapi: dogru hreflang kumesinde hreflang uyarisi cikmaz', !in_array('hreflang_xdefault', $__ghCodes2, true) && !in_array('hreflang_dup', $__ghCodes2, true));
t('indekslenebilir yap: yardimci slug ve kategori arsivi politika geregi kilitli', IndexPolicy::isUtilitySlug('/sepet') && IndexPolicy::isUtilitySlug('/hesabim'));

// --- Brif -> sayfa taslagi (PageDraft) --------------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/PageDraft.php';
t('taslak: slugify turkce karakterleri sadelestirir', PageDraft::slugify('Kurumsal Web Tasarım - İstanbul Şubesi') === 'kurumsal-web-tasarim-istanbul-subesi' && PageDraft::slugify('???') === 'sayfa-taslagi');
try {
    $__pdPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__pdPdo->exec("DELETE FROM pages WHERE title LIKE 'Test Taslak%'");
    $__pdBrief = ContentBrief::fromGeoQuestion('{marka} garanti politikası nedir?', 'Test Marka');
    $__pd1 = PageDraft::fromBrief($__pdPdo, [
        'title' => 'Test Taslak Sayfa ĞÜŞİÖÇ',
        'headings' => $__pdBrief['h2'],
        'faq' => $__pdBrief['faq'],
        'question' => $__pdBrief['question'],
        'subject' => 'garanti',
    ], 'geo');
    $__pdRow = null;
    if (!empty($__pd1['ok'])) {
        $st = $__pdPdo->prepare('SELECT title, slug, status, body, descr, faq FROM pages WHERE id = ?');
        $st->execute([(int)$__pd1['id']]);
        $__pdRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $__pdFaq = $__pdRow !== null ? json_decode((string)$__pdRow['faq'], true) : null;
    t('taslak: brif sayfa taslagi olarak acilir (draft, yayinlanmaz, H2 govde)', $__pdRow !== null && $__pdRow['status'] === 'draft' && $__pdRow['slug'] === 'test-taslak-sayfa-gusioc' && str_contains((string)$__pdRow['body'], '<h2>') && str_contains((string)$__pdRow['body'], 'GEO sorusu:') && $__pdRow['descr'] === 'garanti');
    t('taslak: SSS alani brifteki soruyla on doldurulur (cevap bos)', is_array($__pdFaq) && count($__pdFaq) === 1 && str_contains((string)($__pdFaq[0][0] ?? ''), 'garanti politikası nedir?') && ($__pdFaq[0][1] ?? null) === '');
    $__pd3 = PageDraft::fromBrief($__pdPdo, ['title' => 'Test Taslak SSS Cok', 'faq' => ['S1?', 'S2?', 'S3?', '', '  ']], 'seo');
    $__pd3Faq = $__pd3['ok'] ? json_decode((string)$__pdPdo->query('SELECT faq FROM pages WHERE id = ' . (int)$__pd3['id'])->fetchColumn(), true) : null;
    t('taslak: coklu SSS sorulari sirasiyla yazilir, bos/cevapsiz soru atlanmaz', is_array($__pd3Faq) && count($__pd3Faq) === 3 && $__pd3Faq[2][0] === 'S3?' && $__pd3Faq[2][1] === '');
    $__pd2 = PageDraft::fromBrief($__pdPdo, ['title' => 'Test Taslak Sayfa ĞÜŞİÖÇ'], 'seo');
    t('taslak: ayni basliktan ikinci taslak farkli slug alir (-2)', !empty($__pd2['ok']) && ($__pd2['slug'] ?? '') === 'test-taslak-sayfa-gusioc-2');
    $__pdPdo->exec("DELETE FROM pages WHERE title LIKE 'Test Taslak%'");
} catch (Throwable $e) {
    t('taslak: veritabani testi calisir (' . $e->getMessage() . ')', false);
}

// --- ResilientPdo: uzun yayinda kopan MySQL baglantisina karsi --------------
require_once dirname(__DIR__, 2) . '/admin/lib/ResilientPdo.php';
try {
    $__rpd = new ResilientPdo(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $__rst = $__rpd->prepare('SELECT ? AS v');
    $__rst->execute([7]);
    t('resilient pdo: pdo alt sinifi baglanir, sorgu ve hazir ifade calisir', $__rpd instanceof PDO && (int)$__rpd->query('SELECT 42')->fetchColumn() === 42 && (int)$__rst->fetchColumn() === 7);
} catch (Throwable $e) {
    t('resilient pdo testi calisir (' . $e->getMessage() . ')', false);
}

// --- SEO/GEO saglik ozeti (SeoHealth) ---------------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/SeoHealth.php';
t('seo saglik: harf notu esikleri denetimle ayni', SeoHealth::grade(95) === 'A' && SeoHealth::grade(80) === 'B' && SeoHealth::grade(65) === 'C' && SeoHealth::grade(20) === 'D');
$__shDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-health-' . bin2hex(random_bytes(4));
mkdir($__shDir, 0777, true);
try {
    $__shPdo = new PDO('sqlite::memory:');
    $__shPdo->exec('CREATE TABLE web_vitals (id INTEGER PRIMARY KEY, path TEXT, metric TEXT, value REAL, rating TEXT, device TEXT, viewed_at TEXT)');
    $__shEmpty = SeoHealth::collect($__shPdo, $__shDir);
} catch (Throwable $e) {
    $__shEmpty = SeoHealth::collect(new PDO('sqlite::memory:'), $__shDir);
}
t('seo saglik: rapor yokken overall null doner, bolumler bos kalir', array_key_exists('overall', $__shEmpty) && $__shEmpty['overall'] === null && $__shEmpty['seo']['score'] === null && $__shEmpty['geo']['score'] === null && $__shEmpty['gate']['score'] === null);
@rmdir($__shDir);
