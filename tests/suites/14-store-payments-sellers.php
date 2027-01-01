<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Magaza + lisans altyapisi ---
require_once dirname(__DIR__, 2) . '/admin/lib/PluginStore.php';
require_once dirname(__DIR__, 2) . '/admin/lib/LicenseManager.php';
$__stKp = sodium_crypto_sign_keypair();
$__stPub = base64_encode(sodium_crypto_sign_publickey($__stKp));
$__stSec = base64_encode(sodium_crypto_sign_secretkey($__stKp));
$__stPayload = ['slug' => 'zzstore-demo', 'plan' => 'pro', 'expires_at' => '2030-01-01', 'domain' => 'ornek.test'];
$__stToken = LicenseManager::makeToken($__stPayload, $__stSec);
$__stParsed = LicenseManager::parseToken($__stToken);
t('magaza: lisans anahtari uretilir, ayristirilir ve imzasi dogrulanir', str_starts_with($__stToken, 'HAYOS-LIC-v1.') && ($__stParsed['payload']['slug'] ?? '') === 'zzstore-demo' && ($__stParsed['payload']['plan'] ?? '') === 'pro' && LicenseManager::verify($__stParsed['payload'], $__stParsed['sig'], $__stPub) && !LicenseManager::verify($__stParsed['payload'], $__stParsed['sig'], base64_encode(random_bytes(32))) && LicenseManager::parseToken('bozuk.anahtar') === null);
$__stExpired = LicenseManager::makeToken(['slug' => 'zzstore-exp', 'plan' => 'pro', 'expires_at' => '2020-01-01', 'domain' => '*'], $__stSec);
$__stOtherDomain = LicenseManager::makeToken(['slug' => 'zzstore-demo', 'plan' => 'pro', 'expires_at' => '2030-01-01', 'domain' => 'baska.test'], $__stSec);
$__stWild = LicenseManager::makeToken(['slug' => 'zzstore-demo', 'plan' => 'pro', 'expires_at' => '2030-01-01', 'domain' => '*'], $__stSec);
$__stBadSig = LicenseManager::parseToken($__stToken);
$__stBadSigToken = 'HAYOS-LIC-v1.' . LicenseManager::b64url((string)json_encode($__stBadSig['payload'])) . '.' . LicenseManager::b64url(random_bytes(64));

$__stFeed = ['schema_version' => 1, 'items' => [
    ['slug' => 'zzstore-free', 'name' => 'Ucretsiz Eklenti', 'version' => '1.0.0', 'type' => 'free', 'zip_url' => 'https://dl.ornek.test/zzstore-free-1.0.0.zip', 'sha256' => str_repeat('a', 64)],
    ['slug' => 'zzstore-paid', 'name' => 'Ucretli Eklenti', 'version' => '2.0.0', 'type' => 'paid', 'price' => '₺149', 'zip_url' => 'https://dl.ornek.test/zzstore-paid-2.0.0.zip', 'sha256' => str_repeat('b', 64)],
]];
$__stNorm = PluginStore::normalize($__stFeed);
t('magaza: katalog semasi dogrulanir ve normalize edilir', $__stNorm['ok'] === true && count($__stNorm['items']) === 2 && $__stNorm['items'][0]['license_required'] === false && $__stNorm['items'][1]['license_required'] === true && $__stNorm['items'][1]['price'] === '₺149');
$__stBad1 = PluginStore::normalize(['schema_version' => 1, 'items' => [['slug' => 'Iyi Degil', 'name' => 'X', 'version' => '1.0.0', 'zip_url' => 'https://a.test/x.zip', 'sha256' => str_repeat('a', 64)]]]);
$__stBad2 = PluginStore::normalize(['schema_version' => 1, 'items' => [['slug' => 'zzstore-x', 'name' => 'X', 'version' => '1.0.0', 'zip_url' => 'http://a.test/x.zip', 'sha256' => str_repeat('a', 64)]]]);
$__stBad3 = PluginStore::normalize(['schema_version' => 1, 'items' => [['slug' => 'zzstore-x', 'name' => 'X', 'version' => '1.0.0', 'zip_url' => 'https://a.test/x.zip', 'sha256' => 'kisa']]]);
$__stBad4 = PluginStore::normalize(['schema_version' => 1, 'items' => [
    ['slug' => 'zzstore-x', 'name' => 'X', 'version' => '1.0.0', 'zip_url' => 'https://a.test/x.zip', 'sha256' => str_repeat('a', 64)],
    ['slug' => 'zzstore-x', 'name' => 'Y', 'version' => '1.0.0', 'zip_url' => 'https://a.test/y.zip', 'sha256' => str_repeat('b', 64)],
]]);
t('magaza: gecersiz katalog ogeleri reddedilir', $__stBad1['ok'] === false && $__stBad2['ok'] === false && $__stBad3['ok'] === false && $__stBad4['ok'] === false && PluginStore::normalize(['schema_version' => 2, 'items' => []])['ok'] === false);

try {
    $__stPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    LicenseManager::ensure($__stPdo);
    $__stOldPub = LicenseManager::setting($__stPdo, 'store_public_key');
    $__stOldDomain = LicenseManager::setting($__stPdo, 'domain');
    $__stOldCat = LicenseManager::setting($__stPdo, 'store_catalog_url');
    $__stPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzstore-%'");
    LicenseManager::saveSetting($__stPdo, 'store_public_key', $__stPub);
    LicenseManager::saveSetting($__stPdo, 'domain', 'https://www.ornek.test');
    t('magaza: lisans degerlendirme (etkin, suresi dolmus, yanlis eklenti/alan/imza)', (LicenseManager::evaluate($__stPdo, $__stToken, 'zzstore-demo', 'https://www.ornek.test')['status'] ?? '') === 'active' && (LicenseManager::evaluate($__stPdo, $__stExpired, 'zzstore-exp', 'https://www.ornek.test')['status'] ?? '') === 'expired' && (LicenseManager::evaluate($__stPdo, $__stToken, 'zzstore-baska', 'https://www.ornek.test')['status'] ?? '') === 'invalid' && (LicenseManager::evaluate($__stPdo, $__stOtherDomain, 'zzstore-demo', 'https://www.ornek.test')['status'] ?? '') === 'invalid' && (LicenseManager::evaluate($__stPdo, $__stWild, 'zzstore-demo', 'https://www.ornek.test')['status'] ?? '') === 'active' && (LicenseManager::evaluate($__stPdo, $__stBadSigToken, 'zzstore-demo', 'https://www.ornek.test')['status'] ?? '') === 'invalid');
    LicenseManager::saveSetting($__stPdo, 'store_public_key', '');
    t('magaza: acik anahtar yoksa lisans gecersiz sayilir', (LicenseManager::evaluate($__stPdo, $__stToken, 'zzstore-demo', 'https://www.ornek.test')['status'] ?? '') === 'invalid');
    LicenseManager::saveSetting($__stPdo, 'store_public_key', $__stPub);

    $__stStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-store-' . bin2hex(random_bytes(4));
    mkdir($__stStore, 0777, true);
    $__stRec = LicenseManager::save($__stPdo, $__stStore, 'zzstore-demo', $__stToken, 'https://www.ornek.test');
    $__stEnc = (string)$__stPdo->query("SELECT license_key_enc FROM licenses WHERE plugin_slug = 'zzstore-demo'")->fetchColumn();
    t('magaza: lisans sifreli saklanir, durum ve maske dogru', ($__stRec['status'] ?? '') === 'active' && ($__stRec['plan'] ?? '') === 'pro' && ($__stRec['key_tail'] ?? '') === '…' . substr($__stToken, -6) && $__stEnc !== '' && !str_contains($__stEnc, 'HAYOS-LIC-v1') && LicenseManager::storedToken($__stPdo, $__stStore, 'zzstore-demo') === $__stToken && LicenseManager::isActive($__stPdo, $__stStore, 'zzstore-demo', 'https://www.ornek.test') === true);
    LicenseManager::save($__stPdo, $__stStore, 'zzstore-exp', $__stExpired, 'https://www.ornek.test');
    t('magaza: suresi dolmus lisans yeniden dogrulamada expired gorunur', (LicenseManager::revalidate($__stPdo, $__stStore, 'zzstore-exp', 'https://www.ornek.test')['status'] ?? '') === 'expired' && LicenseManager::isActive($__stPdo, $__stStore, 'zzstore-exp', 'https://www.ornek.test') === false);

    // Katalog refresh (mock HTTP) + onbellek
    $__stFeedJson = json_encode($__stFeed);
    $__stHttp = static fn(string $m, string $u, array $h, string $b): array => ['status' => 200, 'body' => $__stFeedJson];
    $__stCache = PluginStore::refresh($__stPdo, $__stStore, 'https://store.ornek.test/catalog.json', $__stHttp);
    t('magaza: katalog yenilenir ve onbellege yazilir', count($__stCache['items'] ?? []) === 2 && is_file($__stStore . '/store/catalog-latest.json') && (PluginStore::load($__stStore)['items'][1]['slug'] ?? '') === 'zzstore-paid');
    $__stRefErr = '';
    try { PluginStore::refresh($__stPdo, $__stStore, 'http://store.ornek.test/catalog.json', $__stHttp); } catch (Throwable $e) { $__stRefErr = $e->getMessage(); }
    t('magaza: http katalog adresi reddedilir', str_contains($__stRefErr, 'https'));

    // Kurulum testleri (lokal zip + mock download)
    $__stMc = static function (string $zip, string $slug, string $version) use ($__stStore): void {
        $z = new ZipArchive();
        $z->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString($slug . '/plugin.json', json_encode(['schema_version' => 1, 'slug' => $slug, 'name' => 'Store Test', 'version' => $version, 'capabilities' => ['hooks'], 'entry' => 'plugin.php']));
        $z->addFromString($slug . '/plugin.php', "<?php\n// store test\n");
        $z->close();
    };
    $__stZipFree = $__stStore . '/zzstore-free.zip';
    $__stZipPaid = $__stStore . '/zzstore-paid.zip';
    $__stMc($__stZipFree, 'zzstore-free', '1.0.0');
    $__stMc($__stZipPaid, 'zzstore-paid', '2.0.0');
    $__stCat = PluginStore::normalize(['schema_version' => 1, 'items' => [
        ['slug' => 'zzstore-free', 'name' => 'Ucretsiz Eklenti', 'version' => '1.0.0', 'type' => 'free', 'zip_url' => 'https://dl.ornek.test/zzstore-free-1.0.0.zip', 'sha256' => hash_file('sha256', $__stZipFree)],
        ['slug' => 'zzstore-paid', 'name' => 'Ucretli Eklenti', 'version' => '2.0.0', 'type' => 'paid', 'zip_url' => 'https://dl.ornek.test/zzstore-paid-2.0.0.zip', 'sha256' => hash_file('sha256', $__stZipPaid)],
    ]]);
    $__stPm = new PluginManager($__stPdo, $__stStore . '/plugins');
    $__stPm->uninstall('zzstore-free'); $__stPm->uninstall('zzstore-paid');
    $__stDlFree = static function (array $it) use ($__stZipFree, $__stStore): string { $to = $__stStore . '/dl-' . bin2hex(random_bytes(3)) . '.zip'; copy($__stZipFree, $to); return $to; };
    $__stTamper = $__stCat;
    $__stTamper['items'][0]['sha256'] = str_repeat('c', 64);
    $__stChkErr = '';
    try { PluginStore::install($__stPdo, $__stStore, $__stPm, 'zzstore-free', $__stTamper, 'https://www.ornek.test', $__stDlFree); } catch (Throwable $e) { $__stChkErr = $e->getMessage(); }
    t('magaza: paket sha256 uyusmazsa kurulum reddedilir', str_contains($__stChkErr, 'sha256') && !is_dir($__stStore . '/plugins/zzstore-free'));
    $__stInstallFree = PluginStore::install($__stPdo, $__stStore, $__stPm, 'zzstore-free', $__stCat, 'https://www.ornek.test', $__stDlFree);
    t('magaza: ucretsiz paket katalogdan kurulur (pasif)', ($__stInstallFree['plugin']['slug'] ?? '') === 'zzstore-free' && ($__stInstallFree['plugin']['enabled'] ?? true) === false && is_file($__stStore . '/plugins/zzstore-free/plugin.json'));
    $__stDlPaid = static function (array $it) use ($__stZipPaid, $__stStore): string { $to = $__stStore . '/dl-' . bin2hex(random_bytes(3)) . '.zip'; copy($__stZipPaid, $to); return $to; };
    $__stLicErr = '';
    try { PluginStore::install($__stPdo, $__stStore, $__stPm, 'zzstore-paid', $__stCat, 'https://www.ornek.test', $__stDlPaid); } catch (Throwable $e) { $__stLicErr = $e->getMessage(); }
    t('magaza: lisanssiz ucretli paket kurulamaz', str_contains($__stLicErr, 'lisans') && !is_dir($__stStore . '/plugins/zzstore-paid'));
    LicenseManager::save($__stPdo, $__stStore, 'zzstore-paid', LicenseManager::makeToken(['slug' => 'zzstore-paid', 'plan' => 'pro', 'expires_at' => '2030-01-01', 'domain' => 'ornek.test'], $__stSec), 'https://www.ornek.test');
    $__stInstallPaid = PluginStore::install($__stPdo, $__stStore, $__stPm, 'zzstore-paid', $__stCat, 'https://www.ornek.test', $__stDlPaid);
    t('magaza: gecerli lisansla ucretli paket kurulur', ($__stInstallPaid['plugin']['slug'] ?? '') === 'zzstore-paid' && is_file($__stStore . '/plugins/zzstore-paid/plugin.json'));

    $__stPm->uninstall('zzstore-free'); $__stPm->uninstall('zzstore-paid');
    $__stPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzstore-%'");
    LicenseManager::saveSetting($__stPdo, 'store_public_key', $__stOldPub);
    LicenseManager::saveSetting($__stPdo, 'domain', $__stOldDomain);
    LicenseManager::saveSetting($__stPdo, 'store_catalog_url', $__stOldCat);
    $__stClear = static function (string $d) use (&$__stClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__stClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__stClear($__stStore);
} catch (Throwable $e) {
    echo 'SKIP magaza db testleri: ' . $e->getMessage() . "\n";
}

$__stFiles = ['database/migrations/067_licenses.php', 'admin/lib/LicenseManager.php', 'admin/lib/PluginStore.php', 'admin/api/store.php', 'public/admin/api/store.php', 'src/features/operations/store-page.tsx', 'scripts/store-license-sign.php', 'docs/STORE.md'];
$__stMissing = array_values(array_filter($__stFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__stDefaults = (string)file_get_contents(dirname(__DIR__, 2) . '/config/defaults.php');
$__stMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__stMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__stRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('magaza: modul dosyalari, ayar varsayilanlari, menu ve rota ayarli', $__stMissing === [] && str_contains($__stDefaults, "'store_catalog_url' => ''") && str_contains($__stDefaults, "'store_public_key' => ''") && str_contains($__stMods, "'store' =>") && str_contains($__stMods, 'Mağaza') && str_contains($__stMl, "'store'") && str_contains($__stMl, "'store' => 'admin'") && str_contains($__stRouter, "path: 'magaza'"));



// --- Odeme + satici portali ---
require_once dirname(__DIR__, 2) . '/admin/lib/StoreOrders.php';
require_once dirname(__DIR__, 2) . '/admin/lib/PaymentGateway.php';
require_once dirname(__DIR__, 2) . '/admin/lib/SellerManager.php';
$__poKp = sodium_crypto_sign_keypair();
$__poPub = base64_encode(sodium_crypto_sign_publickey($__poKp));
$__poSec = base64_encode(sodium_crypto_sign_secretkey($__poKp));
t('odeme: Stripe webhook imza dogrulamasi', (static function () use ($__poKp): bool {
    $secret = 'whsec_test_1234567890';
    $raw = '{"type":"checkout.session.completed"}';
    $now = 1700000000;
    $sig = hash_hmac('sha256', $now . '.' . $raw, $secret);
    return PaymentGateway::verifyStripeSignature($raw, 't=' . $now . ',v1=' . $sig, $secret, 300, $now) === true
        && PaymentGateway::verifyStripeSignature($raw, 't=' . $now . ',v1=' . str_repeat('0', 64), $secret, 300, $now) === false
        && PaymentGateway::verifyStripeSignature($raw, 't=' . ($now - 1000) . ',v1=' . hash_hmac('sha256', ($now - 1000) . '.' . $raw, $secret), $secret, 300, $now) === false
        && PaymentGateway::verifyStripeSignature($raw, 't=' . $now . ',v1=' . $sig, '', 300, $now) === false;
})());

try {
    $__poPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    StoreOrders::ensure($__poPdo);
    $__poOld = ['pub' => LicenseManager::setting($__poPdo, 'store_public_key'), 'enc' => LicenseManager::setting($__poPdo, 'store_license_secret_enc'), 'domain' => LicenseManager::setting($__poPdo, 'domain')];
    $__poPdo->exec("DELETE FROM store_orders WHERE plugin_slug LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzstore-%' OR email LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM integrations WHERE provider = 'stripe'");
    LicenseManager::saveSetting($__poPdo, 'store_public_key', $__poPub);
    LicenseManager::saveSetting($__poPdo, 'domain', 'https://www.ornek.test');

    $__poStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-pay-' . bin2hex(random_bytes(4));
    mkdir($__poStore, 0777, true);
    LicenseManager::saveSigningKey($__poPdo, $__poStore, $__poSec);
    $__poEncSecret = LicenseManager::setting($__poPdo, 'store_license_secret_enc');
    t('odeme: imzalama anahtari sifreli saklanir ve lisans uretilir', LicenseManager::signingKeySet($__poPdo, $__poStore) === true && $__poEncSecret !== '' && !str_contains($__poEncSecret, $__poSec) && LicenseManager::signingKey($__poPdo, $__poStore) === $__poSec);
    $__poIssued = LicenseManager::issue($__poPdo, $__poStore, 'zzstore-paid', 'https://www.ornek.test', 'standard', 30);
    $__poParsed = LicenseManager::parseToken((string)($__poIssued['token'] ?? ''));
    t('odeme: otomatik lisans uretimi (imza + aktif kayit)', ($__poIssued['license']['status'] ?? '') === 'active' && ($__poParsed['payload']['slug'] ?? '') === 'zzstore-paid' && LicenseManager::verify($__poParsed['payload'] ?? [], $__poParsed['sig'] ?? '', $__poPub) && LicenseManager::isActive($__poPdo, $__poStore, 'zzstore-paid', 'https://www.ornek.test') === true);

    $__poSeller = SellerManager::create($__poPdo, ['name' => 'Zz Store Satici', 'email' => 'zzstore-satici@ornek.test', 'password' => 'sifre12345', 'slug' => 'zzstore-satici', 'commission_rate' => '20', 'payout_note' => 'IBAN TR00']);
    $__poDup = '';
    try { SellerManager::create($__poPdo, ['name' => 'Kopya', 'email' => 'zzstore-satici@ornek.test', 'password' => 'sifre12345']); } catch (Throwable $e) { $__poDup = $e->getMessage(); }
    t('odeme: satici olusturma, tekil e-posta ve giris dogrulama', ($__poSeller['slug'] ?? '') === 'zzstore-satici' && ($__poSeller['commission_rate'] ?? 0) == 20.0 && !isset($__poSeller['password_hash']) && str_contains($__poDup, 'kayıtlı') && (SellerManager::authenticate($__poPdo, 'zzstore-satici@ornek.test', 'sifre12345')['id'] ?? 0) === (int)$__poSeller['id'] && SellerManager::authenticate($__poPdo, 'zzstore-satici@ornek.test', 'yanlis') === null);
    $__poUpd = SellerManager::update($__poPdo, (int)$__poSeller['id'], ['commission_rate' => 30, 'status' => 'suspended']);
    t('odeme: satici komisyonu guncellenir, askiya alinan satici giris yapamaz', ($__poUpd['commission_rate'] ?? 0) == 30.0 && ($__poUpd['status'] ?? '') === 'suspended' && SellerManager::authenticate($__poPdo, 'zzstore-satici@ornek.test', 'sifre12345') === null);
    SellerManager::update($__poPdo, (int)$__poSeller['id'], ['status' => 'active']);
    t('odeme: tekrar etkinlestirilen satici giris yapabilir', SellerManager::authenticate($__poPdo, 'zzstore-satici@ornek.test', 'sifre12345') !== null);

    $__poCat = PluginStore::normalize(['schema_version' => 1, 'items' => [
        ['slug' => 'zzstore-paid', 'name' => 'Ucretli Eklenti', 'version' => '2.0.0', 'type' => 'paid', 'license_required' => true, 'price' => '₺149', 'price_cents' => 14900, 'currency' => 'TRY', 'seller_slug' => 'zzstore-satici', 'zip_url' => 'https://dl.ornek.test/zzstore-paid-2.0.0.zip', 'sha256' => str_repeat('b', 64)],
        ['slug' => 'zzstore-zero', 'name' => 'Sifir Fiyat', 'version' => '1.0.0', 'type' => 'paid', 'license_required' => true, 'price_cents' => 0, 'currency' => 'XXX', 'zip_url' => 'https://dl.ornek.test/zzstore-zero-1.0.0.zip', 'sha256' => str_repeat('c', 64)],
        ['slug' => 'zzstore-ucretsiz', 'name' => 'Ucretsiz', 'version' => '1.0.0', 'type' => 'free', 'zip_url' => 'https://dl.ornek.test/zzstore-ucretsiz-1.0.0.zip', 'sha256' => str_repeat('d', 64)],
    ]]);
    t('odeme: katalog fiyat/para birimi/satici alanlari normalize edilir', $__poCat['ok'] === true && ($__poCat['items'][0]['price_cents'] ?? 0) === 14900 && ($__poCat['items'][0]['currency'] ?? '') === 'TRY' && ($__poCat['items'][0]['seller_slug'] ?? '') === 'zzstore-satici' && ($__poCat['items'][1]['currency'] ?? '') === 'TRY' && ($__poCat['items'][2]['license_required'] ?? true) === false);

    $__poManual = StoreOrders::createOrder($__poPdo, $__poStore, $__poCat, 'zzstore-paid', 'alici@ornek.test', 'Alici Kisi', 'manual', 'https://www.ornek.test');
    t('odeme: manuel siparis bekliyor durumunda ve talimat doner', ($__poManual['status'] ?? '') === 'pending' && str_contains((string)($__poManual['message'] ?? ''), 'Manuel') && ($__poManual['license_issued'] ?? true) === false);
    $__poPaid = StoreOrders::markPaid($__poPdo, $__poStore, (int)$__poManual['id'], '', 'https://www.ornek.test');
    $__poOrderRow = $__poPdo->query('SELECT * FROM store_orders WHERE id = ' . (int)$__poManual['id'])->fetch();
    t('odeme: manuel onay lisans uretir ve sifreli saklar', ($__poPaid['status'] ?? '') === 'paid' && ($__poPaid['license_issued'] ?? false) === true && str_starts_with((string)($__poPaid['license_tail'] ?? ''), '…') && !str_contains((string)($__poOrderRow['license_key_enc'] ?? ''), 'HAYOS-LIC-v1') && LicenseManager::isActive($__poPdo, $__poStore, 'zzstore-paid', 'https://www.ornek.test') === true);
    $__poAgain = StoreOrders::markPaid($__poPdo, $__poStore, (int)$__poManual['id'], '', 'https://www.ornek.test');
    t('odeme: markPaid idempotent (ikinci cagri ayni sonucu korur)', ($__poAgain['status'] ?? '') === 'paid' && ($__poAgain['message'] ?? '') === 'The order is already paid.' && ($__poAgain['license_tail'] ?? '') === ($__poPaid['license_tail'] ?? 'x'));
    $__poTest = StoreOrders::createOrder($__poPdo, $__poStore, $__poCat, 'zzstore-paid', 'ikinci@ornek.test', '', 'test', 'https://www.ornek.test');
    t('odeme: test saglayicisi aninda odemeyi tamamlar', ($__poTest['status'] ?? '') === 'paid' && ($__poTest['license_issued'] ?? false) === true);

    t('odeme: alici e-postasi satici gorunumunde maskelenir', StoreOrders::maskEmail('alici@ornek.test') === 'a***@ornek.test');
    $__poSellerOrders = StoreOrders::listForSeller($__poPdo, $__poStore, 'zzstore-satici', 20);
    $__poMasks = true;
    foreach ($__poSellerOrders as $o) if (str_contains((string)$o['buyer_email'], 'alici@ornek.test') || str_contains((string)$o['buyer_email'], 'ikinci@ornek.test')) $__poMasks = false;
    $__poSum = StoreOrders::summary($__poPdo, 'zzstore-satici');
    t('odeme: satici listesi maskeli ve gelir ozeti komisyonu hesaplar', $__poMasks === true && count($__poSellerOrders) >= 2 && ($__poSum['orders_paid'] ?? 0) >= 2 && ($__poSum['revenue_cents'] ?? 0) >= 29800 && ($__poSum['commission_cents'] ?? 0) === (int)round(($__poSum['revenue_cents'] ?? 0) * 30 / 100) && ($__poSum['earnings_cents'] ?? 0) === (($__poSum['revenue_cents'] ?? 0) - ($__poSum['commission_cents'] ?? 0)));

    // Stripe Checkout + webhook
    $__poVault = new IntegrationVault($__poPdo, $__poStore);
    $__poVault->save('stripe', ['secret_key' => 'sk_test_1234567890abcdef', 'webhook_secret' => 'whsec_test_1234567890']);
    $__poStripeReq = [];
    $__poHttp = static function (string $method, string $url, array $headers, string $body) use (&$__poStripeReq): array {
        $__poStripeReq = ['url' => $url, 'headers' => implode("\n", $headers), 'body' => $body];
        return ['status' => 200, 'body' => json_encode(['id' => 'cs_test_abc', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_abc'])];
    };
    $__poStripe = StoreOrders::createOrder($__poPdo, $__poStore, $__poCat, 'zzstore-paid', 'stripe@ornek.test', 'Stripe Alici', 'stripe', 'www.ornek.test', 'www.ornek.test', $__poHttp);
    t('odeme: Stripe Checkout oturumu olusturulur', ($__poStripe['status'] ?? '') === 'pending' && ($__poStripe['provider_ref'] ?? '') === 'cs_test_abc' && ($__poStripe['redirect_url'] ?? '') === 'https://checkout.stripe.com/c/pay/cs_test_abc' && str_contains($__poStripeReq['url'], 'api.stripe.com/v1/checkout/sessions') && str_contains($__poStripeReq['headers'], 'Bearer sk_test_1234567890abcdef') && str_contains($__poStripeReq['body'], 'client_reference_id=' . ($__poStripe['order_no'] ?? '')) && str_contains($__poStripeReq['body'], 'unit_amount%5D=14900') && str_contains($__poStripeReq['body'], 'https%3A%2F%2Fwww.ornek.test%2F%3Fodeme%3Dbasarili'));
    $__poRaw = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_abc', 'client_reference_id' => (string)($__poStripe['order_no'] ?? '')]]]);
    $__poNow = time();
    $__poSig = hash_hmac('sha256', $__poNow . '.' . $__poRaw, 'whsec_test_1234567890');
    $__poWh = StoreOrders::handleStripeWebhook($__poPdo, $__poStore, $__poRaw, 't=' . $__poNow . ',v1=' . $__poSig);
    t('odeme: Stripe webhook odemeyi onaylar ve lisans uretir', ($__poWh['ok'] ?? false) === true && ($__poWh['handled'] ?? false) === true && ($__poWh['order']['status'] ?? '') === 'paid' && ($__poWh['order']['license_issued'] ?? false) === true);
    $__poBadWh = StoreOrders::handleStripeWebhook($__poPdo, $__poStore, $__poRaw, 't=' . $__poNow . ',v1=' . str_repeat('a', 64));
    t('odeme: gecersiz webhook imzasi reddedilir', ($__poBadWh['ok'] ?? true) === false && ($__poBadWh['error'] ?? '') === 'signature');
    $__poIgnored = StoreOrders::handleStripeWebhook($__poPdo, $__poStore, json_encode(['type' => 'payment_intent.created']), 't=' . $__poNow . ',v1=' . hash_hmac('sha256', $__poNow . '.' . json_encode(['type' => 'payment_intent.created']), 'whsec_test_1234567890'));
    t('odeme: bilinmeyen Stripe olayi yok sayilir', ($__poIgnored['ok'] ?? false) === true && ($__poIgnored['handled'] ?? true) === false);

    $__poZeroErr = '';
    try { StoreOrders::createOrder($__poPdo, $__poStore, $__poCat, 'zzstore-zero', 'x@ornek.test', '', 'test', 'https://www.ornek.test'); } catch (Throwable $e) { $__poZeroErr = $e->getMessage(); }
    $__poFreeErr = '';
    try { StoreOrders::createOrder($__poPdo, $__poStore, $__poCat, 'zzstore-ucretsiz', 'x@ornek.test', '', 'test', 'https://www.ornek.test'); } catch (Throwable $e) { $__poFreeErr = $e->getMessage(); }
    t('odeme: fiyati olmayan veya ucretsiz paket icin siparis acilmaz', str_contains($__poZeroErr, 'price_cents') && str_contains($__poFreeErr, 'ücretsiz'));

    $__poPdo->exec("DELETE FROM store_orders WHERE plugin_slug LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzstore-%' OR email LIKE 'zzstore-%'");
    $__poPdo->exec("DELETE FROM integrations WHERE provider = 'stripe'");
    LicenseManager::saveSetting($__poPdo, 'store_public_key', $__poOld['pub']);
    LicenseManager::saveSetting($__poPdo, 'store_license_secret_enc', $__poOld['enc']);
    LicenseManager::saveSetting($__poPdo, 'domain', $__poOld['domain']);
    $__poClear = static function (string $d) use (&$__poClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__poClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__poClear($__poStore);
} catch (Throwable $e) {
    echo 'SKIP odeme db testleri: ' . $e->getMessage() . "\n";
}

$__poFiles = ['database/migrations/068_store_orders_sellers.php', 'admin/lib/PaymentGateway.php', 'admin/lib/StoreOrders.php', 'admin/lib/SellerManager.php', 'admin/api/sellers.php', 'admin/api/store_orders.php', 'admin/api/store_webhook.php', 'public/admin/api/sellers.php', 'public/admin/api/store_orders.php', 'public/admin/api/store_webhook.php', 'public/admin/seller.php', 'public/admin/seller.css', 'src/features/operations/sellers-page.tsx', 'docs/PAYMENTS_SELLERS.md'];
$__poMissing = array_values(array_filter($__poFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__poRouterSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php');
$__poMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__poMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__poRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
$__poVaultProv = IntegrationVault::providers();
t('odeme: modul dosyalari, satici portali yolu, stripe saglayicisi, menu ve rota ayarli', $__poMissing === [] && str_contains($__poRouterSrc, '/admin/seller.php') && isset($__poVaultProv['stripe']) && str_contains($__poMods, "'sellers' =>") && str_contains($__poMods, 'Satıcılar') && str_contains($__poMl, "'sellers'") && str_contains($__poMl, "'sellers' => 'admin'") && str_contains($__poRouter, "path: 'saticilar'"));



// --- Satici urun yukleme + moderasyon ---
require_once dirname(__DIR__, 2) . '/admin/lib/StoreSubmissions.php';
function __zzsubZip(string $path, string $folder, string $slug, string $name, string $version, bool $withManifest = true): void {
    $z = new ZipArchive();
    $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($withManifest) {
        $z->addFromString($folder . '/plugin.json', json_encode(['schema_version' => 1, 'slug' => $slug, 'name' => $name, 'version' => $version, 'description' => 'Basvuru test aciklamasi', 'entry' => 'plugin.php', 'capabilities' => ['hooks']]));
    }
    $z->addFromString($folder . '/plugin.php', "<?php\n// submission test\n");
    $z->close();
}
$__subKp = sodium_crypto_sign_keypair();
$__subPub = base64_encode(sodium_crypto_sign_publickey($__subKp));
$__subSec = base64_encode(sodium_crypto_sign_secretkey($__subKp));
$__subTmp = rtrim(sys_get_temp_dir(), '/') . '/hayos-subtest-' . bin2hex(random_bytes(4));
mkdir($__subTmp . '/fixtures', 0777, true);
$__subFreeZip = $__subTmp . '/fixtures/zzsub-free.zip';
$__subPaidZip = $__subTmp . '/fixtures/zzsub-paid.zip';
$__subHoldZip = $__subTmp . '/fixtures/zzsub-hold.zip';
__zzsubZip($__subFreeZip, 'zzsub-free', 'zzsub-free', 'Sub Free', '1.0.0');
__zzsubZip($__subPaidZip, 'zzsub-paid', 'zzsub-paid', 'Sub Paid', '2.0.0');
__zzsubZip($__subHoldZip, 'zzsub-hold', 'zzsub-hold', 'Sub Hold', '1.0.1');
$__subEvilZip = $__subTmp . '/fixtures/zzsub-evil.zip';
$__subEvil = new ZipArchive();
$__subEvil->open($__subEvilZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$__subEvil->addFromString('../evil.php', 'x');
$__subEvil->addFromString('zzsub-evil/plugin.json', json_encode(['schema_version' => 1, 'slug' => 'zzsub-evil', 'name' => 'Evil', 'version' => '1.0.0']));
$__subEvil->close();
$__subNoManifest = $__subTmp . '/fixtures/zzsub-nomanifest.zip';
__zzsubZip($__subNoManifest, 'zzsub-nomanifest', 'zzsub-nomanifest', 'Yok', '1.0.0', false);
$__subMismatch = $__subTmp . '/fixtures/zzsub-mismatch.zip';
__zzsubZip($__subMismatch, 'zzsub-mismatch', 'zzsub-baska-slug', 'Mismatch', '1.0.0');
$__subInsValid = StoreSubmissions::inspectZip($__subFreeZip);
$__subInsEvil = StoreSubmissions::inspectZip($__subEvilZip);
$__subInsNo = StoreSubmissions::inspectZip($__subNoManifest);
$__subInsMis = StoreSubmissions::inspectZip($__subMismatch);
t('basvuru: ZIP inceleme (gecerli paket, guvensiz yol, manifest eksik/uyumsuz reddi)', ($__subInsValid['ok'] ?? false) === true && ($__subInsValid['slug'] ?? '') === 'zzsub-free' && ($__subInsValid['manifest']['name'] ?? '') === 'Sub Free' && ($__subInsEvil['ok'] ?? true) === false && str_contains((string)($__subInsEvil['error'] ?? ''), 'unsafe') && ($__subInsNo['ok'] ?? true) === false && str_contains((string)($__subInsNo['error'] ?? ''), 'plugin.json') && ($__subInsMis['ok'] ?? true) === false && str_contains((string)($__subInsMis['error'] ?? ''), 'Manifest'));

try {
    $__subPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    StoreSubmissions::ensure($__subPdo);
    StoreSubmissions::ensure($__subPdo);
    SellerManager::ensure($__subPdo);
    StoreOrders::ensure($__subPdo);
    $__subOld = ['pub' => LicenseManager::setting($__subPdo, 'store_public_key'), 'enc' => LicenseManager::setting($__subPdo, 'store_license_secret_enc'), 'domain' => LicenseManager::setting($__subPdo, 'domain')];
    foreach (['store_orders', 'licenses'] as $__t) $__subPdo->exec("DELETE FROM $__t WHERE plugin_slug LIKE 'zzsub-%'");
    $__subPdo->exec("DELETE FROM store_submissions WHERE slug LIKE 'zzsub-%' OR seller_slug LIKE 'zzsub-%'");
    $__subPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzsub-%' OR email LIKE 'zzsub-%'");
    LicenseManager::saveSetting($__subPdo, 'domain', 'https://www.ornek.test');
    LicenseManager::saveSetting($__subPdo, 'store_public_key', $__subPub);
    LicenseManager::saveSigningKey($__subPdo, $__subTmp, $__subSec);

    $__subSeller = SellerManager::create($__subPdo, ['name' => 'Sub Satici', 'email' => 'zzsub-satici@ornek.test', 'password' => 'sifre12345', 'slug' => 'zzsub-satici']);
    $__subOther = SellerManager::create($__subPdo, ['name' => 'Baska Satici', 'email' => 'zzsub-baska@ornek.test', 'password' => 'sifre12345', 'slug' => 'zzsub-baska']);

    $__subFree = StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subFreeZip, 'zzsub-free.zip', ['type' => 'free', 'price_cents' => 5000, 'currency' => 'TRY']);
    t('basvuru: ucretsiz paket yuklenir (fiyat sifirlanir, lisans gerekmez, dosya saklanir)', ($__subFree['status'] ?? '') === 'pending' && ($__subFree['slug'] ?? '') === 'zzsub-free' && ($__subFree['type'] ?? '') === 'free' && ($__subFree['price_cents'] ?? -1) === 0 && ($__subFree['license_required'] ?? true) === false && ($__subFree['author'] ?? '') === 'Sub Satici' && is_file($__subTmp . '/store/' . $__subFree['zip_file']) && hash_file('sha256', $__subTmp . '/store/' . $__subFree['zip_file']) === $__subFree['zip_sha256']);
    $__subDup = '';
    try { StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subFreeZip, 'zzsub-free.zip', ['type' => 'free']); } catch (Throwable $e) { $__subDup = $e->getMessage(); }
    $__subOtherErr = '';
    try { StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subOther, $__subFreeZip, 'zzsub-free.zip', ['type' => 'free']); } catch (Throwable $e) { $__subOtherErr = $e->getMessage(); }
    $__subPaidNoPrice = '';
    try { StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subPaidZip, 'zzsub-paid.zip', ['type' => 'paid', 'price_cents' => 0, 'currency' => 'TRY']); } catch (Throwable $e) { $__subPaidNoPrice = $e->getMessage(); }
    $__subExtErr = '';
    try { StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subFreeZip, 'zzsub-free.txt', ['type' => 'free']); } catch (Throwable $e) { $__subExtErr = $e->getMessage(); }
    t('basvuru: tekrar/başka satıcı/ücretsiz fiyat/uzantı kontrolleri', str_contains($__subDup, 'zaten bekleyen') && str_contains($__subOtherErr, 'başka bir satıcıya') && str_contains($__subPaidNoPrice, 'fiyat') && str_contains($__subExtErr, '.zip'));

    $__subPaid = StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subPaidZip, 'zzsub-paid.zip', ['type' => 'paid', 'price_cents' => 4900, 'currency' => 'TRY', 'license_required' => true]);
    t('basvuru: ucretli paket fiyat ve lisansla bekleyen olur', ($__subPaid['status'] ?? '') === 'pending' && ($__subPaid['price_cents'] ?? 0) === 4900 && ($__subPaid['license_required'] ?? false) === true && ($__subPaid['version'] ?? '') === '2.0.0');

    // Withdraw: yalnız sahibi, yalnız onaysız
    $__subWErr = '';
    try { StoreSubmissions::withdraw($__subPdo, $__subTmp, (int)$__subFree['id'], 'zzsub-baska'); } catch (Throwable $e) { $__subWErr = $e->getMessage(); }
    $__subFreeFile = (string)$__subTmp . '/store/' . $__subFree['zip_file'];
    $__subWOk = StoreSubmissions::withdraw($__subPdo, $__subTmp, (int)$__subFree['id'], 'zzsub-satici');
    t('basvuru: satici kendi bekleyen basvurusunu geri ceker (dosya silinir)', str_contains($__subWErr, 'size ait değil') && $__subWOk === true && StoreSubmissions::get($__subPdo, (int)$__subFree['id']) === null && !is_file($__subFreeFile));

    // Yeniden yükle ve onayla (ücretsiz), ücretliyi fiyat düzeltmeyle onayla
    $__subFree2 = StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subFreeZip, 'zzsub-free.zip', ['type' => 'free', 'currency' => 'TRY']);
    $__subAppFree = StoreSubmissions::approve($__subPdo, $__subTmp, (int)$__subFree2['id']);
    $__subAppPaid = StoreSubmissions::approve($__subPdo, $__subTmp, (int)$__subPaid['id'], ['price_cents' => 5900, 'currency' => 'USD', 'license_required' => true]);
    $__subCat = PluginStore::load($__subTmp);
    $__subLocalPaid = null; $__subLocalFree = null;
    foreach ((array)($__subCat['items'] ?? []) as $it) {
        if (($it['slug'] ?? '') === 'zzsub-paid') $__subLocalPaid = $it;
        if (($it['slug'] ?? '') === 'zzsub-free') $__subLocalFree = $it;
    }
    t('basvuru: onaylanan urunler yerel kataloga eklenir (fiyat/para birimi/sha/url/seller)', ($__subAppFree['status'] ?? '') === 'approved' && ($__subAppPaid['status'] ?? '') === 'approved' && ($__subAppPaid['price_cents'] ?? 0) === 5900 && ($__subAppPaid['currency'] ?? '') === 'USD' && is_array($__subLocalPaid) && ($__subLocalPaid['source'] ?? '') === 'local' && ($__subLocalPaid['zip_url'] ?? '') === 'https://www.ornek.test/store/download/zzsub-paid' && ($__subLocalPaid['sha256'] ?? '') === $__subPaid['zip_sha256'] && ($__subLocalPaid['license_required'] ?? false) === true && ($__subLocalPaid['seller_slug'] ?? '') === 'zzsub-satici' && is_array($__subLocalFree) && ($__subLocalFree['license_required'] ?? true) === false);
    LicenseManager::saveSetting($__subPdo, 'domain', 'www.ornek.test');
    $__subCatBare = PluginStore::syncLocal($__subPdo, $__subTmp);
    $__subBareItem = null;
    foreach ((array)($__subCatBare['items'] ?? []) as $it) if (($it['slug'] ?? '') === 'zzsub-paid') $__subBareItem = $it;
    t('basvuru: semasiz alan adi ayariyla da yerel katalog https adresi uretir', is_array($__subBareItem) && ($__subBareItem['zip_url'] ?? '') === 'https://www.ornek.test/store/download/zzsub-paid');
    LicenseManager::saveSetting($__subPdo, 'domain', 'https://www.ornek.test');
    PluginStore::syncLocal($__subPdo, $__subTmp);
    $__subDownload = StoreSubmissions::downloadPath($__subPdo, $__subTmp, 'zzsub-paid');
    t('basvuru: indirme yolu yalniz onayli paket icin doner ve sha tutar', $__subDownload !== null && hash_file('sha256', (string)$__subDownload) === $__subPaid['zip_sha256'] && StoreSubmissions::downloadPath($__subPdo, $__subTmp, 'zzsub-yok') === null);

    // Onaylı ücretli paketle sipariş + otomatik lisans
    $__subOrder = StoreOrders::createOrder($__subPdo, $__subTmp, (array)$__subCat, 'zzsub-paid', 'subbuyer@ornek.test', 'Sub Buyer', 'test', 'https://www.ornek.test');
    t('basvuru: onayli yerel urunle siparis ve otomatik lisans calisir', ($__subOrder['status'] ?? '') === 'paid' && ($__subOrder['license_issued'] ?? false) === true && LicenseManager::isActive($__subPdo, $__subTmp, 'zzsub-paid', 'https://www.ornek.test') === true);

    // Yayından kaldırma (onaylıyı reddet) katalogdan çıkarır
    $__subUnpub = StoreSubmissions::reject($__subPdo, $__subTmp, (int)$__subPaid['id'], 'Yayından kaldırıldı');
    $__subCat2 = PluginStore::load($__subTmp);
    $__subStill = false;
    foreach ((array)($__subCat2['items'] ?? []) as $it) if (($it['slug'] ?? '') === 'zzsub-paid') $__subStill = true;
    t('basvuru: onayli urun yayindan kaldirilinca katalogdan cikar', ($__subUnpub['status'] ?? '') === 'rejected' && ($__subUnpub['review_note'] ?? '') === 'Yayından kaldırıldı' && $__subStill === false);

    // Reddedilen başvuru yeniden yüklenince güncellenir
    $__subOldFile = (string)$__subPaid['zip_file'];
    $__subResub = StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subPaidZip, 'zzsub-paid.zip', ['type' => 'paid', 'price_cents' => 6900, 'currency' => 'TRY', 'license_required' => true]);
    t('basvuru: reddedilen basvuru yeniden yuklenince ayni kayit guncellenir', (int)$__subResub['id'] === (int)$__subPaid['id'] && ($__subResub['status'] ?? '') === 'pending' && ($__subResub['price_cents'] ?? 0) === 6900 && empty($__subResub['review_note']) && $__subResub['zip_file'] !== $__subOldFile && !is_file(rtrim($__subTmp, '/') . '/store/' . $__subOldFile));

    // Bekleyen başvuru reddi + not zorunlu; onaylı değilken indirilemez
    $__subHold = StoreSubmissions::submitFile($__subPdo, $__subTmp, $__subSeller, $__subHoldZip, 'zzsub-hold.zip', ['type' => 'free']);
    $__subNoteErr = '';
    try { StoreSubmissions::reject($__subPdo, $__subTmp, (int)$__subHold['id'], ''); } catch (Throwable $e) { $__subNoteErr = $e->getMessage(); }
    t('basvuru: onaysiz paket indirilemez ve red nedeni zorunlu', StoreSubmissions::downloadPath($__subPdo, $__subTmp, 'zzsub-hold') === null && str_contains($__subNoteErr, 'Red nedeni'));
    $__subHoldRej = StoreSubmissions::reject($__subPdo, $__subTmp, (int)$__subHold['id'], 'Aciklama eksik');
    $__subDel = StoreSubmissions::delete($__subPdo, $__subTmp, (int)$__subHold['id']);
    t('basvuru: admin reddedebilir ve silebilir (dosya da silinir)', ($__subHoldRej['status'] ?? '') === 'rejected' && ($__subHoldRej['review_note'] ?? '') === 'Aciklama eksik' && $__subDel === true && StoreSubmissions::get($__subPdo, (int)$__subHold['id']) === null);

    // Onaylı satıcı geri çekemez
    $__subW2 = '';
    try { StoreSubmissions::withdraw($__subPdo, $__subTmp, (int)$__subFree2['id'], 'zzsub-satici'); } catch (Throwable $e) { $__subW2 = $e->getMessage(); }
    t('basvuru: onayli urun satici tarafindan geri cekilemez', str_contains($__subW2, 'Yayındaki'));

    // Temizlik
    foreach (StoreSubmissions::all($__subPdo) as $row) if (str_starts_with((string)$row['slug'], 'zzsub-')) StoreSubmissions::delete($__subPdo, $__subTmp, (int)$row['id']);
    $__subPdo->exec("DELETE FROM store_orders WHERE plugin_slug LIKE 'zzsub-%'");
    $__subPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzsub-%'");
    $__subPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzsub-%' OR email LIKE 'zzsub-%'");
    LicenseManager::saveSetting($__subPdo, 'store_public_key', $__subOld['pub']);
    LicenseManager::saveSetting($__subPdo, 'store_license_secret_enc', $__subOld['enc']);
    LicenseManager::saveSetting($__subPdo, 'domain', $__subOld['domain']);
    $__subClear = static function (string $d) use (&$__subClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__subClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__subClear($__subTmp);
} catch (Throwable $e) {
    echo 'SKIP basvuru db testleri: ' . $e->getMessage() . "\n";
}

$__subFiles = ['database/migrations/069_store_submissions.php', 'admin/lib/StoreSubmissions.php', 'admin/api/store_submissions.php', 'public/admin/api/store_submissions.php', 'public/store-catalog.php', 'public/store-download.php', 'src/features/operations/moderation-page.tsx', 'docs/STORE_SUBMISSIONS.md'];
$__subMissing = array_values(array_filter($__subFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__subRouterSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php');
$__subSellerSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/admin/seller.php');
$__subMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__subMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__subRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
$__subPluginStore = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/PluginStore.php');
t('basvuru: modul dosyalari, rotalar, satici formu ve menu ayarli', $__subMissing === [] && str_contains($__subRouterSrc, '/store/catalog.json') && str_contains($__subRouterSrc, '/store/download/') && str_contains($__subSellerSrc, 'enctype="multipart/form-data"') && str_contains($__subSellerSrc, 'submit_product') && str_contains($__subMods, "'store_moderation' =>") && str_contains($__subMods, 'Ürün Moderasyonu') && str_contains($__subMl, "'store_moderation'") && str_contains($__subMl, "'store_moderation' => 'admin'") && str_contains($__subRouter, "path: 'urun-moderasyonu'") && str_contains($__subPluginStore, 'function syncLocal') && str_contains($__subPluginStore, 'function localItems'));



// --- Satici hakedis takibi ---
require_once dirname(__DIR__, 2) . '/admin/lib/SellerPayouts.php';
$__payKp = sodium_crypto_sign_keypair();
$__payPub = base64_encode(sodium_crypto_sign_publickey($__payKp));
$__paySec = base64_encode(sodium_crypto_sign_secretkey($__payKp));
try {
    $__payPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    StoreOrders::ensure($__payPdo);
    SellerPayouts::ensure($__payPdo);
    $__payOld = ['pub' => LicenseManager::setting($__payPdo, 'store_public_key'), 'enc' => LicenseManager::setting($__payPdo, 'store_license_secret_enc'), 'domain' => LicenseManager::setting($__payPdo, 'domain')];
    $__payPdo->exec("DELETE FROM seller_payouts WHERE seller_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM store_orders WHERE plugin_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzpay-%' OR email LIKE 'zzpay-%'");
    LicenseManager::saveSetting($__payPdo, 'domain', 'https://www.ornek.test');
    LicenseManager::saveSetting($__payPdo, 'store_public_key', $__payPub);
    $__payStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-payout-' . bin2hex(random_bytes(4));
    mkdir($__payStore, 0777, true);
    LicenseManager::saveSigningKey($__payPdo, $__payStore, $__paySec);

    $__paySeller = SellerManager::create($__payPdo, ['name' => 'Pay Satici', 'email' => 'zzpay-satici@ornek.test', 'password' => 'sifre12345', 'slug' => 'zzpay-satici', 'commission_rate' => '20']);
    $__payOther = SellerManager::create($__payPdo, ['name' => 'Pay Baska', 'email' => 'zzpay-baska@ornek.test', 'password' => 'sifre12345', 'slug' => 'zzpay-baska', 'commission_rate' => '10']);

    $__payCat = PluginStore::normalize(['schema_version' => 1, 'items' => [
        ['slug' => 'zzpay-prod', 'name' => 'Pay TRY', 'version' => '1.0.0', 'type' => 'paid', 'license_required' => true, 'price_cents' => 10000, 'currency' => 'TRY', 'seller_slug' => 'zzpay-satici', 'zip_url' => 'https://dl.ornek.test/zzpay-prod.zip', 'sha256' => str_repeat('a', 64)],
        ['slug' => 'zzpay-prod-usd', 'name' => 'Pay USD', 'version' => '1.0.0', 'type' => 'paid', 'license_required' => true, 'price_cents' => 2000, 'currency' => 'USD', 'seller_slug' => 'zzpay-satici', 'zip_url' => 'https://dl.ornek.test/zzpay-prod-usd.zip', 'sha256' => str_repeat('b', 64)],
        ['slug' => 'zzpay-prod-other', 'name' => 'Pay Baska', 'version' => '1.0.0', 'type' => 'paid', 'license_required' => true, 'price_cents' => 4000, 'currency' => 'TRY', 'seller_slug' => 'zzpay-baska', 'zip_url' => 'https://dl.ornek.test/zzpay-prod-other.zip', 'sha256' => str_repeat('c', 64)],
    ]]);
    $__payO1 = StoreOrders::createOrder($__payPdo, $__payStore, $__payCat, 'zzpay-prod', 'pay1@ornek.test', '', 'test', 'https://www.ornek.test');
    $__payO2 = StoreOrders::createOrder($__payPdo, $__payStore, $__payCat, 'zzpay-prod', 'pay2@ornek.test', '', 'test', 'https://www.ornek.test');
    $__payO3 = StoreOrders::createOrder($__payPdo, $__payStore, $__payCat, 'zzpay-prod-usd', 'pay3@ornek.test', '', 'test', 'https://www.ornek.test');
    $__payO4 = StoreOrders::createOrder($__payPdo, $__payStore, $__payCat, 'zzpay-prod', 'pay4@ornek.test', '', 'manual', 'https://www.ornek.test');
    $__payO5 = StoreOrders::createOrder($__payPdo, $__payStore, $__payCat, 'zzpay-prod-other', 'pay5@ornek.test', '', 'test', 'https://www.ornek.test');
    $__payAv = SellerPayouts::availableByCurrency($__payPdo, 'zzpay-satici', 20.0);
    t('hakedis: kullanilabilir bakiye yalniz odenmis ve kilitlenmemis siparislerden hesaplanir', ($__payO1['status'] ?? '') === 'paid' && ($__payO4['status'] ?? '') === 'pending' && ($__payAv['TRY']['orders'] ?? 0) === 2 && ($__payAv['TRY']['gross_cents'] ?? 0) === 20000 && ($__payAv['TRY']['commission_cents'] ?? 0) === 4000 && ($__payAv['TRY']['net_cents'] ?? 0) === 16000 && ($__payAv['USD']['orders'] ?? 0) === 1 && ($__payAv['USD']['net_cents'] ?? 0) === 1600);

    $__payReq = SellerPayouts::request($__payPdo, 'zzpay-satici', 'TRY');
    $__payO1Row = $__payPdo->query('SELECT payout_id FROM store_orders WHERE id = ' . (int)$__payO1['id'])->fetch();
    $__payO3Row = $__payPdo->query('SELECT payout_id FROM store_orders WHERE id = ' . (int)$__payO3['id'])->fetch();
    t('hakedis: talep olusturulur, siparisler kilitlenir ve komisyon/net dogru', str_starts_with((string)($__payReq['payout_no'] ?? ''), 'HP') && ($__payReq['status'] ?? '') === 'requested' && ($__payReq['currency'] ?? '') === 'TRY' && ($__payReq['gross_cents'] ?? 0) === 20000 && ($__payReq['commission_cents'] ?? 0) === 4000 && ($__payReq['amount_cents'] ?? 0) === 16000 && ($__payReq['order_count'] ?? 0) === 2 && (int)($__payO1Row['payout_id'] ?? 0) === (int)$__payReq['id'] && (int)($__payO3Row['payout_id'] ?? 0) !== (int)$__payReq['id']);
    $__payAv2 = SellerPayouts::availableByCurrency($__payPdo, 'zzpay-satici', 20.0);
    $__payDup = '';
    try { SellerPayouts::request($__payPdo, 'zzpay-satici', 'TRY'); } catch (Throwable $e) { $__payDup = $e->getMessage(); }
    t('hakedis: kilitlenen bakiye tekrar talep edilemez', !isset($__payAv2['TRY']) && ($__payAv2['USD']['net_cents'] ?? 0) === 1600 && str_contains($__payDup, 'uygun hakediş'));
    $__payReqUsd = SellerPayouts::request($__payPdo, 'zzpay-satici', 'USD');
    t('hakedis: farkli para birimi ayri talep acar', ($__payReqUsd['status'] ?? '') === 'requested' && ($__payReqUsd['currency'] ?? '') === 'USD' && ($__payReqUsd['amount_cents'] ?? 0) === 1600 && ($__payReqUsd['order_count'] ?? 0) === 1);

    $__payPaid = SellerPayouts::markPaid($__payPdo, (int)$__payReq['id'], 'Havale yapildi', 'BANKA-1');
    $__payPaidAgain = '';
    try { SellerPayouts::markPaid($__payPdo, (int)$__payReq['id']); } catch (Throwable $e) { $__payPaidAgain = $e->getMessage(); }
    $__payBal = SellerPayouts::balances($__payPdo, 'zzpay-satici', 20.0);
    t('hakedis: odendi isaretlenir, ikinci isaretleme reddedilir, bakiyeler guncellenir', ($__payPaid['status'] ?? '') === 'paid' && ($__payPaid['payout_ref'] ?? '') === 'BANKA-1' && ($__payPaid['admin_note'] ?? '') === 'Havale yapildi' && ($__payPaid['processed_at'] ?? '') !== '' && str_contains($__payPaidAgain, 'Yalnız bekleyen') && ($__payBal['paid']['TRY'] ?? 0) === 16000 && ($__payBal['requested']['USD'] ?? 0) === 1600 && !isset($__payBal['available']['TRY']));

    $__payNoteErr = '';
    try { SellerPayouts::reject($__payPdo, (int)$__payReqUsd['id'], ''); } catch (Throwable $e) { $__payNoteErr = $e->getMessage(); }
    $__payRej = SellerPayouts::reject($__payPdo, (int)$__payReqUsd['id'], 'IBAN hatali');
    $__payO3Row2 = $__payPdo->query('SELECT payout_id FROM store_orders WHERE id = ' . (int)$__payO3['id'])->fetch();
    $__payAv3 = SellerPayouts::availableByCurrency($__payPdo, 'zzpay-satici', 20.0);
    t('hakedis: red nedeni zorunlu, reddedilen talebin siparisleri serbest kalir', str_contains($__payNoteErr, 'Red nedeni') && ($__payRej['status'] ?? '') === 'rejected' && ($__payRej['admin_note'] ?? '') === 'IBAN hatali' && $__payO3Row2['payout_id'] === null && ($__payAv3['USD']['net_cents'] ?? 0) === 1600 && ($__payAv3['USD']['orders'] ?? 0) === 1);
    $__payReqUsd2 = SellerPayouts::request($__payPdo, 'zzpay-satici', 'USD');
    t('hakedis: reddedilen bakiye yeniden talep edilebilir (yeni kayit)', (int)$__payReqUsd2['id'] !== (int)$__payReqUsd['id'] && ($__payReqUsd2['status'] ?? '') === 'requested' && ($__payReqUsd2['amount_cents'] ?? 0) === 1600);

    $__payBalOther = SellerPayouts::balances($__payPdo, 'zzpay-baska', 10.0);
    t('hakedis: satir bazli satici izolasyonu ve komisyon orani', ($__payBalOther['available']['TRY']['net_cents'] ?? 0) === 3600 && ($__payBalOther['available']['TRY']['orders'] ?? 0) === 1 && $__payBalOther['requested'] === []);
    $__payAll = SellerPayouts::all($__payPdo);
    $__payMine = SellerPayouts::forSeller($__payPdo, 'zzpay-satici');
    $__payNames = array_column(array_filter($__payAll, static fn($p) => str_starts_with((string)$p['seller_slug'], 'zzpay-')), 'seller_name', 'id');
    $__payStats = SellerPayouts::stats($__payPdo);
    t('hakedis: listeleme, satici adi, stats ve satir sahipligi', count($__payMine) === 3 && ($__payNames[$__payReq['id']] ?? '') === 'Pay Satici' && ($__payStats['paid'] ?? 0) >= 1 && ($__payStats['requested_totals']['USD'] ?? 0) >= 1600 && SellerPayouts::forSeller($__payPdo, 'zzpay-baska') === []);

    // Temizlik
    $__payPdo->exec("DELETE FROM seller_payouts WHERE seller_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM store_orders WHERE plugin_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM licenses WHERE plugin_slug LIKE 'zzpay-%'");
    $__payPdo->exec("DELETE FROM sellers WHERE slug LIKE 'zzpay-%' OR email LIKE 'zzpay-%'");
    LicenseManager::saveSetting($__payPdo, 'store_public_key', $__payOld['pub']);
    LicenseManager::saveSetting($__payPdo, 'store_license_secret_enc', $__payOld['enc']);
    LicenseManager::saveSetting($__payPdo, 'domain', $__payOld['domain']);
    $__payClear = static function (string $d) use (&$__payClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__payClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__payClear($__payStore);
} catch (Throwable $e) {
    echo 'SKIP hakedis db testleri: ' . $e->getMessage() . "\n";
}

$__payFiles = ['database/migrations/070_seller_payouts.php', 'admin/lib/SellerPayouts.php', 'admin/api/payouts.php', 'public/admin/api/payouts.php', 'src/features/operations/payouts-page.tsx', 'docs/PAYOUTS.md'];
$__payMissing = array_values(array_filter($__payFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__paySellerSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/admin/seller.php');
$__payMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__payMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__payRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
t('hakedis: modul dosyalari, satici portali formu ve menu ayarli', $__payMissing === [] && str_contains($__paySellerSrc, 'request_payout') && str_contains($__paySellerSrc, 'Hakedişler') && str_contains($__payMods, "'payouts' =>") && str_contains($__payMods, 'Hakedişler') && str_contains($__payMl, "'payouts'") && str_contains($__payMl, "'payouts' => 'admin'") && str_contains($__payRouter, "path: 'hakedisler'"));



