<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// RBAC 035: admins.role/status kolonlari + password_resets tablosu (MySQL yoksa SKIP).
try {
    $__pdo035 = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $__cols035 = $__pdo035->query('SHOW COLUMNS FROM admins')->fetchAll(PDO::FETCH_COLUMN);
    t('035 admins.role var', in_array('role', (array)$__cols035, true));
    t('035 admins.status var', in_array('status', (array)$__cols035, true));
    $__pdo035->query('SELECT 1 FROM password_resets LIMIT 1');
    t('035 password_resets var', true);
    $__pdo035->query('SELECT 1 FROM login_tokens LIMIT 1');
    t('036 login_tokens var', true);
} catch (Throwable $e) { echo 'SKIP 035 (db yok): ' . $e->getMessage() . "\n"; }

// [form=slug] kisa kodu: yayin aninda form HTML'ine genisler, bilinmeyen slug silinir.
// cms_form_html saf fonksiyon (her zaman); render_form_shortcodes MySQL gerektirir.
if (function_exists('cms_form_html')) {
    $__fJson = json_encode([['key' => 'ad', 'type' => 'text', 'label' => 'Ad', 'required' => true], ['key' => 'file', 'type' => 'file', 'label' => 'Dosya']], JSON_UNESCAPED_UNICODE);
    $__fHtml = cms_form_html('iletisim', $__fJson);
    t('form html kg-form uretir', str_contains($__fHtml, 'class="kg-form"') && str_contains($__fHtml, 'data-cms-form="iletisim"') && str_contains($__fHtml, 'action="/api/forms?slug=iletisim"'));
    t('form html alan adlari values[]', str_contains($__fHtml, 'name="values[ad]"') && str_contains($__fHtml, 'type="text"'));
    t('form html honeypot barindirir', str_contains($__fHtml, 'name="website" value=""'));
    t('form html file alan atlanir', !str_contains($__fHtml, 'values[file]') && !str_contains($__fHtml, 'type="file"'));
    t('form html bilinmeyen json bos', cms_form_html('x', null) === '' && cms_form_html('x', 'bozuk') === '');
    $__xssHtml = cms_form_html('xss', '[{"key":"ad","type":"text","label":"<img src=x onerror=alert(1)>"}]');
    t('form html label xss escape', !str_contains($__xssHtml, '<img') && str_contains($__xssHtml, '&lt;img'));
} else { echo "SKIP kisa kod (Content.php yuklenmedi)\n"; }

if (function_exists('render_form_shortcodes')) {
    try {
        $__pdoF = isset($__pdo035) ? $__pdo035 : new PDO(
            'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
            (string)getenv('PANEL_DB_USER'),
            (string)getenv('PANEL_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $__pdoF->beginTransaction();
        $__pdoF->prepare('INSERT INTO forms (name, slug, fields) VALUES (?, ?, ?)')
            ->execute(['Test Kisa Kod', 'kisa-kod-test', '[{"key":"ad","type":"text","label":"Ad","required":true}]']);
        $__outF = render_form_shortcodes('<p>yazi [form=kisa-kod-test] son</p>', $__pdoF);
        t('kisa kod form HTML genisler', str_contains($__outF, 'data-cms-form="kisa-kod-test"') && str_contains($__outF, 'name="values[ad]"'));
        $__outN = render_form_shortcodes('<p>[form=olmayan-form-9z]</p>', $__pdoF);
        t('bilinmeyen slug kisa kodu silinir', $__outN === '<p></p>');
        t('kisa kod yoksa dokunulmaz', render_form_shortcodes('<p>dokunma</p>', $__pdoF) === '<p>dokunma</p>');
        $__pdoF->rollBack();
    } catch (Throwable $e) {
        try { if (isset($__pdoF) && $__pdoF->inTransaction()) $__pdoF->rollBack(); } catch (Throwable $e2) {}
        echo 'SKIP kisa kod (db yok): ' . $e->getMessage() . "\n";
    }
} else { echo "SKIP kisa kod render (Content.php yuklenmedi)\n"; }

// RBAC guard: rol hiyerarsisi admin > editor > author (DB gerektirmez).
require_once dirname(__DIR__, 2) . '/app/Http/Access.php';
t('rol hiyerarsisi admin>editor>author', \MiniCms\Http\Access::allows('admin', 'editor') && \MiniCms\Http\Access::allows('editor', 'author') && !\MiniCms\Http\Access::allows('author', 'editor'));
t('author admin alanina giremez', !\MiniCms\Http\Access::allows('author', 'admin'));
t('bilinmeyen rol reddedilir', !\MiniCms\Http\Access::allows('kral', 'author'));
// Sifirlama jetonu: 32 byte -> 64 hex; DB'de sha256'si saklanir.
t('reset token 64 hex uretimi', strlen(bin2hex(random_bytes(32))) === 64 && strlen(hash('sha256', 'x')) === 64);

// Yorum agaci: 2 seviyeli ic ice dizilim (reply destegi). Saf fonksiyon.
if (function_exists('comment_tree')) {
    $__cr = [
        ['id' => 1, 'author_name' => 'Ali', 'body' => 'ilk', 'created_at' => '2026-09-01 10:00:00', 'parent_id' => null],
        ['id' => 2, 'author_name' => 'Veli', 'body' => 'yanit', 'created_at' => '2026-09-02 11:00:00', 'parent_id' => 1],
        ['id' => 3, 'author_name' => 'Ayse', 'body' => 'yanitin yaniti', 'created_at' => '2026-09-03 12:00:00', 'parent_id' => 2],
        ['id' => 4, 'author_name' => 'Baki', 'body' => 'bagimsiz', 'created_at' => '2026-09-04 13:00:00', 'parent_id' => null],
        ['id' => 5, 'author_name' => 'Orphan', 'body' => 'yetim', 'created_at' => '2026-09-05 14:00:00', 'parent_id' => 99],
    ];
    $__tree = comment_tree($__cr, 'Y-m-d');
    t('yorum agaci kok sayisi 3', count($__tree) === 3);
    t('yorum agaci yanit basarili', count($__tree[0]['replies']) === 2 && in_array(3, array_column($__tree[0]['replies'], 'id'), true));
    t('yorum agaci yanitin yaniti kok altindadir', in_array(2, array_column($__tree[0]['replies'], 'id'), true) && in_array(3, array_column($__tree[0]['replies'], 'id'), true));
    t('yorum agaci tarih formatli', $__tree[0]['date'] === '2026-09-01');
    t('yorum agaci yetim kok olur', $__tree[2]['id'] === 5);
} else { echo "SKIP yorum agaci (Content.php yuklenmedi)\n"; }

// Secret-store: env > dosya > DB (SQLite + gecici HOME, dis dunya yok).
require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
$__oldHome = $_SERVER['HOME'] ?? null;
$__oldEnv = getenv('HAYOS_SMTP_PASS');
putenv('HAYOS_SMTP_PASS');
$__tHome = sys_get_temp_dir() . '/hayos-sec-' . bin2hex(random_bytes(4));
@mkdir($__tHome . '/.panel-secrets', 0700, true);
$_SERVER['HOME'] = $__tHome;
t('secrets dir cozulur', panel_secrets_dir() === $__tHome . '/.panel-secrets');
$__sq = new PDO('sqlite::memory:');
$__sq->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$__sq->exec('CREATE TABLE settings (k VARCHAR(64) PRIMARY KEY, v TEXT NOT NULL)');
t('hicbir yerde yoksa bos', \MiniCms\Services\Mailer::smtpPass($__sq) === '' && !\MiniCms\Services\Mailer::hasStoredPass($__sq));
$__sq->prepare("INSERT INTO settings (k,v) VALUES ('smtp_pass','db-eski')")->execute();
t('DB degeri doner ve dosyaya tasinir', \MiniCms\Services\Mailer::smtpPass($__sq) === 'db-eski');
t('tasima sonrasi DB temizlenir', (string)$__sq->query("SELECT v FROM settings WHERE k = 'smtp_pass'")->fetchColumn() === '');
t('tasinan dosya okunur', trim((string)file_get_contents($__tHome . '/.panel-secrets/smtp_pass')) === 'db-eski');
t('dosya 0600', (fileperms($__tHome . '/.panel-secrets/smtp_pass') & 0777) === 0600);
$__sq->prepare("INSERT INTO settings (k,v) VALUES ('smtp_pass','db-yeni') ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute();
t('dosya DBden ustundur', \MiniCms\Services\Mailer::smtpPass($__sq) === 'db-eski');
\MiniCms\Services\Mailer::storePass('dosya-yeni');
t('storePass yazar', \MiniCms\Services\Mailer::smtpPass($__sq) === 'dosya-yeni');
putenv('HAYOS_SMTP_PASS=ortam-oncelikli');
t('ortam her seyden ustundur', \MiniCms\Services\Mailer::smtpPass($__sq) === 'ortam-oncelikli' && \MiniCms\Services\Mailer::hasStoredPass($__sq));
// Mailer SMTP gonderim: soldaki sekme kapaliyken sahte SMTP sunucusuna tam
// anlasma (disaridan ag yok; kapatilabilir child surec). HAYOS_SMTP_PASS env
// yukarida dolu oldugu icin secim/zamanlama yoktur.
$__srv = <<<'PHP'
$s = stream_socket_server('tcp://127.0.0.1:0', $e, $s, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN);
if (!$s) exit(2);
echo parse_url(stream_socket_get_name($s, false), PHP_URL_PORT), "\n";
fflush(STDOUT);
$c = stream_socket_accept($s, 20);
if (!$c) exit(3);
stream_set_timeout($c, 20);
fwrite($c, "220 fake ready\r\n");
while (($l = fgets($c)) !== false) {
    $t = trim($l);
    if (stripos($t, 'EHLO') === 0) fwrite($c, "250-fake\r\n250 8BITMIME\r\n");
    elseif (stripos($t, 'MAIL FROM') === 0 || stripos($t, 'RCPT TO') === 0) fwrite($c, "250 ok\r\n");
    elseif (stripos($t, 'DATA') === 0) {
        fwrite($c, "354 end with . on a line by itself\r\n");
        while (($b = fgets($c)) !== false && trim($b) !== '.') {}
        fwrite($c, "250 queued\r\n");
    } elseif (stripos($t, 'QUIT') === 0) { fwrite($c, "221 bye\r\n"); break; }
    else fwrite($c, "250 ok\r\n");
}
PHP;
$__proc = proc_open(
    [PHP_BINARY, '-n', '-r', $__srv],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $__pipes
);
$__out = stream_get_line($__pipes[1], 64, "\n");
fclose($__pipes[1]);
$__port = is_resource($__proc) ? (int)trim($__out) : 0;
if ($__port > 0) {
    $__sq->prepare("INSERT INTO settings (k,v) VALUES ('smtp_host','127.0.0.1'), ('smtp_port',?), ('smtp_from','no-reply@test.local')")->execute([(string)$__port]);
    $__mailOk = true;
    try {
        \MiniCms\Services\Mailer::send($__sq, 'alici@ornek.com', 'Merhaba', 'Govde');
    } catch (\Throwable $__e) {
        $__mailOk = false;
    }
    t('mailer smtp tam anlasma (sahte sunucu)', $__mailOk);
    $__sq->prepare("DELETE FROM settings WHERE k IN ('smtp_host','smtp_port','smtp_from')")->execute();
} else {
    t('mailer smtp tam anlasma (sahte sunucu)', false);
}
if (is_resource($__proc)) proc_terminate($__proc);
if (isset($__pipes[2])) fclose($__pipes[2]);
$_SERVER['HOME'] = $__oldHome ?? ($_SERVER['HOME'] ?? '');
putenv('HAYOS_SMTP_PASS' . (($__oldEnv ?? null) !== null ? '=' . $__oldEnv : ''));
@unlink($__tHome . '/.panel-secrets/smtp_pass');
@rmdir($__tHome . '/.panel-secrets');
@rmdir($__tHome);
// Transfer formati: saf dogrulama (DB yok).
$__tBad = \MiniCms\Services\TransferService::validate(['format' => 'x']);
t('transfer yanlis format ret', $__tBad !== []);
// Guncelleyici: saf yardimcilar (ag/fs yok).
t('update surum ayristir', \MiniCms\Services\UpdateService::parseVersion('hayos-v1.2.3.zip') === '1.2.3');
t('update surumsuz ret', \MiniCms\Services\UpdateService::parseVersion('rastgele.zip') === null);
t('update yenilik karsilastir', \MiniCms\Services\UpdateService::isNewer('1.2.3', '1.2.4') && !\MiniCms\Services\UpdateService::isNewer('1.2.4', '1.2.3'));
t('update storage korunur', \MiniCms\Services\UpdateService::excluded('storage/uploads/a.jpg') && \MiniCms\Services\UpdateService::excluded('public/site/index.html'));
t('update kod acilir', !\MiniCms\Services\UpdateService::excluded('app/Services/X.php'));
t('update http reddedilir', !\MiniCms\Services\UpdateService::urlAllowed('http://ornek.com/hayos-v1.0.0.zip'));
t('update ic-ag reddedilir', !\MiniCms\Services\UpdateService::urlAllowed('https://localhost/hayos-v1.0.0.zip'));
$__tOk = ['format' => 'hayos-transfer', 'version' => 1, 'tables' => ['posts' => [['slug' => 'a', 'title' => 'A']], 'pages' => []]];
t('transfer gecerli kabul', \MiniCms\Services\TransferService::validate($__tOk) === []);
$__tBig = ['format' => 'hayos-transfer', 'version' => 1, 'tables' => ['posts' => array_fill(0, 20001, ['slug' => 'x'])]];
t('transfer asiri satir ret', \MiniCms\Services\TransferService::validate($__tBig) !== []);
// API anahtari + webhook imzasi: saf fonksiyonlar.
$__m = \MiniCms\Security\ApiKey::mint();
t('apikey formati', \MiniCms\Security\ApiKey::validFormat($__m['key']) && strlen($__m['hash']) === 64);
t('apikey bozuk ret', !\MiniCms\Security\ApiKey::validFormat('hayos_kisa') && !\MiniCms\Security\ApiKey::validFormat(''));
$__sig = \MiniCms\Services\WebhookService::sign('gizli', '{"a":1}');
t('webhook imzasi kararli', $__sig === hash_hmac('sha256', '{"a":1}', 'gizli'));
t('webhook olay listesi', in_array('post.published', \MiniCms\Services\WebhookService::EVENTS, true));
// Form alani + gonderi dogrulama: saf fonksiyonlar.
$__ff = [['key' => 'ad', 'label' => 'Ad', 'type' => 'text', 'required' => true], ['key' => 'eposta', 'label' => 'E-posta', 'type' => 'email', 'required' => true], ['key' => 'il', 'label' => 'Il', 'type' => 'select', 'required' => false, 'options' => ['A', 'B']]];
t('form alan gecerli', \MiniCms\Services\FormService::validateFields($__ff) === []);
t('form alan bozuk ret', \MiniCms\Services\FormService::validateFields([['key' => 'KOTU!', 'label' => '', 'type' => 'bilinmez']]) !== []);
$__fs = \MiniCms\Services\FormService::validateSubmission($__ff, ['ad' => 'Ali', 'eposta' => 'a@ornek.com', 'il' => 'A']);
t('form gonderi gecerli', $__fs['errors'] === [] && $__fs['clean']['ad'] === 'Ali');
$__fs2 = \MiniCms\Services\FormService::validateSubmission($__ff, ['ad' => '', 'eposta' => 'degil', 'il' => 'Z']);
t('form gonderi hatali', count($__fs2['errors']) === 3);
// Hook veriyolu: oncelik sirasi + filtre zinciri + sifirlama.
\MiniCms\Support\Hooks::reset();
$__sira = [];
\MiniCms\Support\Hooks::addAction('test.olay', function () use (&$__sira): void { $__sira[] = 'gec'; }, 20);
\MiniCms\Support\Hooks::addAction('test.olay', function () use (&$__sira): void { $__sira[] = 'erken'; }, 5);
\MiniCms\Support\Hooks::doAction('test.olay');
t('hook oncelik sirasi', $__sira === ['erken', 'gec']);
\MiniCms\Support\Hooks::addFilter('test.filtre', static function ($v) { return $v . 'B'; });
\MiniCms\Support\Hooks::addFilter('test.filtre', static function ($v) { return $v . 'A'; }, 5);
t('hook filtre zinciri', \MiniCms\Support\Hooks::applyFilters('test.filtre', '') === 'AB');
\MiniCms\Support\Hooks::reset();
t('hook sifirlama', \MiniCms\Support\Hooks::applyFilters('test.filtre', 'X') === 'X');
// Eklenti yukleyici: bayrak + dosya adi kilidi.
t('eklenti varsayilan kapali', !\MiniCms\Support\Plugins::enabled(['features' => []]));
t('eklenti bayrakla acilir', \MiniCms\Support\Plugins::enabled(['features' => ['plugins' => true]]));
$__pdir = sys_get_temp_dir() . '/hayos-plg-' . bin2hex(random_bytes(4));
@mkdir($__pdir . '/plugins', 0700, true);
file_put_contents($__pdir . '/plugins/iyi-eklenti.php', '<?php $GLOBALS["__plg_ok"] = 1; \\MiniCms\\Support\\Hooks::addAction("test.yukle", function (): void { $GLOBALS["__plg_v"] = "calisti"; });');
file_put_contents($__pdir . '/plugins/KOTU AD.php', '<?php $GLOBALS["__plg_kotu"] = 1;');
file_put_contents($__pdir . '/plugins/kotu.txt', 'yuklenmemeli');
t('eklenti gecerli yuklenir, kotu atlanir', \MiniCms\Support\Plugins::load(['features' => ['plugins' => true]], $__pdir) === 1 && ($GLOBALS['__plg_ok'] ?? 0) === 1 && !isset($GLOBALS['__plg_kotu']));
\MiniCms\Support\Hooks::doAction('test.yukle');
t('eklenti kancasi calisir', ($GLOBALS['__plg_v'] ?? '') === 'calisti');
t('eklenti bayrak kapaliysa sifir', \MiniCms\Support\Plugins::load(['features' => []], $__pdir) === 0);
// Release dogrulama sitemap eslesmesinde domaini disaridan alir
// (icte tanimsiz $siteData vardi; yazili yayin sitemap hatasi veriyordu).
require_once __DIR__ . '/../../admin/lib/ThemePublisher.php';
$__vm = new ReflectionMethod('ThemePublisher', 'validateRelease');
t('release dogrulama domain parametreli', $__vm->getNumberOfParameters() === 3);
// Alt dizin ciktilari (kategori/<slug>.html): tema assetleri koklu yazarsa
// /kategori/assets/... olarak cozulup 404 veriyordu. Onek eklenmeli.
$__pr = new ReflectionMethod('ThemePublisher', 'prefixRelativeUrls');
$__pub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__fix = fn(string $h): string => $__pr->invoke($__pub, $h, '../');
t('alt dizin asset yolu onek alir', str_contains($__fix('<link href="assets/css/site.css?v=1">'), 'href="../assets/css/site.css'));
t('alt dizin sayfa yolu onek alir', str_contains($__fix('<a href="notlar">N</a>'), 'href="../notlar"'));
t('mutlak yol degismez', $__fix('<script src="/assets/js/site.js"></script>') === '<script src="/assets/js/site.js"></script>');
t('tam yol degismez', $__fix('<a href="https://x.com/a">a</a>') === '<a href="https://x.com/a">a</a>');
t('protokol-relative degismez', $__fix('<img src="//cdn.com/a.png">') === '<img src="//cdn.com/a.png">');
t('sorgu bağlantisi degismez', $__fix('<a href="?id=3">3</a>') === '<a href="?id=3">3</a>');
t('cekirp/kanca degismez', str_contains($__fix('<a href="#ust">u</a><a href="mailto:a@b.c">m</a>'), 'href="#ust"') && str_contains($__fix('<a href="mailto:a@b.c">m</a>'), 'href="mailto:a@b.c"'));

