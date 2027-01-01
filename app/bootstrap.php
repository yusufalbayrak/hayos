<?php
// HayOS canonical bootstrap: config + DB + middleware. Tum API uclari bunu kullanir.
// Tek global sozlesme: $config (dizi). $cfg/$db paralel global birakilmaz.
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/autoload.php';
require_once dirname(__DIR__) . '/admin/lib/Debug.php';
require_once dirname(__DIR__) . '/admin/lib/ModuleAccess.php';

use MiniCms\Http\Middleware;
use MiniCms\Http\Response;

$config = [];
$defaultsFile = dirname(__DIR__) . '/config/defaults.php';
if (is_file($defaultsFile)) $config = (array)require $defaultsFile;

$dbCreds = (function (): array {
    require_once dirname(__DIR__) . '/admin/lib/config-loader.php';
    $c = panel_config();
    if (!$c) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'config']);
        exit;
    }
    return $c;
})();

// Canonical path cozumu: storage/themes, storage/releases, site kok.
$__root = dirname(__DIR__);
$__storage = (string)($config['system']['storage_path'] ?? '');
if ($__storage === '') $__storage = $__root . '/storage';
$__public = $__root . '/public';
// Yayin dizini ovetload'i (testler icin): HAYOS_PUBLIC_DIR verilirse theme
// publish ve ilgili yol cozumleri gercek public/ yerine bu dizine yazar.
$__envPublic = getenv('HAYOS_PUBLIC_DIR');
if ($__envPublic !== false && $__envPublic !== '') $__public = rtrim($__envPublic, '/');
$config['paths'] = [
    'root' => $__root,
    'storage' => $__storage,
    'themes_dir' => $__storage . '/themes',
    'releases_dir' => $__storage . '/releases',
    'uploads_dir' => $__storage . '/uploads',
    'logs_dir' => $__storage . '/logs',
    'site_root' => $__root,
    // public/ tek canonical document root (Faz 8).
    'public' => $__public,
];
Debug::setLogDir($config['paths']['logs_dir']);
// Kanitlanmis log dizini cozumleyicisi: app/Support/LogDir.php (bootstrap'dan
// bagimsiz; public/router.php ve health.php bootstrap YUKLEMEZ).
require_once dirname(__DIR__) . '/app/Support/LogDir.php';

// Gizli yapilandirmadaki features gecersiz kilar (or. plugins, theme_php).
$__sdir = function_exists('panel_secrets_dir') ? panel_secrets_dir() : '';
if ($__sdir !== '' && is_file($__sdir . '/config.php')) {
    $__sec = require $__sdir . '/config.php';
    if (is_array($__sec) && isset($__sec['features']) && is_array($__sec['features'])) {
        $config['features'] = array_merge((array)($config['features'] ?? []), $__sec['features']);
    }
}
unset($__sdir, $__sec);

// Yerel eklentiler (kapaliysa sifir dosya okunur).
\MiniCms\Support\Plugins::load($config, (string)$config['paths']['storage']);

// Middleware: guvenlik basliklari + oturum (idle/absolute timeout).
Middleware::boot();

try {
    $pdo = \MiniCms\Support\DbConnection::connect($dbCreds, 'bootstrap');
} catch (Throwable $e) {
    $__dbTransient = \MiniCms\Support\DbConnection::isTransient($e->getMessage());
    \MiniCms\Support\DbConnection::failResponse($__dbTransient);
}

// Manifestli eklentiler (storage/plugins/<slug>/plugin.json), DB'de enabled=1.
// Hata veren eklenti atlanir, durumu panelde 'error' olarak gorunur.
\MiniCms\Support\Plugins::boot($pdo, (string)$config['paths']['storage']);

function body(): array
{
    // JSON body boyut siniri (DoS korumasi): 1 MB.
    $maxBytes = 1048576;
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len > $maxBytes) {
        Response::fail('too_large', 413);
    }
    $raw = file_get_contents('php://input') ?: '';
    if (strlen($raw) > $maxBytes) {
        Response::fail('too_large', 413);
    }
    if ($raw === '') return $_POST;
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    // Multipart/form-data (dosya yukleme) JSON degil: $_POST kullan.
    if ($contentType !== '' && !str_contains($contentType, 'json') && !str_contains($contentType, 'text/plain')) {
        $d = json_decode($raw, true);
        return is_array($d) ? $d : $_POST;
    }
    $d = json_decode($raw, true);
    if (is_array($d)) return $d;
    // JSON beyan edilmis veya JSON gorunumlu ama bozuk govde.
    Response::fail('bad_json', 400);
    return [];
}
function out($data, int $code = 200): void
{
    Response::json($data, $code);
}
function fail(string $error, int $code = 400, array $extra = []): void
{
    // Mesaj her zaman insan dilinde gonderilir: panel "message" yoksa jenerik
    // "Islem tamamlanamadi" gostermek zorunda kalir ve kullanicinin tasadugu
    // hata (eksik alan, yanlis uzunluk, kota) ekranda gorunmez. Harita
    // Response::messageFor() icinde tek kaynak olarak tutulur.
    if (!isset($extra['message']) || !is_string($extra['message']) || $extra['message'] === '') {
        $extra = \MiniCms\Http\Response::messageFor($error) + $extra;
    }
    Debug::logApiFail($error, $code, $extra);
    out(['ok' => false, 'error' => $error] + $extra, $code);
}
function adminId(): ?int
{
    $id = $_SESSION['admin_id'] ?? null;
    return is_int($id) && $id > 0 ? $id : null;
}
// Draft paylasim tokenlari icin gizli anahtar. Oncelik ortam degiskeni;
// yoksa guvenli dizinde (~/.panel-secrets/share.key) uretilip saklanir.
// Boylece varsayilan kurulumda ether kabuk degismez ve tokenlar forge edilemez.
function share_secret(): string
{
    static $secret = false;
    if ($secret !== false) return $secret;
    $env = getenv('MINICMS_SHARE_SECRET');
    if ($env === false && isset($_ENV['MINICMS_SHARE_SECRET'])) $env = (string)$_ENV['MINICMS_SHARE_SECRET'];
    if (is_string($env) && strlen($env) >= 32) return $secret = $env;
    $dir = function_exists('panel_secrets_dir') ? panel_secrets_dir() : '';
    if ($dir === '') return $secret = '';
    @mkdir($dir, 0700, true);
    $file = $dir . '/share.key';
    if (@is_file($file)) {
        $stored = (string)@file_get_contents($file);
        if (strlen($stored) >= 32) return $secret = $stored;
    }
    try {
        $key = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    } catch (Throwable $e) {
        return $secret = '';
    }
    $fd = @fopen($file, 'x');
    if ($fd === false || !@flock($fd, LOCK_EX)) {
        if (is_resource($fd)) fclose($fd);
        return $secret = '';
    }
    fwrite($fd, $key);
    fflush($fd);
    flock($fd, LOCK_UN);
    fclose($fd);
    @chmod($file, 0600);
    return $secret = $key;
}
// Firsatci zamanlayici: cron kurulmamissa bile vadesi gelen icerik,
// kimlikli panel trafiginde en fazla dakikada bir uretilir.
// Asla istegi bozmaz: her hata yalnizca loga duser.
function maybe_publish_due(): void
{
    try {
        global $pdo;
        if (!($pdo instanceof PDO)) return;
        // Zamanlanmis yayin kapaliysa tetikleme (ayar).
        if (function_exists('feature_enabled') && !feature_enabled($pdo, 'feature_scheduled_publish', true)) return;
        $mark = hayos_log_dir() . '/publish-due.last';
        $now = time();
        if (@is_file($mark) && ($now - (int)@filemtime($mark)) < 60) return;
        $lock = @fopen($mark . '.lock', 'c');
        if ($lock === false) return;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return;
            if (@is_file($mark) && ($now - (int)@filemtime($mark)) < 60) return;
            require_once dirname(__DIR__) . '/admin/lib/publish-due.php';
            if (!function_exists('hayos_publish_due')) return;
            hayos_publish_due($pdo);
            // Gunluk SEO indeks/trafik tazeleme (GSC/Bing/Yandex): panel trafigi
            // en azindan gunde bir kez tetikler; cron varsa o da ayni fonksiyonu cagirir.
            try {
                require_once dirname(__DIR__) . '/admin/lib/seo-index-due.php';
                $seoStorage = rtrim((string)($GLOBALS['config']['paths']['storage'] ?? dirname(__DIR__) . '/storage'), '/');
                hayos_seo_index_due($pdo, $seoStorage);
            } catch (Throwable $e) {
                error_log('seo-index-due auto: ' . $e->getMessage());
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    } catch (Throwable $e) {
        error_log('publish-due auto: ' . $e->getMessage());
    }
}
function requireAuth(): int
{
    global $pdo;
    $id = adminId();
    if (!$id) fail('auth', 401);
    try {
        $check = $pdo->prepare('SELECT status, role, totp_required, totp_secret FROM admins WHERE id = ? LIMIT 1');
        $check->execute([$id]);
        $me = $check->fetch();
    } catch (Throwable $e) {
        // 042 oncesi sema: yalniz varlik kontrolu, zorunluluk yok.
        $check = $pdo->prepare('SELECT 1 FROM admins WHERE id = ? LIMIT 1');
        $check->execute([$id]);
        $me = $check->fetchColumn() ? ['totp_required' => 0, 'totp_secret' => 'x'] : false;
    }
    if (!$me) {
        $_SESSION = [];
        session_destroy();
        fail('auth', 401);
    }
    // Devre disi admin oturumu dolana kadar yetkili kalmaz: status her istekte
    // denetlenir, oturum aninda iptal edilir (login'deki kontrollerle ayni).
    if (($me['status'] ?? 'active') !== 'active') {
        $_SESSION = [];
        session_destroy();
        fail('auth', 401);
    }
    // Rol her istekte veritabanindan okunur : merkezde yapilan rol degisiklikleri
    // yeniden oturum açilmadan etkili olur (eski/yuksek rolde kalan oturum = yetki kalintisi).
    // Geçersiz/boş DB rolü -> oturumdaki ESKI role düşmez. Düşerse yorumun
    // vaat ettiği yetki iptali gerçekleşmez (rol kaldırma/iptal sessizce
    // etkisiz kalır). Yetkisiz kalan tek deger '' -> Access::allows fail-closed.
    $role = (string)($me['role'] ?? '');
    if (!in_array($role, ['admin', 'editor', 'author'], true)) $role = '';
    $_SESSION['admin_role'] = $role;
    // TOTP kurulum zorunlulugu: secret yoksa yalniz kurulum uclari acik.
    // (router.php uzerinden calisildiginda SCRIPT_NAME router olur; URI esastir.)
    if (!empty($me['totp_required']) && empty($me['totp_secret'])) {
        $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        $script = basename($path) !== '' ? basename($path) : basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if (!in_array($script, ['totp.php', 'auth_me.php', 'auth_logout.php'], true)) {
            fail('totp_setup', 403);
        }
    }
    // Paket + rol kapisi: API ucu bir modüle bagliysa modulun paketi ve
    // minimum rolu burada tek merkezde uygulanir. Modulsuz auth/health/izleme
    // uclari ModuleAccess'ta public listede oldugu icin etkilenmez.
    $apiPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
    $apiScript = basename($apiPath) !== '' ? basename($apiPath) : basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!\ModuleAccess::allowsEndpoint($apiScript, $role, \ModuleAccess::edition($pdo), $_GET)) {
        fail('forbidden', 403);
    }
    Middleware::csrfCheck();
    maybe_publish_due();
    return $id;
}
function currentRole(): string
{
    $r = $_SESSION['admin_role'] ?? '';
    return in_array($r, ['admin', 'editor', 'author'], true) ? $r : '';
}
function requireRole(string $need): int
{
    $id = requireAuth();
    if (!\MiniCms\Http\Access::allows(currentRole(), $need)) {
        fail('forbidden', 403);
    }
    return $id;
}
function audit(string $action, string $detail = ''): void
{
    global $pdo;
    try {
        $pdo->prepare('INSERT INTO audit_log (admin_id, action, detail) VALUES (?, ?, ?)')
            ->execute([(int)($_SESSION['admin_id'] ?? 0), mb_substr($action, 0, 64), mb_substr($detail, 0, 255)]);
    } catch (Throwable $e) {
        error_log('audit: ' . $e->getMessage());
    }
}

/** @return array{ok:bool,error?:string,message:string,release?:string} */
function site_rebuild(): array
{
    global $pdo, $config;
    return (new \MiniCms\Services\PublicationService($pdo, $config))->rebuild();
}

/** @param array<string,mixed> $payload @param array<string,mixed> $publication */
function out_with_publication(array $payload, array $publication, int $code = 200): void
{
    if (empty($publication['ok'])) {
        out(['ok' => false, 'error' => 'publish_failed', 'saved' => true, 'publication' => $publication] + $payload, 500);
    }
    out(['ok' => true, 'publication' => $publication] + $payload, $code);
}

// Global yardimcilar tek kaynaktan gelir.
if (!function_exists('clean_body') || !function_exists('publish_rules') || !function_exists('slugify')) {
    require_once dirname(__DIR__) . '/app/Support/Content.php';
}

// Saat dilimi: ayar timezone gecerliyse PHP + MySQL oturumu ona hizalanir.
// (Content.php yuklendikten sonra; hizli cikis guard'i function_exists.)
if (function_exists('apply_timezone') && isset($pdo) && $pdo instanceof PDO) {
    // Bos catch sessiz veri bozulmasiydi: apply_timezone hem
    // date_default_timezone_set() hem SET time_zone yapiyor. Ikisi de
    // basarisiz olursa zamanlanmis yayin YANLIS saatte tetiklenir ve
    // tarih serileri kayar; hicbir iz kalmaz. Artik loglanir.
    try { apply_timezone($pdo); } catch (Throwable $e) {
        error_log('apply_timezone basarisiz: ' . $e->getMessage());
    }
}
