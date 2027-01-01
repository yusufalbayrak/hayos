<?php
// Urun kurulumu: ortam kontrolu -> temel sema -> migration zinciri -> yonetici + marka -> kilit.
// Kilit: admin/.installed + config dosyasi; ikisi de yoksa calisir.
// Tek migration kaynagi: database/migrations (MiniCms\DB\Migrations).
declare(strict_types=1);
// Installer cookie: admin oturumundan ayri amac; HttpOnly + SameSite=Lax, HTTPS'te Secure.
$__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/install.php', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $__https]);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'self'; frame-ancestors 'deny'");
header('Cache-Control: no-store');
require_once __DIR__ . '/lib/config-loader.php';
require_once dirname(__DIR__) . '/app/autoload.php';
require_once dirname(__DIR__) . '/app/Security/ThemePolicy.php';
// Kurulum kimliksiz acilabilen tek islemdir: uzak istemci HTTP uzerinden
// kurulum yapamaz (sifreler/bilgiler duz metin dokulmesin). Yerelde (loopback)
// gelistirme testleri icin HTTP serbest kalir.
// AYNI KURULUMDAKI DIGER KAPILAR: install.php bootstrap.php YUKLEMEZ
// (kimliksiz calisabilmesi icin), dolayisiyla Middleware::boot()'un
// admin-host siniri burada hic uygulanmiyordu. MINICMS_ADMIN_HOST ayarli bir
// kurulumda kurucu site host'undan da acilabiliyordu. Politika tek kaynaktan
// gelsin diye ayni kontrol burada da yapilir. Loopback her zaman gecer (gelistirme).
$__loopback = \MiniCms\Http\Request::isLoopback();
if (!$__loopback && !\MiniCms\Security\ThemePolicy::requestMatches('admin')) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'resource']);
    exit;
}
if (!$__loopback && !\MiniCms\Http\Request::isSecure(\MiniCms\Security\RateLimit::trustedProxies())) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Güvenli bağlantı gerekli: kurulumu HTTPS üzerinden açın (yerel makinede HTTP serbesttir).');
}
$MARK = __DIR__ . '/.installed';
$existingConfig = panel_config();
if (is_file($MARK) || $existingConfig) {
    // Kurulum tamamlanmissa burada durulacak bir sey yok; kisi giris
    // ekranina yonlendirilsin. Onceki surum duz bir metinle 403 veriyordu
    // ("Kurulum zaten tamamlanmis.") ve kisi nereye gidecegini bilemiyordu.
    if ($existingConfig) {
        header('Location: login.php', true, 302);
        exit;
    }
    // Kilit var ama yapilandirma yok: yarim kalmis bir kurulum. Kuru bir
    // 403 yerine durumun ne oldugunu ve ne yapmasi gerektigini soyle.
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Kurulum kilidi var ama yapilandirma dosyasi eksik.\nDevam etmek icin admin/.installed dosyasini silip kurulumu yeniden calistirin.");
}
$installCsrf = $_SESSION['install_csrf'] ??= bin2hex(random_bytes(32));
// Kurulum formunun ilk acildigi an: ilk yayin suresi buradan baslar.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['install_started_at'] ??= gmdate('c');
}


// Ortam kontrolleri (bilgi amacli, kurulumu engelleyenler isaretli)
$checks = [];
$checks[] = ['PHP >= 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION, true];
foreach (['pdo_mysql' => 'PDO MySQL', 'mbstring' => 'mbstring', 'dom' => 'DOM', 'curl' => 'cURL', 'fileinfo' => 'fileinfo', 'json' => 'JSON', 'zip' => 'ZIP', 'gd' => 'GD'] as $ext => $lbl) {
    $ok = extension_loaded($ext);
    $checks[] = [$lbl, $ok, $ok ? 'yüklü' : 'eksik', true];
}
$upMax = ini_get('upload_max_filesize') ?: '?';
$postMax = ini_get('post_max_size') ?: '?';
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'açık (HTTPS)' : 'kapalı (HTTP) - canlıda HTTPS önerilir';
$checks[] = ['HTTPS', true, $https, false];
$checks[] = ['upload_max_filesize', true, (string)$upMax, false];
$checks[] = ['post_max_size', true, (string)$postMax, false];
$upDir = dirname(__DIR__) . '/storage/uploads';
$upOk = is_dir($upDir) ? is_writable($upDir) : is_writable(dirname(__DIR__));
$checks[] = ['storage/uploads yazılabilir', $upOk, $upDir, true];
$bdDir = dirname(__DIR__) . '/storage/backups';
$bdOk = is_dir($bdDir) ? is_writable($bdDir) : is_writable(dirname(__DIR__));
$checks[] = ['storage/backups yazılabilir', $bdOk, $bdDir, false];
$cronOk = function_exists('exec') && is_callable('exec');
$cronNote = $cronOk ? 'dakikada bir: php admin/lib/publish-due.php (kurulumdan sonra ekle)' : 'exec kapalı - cronu hosting panelinden elle ekle';
$checks[] = ['Cron (zamanlanmış yayın)', true, $cronNote, false];
// public/ atomik switch symlink gerektirmez (kopya+rename); destegi bilgi olarak goster.
$symlinkProbe = sys_get_temp_dir() . '/hayos-install-probe-' . getmypid();
$symlinkOk = function_exists('symlink') && @symlink(__FILE__, $symlinkProbe);
if ($symlinkOk) @unlink($symlinkProbe);
$checks[] = ['Symlink (opsiyonel, zorunlu değil)', true, $symlinkOk ? 'destekleniyor' : 'yok - kopya+rename kullanılır', false];
$blockers = array_filter($checks, static function ($c) { return $c[3] && !$c[1]; });
// Kurulum ekrani sade kalsin: tam liste zaten Sistem Sagligi'nda var
// (admin/api/sys_health.php -> php.requirements / php.runtime_limits).
// Burada yalnizca ozet satir ve engelleyen sorunlar gosterilir.
$__exts = ['pdo_mysql', 'mbstring', 'dom', 'curl', 'fileinfo', 'json', 'zip', 'gd'];
$__extOk = 0;
foreach ($__exts as $__e) { if (extension_loaded($__e)) $__extOk++; }
$__extTotal = count($__exts);
$__pass = 0;
foreach ($checks as $__c) { if ($__c[1]) $__pass++; }
$__total = count($checks);
// Hata durumunda goz hemen soruna dusesin: engelleyenler tablo basina gelsin.
if ($blockers !== []) {
    usort($checks, static function ($a, $b) { return (int)$b[3] <=> (int)$a[3]; });
}

$err = '';
$ok = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postedCsrf = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($installCsrf, $postedCsrf)) {
        http_response_code(403);
        exit('Gecersiz istek.');
    }
    if ($blockers) {
        $err = 'Ortam kontrollerinde eksik var; önce sunucuda tamamlayın.';
    } else {
        $host = trim((string)($_POST['host'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $user = trim((string)($_POST['user'] ?? ''));
        $pass = (string)($_POST['pass'] ?? '');
        $dbAdminUser = trim((string)($_POST['db_admin_user'] ?? ''));
        $dbAdminPass = (string)($_POST['db_admin_pass'] ?? '');
        $auser = trim((string)($_POST['auser'] ?? ''));
        $aemail = strtolower(trim((string)($_POST['aemail'] ?? '')));
        $apass = (string)($_POST['apass'] ?? '');
        $siteName = mb_substr(trim((string)($_POST['site_name'] ?? '')), 0, 120);
        $authorName = mb_substr(trim((string)($_POST['author_name'] ?? '')), 0, 120);
        $domain = mb_substr(trim((string)($_POST['domain'] ?? '')), 0, 120);
        // Alan adi: bos olabilir; doluysa hostname biciminde olmali (scheme/yol yok).
        if ($domain !== '') {
            $domain = strtolower($domain);
            $domain = (string)preg_replace('#^https?://#i', '', $domain);
            $domain = (string)strtok($domain, '/');
            if (!preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $domain)) {
                $err = 'Alan adı biçimi geçersiz (örnek: ornek.com).';
            }
        }
        if ($err !== '') {
            // Dogrulama hatasi: DB'ye dokunmadan formu geri goster.
        } else {
            // Alan bazli dogrulama. Tek satir "hangisiyse" mesaji kurulumu
            // deneyip becermek istemeyen kullanici biraktigi icin hata
            // mesaji alan adi + katiyorsa mevcut uzunluk ile aciklar.
            foreach ([
                'Site adı' => $siteName, 'Yazar adı' => $authorName,
                'Sunucu' => $host, 'Veritabanı adı' => $name, 'Kullanıcı' => $user,
                'Yönetici kullanıcı adı' => $auser, 'Yönetici e-postası' => $aemail,
                'Yönetici parolası' => $apass,
            ] as $__lbl => $__val) {
                if ($__val === '') { $err = $__lbl . ' zorunlu.'; break; }
            }
            if ($err === '' && !preg_match('/^[A-Za-z0-9_.-]+$/', $host)) {
                $err = 'Sunucu yalnızca harf, rakam, nokta, tire ve alt çizgi içerebilir (örnek: 127.0.0.1 veya db).';
            }
            if ($err === '' && !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                $err = 'Veritabanı adı yalnızca harf, rakam ve alt çizgi içerebilir; tire kullanılamaz.';
            }
            if ($err === '' && !preg_match('/^[A-Za-z0-9_]+$/', $user)) {
                $err = 'Veritabanı kullanıcısı yalnızca harf, rakam ve alt çizgi içerebilir; tire kullanılamaz.';
            }
            if ($err === '' && $dbAdminUser !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $dbAdminUser)) {
                $err = 'Veritabanı yönetici kullanıcısı yalnızca harf, rakam ve alt çizgi içerebilir.';
            }
            if ($err === '' && !preg_match('/^[a-z0-9_]{3,32}$/', $auser)) {
                $err = 'Yönetici kullanıcı adı 3-32 karakter olmalı ve sadece küçük harf/rakam/alt çizgi içerebilir. Büyük harf kabul edilmez (örn. "yusuf", "admin").';
            }
            if ($err === '' && mb_strlen($apass) < 12) {
                $err = 'Yönetici parolası en az 12 karakter olmalı (şu an ' . mb_strlen($apass) . ' karakter).';
            }
            // E-posta: sifre sifirlama akisi (auth_forgot.php) yoneticinin
            // e-postasina bakiyor. E-posta yoksa "Sifremi unuttum" sessizce
            // calismaz, bu yuzden kurulumda zorunlu.
            if ($err === '' && !filter_var($aemail, FILTER_VALIDATE_EMAIL)) {
                $err = 'Yönetici e-postası geçerli bir adres olmalı (örnek: ornek@site.com).';
            }
        }
        // Dogrulama temizse kurulumu yap.
        if ($err === '') {
            try {
                // Once VT'yi secmeden baglan; VT yoksa KURUCU olusturur.
                // Aksi halde formda yazilan VT adi yalnizca onceden panelden
                // acilmis bir VT ile calisirdi ve "veritabani adi
                // ozelleştirilemiyor" hissi dogdu.
                $dbName = str_replace('`', '``', $name);
                $isLocalHost = in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true);
                $canProvision = $isLocalHost && $dbAdminUser !== '' && $dbAdminUser !== $user;
                $adminPdo = null;
                $adminConnection = function () use ($host, $dbAdminUser, $dbAdminPass, &$adminPdo): PDO {
                    if ($adminPdo === null) {
                        $adminPdo = new PDO("mysql:host=$host;charset=utf8mb4", $dbAdminUser, $dbAdminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    }
                    return $adminPdo;
                };
                $provision = function (bool $createUser) use (&$adminConnection, $dbName, $user, $pass): void {
                    $a = $adminConnection();
                    $a->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    foreach (['127.0.0.1', 'localhost'] as $__h) {
                        $__u = $a->quote($user);
                        $__host = $a->quote($__h);
                        if ($createUser) {
                            try {
                                $a->exec("CREATE USER $__u@$__host IDENTIFIED BY " . $a->quote($pass));
                            } catch (Throwable $__exists) {
                                // Kullanici zaten varsa parolayi degistirmiyoruz; asagida baglanti dogrular.
                            }
                        }
                        $a->exec("GRANT ALL PRIVILEGES ON `$dbName`.* TO $__u@$__host");
                    }
                    $a->exec('FLUSH PRIVILEGES');
                };
                $pdo = null;
                try {
                    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                } catch (PDOException $__connErr) {
                    $__code = (string)($__connErr->errorInfo[1] ?? '');
                    if ($canProvision && in_array($__code, ['1045', '1044'], true)) {
                        try {
                            $provision(true);
                            $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                        } catch (Throwable $__provErr) {
                            throw $__connErr;
                        }
                    } else {
                        throw $__connErr;
                    }
                }
                $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
                try {
                    $pdo->exec("USE `$dbName`");
                } catch (Throwable $useErr) {
                    try {
                        // 1049 (unknown database) -> once kullanici hesabiyla olusturmayi dene.
                        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                        $pdo->exec("USE `$dbName`");
                    } catch (Throwable $__createErr) {
                        if ($canProvision) {
                            $provision(false);
                            $pdo->exec("USE `$dbName`");
                        } else {
                            throw $__createErr;
                        }
                    }
                }
                $schemaFile = dirname(__DIR__) . '/database/schema-1.0.0.sql';
                $schema = file_get_contents($schemaFile);
                if ($schema === false) throw new RuntimeException('temel sema okunamadi: ' . $schemaFile);
                $schema = preg_replace('/^CREATE DATABASE.*?;/ms', '', $schema);
                $schema = preg_replace('/^USE .*?;/m', '', $schema);
                foreach (preg_split('/;\s*\n/', (string)$schema) as $st) {
                    $st = trim((string)$st);
                    if ($st === '') continue;
                    $pdo->exec($st);
                }
                // Temel semadan sonra tum migration'lari sirayla uygula (tek kaynak: database/migrations).
                $migrator = new \MiniCms\DB\Migrations($pdo);
                $applied = $migrator->run();
                error_log('install: migrations applied: ' . implode(',', $applied));
                // Olcum baslangici tema provizyonundan ONCE yazilmali; provizyon
                // ilk yayini tetikliyor ve markPublished bu degeri kullaniyor.
                require_once __DIR__ . '/lib/FirstRunMetrics.php';
                \FirstRunMetrics::ensureStarted($pdo, isset($_SESSION['install_started_at']) ? (string)$_SESSION['install_started_at'] : null);
                // Ilk kurulumda tema provizyonu: panel bos tema listesiyle acilmasin.
                require_once dirname(__DIR__) . '/app/Services/ThemeProvisioner.php';
                $__root = dirname(__DIR__);
                $__starter = (new \MiniCms\Services\ThemeProvisioner($pdo, [
                    'themes_dir' => $__root . '/storage/themes',
                    'releases_dir' => $__root . '/storage/releases',
                    'public' => $__root . '/public',
                ]))->ensure();
                if (!($__starter['ok'] ?? false)) {
                    throw new RuntimeException('başlangıç teması kurulamadı: ' . (string)($__starter['message'] ?? 'bilinmeyen hata'));
                }
                $chk = $pdo->query('SELECT username FROM admins ORDER BY id ASC LIMIT 1')->fetch();
                if ($chk && (string)$chk['username'] !== $auser) {
                    throw new RuntimeException('başka bir yönetici hesabı zaten var');
                }
                if (!$chk) {
                    $pdo->prepare('INSERT INTO admins (username, email, pass_hash) VALUES (?, ?, ?)')->execute([$auser, $aemail, password_hash($apass, PASSWORD_DEFAULT)]);
                }
                // Marka + alan adi
                $bs = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
                $bs->execute(['site_name', $siteName]);
                $bs->execute(['author_name', $authorName]);
                if ($domain !== '') $bs->execute(['domain', $domain]);
                if (!is_dir($upDir)) mkdir($upDir, 0755, true);
                if (!is_dir($bdDir)) mkdir($bdDir, 0755, true);
                $secretsDir = panel_secrets_dir();
                if ($secretsDir === '') throw new RuntimeException('gizli dizin bulunamadi');
                if (!is_dir($secretsDir) && !mkdir($secretsDir, 0700, true) && !is_dir($secretsDir)) {
                    throw new RuntimeException('gizli dizin olusturulamadi');
                }
                chmod($secretsDir, 0700);
                $cfgPath = $secretsDir . '/config.php';
                if (is_file($cfgPath)) throw new RuntimeException('yapilandirma zaten var: ' . $cfgPath);
                $written = file_put_contents($cfgPath, "<?php\nreturn " . var_export(['db_host' => $host, 'db_name' => $name, 'db_user' => $user, 'db_pass' => $pass], true) . ";\n", LOCK_EX);
                if ($written === false) throw new RuntimeException('yapilandirma yazilamadi');
                chmod($cfgPath, 0600);
                if (file_put_contents($MARK, date('c') . "\n", LOCK_EX) === false) throw new RuntimeException('kurulum kilidi yazilamadi');
                // Kurulum bitti: formu tekrar gosterme, dogrudan giris ekranina gec.
                header('Location: login.php?installed=1', true, 302);
                exit;
            } catch (Throwable $e) {
                // Kurulum yarida kaldi: ayrinti loga gitsin, kullanicinin
                // gordugu mesajda "hangi bilgi yanlis" acikca soylensun.
                // Onceki surum sadece "ERR_INSTALL_FAILED" diyordu; VT
                // bilgileri yanlis oldugunda kullanicinin neyi duzeltecegini
                // bileltmiyordu.
                error_log('install: FAILED: ' . $e->getMessage());
                $pdoCode = '';
                $sqlState = '';
                if ($e instanceof PDOException && is_array($e->errorInfo)) {
                    $sqlState = (string)($e->errorInfo[0] ?? '');
                    $pdoCode = (string)($e->errorInfo[1] ?? '');
                }
                if ($pdoCode === '1045') {
                    $err = 'Veritabanı kullanıcı adı veya parolası hatalı (kullanıcı "' . $user . '"). Yerel kurulumda yönetici hesabı (genelde root, parola boş) girildiyse kullanıcı otomatik oluşturulur; kullanıcı zaten varsa parolayı kontrol edin.';
                } elseif ($pdoCode === '1049') {
                    $err = 'Veritabanı bulunamadı: "' . $name . '". Önce veritabanını oluşturun, sonra tekrar deneyin.';
                } elseif ($pdoCode === '1044') {
                    $err = 'Veritabanı oluşturma yetkisi yok ("' . $user . '"). Önce hosting panelinden (cPanel vb.) veritabanı oluşturun, sonra burada aynı adı yazın.';
                } elseif ($pdoCode === '2002' || $pdoCode === '2003' || $pdoCode === '2005') {
                    $err = 'Veritabanı sunucusuna bağlanılamadı (' . $host . '). Sunucu çalışıyor mu ve adres doğru mu kontrol edin.';
                } elseif ($sqlState !== '' && $sqlState !== '00000') {
                    $msg = preg_replace('/\s+/', ' ', (string)preg_replace('/^SQLSTATE\[[^\]]+\]\s*/', '', $e->getMessage()));
                    $err = 'Kurulum başarısız (SQLSTATE ' . $sqlState . '): ' . mb_substr((string)$msg, 0, 200);
                } else {
                    $err = 'Kurulum başarısız (ERR_INSTALL_FAILED). Ayrıntı sunucu logunda: ' . mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160);
                }
            }
        }
    }
}
$__old = static function (string $k, string $default = ''): string {
    $v = $_POST[$k] ?? null;
    return htmlspecialchars(is_string($v) ? $v : $default, ENT_QUOTES, 'UTF-8');
};
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kurulum - HayOS</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#09090b;color:#fafafa;font-family:'Inter',system-ui,sans-serif;padding:24px}
.card{width:min(560px,94vw);background:#141417;border:1px solid rgba(255,255,255,.1);border-radius:14px;padding:28px}
h1{font-size:18px;margin:0 0 20px;text-align:center}
.credit{margin:20px 0 0;text-align:center;font-size:12px;color:#71717a;line-height:1.5}
.credit a{color:#a1a1aa;text-decoration:none}
.credit a:hover{color:#fafafa;text-decoration:underline}
label{display:block;font-size:13px;font-weight:600;margin:12px 0 0}
input{width:100%;margin-top:6px;border:1px solid rgba(255,255,255,.15);border-radius:8px;padding:10px 12px;font-size:14px;background:transparent;color:#fafafa;font-family:inherit}
button.go{width:100%;margin-top:24px;border:0;border-radius:8px;background:#e4e4e7;color:#27272a;font-size:14px;font-weight:700;padding:11px;cursor:pointer;font-family:inherit}
.err{margin-top:12px;font-size:13px;color:#f87171}.okm{margin-top:12px;font-size:13px;color:#4ade80}
h2{font-size:13px;margin:20px 0 0;color:#a1a1aa}
table{width:100%;border-collapse:collapse;margin-top:8px;font-size:12.5px}
td{padding:5px 4px;border-bottom:1px solid rgba(255,255,255,.07)}
.b-ok{color:#4ade80}.b-no{color:#f87171}
.req{color:#f87171}
.env-ok{margin:8px 0 0;font-size:13px;color:#4ade80}
.env-ok .meta{color:#71717a}
.env-bad{margin:8px 0 0;font-size:13px;color:#f87171}
.env-note{margin:8px 0 0;font-size:12px;color:#71717a}
details{margin-top:8px}
summary{cursor:pointer;font-size:12px;color:#71717a;user-select:none;list-style:none}
summary::-webkit-details-marker{display:none}
summary::before{content:'▸ ';color:#52525b}
details[open] summary::before{content:'▾ '}
summary:hover{color:#a1a1aa}
tr.blk td{background:rgba(248,113,113,.07)}
input:not(:placeholder-shown):invalid{border-color:#f87171;box-shadow:0 0 0 1px rgba(248,113,113,.35)}
input:focus:invalid{outline:none;border-color:#f87171}
.field-hint{display:none;margin-top:6px;font-size:12px;font-weight:400;color:#f87171}
input:not(:placeholder-shown):invalid ~ .field-hint{display:block}
.hint{margin:10px 0 0;font-size:12px;color:#a1a1aa}
</style>
</head>
<body>
<form class="card" method="post" autocomplete="off" novalidate>
<input type="hidden" name="csrf" value="<?= htmlspecialchars($installCsrf, ENT_QUOTES, 'UTF-8') ?>">
<h1>HayOS Kurulumu</h1>
<h2>Marka</h2>
<label>Site adı <span class="req">*</span><input name="site_name" value="<?= $__old('site_name') ?>" maxlength="120" placeholder="Örnek Site" required></label>
<label>Yazar adı <span class="req">*</span><input name="author_name" value="<?= $__old('author_name') ?>" maxlength="120" placeholder="Ad Soyad" required></label>
<label>Alan adı<input name="domain" value="<?= $__old('domain') ?>" maxlength="120" placeholder="ornek.com" pattern="(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}" title="Alan adı biçimi: ornek.com"><span class="field-hint">Alan adı biçimi örnek: ornek.com</span></label>
<h2>Veritabanı</h2>
<label>Sunucu <span class="req">*</span><input name="host" value="<?= $__old('host', '127.0.0.1') ?>" placeholder="127.0.0.1" pattern="[A-Za-z0-9_.-]+" title="Yalnızca harf, rakam, nokta, tire ve alt çizgi." required><span class="field-hint">Yalnızca harf, rakam, nokta, tire ve alt çizgi kullanın.</span></label>
<label>Veritabanı adı <span class="req">*</span><input name="name" value="<?= $__old('name') ?>" placeholder="hayos" pattern="[A-Za-z0-9_]+" title="Yalnızca harf, rakam ve alt çizgi; tire kullanılamaz." required><span class="field-hint">Yalnızca harf, rakam ve alt çizgi kullanın; tire kullanamazsınız.</span></label>
<label>Kullanıcı <span class="req">*</span><input name="user" value="<?= $__old('user') ?>" placeholder="hayos" pattern="[A-Za-z0-9_]+" title="Yalnızca harf, rakam ve alt çizgi; tire kullanılamaz." required><span class="field-hint">Yalnızca harf, rakam ve alt çizgi kullanın; tire kullanamazsınız.</span></label>
<label>Parola<input name="pass" type="password"></label>
<details>
<summary>Yerel kurulum: yönetici MySQL hesabı (isteğe bağlı)</summary>
<p class="hint">Yerel geliştirmede veritabanı veya kullanıcı yoksa oluşturmak için MySQL yönetici hesabını girin (genelde kullanıcı <b>root</b>, parola boş). Paylaşımlı hostingde boş bırakın; veritabanı ve kullanıcıyı hosting panelinden oluşturun.</p>
<label>Yönetici kullanıcı<input name="db_admin_user" value="<?= $__old('db_admin_user', 'root') ?>" autocomplete="off" placeholder="root" pattern="[A-Za-z0-9_]+" title="Yalnızca harf, rakam ve alt çizgi."><span class="field-hint">Yalnızca harf, rakam ve alt çizgi kullanın.</span></label>
<label>Yönetici parola<input name="db_admin_pass" type="password" autocomplete="new-password"></label>
</details>
<h2>Yönetici</h2>
<label>Kullanıcı adı <span class="req">*</span><input name="auser" value="<?= $__old('auser') ?>" placeholder="yonetici" pattern="[a-z0-9_]{3,32}" title="3-32 karakter; küçük harf, rakam ve alt çizgi." required><span class="field-hint">3-32 karakter; yalnızca küçük harf, rakam ve alt çizgi.</span></label>
<label>E-posta <span class="req">*</span><input name="aemail" type="email" value="<?= $__old('aemail') ?>" placeholder="ornek@site.com" required></label>
<label>Parola (en az 12 karakter) <span class="req">*</span><input name="apass" type="password" minlength="12" placeholder="En az 12 karakter" required><span class="field-hint">Parola en az 12 karakter olmalı.</span></label>
<h2>Ortam</h2>
<?php if ($blockers === []): ?>
<p class="env-ok">✓ Ortam hazır <span class="meta">PHP <?= htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') ?> · <?= (int)$__extOk ?>/<?= (int)$__extTotal ?> eklenti · <?= (int)$__pass ?>/<?= (int)$__total ?> kontrol</span></p>
<details>
<summary>Ayrıntılı görünüm</summary>
<table>
<?php foreach ($checks as $c): ?>
<tr><td><?= htmlspecialchars($c[0], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$c[2], ENT_QUOTES, 'UTF-8') ?></td><td class="<?= $c[1] ? 'b-ok' : 'b-no' ?>"><?= $c[1] ? 'tamam' : ($c[3] ? 'EKSİK' : 'uyarı') ?></td></tr>
<?php endforeach; ?>
</table>
</details>
<?php else: ?>
<p class="env-bad">⚠ Ortam hazır değil, kurulum devam etmez. Eksik olanları sunucuda tamamlayın.</p>
<table>
<?php foreach ($checks as $c): ?>
<tr class="<?= ($c[3] && !$c[1]) ? 'blk' : '' ?>"><td><?= htmlspecialchars($c[0], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars((string)$c[2], ENT_QUOTES, 'UTF-8') ?></td><td class="<?= $c[1] ? 'b-ok' : 'b-no' ?>"><?= $c[1] ? 'tamam' : ($c[3] ? 'EKSİK' : 'uyarı') ?></td></tr>
<?php endforeach; ?>
</table>
<p class="env-note">Giriş yaptıktan sonra aynı liste <b>Sistem Sağlığı</b> ekranında da görünür.</p>
<?php endif; ?>
<?php if ($err !== '') echo '<div class="err">' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8') . '</div>'; ?>
<?php if ($err !== '' && $_SERVER['REQUEST_METHOD'] === 'POST'): ?><p class="hint">Parolalar güvenlik gereği saklanmaz; hata sonrası yalnızca parola alanlarını yeniden girin.</p><?php endif; ?>
<?php if ($ok !== '') echo '<div class="okm">' . htmlspecialchars($ok, ENT_QUOTES, 'UTF-8') . '</div>'; ?>
<button class="go">KUR</button>
<p class="credit">HayOS · powered by <a href="https://yusufalbayrak.dev" target="_blank" rel="noopener noreferrer">Yusuf Albayrak</a></p>
</form>
</body>
</html>
