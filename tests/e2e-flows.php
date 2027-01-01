<?php
// Uctan uca akis testi: kendi php -S sunucusunu acar, tam kullanici
// yolculuklarini HTTP uzerinden kosar, kirlettigi satirlari siler.
// Kullanim: PANEL_DB_HOST/HOST... env ile `php tests/e2e-flows.php`
// CI'da fresh-install-smoke sonrasi calisir (bos degil, paylasilan DB).
declare(strict_types=1);

$host = getenv('PANEL_DB_HOST') ?: '127.0.0.1';
$name = getenv('PANEL_DB_NAME') ?: 'hayos_ci';
$user = getenv('PANEL_DB_USER') ?: 'hayos_ci';
$pass = getenv('PANEL_DB_PASS') ?: 'test-pass';
$port = (int)(getenv('PANEL_TEST_PORT') ?: 8791);
$base = "http://127.0.0.1:{$port}";
$root = dirname(__DIR__);
$fail = 0;

// Guvenlik: e2e yalnizca tek kullanimlik veritabanlarinda calisir. Yanlislikla
// canli DB'de kosup site/icerik kirletmemesi icin dagital adi kot rol oynar.
if (preg_match('/(?:e2e|ci|smoke|test)/i', $name) !== 1 && getenv('HAYOS_E2E_ALLOW_ANY') !== '1') {
    fwrite(STDERR, "guvenlik: e2e test veritabani bekler ('{$name}' degil). HAYOS_E2E_ALLOW_ANY=1 ile zorlanabilir.\n");
    exit(2);
}

// Yayin izolasyonu: test kosusu canli public/site'ye asla dokunmaz. Theme
// publish HAYOS_PUBLIC_DIR hedefine, router da HAYOS_SITE_DIR'den okur.
$isoRoot = sys_get_temp_dir() . '/hayos-e2e-' . bin2hex(random_bytes(6));
if (!is_dir($isoRoot)) mkdir($isoRoot, 0700, true);
putenv('HAYOS_PUBLIC_DIR=' . $isoRoot . '/public');
putenv('HAYOS_SITE_DIR=' . $isoRoot . '/public/site');
// Tema deposu izolasyonu: MINICOMS_STORAGE themes_dir'in kaynagidir
// (app/bootstrap.php). Verilmezse gercek storage/themes kullanilir ve
// DB'deki storage_path bu agacin disinda kalirsa preview 500 doner
// (ERR_PREVIEW_PATH). Ayni sebepten bu deger sunucuya da gecirilmeli.
putenv('MINICMS_STORAGE=' . $isoRoot . '/storage');
register_shutdown_function(static function () use ($isoRoot): void {
    if (is_dir($isoRoot)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($isoRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) { $file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname()); }
        @rmdir($isoRoot);
    }
});

function t(string $name, bool $cond): void
{
    global $fail;
    echo ($cond ? 'ok: ' : 'HATA: ') . $name . "\n";
    if (!$cond) $fail++;
}

// --- sunucu ---
$des = [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/router.php'], $des, $pipes);
if (!is_resource($proc)) { fwrite(STDERR, "sunucu acilamadi\n"); exit(1); }
register_shutdown_function(static function () use ($proc): void { @proc_terminate($proc); });
$up = false;
for ($i = 0; $i < 100; $i++) {
    $fp = @fsockopen('127.0.0.1', $port, $en, $es, 0.2);
    if ($fp) { fclose($fp); $up = true; break; }
    usleep(100000);
}
if (!$up) { fwrite(STDERR, "sunucu yanit vermedi\n"); exit(1); }

// --- http yardimcisi (cerez kavonozlu) ---
$jar = tempnam(sys_get_temp_dir(), 'e2ejar');
function req(string $method, string $path, array $data = [], array $headers = []): array
{
    global $base, $jar;
    $cmd = ['curl', '-sS', '-c', $jar, '-b', $jar, '-X', $method, $base . $path, '-w', "\n%{http_code}"];
    foreach ($headers as $h) { $cmd[] = '-H'; $cmd[] = $h; }
    if ($data !== []) { $cmd[] = '-H'; $cmd[] = 'Content-Type: application/json'; $cmd[] = '-d'; $cmd[] = json_encode($data, JSON_UNESCAPED_UNICODE); }
    $esc = array_map('escapeshellarg', $cmd);
    $out = shell_exec(implode(' ', $esc)) ?: '';
    $code = (int)substr($out, strrpos($out, "\n") + 1);
    $body = json_decode(substr($out, 0, strrpos($out, "\n")), true);
    if (($code < 200 || $code >= 300) && getenv('E2E_DUMP')) fwrite(STDERR, "DUMP {$method} {$path} => {$code} " . substr($out, 0, 300) . "\n");
    return [$code, is_array($body) ? $body : []];
}

$pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Ardisik kosularda ortak rate-limit kovalari (seed:admin, update:apply...)
// birikip yanlis HATA uretir; her kosu sifirdan baslar.
$pdo->exec('DELETE FROM rate_limits');

// Starter tema: e2e kendi izole deposunu kullanir (MINICOMS_STORAGE yukarida).
// Onceki bir kosudan kalan tema satiri bu agacin disinda bir storage_path
// tutuyor olabilir; ThemeProvisioner::ensure() kullanilabilir sayip atlarsa
// preview ERR_PREVIEW_PATH (500) verir. Bu yuzden tema satirlari temizlenip
// izole depoya yeniden kurulur. DB zaten tek kullanimlik (guvenlik kapisi
// yukarida adi denetliyor).
require_once $root . '/app/autoload.php';
require_once $root . '/app/Support/Content.php';
foreach (['theme_blocks', 'theme_releases', 'themes'] as $__t) $pdo->exec('DELETE FROM ' . $__t);
$pdo->exec("DELETE FROM settings WHERE k IN ('active_theme','previous_theme')");
$__starter = (new MiniCms\Services\ThemeProvisioner($pdo, [
    'themes_dir' => $isoRoot . '/storage/themes',
    'releases_dir' => $isoRoot . '/storage/releases',
    'public' => $isoRoot . '/public',
]))->ensure();
if (!($__starter['ok'] ?? false)) { fwrite(STDERR, 'starter tema kurulamadi: ' . ($__starter['message'] ?? '?') . "\n"); exit(1); }

// Yayınlanabilir asgari marka ayarları (test.sh ile aynı; rebuild için şart).
// Onceden var olan degerler anlik goruntude tutulur; temizlikte geri konur.
$brandBefore = [];
foreach (['site_name', 'domain', 'author_name'] as $k) {
    $v = $pdo->query('SELECT v FROM settings WHERE k=' . $pdo->quote($k))->fetchColumn();
    if ($v !== false) $brandBefore[$k] = (string)$v;
}
foreach (['domain' => 'https://e2e.example.com', 'site_name' => 'E2E', 'author_name' => 'E2E'] as $k => $v) {
    $pdo->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
}

// --- 1. admin ac + giris ---
$pdo->prepare("INSERT INTO admins (username, pass_hash, role, status) VALUES ('e2e_admin', ?, 'admin', 'active') ON DUPLICATE KEY UPDATE pass_hash=VALUES(pass_hash), role='admin', status='active'")
    ->execute([password_hash('E2e-Admin-12345', PASSWORD_DEFAULT)]);
// Altyapi hesaplari kurulum kapisindan muaftir (kapi e2e_totp ile test edilir).
$pdo->exec("UPDATE admins SET totp_required = 0 WHERE username = 'e2e_admin'");
[$c, $b] = req('POST', '/admin/api/auth_login.php', ['username' => 'e2e_admin', 'password' => 'E2e-Admin-12345']);
t('admin girisi', $c === 200 && ($b['ok'] ?? false));
$csrf = (string)($b['csrf'] ?? '');
$H = ["X-CSRF: {$csrf}"];

// --- 2. RBAC: editor davet + yetki sinirlari ---
[$c, $b] = req('POST', '/admin/api/users_save.php', ['action' => 'invite', 'username' => 'e2e_editor', 'password' => 'E2e-Editor-12345', 'role' => 'editor'], $H);
t('editor daveti', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
[$c, $b] = req('POST', '/admin/api/users_save.php', ['action' => 'invite', 'username' => 'e2e_author', 'password' => 'E2e-Author-12345', 'role' => 'author'], $H);
t('yazar daveti', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
$pdo->exec("UPDATE admins SET totp_required = 0 WHERE username IN ('e2e_editor','e2e_author')");
$jarEd = tempnam(sys_get_temp_dir(), 'e2eed');
$jarAu = tempnam(sys_get_temp_dir(), 'e2eau');
function reqAs(string $jarFile, string $user, string $pw, string $method, string $path, array $data = []): array
{
    global $base;
    // Oturum onbellegi: ayni kavonoz tek giris kullanir (login kovasi tasmaz).
    static $csrfByJar = [];
    if (!isset($csrfByJar[$jarFile])) {
        $login = ['curl', '-sS', '-c', $jarFile, '-b', $jarFile, '-X', 'POST', $base . '/admin/api/auth_login.php', '-H', 'Content-Type: application/json', '-d', json_encode(['username' => $user, 'password' => $pw])];
        $lr = json_decode((string)shell_exec(implode(' ', array_map('escapeshellarg', $login))), true) ?: [];
        $csrfByJar[$jarFile] = (string)($lr['csrf'] ?? '');
    }
    $cmd = ['curl', '-sS', '-c', $jarFile, '-b', $jarFile, '-X', $method, $base . $path, '-H', 'X-CSRF: ' . $csrfByJar[$jarFile], '-w', "\n%{http_code}"];
    if ($data !== []) { $cmd[] = '-H'; $cmd[] = 'Content-Type: application/json'; $cmd[] = '-d'; $cmd[] = json_encode($data, JSON_UNESCAPED_UNICODE); }
    $out = shell_exec(implode(' ', array_map('escapeshellarg', $cmd))) ?: '';
    $code = (int)substr($out, strrpos($out, "\n") + 1);
    return [$code, json_decode(substr($out, 0, strrpos($out, "\n")), true) ?: []];
}
[$c] = reqAs($jarEd, 'e2e_editor', 'E2e-Editor-12345', 'POST', '/admin/api/settings_save.php', ['site_name' => 'X']);
t('editor ayarlara giremez (403)', $c === 403);
// Silinmis/yok posts sayfasi kaydedilemez (seo/ayar tutarliligi).
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['site_name' => 'E2E', 'static_page_posts' => '999999'], $H);
t('settings yok posts sayfasi reddedilir', $c === 422 && ($b['field'] ?? '') === 'static_page_posts');
// Bos posts sayfasi tema varsayilan arsivine duser; ayarlar kaydedilebilir.
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['static_page_posts' => ''], $H);
[$cGet, $bGet] = req('GET', '/admin/api/settings_get.php');
$sp = $bGet['settings']['static_pages'] ?? [];
t('settings posts sayfasi bos birakilabilir (tema varsayilan arsivi)', $c === 200 && ($cGet === 200) && array_key_exists('posts', $sp) && $sp['posts'] === null);
// Yazı arşivi başlık/alt başlık/açıklama alanları kaydedilir ve yayına yansır.
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['posts_page_title' => 'Günlük Notlar', 'posts_page_subtitle' => 'Kısa ve uygulamalı yazılar', 'posts_page_description' => 'HayOS yazı arşivi özel açıklaması'], $H);
[$c2, $b2] = req('GET', '/admin/api/settings_get.php');
// Baslik degisince arsiv adresi de basliktan turetilir (Günlük Notlar -> /gunluk-notlar).
$postsArchiveHtml = publicHtml('/gunluk-notlar');
t('yazi arsivi baslik/alt baslik/aciklama kaydedilir ve yayina yansir', $c === 200 && $c2 === 200
    && ($b2['settings']['posts_page_title'] ?? '') === 'Günlük Notlar'
    && ($b2['settings']['posts_page_subtitle'] ?? '') === 'Kısa ve uygulamalı yazılar'
    && ($b2['settings']['posts_page_description'] ?? '') === 'HayOS yazı arşivi özel açıklaması'
    && str_contains($postsArchiveHtml, 'Günlük Notlar')
    && str_contains($postsArchiveHtml, 'HayOS yazı arşivi özel açıklaması')
    );
// Ayarlar capisir mi: kayit, dogrulama ve yayinlanmis siteya yansima.
function publicHtml(string $path): string
{
    global $base;
    return (string)(shell_exec(implode(' ', array_map('escapeshellarg', ['curl', '-sS', $base . $path]))) ?: '');
}
[$c] = req('POST', '/admin/api/settings_save.php', ['site_desc' => 'E2E aciklama'], $H);
[$c2, $b2] = req('GET', '/admin/api/settings_get.php');
t('ayar kaydedilir ve geri okunur (round-trip)', $c === 200 && ($b2['settings']['site_desc'] ?? '') === 'E2E aciklama');
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['site_name' => ''], $H);
t('zorunlu site_adi reddedilir', $c === 422 && ($b['field'] ?? '') === 'site_name');
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['domain' => ''], $H);
t('gecersiz alan adi reddedilir', $c === 422 && ($b['field'] ?? '') === 'domain');
[$c] = req('POST', '/admin/api/settings_save.php', ['site_name' => 'E2E Ortam'], $H);
$home = publicHtml('/');
t('ayar yayinlanmis sitede gorunur (rebuild)', $c === 200 && mb_strpos($home, 'E2E Ortam') !== false);
[$c] = req('POST', '/admin/api/settings_save.php', ['site_name' => 'E2E', 'site_desc' => '', 'posts_page_title' => '', 'posts_page_subtitle' => '', 'posts_page_description' => ''], $H);
t('ayarlar geri alinir', $c === 200);
// Site geneli SEO parametreleri: robots.txt/meta noindex + varsayilan og:image.
[$c, $b] = req('POST', '/admin/api/settings_save.php', ['seo_robots' => 'x'], $H);
t('gecersiz seo_robots reddedilir', $c === 422 && ($b['field'] ?? '') === 'seo_robots');
[$c] = req('POST', '/admin/api/settings_save.php', ['seo_robots' => '0'], $H);
$robIdx = publicHtml('/robots.txt');
$homeIdx = publicHtml('/index.html');
t('seo kapali: robots.txt + meta noindex', $c === 200 && strpos($robIdx, 'Disallow: /') !== false && strpos($homeIdx, 'noindex, nofollow') !== false);
$prevLogo = $pdo->query("SELECT v FROM settings WHERE k='logo'")->fetchColumn();
$prevLogo = is_string($prevLogo) ? $prevLogo : '';
// Varsayilan og gorseli: sitenin logosu bosken (og:image yokken) fallback yayina girer.
[$c] = req('POST', '/admin/api/settings_save.php', ['seo_robots' => '1', 'seo_default_image' => 'https://e2e.example.com/paylasim.jpg', 'logo' => ''], $H);
$homeIdx2 = publicHtml('/index.html');
$robIdx2 = publicHtml('/robots.txt');
t('varsayilan og gorseli fallback yayina yansir', $c === 200 && strpos($homeIdx2, 'https://e2e.example.com/paylasim.jpg') !== false && strpos($robIdx2, 'Allow: /') !== false);
[$c] = req('POST', '/admin/api/settings_save.php', ['seo_default_image' => '', 'logo' => $prevLogo], $H);
$robIdx3 = publicHtml('/robots.txt');
t('seo ayarlari geri alinir (acik)', $c === 200 && strpos($robIdx3, 'Allow: /') !== false);
// --- Analitik: anonim ziyaret sayaci, panel ozeti kapat anahtarina bagli ---
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_analytics' => '1'], $H);
[$c, $b] = req('POST', '/admin/api/track.php', ['path' => '/index.html'], ['User-Agent: Mozilla/5.0 (E2E Beacon)']);
t('anonim ziyaret sayilir', $c === 200 && ($b['tracked'] ?? false));
[$c, $b] = req('GET', '/admin/api/stats_get.php');
t('panelde analitik acik ve goruntulenme toplanir', $c === 200 && ($b['stats']['analytics'] ?? false) && ($b['stats']['views'] ?? 0) >= 1);
// --- Analitik zaman araliklari: hazir liste + ozel tarih ---
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=7d', [], $H);
t('7 gun periyodu (gunluk kova)', $c === 200 && ($b['stats']['period']['mode'] ?? '') === 'daily' && is_array($b['stats']['period']['series'] ?? null) && ($b['stats']['period']['series'] ?? []) !== []);
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=24h', [], $H);
t('24 saat periyodu (saatlik kova)', $c === 200 && ($b['stats']['period']['mode'] ?? '') === 'hourly' && ($b['stats']['period']['total'] ?? 0) >= 1);
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=1y', [], $H);
t('1 yil periyodu (aylik kova)', $c === 200 && ($b['stats']['period']['mode'] ?? '') === 'monthly' && ($b['stats']['period']['total'] ?? 0) >= 1);
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=custom&from=2020-01-01&to=2020-02-01', [], $H);
t('ozel aralik sayilir', $c === 200 && ($b['stats']['period']['key'] ?? '') === 'custom');
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=custom&from=2020-05-01&to=2020-04-01', [], $H);
t('ters ozel aralik reddedilir', $c === 422 && ($b['error'] ?? '') === 'invalid_range');
[$c, $b] = req('GET', '/admin/api/stats_get.php?range=bogus', [], $H);
t('bilinmeyen aralik reddedilir', $c === 422 && ($b['error'] ?? '') === 'invalid_range');
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_analytics' => '0'], $H);
[$c, $b] = req('GET', '/admin/api/stats_get.php');
t('analitik kapatinca panel ozeti gizlenir', $c === 200 && !($b['stats']['analytics'] ?? true));
// --- AI tema promptlari: panelden duzenleme, kaydetme ve varsayilana donus ---
[$c, $b] = req('GET', '/admin/api/prompts.php', [], $H);
t('promptlar okunur', $c === 200 && isset($b['prompts']) && array_key_exists('roadmap', $b['prompts']) && array_key_exists('migration', $b['prompts']));
[$c] = req('POST', '/admin/api/prompts.php', ['roadmap' => 'E2E road prompt', 'migration' => 'E2E migrate prompt'], $H);
[$c, $b] = req('GET', '/admin/api/prompts.php', [], $H);
t('prompt duzenlenip geri okunur', $c === 200 && ($b['prompts']['roadmap'] ?? '') === 'E2E road prompt' && ($b['prompts']['migration'] ?? '') === 'E2E migrate prompt');
[$c] = req('POST', '/admin/api/prompts.php', ['roadmap' => '', 'migration' => ''], $H);
[$c, $b] = req('GET', '/admin/api/prompts.php', [], $H);
t('prompt silinince varsayilana donuler', $c === 200 && ($b['prompts']['roadmap'] ?? null) === null && ($b['prompts']['migration'] ?? null) === null);
// --- Tema veri yedegi: disa ve ic aktarim round-trip ---
[$c, $b] = req('GET', '/admin/api/themes_list.php', [], $H);
$activeTheme = null;
foreach (($b['themes'] ?? []) as $th) { if (($th['is_active'] ?? false) === true) { $activeTheme = $th; break; } }
t('etkin tema bulunur', $activeTheme !== null && ($activeTheme['slug'] ?? '') !== '');
// Yedegin en az bir blok icermesi icin bos bir role tohum eklenir (sonra silinir).
$preCount = (int)$pdo->query('SELECT COUNT(*) FROM theme_blocks WHERE theme_id = ' . (int)$activeTheme['id'])->fetchColumn();
$seededRole = null;
foreach (['content', 'features', 'hero', 'cta'] as $role) {
    $chk = $pdo->prepare('SELECT COUNT(*) FROM theme_blocks WHERE theme_id = ? AND role = ?');
    $chk->execute([(int)$activeTheme['id'], $role]);
    if ((int)$chk->fetchColumn() === 0) { $seededRole = $role; break; }
}
if ($seededRole !== null) {
    $seedContent = '<p>E2E yedek testi</p>';
    $pdo->prepare('INSERT INTO theme_blocks (theme_id, role, content, checksum) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE content=VALUES(content), checksum=VALUES(checksum)')
        ->execute([(int)$activeTheme['id'], $seededRole, $seedContent, hash('sha256', $seedContent)]);
}
[$c, $b] = req('GET', '/admin/api/themes_export.php?id=' . rawurlencode((string)$activeTheme['id']), [], $H);
$exp = $b['export'] ?? null;
t('tema veri yedegi alinir', $c === 200 && ($exp['schema_version'] ?? null) === 1 && count($exp['blocks'] ?? []) >= $preCount && is_array($exp['files'] ?? null));
[$c, $b] = req('POST', '/admin/api/themes_import.php', ['slug' => $exp['theme']['slug'], 'export' => $exp], $H);
t('yedek ayni temaya geri yuklenir', $c === 200 && ($b['imported']['blocks'] ?? -1) === count($exp['blocks']));
$touched = false;
if (count($exp['blocks']) > 0) {
    $mut = $exp;
    $mut['blocks'][0]['content'] = $mut['blocks'][0]['content'] . "\n<!-- E2E import -->";
    [$c] = req('POST', '/admin/api/themes_import.php', ['slug' => $exp['theme']['slug'], 'export' => $mut], $H);
    [$c, $b] = req('GET', '/admin/api/themes_export.php?id=' . rawurlencode((string)$activeTheme['id']), [], $H);
    foreach (($b['export']['blocks'] ?? []) as $blk) {
        if (($blk['role'] ?? '') === $mut['blocks'][0]['role']) {
            $touched = strpos((string)($blk['content'] ?? ''), 'E2E import') !== false;
            break;
        }
    }
}
t('degisiklik kalicidir', $touched);
[$c] = req('POST', '/admin/api/themes_import.php', ['slug' => $exp['theme']['slug'], 'export' => $exp], $H);
t('orijinal yedek geri yuklenir', $c === 200);
if ($seededRole !== null) {
    $pdo->prepare('DELETE FROM theme_blocks WHERE theme_id = ? AND role = ?')->execute([(int)$activeTheme['id'], $seededRole]);
}
[$c, $b] = req('POST', '/admin/api/themes_import.php', ['slug' => 'hic-yok', 'export' => $exp], $H);
t('bilinmeyen temaya yedek yuklenmez', $c === 404 && ($b['error'] ?? '') === 'not_found');
[$c, $b] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'POST', '/admin/api/posts_autosave.php', ['title' => 'E2E taslak', 'slug' => 'e2e-taslak', 'body' => 'govde']);
t('yazar taslak acar', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
[$c] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'POST', '/admin/api/posts_publish.php', ['id' => 999999, 'target' => 'published']);
t('yazar yayinlayamaz (403)', $c === 403);
// Sahiplik: yazar yalniz kendini gorur/duzenler.
[$c, $b] = req('POST', '/admin/api/posts_autosave.php', ['title' => 'Admine ait taslak yazi ornegi', 'slug' => 'e2e-admin-yazisi', 'body' => 'admin govdesi'], $H);
t('admin taslagi hazir', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
[$c, $b] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'POST', '/admin/api/posts_autosave.php', ['title' => 'Yazarin kendi taslagi', 'slug' => 'e2e-ozel', 'body' => 'ozel govde']);
$ownId = (int)($b['id'] ?? 0);
t('yazar kendi taslagini acar', ($c === 200 || $c === 201) && $ownId > 0);
[$c, $b] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'GET', '/admin/api/posts_list.php');
$slugs = array_column($b['posts'] ?? [], 'slug');
t('yazar listede yalniz kendini gorur', $c === 200 && in_array('e2e-ozel', $slugs, true) && in_array('e2e-taslak', $slugs, true) && !in_array('e2e-admin-yazisi', $slugs, true));
[$c] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'GET', "/admin/api/posts_get.php?id={$ownId}");
t('yazar kendi yazisini acar', $c === 200);
$otherId = (int)$pdo->query("SELECT id FROM posts WHERE slug='e2e-admin-yazisi'")->fetchColumn();
[$c] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'GET', "/admin/api/posts_get.php?id={$otherId}");
t('yazar baskasinin yazisini acamaz (403)', $c === 403);
// Sayfa govdesi: yazar listeyi gorur (baglanti secici icin) ama tek sayfayi acamaz.
[$c] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'GET', '/admin/api/pages_list.php');
t('yazar sayfa listesini gorur', $c === 200);
[$c, $b] = reqAs($jarAu, 'e2e_author', 'E2e-Author-12345', 'GET', '/admin/api/pages_list.php?id=1');
t('yazar sayfa govdesini acamaz (403)', $c === 403 && ($b['error'] ?? '') === 'forbidden');
// Merkezden rol degisikligi oturum yenilenmeden etkili olmali (stale rol = yetki kalintisi).
[$c] = req('POST', '/admin/api/users_save.php', ['username' => 'e2e_editor', 'role' => 'author', 'status' => 'active'], $H);
t('editor yetkisi dusurulur', $c === 200);
[$c] = reqAs($jarEd, 'e2e_editor', 'E2e-Editor-12345', 'GET', '/admin/api/subs_list.php');
t('dusurulmus editor editor kapisini acamaz (403)', $c === 403);
[$c] = req('POST', '/admin/api/users_save.php', ['username' => 'e2e_editor', 'role' => 'editor', 'status' => 'active'], $H);
t('editor yetkisi geri verilir', $c === 200);
[$c] = reqAs($jarEd, 'e2e_editor', 'E2e-Editor-12345', 'GET', '/admin/api/subs_list.php');
t('geri verilen yetki oturumda aninda gecerli', $c === 200);
// TOTP zorunlulugu: yeni davet kurulum bitmeden kilitli.
[$c, $b] = req('POST', '/admin/api/users_save.php', ['action' => 'invite', 'username' => 'e2e_totp', 'password' => 'E2e-Totp-12345', 'role' => 'author'], $H);
t('zorunlu davet', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
$jarTo = tempnam(sys_get_temp_dir(), 'e2eto');
[$c, $b] = reqAs($jarTo, 'e2e_totp', 'E2e-Totp-12345', 'GET', '/admin/api/auth_me.php', []);
t('kurulumsuz giris bayrakli', ($b['admin']['totp_setup_required'] ?? false) === true);
[$c, $b] = reqAs($jarTo, 'e2e_totp', 'E2e-Totp-12345', 'POST', '/admin/api/posts_autosave.php', ['title' => 'x', 'slug' => 'x', 'body' => 'x']);
t('kurulumsuz uc kapali (403)', $c === 403 && ($b['error'] ?? '') === 'totp_setup');
[$c] = reqAs($jarTo, 'e2e_totp', 'E2e-Totp-12345', 'GET', '/admin/api/totp.php?action=status', []);
t('kurulum ucu acik', $c === 200);
// E-posta: davette kaydolur, listede gorunur, sifirlama e-postayla da acilir.
[$c, $b] = req('POST', '/admin/api/users_save.php', ['action' => 'invite', 'username' => 'e2e_mail', 'password' => 'E2e-Mail-12345', 'role' => 'author', 'email' => 'e2e-posta@ornek.com'], $H);
t('e-postali davet', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
[$c, $b] = req('GET', '/admin/api/users_list.php', [], $H);
$found = array_values(array_filter($b['users'] ?? [], static fn($u) => ($u['username'] ?? '') === 'e2e_mail'));
t('e-posta listede', $c === 200 && (($found[0]['email'] ?? '') === 'e2e-posta@ornek.com'));
[$c, $b] = req('POST', '/admin/api/users_save.php', ['action' => 'invite', 'username' => 'e2e_kopya', 'password' => 'E2e-Kopya-12345', 'role' => 'author', 'email' => 'e2e-posta@ornek.com'], $H);
t('kopya e-posta reddedilir', $c === 422 && ($b['error'] ?? '') === 'email_taken');
[$c] = req('POST', '/admin/api/auth_forgot.php', ['email' => 'e2e-posta@ornek.com']);
$mailResets = (int)$pdo->query("SELECT COUNT(*) FROM password_resets pr JOIN admins a ON a.id = pr.admin_id WHERE a.username = 'e2e_mail'")->fetchColumn();
t('e-postayla sifirlama istegi', $c === 200 && $mailResets >= 1);

// --- 2b. Mail sayfasi: test e-postasi gonderim ucu (yetki + dogrulama + deneme) ---
[$c, $b] = req('POST', '/admin/api/mail_test.php', ['to' => 'gecersiz'], $H);
t('test e-postasi gecersiz adres (422)', $c === 422 && ($b['error'] ?? '') === 'email');
[$c, $b] = reqAs($jarEd, 'e2e_editor', 'E2e-Editor-12345', 'POST', '/admin/api/mail_test.php', ['to' => 'test@ornek.com']);
t('editor test e-postasi gonderemez (403)', $c === 403);
// SMTP hedefi kapali port: baglanti reddi deterministik -> gonderim hatasi bildirir.
[$c] = req('POST', '/admin/api/settings_save.php', ['smtp_host' => '127.0.0.1', 'smtp_port' => '9'], $H);
t('test SMTP ayari kaydedilir', $c === 200);
[$c, $b] = req('POST', '/admin/api/mail_test.php', ['to' => 'test@ornek.com', 'subject' => 'Kontrol'], $H);
t('test e-postasi gonderim hatasi bildirir (422)', $c === 422 && ($b['error'] ?? '') === 'send');
[$c] = req('POST', '/admin/api/settings_save.php', ['smtp_host' => '', 'smtp_port' => ''], $H);
t('SMTP ayari geri alinir', $c === 200);

// --- 3. parola sifirlama: istek + jetonla sifirlama + yeni sifreyle giris ---
[$c] = req('POST', '/admin/api/auth_forgot.php', ['username' => 'e2e_admin']);
t('sifirlama istegi ok', $c === 200);
$tok = bin2hex(random_bytes(32));
// E2E ortaminda MySQL ve PHP saat dilimleri farkli olabilir; jeton app'in
// settings.timezone degeriyle uretilir ki auth_reset'in strtotime() ile
// time() karsilastirmasi (handler tarafinda apply_timezone ile ayni dil) tutarli olsun.
$__tz = $pdo->query("SELECT v FROM settings WHERE k='timezone'")->fetchColumn();
if (is_string($__tz) && $__tz !== '') date_default_timezone_set($__tz);
$pdo->prepare('INSERT INTO password_resets (admin_id, token_hash, expires_at) VALUES ((SELECT id FROM admins WHERE username=?), ?, ?)')
    ->execute(['e2e_admin', hash('sha256', $tok), date('Y-m-d H:i:s', time() + 3600)]);
[$c] = req('POST', '/admin/api/auth_reset.php', ['token' => $tok, 'password' => 'E2e-Yeni-12345']);
t('jetonla sifirlama', $c === 200);
// Sifirlama oturumlari oldurur: taze giris + taze CSRF.
[$c, $b] = req('POST', '/admin/api/auth_login.php', ['username' => 'e2e_admin', 'password' => 'E2e-Yeni-12345']);
t('yeni sifreyle giris', $c === 200 && ($b['ok'] ?? false));
$csrf = (string)($b['csrf'] ?? '');
$H = ["X-CSRF: {$csrf}"];

// --- 4. yazi: gercek yayin akisiyla (kurallar + rebuild) ---
$__ozet = implode(' ', array_fill(0, 16, 'ozet'));
$__par = implode(' ', array_fill(0, 70, 'kelime'));
$__body = '';
for ($i = 1; $i <= 3; $i++) $__body .= "<h2>Bolum {$i}</h2><p>{$__par}</p>";
$__faq = [['Soru bir nedir?', 'Cevap bir buradadir.'], ['Soru iki nedir?', 'Cevap iki buradadir.'], ['Soru uc nedir?', 'Cevap uc buradadir.']];
$__post = ['title' => 'E2E ile yayinlanan ornek yazi basligi', 'slug' => 'e2e-yazi', 'descr' => str_repeat('Aciklama. ', 14), 'category' => 'Genel', 'cover_alt' => 'E2E kapak alt metni ornegi', 'ozet' => $__ozet, 'body' => $__body, 'faq' => $__faq, 'words' => 226, 'reading_min' => 2, 'seo_score' => 50];
[$c, $b] = req('POST', '/admin/api/posts_autosave.php', $__post, $H);
t('yazi taslagi', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
$__pid = (int)($b['id'] ?? 0);
[$c, $b] = req('POST', '/admin/api/posts_publish.php', ['id' => $__pid, 'target' => 'published'] + $__post, $H);
t('yazi yayinlanir', $c === 200 && ($b['ok'] ?? false));
// --- 5. yorum: gonder -> gizli -> onayla -> gorunur ---
[$c] = req('POST', '/api/comments', ['post' => 'e2e-yazi', 'name' => 'Ziyaretci', 'email' => 'z@ornek.com', 'body' => 'guzel yazi']);
t('yorum gonderilir (201)', $c === 201);
[$c, $b] = req('GET', '/api/comments?post=e2e-yazi');
t('onaysiz yorum gizli', $c === 200 && ($b['comments'] ?? null) === []);
$cid = (int)$pdo->query("SELECT c.id FROM comments c JOIN posts p ON p.id=c.post_id WHERE p.slug='e2e-yazi' ORDER BY c.id DESC LIMIT 1")->fetchColumn();
[$c] = req('POST', '/admin/api/comments.php', ['action' => 'approve', 'id' => $cid], $H);
t('yorum onaylanir', $c === 200);
[$c, $b] = req('GET', '/api/comments?post=e2e-yazi');
t('onayli yorum gorunur', $c === 200 && count($b['comments'] ?? []) === 1);
// yanit: onaylanmis yoruma yanit atilir -> onayla -> kok altinda parent_id.
[$c] = req('POST', '/api/comments', ['post' => 'e2e-yazi', 'name' => 'Yanitci', 'email' => 'y@ornek.com', 'body' => 'tesekkurler', 'parent' => $cid]);
t('yorum yaniti gonderilir', $c === 201);
$rid = (int)$pdo->query("SELECT c.id FROM comments c JOIN posts p ON p.id=c.post_id WHERE p.slug='e2e-yazi' AND c.parent_id IS NOT NULL ORDER BY c.id DESC LIMIT 1")->fetchColumn();
[$c] = req('POST', '/admin/api/comments.php', ['action' => 'approve', 'id' => $rid], $H);
t('yorum yaniti onaylanir', $c === 200);
[$c, $b] = req('GET', '/api/comments?post=e2e-yazi');
t('yanit kok altinda parent_id ile', $c === 200 && count($b['comments'] ?? []) === 2 && (int)$b['comments'][0]['id'] === $cid && (int)$b['comments'][1]['parent_id'] === $cid);
// yonetici yaniti: onayli yoruma admin yaniti -> halka acik + admin_reply damgasi.
[$c] = req('POST', '/admin/api/comments.php', ['action' => 'reply', 'id' => $cid, 'body' => 'Tesekkurler, iyi okumalar.'], $H);
t('yonetici yaniti atilir', $c === 200);
[$c, $b] = req('GET', '/api/comments?post=e2e-yazi');
$__last = $b['comments'][count($b['comments'] ?? []) - 1] ?? [];
t('yonetici yaniti onayli gorunur (admin_reply=1)', $c === 200 && count($b['comments'] ?? []) === 3 && (int)($__last['admin_reply'] ?? 0) === 1 && (int)($__last['parent_id'] ?? 0) === $cid);
// sayfalama: onayli kuyrugu sayfalama meta dondurur.
[$c, $b] = req('GET', '/admin/api/comments.php?status=onayli&page=1&per_page=2', [], $H);
t('yorum listesi sayfalanir', $c === 200 && ($b['pagination']['total'] ?? 0) >= 3 && ($b['pagination']['pages'] ?? 0) >= 2 && count($b['comments'] ?? []) <= 2);
// ozellik kapagi: feature_comments=0 iken yorum kabul edilmez.
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_comments' => '0'], $H);
t('yorumlar kapali ayari kaydedilir', $c === 200);
[$c, $b] = req('POST', '/api/comments', ['post' => 'e2e-yazi', 'name' => 'Kapi', 'email' => 'k@ornek.com', 'body' => 'engellenmeli']);
t('yorumlar kapaliyken 403', $c === 403 && ($b['error'] ?? '') === 'disabled');
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_comments' => '1'], $H);
t('yorumlar acik ayari geri yuklenir', $c === 200);

// --- 6. form: kur -> gonder -> listede ---
[$c, $b] = req('POST', '/admin/api/forms.php', ['action' => 'save', 'name' => 'E2E Form', 'slug' => 'e2e-form', 'fields' => [['key' => 'ad', 'label' => 'Ad', 'type' => 'text', 'required' => true]]], $H);
t('form kurulur', ($c === 200 || $c === 201) && ($b['ok'] ?? false));
[$c] = req('POST', '/api/forms', ['slug' => 'e2e-form', 'values' => ['ad' => 'Ali']]);
t('form gonderilir', $c === 201);
$fid = (int)$pdo->query("SELECT id FROM forms WHERE slug='e2e-form'")->fetchColumn();
[$c, $b] = req('GET', "/admin/api/forms.php?action=submissions&form_id={$fid}", [], $H);
t('gonderim listede', $c === 200 && count($b['submissions'] ?? []) === 1);
// ozel form ozelligi kapagi: feature_contact_form=0 iken POST ve GET kabul edilmez.
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_contact_form' => '0'], $H);
t('formlar kapali ayari kaydedilir', $c === 200);
[$c, $b] = req('POST', '/api/forms', ['slug' => 'e2e-form', 'values' => ['ad' => 'Ali']]);
t('formlar kapaliyken gonderim 403', $c === 403 && ($b['error'] ?? '') === 'disabled');
[$c, $b] = req('GET', '/api/forms?slug=e2e-form');
t('formlar kapaliyken alanlar 403', $c === 403 && ($b['error'] ?? '') === 'disabled');
[$c] = req('POST', '/admin/api/settings_save.php', ['feature_contact_form' => '1'], $H);
t('formlar acik ayari geri yuklenir', $c === 200);
[$c] = req('POST', '/api/forms', ['slug' => 'e2e-form', 'values' => ['ad' => 'Veli']]);
t('formlar acilinca gonderim calisir', $c === 201);

// --- 7. aktarim: indir (ham JSON) -> dosyadan geri al (multipart) ---
$expFile = tempnam(sys_get_temp_dir(), 'e2eexp') . '.json';
$cmd = ['curl', '-sS', '-c', $jar, '-b', $jar, $base . '/admin/api/transfer_export.php', '-o', $expFile, '-w', '%{http_code}'];
$expCode = (int)trim((string)shell_exec(implode(' ', array_map('escapeshellarg', $cmd))));
$expRaw = (string)@file_get_contents($expFile);
t('aktarim indirilir', $expCode === 200 && str_contains($expRaw, '"format":"hayos-transfer"'));
function reqUpload(string $path, string $file, string $csrf): array
{
    global $base, $jar;
    $cmd = ['curl', '-sS', '-c', $jar, '-b', $jar, '-X', 'POST', $base . $path, '-H', 'X-CSRF: ' . $csrf, '-F', 'action=import', '-F', 'transfer=@' . $file, '-w', "\n%{http_code}"];
    $out = shell_exec(implode(' ', array_map('escapeshellarg', $cmd))) ?: '';
    $code = (int)substr($out, strrpos($out, "\n") + 1);
    if (($code < 200 || $code >= 300) && getenv('E2E_DUMP')) fwrite(STDERR, "DUMP POST {$path} => {$code} " . substr($out, 0, 300) . "\n");
    return [$code, json_decode(substr($out, 0, strrpos($out, "\n")), true) ?: []];
}
[$c, $b] = reqUpload('/admin/api/transfer_import.php', $expFile, $csrf);
t('aktarim geri alinir', $c === 200 && ($b['ok'] ?? false));
@unlink($expFile);

// --- 8. profil tohumu (idempotent) ---
[$c, $b] = req('POST', '/admin/api/seed.php', [], $H);
t('demo profili', $c === 200 && ($b['ok'] ?? false));
[$c] = req('POST', '/admin/api/seed.php', [], $H);
t('demo profili tekrar guvenli', $c === 200);

// --- 9. v1 API anahtari ---
[$c, $b] = req('POST', '/admin/api/api_keys.php', ['action' => 'create', 'name' => 'e2e'], $H);
$key = (string)($b['key'] ?? '');
t('anahtar uretilir', ($c === 200 || $c === 201) && str_starts_with($key, 'hayos_'));
$cmd = ['curl', '-sS', $base . '/api/v1/posts', '-H', 'Authorization: Bearer ' . $key, '-w', "\n%{http_code}"];
$out = shell_exec(implode(' ', array_map('escapeshellarg', $cmd))) ?: '';
t('v1 anahtarla okur', (int)substr($out, strrpos($out, "\n") + 1) === 200);
$cmd = ['curl', '-sS', $base . '/api/v1/posts', '-H', 'Authorization: Bearer hayos_yanlis', '-o', '/dev/null', '-w', '%{http_code}'];
t('v1 yanlis anahtar 401', trim((string)shell_exec(implode(' ', array_map('escapeshellarg', $cmd)))) === '401');

// --- 10. guncelleyici korkuluklari ---
[$c, $b] = req('POST', '/admin/api/update_apply.php', ['zip_url' => 'http://ornek.com/x.zip', 'sha256' => str_repeat('a', 64)], $H);
t('http paketi reddedilir', $c === 400 || $c === 422);
[$c] = req('POST', '/admin/api/update_apply.php', ['zip_url' => 'https://127.0.0.1:9/x.zip', 'sha256' => str_repeat('b', 64)], $H);
t('ic ag paketi reddedilir', $c === 400 || $c === 422);

// --- 11. SEO taramasi: yayinlanmis site govdelerini denetler ---
[$c, $b] = req('GET', '/admin/api/seo_scan.php', [], $H);
$seoTitles = array_column($b['rows'] ?? [], 0);
t('seo taramasi calisir', $c === 200 && ($b['ok'] ?? false) && in_array('Sayfa başına title', $seoTitles, true));

// --- 12. kategori: acilir duzenleme sayfasi sozlesmesi (SEO alanlari) ---
[$c, $b] = req('POST', '/admin/api/categories.php', ['name' => 'E2E Kategori'], $H);
$catId = (int)($b['id'] ?? 0);
t('kategori olusur', $c === 200 && $catId > 0);
[$c, $b] = req('GET', '/admin/api/categories.php?id=' . $catId, [], $H);
t('kategori detayi gelir', $c === 200 && ($b['ok'] ?? false) && array_key_exists('meta_title', $b['category'] ?? []) && array_key_exists('no_index', $b['category'] ?? []));
[$c] = req('PUT', '/admin/api/categories.php', ['id' => $catId, 'slug' => 'e2e-kategori', 'descr' => 'E2E aciklama', 'meta_title' => 'E2E Baslik', 'meta_description' => 'E2E meta aciklama', 'og_image' => '/uploads/e2e.png', 'no_index' => true], $H);
t('kategori SEO guncellenir', $c === 200);
[$c, $b] = req('GET', '/admin/api/categories.php?id=' . $catId, [], $H);
$cat = $b['category'] ?? [];
t('SEO alanlari kalici', $c === 200 && ($cat['descr'] ?? '') === 'E2E aciklama' && ($cat['meta_title'] ?? '') === 'E2E Baslik' && ($cat['no_index'] ?? 0) == 1);
[$c] = req('DELETE', '/admin/api/categories.php', ['id' => $catId], $H);
t('kategori silinir', $c === 200);
[$c] = req('GET', '/admin/api/categories.php?id=' . $catId, [], $H);
t('silinen kategori 404', $c === 404);

// --- 12b. aboneler: sayfali liste + arama + durum filtre + CSV ---
$pdo->exec("DELETE FROM subscribers WHERE email LIKE 'e2e-%@example.com'");
foreach ([['e2e-bir', 'Aktif'], ['e2e-iki', 'Bekliyor'], ['e2e-uc', 'Aktif']] as [$nm, $st]) {
    $pdo->prepare('INSERT INTO subscribers (name, email, status) VALUES (?,?,?)')->execute([$nm, "{$nm}@example.com", $st]);
}
[$c, $b] = req('GET', '/admin/api/subs_list.php?per_page=2&page=1', [], $H);
t('abone liste sayfali', $c === 200 && ($b['pagination']['per_page'] ?? 0) === 2 && ($b['pagination']['total'] ?? 0) >= 3 && count($b['subscribers'] ?? []) === 2);
[$c, $b] = req('GET', '/admin/api/subs_list.php?status=' . rawurlencode('Aktif'), [], $H);
t('abone durum filtresi', $c === 200 && count(array_filter($b['subscribers'] ?? [], static fn($s) => $s['status'] === 'Aktif')) === count($b['subscribers'] ?? []));
[$c, $b] = req('GET', '/admin/api/subs_list.php?q=iki', [], $H);
t('abone arama', $c === 200 && ($b['subscribers'][0]['email'] ?? '') === 'e2e-iki@example.com');
[$c, $b] = req('GET', '/admin/api/subs_export.php', [], $H);
t('abone csv dışa aktarılır', $c === 200 && ($b['count'] ?? 0) >= 3 && str_contains((string)($b['csv'] ?? ''), 'e2e-bir@example.com'));

// --- 13. onizleme sandboxi: jeton capability-URL + tema kok hapsi ---
// Gecersiz/bozuk jeton bicimi: 404 (istatistik HTML admin API'ye sizmaz).
[$c] = req('GET', '/admin/api/themes_preview.php?t=zzzz', [], $H);
t('preview gecersiz jeton bicimi 404', $c === 404);
// 24 hex ama kayitli olmayan jeton dosyasi: 404.
[$c] = req('GET', '/admin/api/themes_preview.php?t=' . str_repeat('a', 24), [], $H);
t('preview bilinmeyen jeton 404', $c === 404);
$themeSlug = (string)$pdo->query('SELECT slug FROM themes ORDER BY id DESC LIMIT 1')->fetchColumn();
$themeVer = (string)$pdo->query('SELECT version FROM themes ORDER BY id DESC LIMIT 1')->fetchColumn();
if ($themeSlug !== '' && $themeVer !== '') {
    [$c, $b] = req('POST', '/admin/api/themes_preview.php', ['slug' => $themeSlug, 'version' => $themeVer], $H);
    $tok = (string)($b['token'] ?? '');
    t('preview jeton uretilir', ($c === 200 || $c === 201) && preg_match('/^[a-f0-9]{24}$/', $tok));
    [$c] = req('GET', '/admin/api/themes_preview.php?t=' . $tok . '&f=../../etc/passwd', [], $H);
    t('preview dizin kacisi engellenir', $c === 404);
    [$c] = req('GET', '/admin/api/themes_preview.php?t=' . $tok . '&f=assets/../../config.php', [], $H);
    t('preview gomulu kacis engellenir', $c === 404);
    [$c] = req('GET', '/admin/api/themes_preview.php?t=' . $tok . '&f=.', [], $H);
    t('preview kok dizin reddedilir', $c === 404);
    [$c] = req('GET', '/admin/api/themes_preview.php?t=' . $tok, [], $H);
    t('preview gecerli jeton dokuman verir', $c === 200);
    // Sure dolmus jeton dosyasi tuketimde reddedilir (TTL 15dk sozlesmesi).
    // Jeton dosyalari MINICOMS_STORAGE/cache/previews altinda yasar; sunucu
    // izole depoyu gordugu icin test de ayni yolu kullanmali.
    $cacheDir = $isoRoot . '/storage/cache/previews';
    if (!is_dir($cacheDir)) mkdir($cacheDir, 0700, true);
    $expTok = bin2hex(random_bytes(12));
    @file_put_contents($cacheDir . '/tp-' . $expTok . '.json', json_encode(['slug' => $themeSlug, 'version' => $themeVer, 'exp' => time() - 5]), LOCK_EX);
    [$c] = req('GET', '/admin/api/themes_preview.php?t=' . $expTok, [], $H);
    t('preview sure dolmus jeton 404', $c === 404);
    @unlink($cacheDir . '/tp-' . $expTok . '.json');
} else {
    t('preview tema gerekli (atlandi)', true);
}

// --- 14. menuler: listele -> kaydet (ic ice + yeni sekme) -> geri yukle ---
[$c, $b] = req('GET', '/admin/api/menus.php?action=list', [], $H);
t('menu listesi gelir', $c === 200 && count($b['menus'] ?? []) >= 3);
$__menu = null;
foreach ($b['menus'] as $m) if (($m['slug'] ?? '') === 'header') $__menu = $m;
t('header menusu seedli', is_array($__menu) && isset($__menu['id']));
$__menuOrig = $__menu['items'] ?? [];
[$c] = req('POST', '/admin/api/menus.php?action=save', ['menu_id' => $__menu['id'], 'label' => $__menu['label'], 'columns' => (int)($__menu['columns'] ?? 4), 'items' => [['label' => 'Ana Sayfa', 'url' => '/', 'target' => '_self'], ['label' => 'Hakkimda', 'url' => '/hakkimda', 'target' => '_blank', 'children' => [['label' => 'Alt Sayfa', 'url' => '#', 'target' => '_self']]]]], $H);
t('menu kaydedilir (ic ice + yeni sekme)', $c === 200);
[$c, $b] = req('GET', '/admin/api/menus.php?action=list', [], $H);
$__header = null;
foreach ($b['menus'] as $m) if (($m['slug'] ?? '') === 'header') $__header = $m;
$__child = $__header['items'][1]['children'][0] ?? [];
t('yeni sekme hedefi saklanir', is_array($__header) && ($__header['items'][1]['target'] ?? '') === '_blank');
t('ic ice menü ogesi saklanir', is_array($__child) && ($__child['label'] ?? '') === 'Alt Sayfa');
$__cache = (string)@file_get_contents($isoRoot . '/storage/cache/menus.json');
t('menu ortegi cache yazar (target + cocuk)', str_contains($__cache, '"_blank"') && str_contains($__cache, '"children"') && str_contains($__cache, '"primary"'));
[$c] = req('POST', '/admin/api/menus.php?action=save', ['menu_id' => $__menu['id'], 'label' => $__menu['label'], 'columns' => (int)($__menu['columns'] ?? 4), 'items' => $__menuOrig], $H);
t('menu orijinaline geri yuklenir', $c === 200);
[$c, $b] = req('GET', '/admin/api/menus.php?action=available-links', [], $H);
t('kullanilabilir baglantilar gelir (anasayfa + sayfalar)', $c === 200 && count($b['links'] ?? []) >= 2);

// --- 15. sistem durumu: saglik uclari + bakim modu toggle ---
[$c, $b] = req('GET', '/admin/api/sys_health.php', [], $H);
$phpBlock = $b['health']['php'] ?? null;
t('sistem sagligi gelir (php + bakim + 404)', $c === 200 && is_array($phpBlock) && isset($phpBlock['version'], $phpBlock['requirements'], $phpBlock['runtime_limits']) && is_array($b['health']['maintenance'] ?? null) && is_array($b['health']['not_found_top'] ?? null) && isset($b['health']['app_version']) && ctype_digit((string)($b['health']['schema_version'] ?? '')));
[$c, $b] = reqAs($jarEd, 'e2e_editor', 'E2e-Editor-12345', 'POST', '/admin/api/maintenance.php', ['enabled' => true]);
t('editor bakim modu kapatamaz/acamaz (403)', $c === 403);
[$c, $b] = req('POST', '/admin/api/maintenance.php', ['enabled' => true, 'message' => 'E2E bakim'], $H);
t('bakim modu acilir', $c === 200 && !empty($b['maintenance']['enabled']));
[$c, $b] = req('GET', '/admin/api/sys_health.php', [], $H);
t('saglikta bakim durumu gorunur', $c === 200 && !empty($b['health']['maintenance']['enabled']) && (string)$b['health']['maintenance']['message'] === 'E2E bakim');
[$c, $b] = req('POST', '/admin/api/maintenance.php', ['enabled' => false], $H);
t('bakim modu kapatilir', $c === 200 && empty($b['maintenance']['enabled']));
[$c, $b] = req('GET', '/admin/api/sys_health.php', [], $H);
t('saglikta bakim kapali gorunur', $c === 200 && empty($b['health']['maintenance']['enabled']));

// --- 16. GEO takibi: sabit soru seti + aylik kayit tablosu ---
[$c, $b] = req('GET', '/admin/api/geo.php', [], $H);
$geoPrompts = $b['prompts'] ?? [];
t('geo: varsayilan soru seti gelir (20)', $c === 200 && count($geoPrompts) >= 20 && !empty($b['engines']['chatgpt']) && in_array('itibar', array_column($geoPrompts, 'category'), true));
[$c, $b] = req('POST', '/admin/api/geo.php', ['action' => 'prompt_add', 'prompt' => 'E2E geo sorusu {marka}', 'category' => 'e2e'], $H);
t('geo: yeni soru eklenir', $c === 200 && !empty($b['id']));
$geoNewId = (int)($b['id'] ?? 0);
[$c, $b] = req('POST', '/admin/api/geo.php', ['action' => 'run_save', 'prompt_id' => $geoNewId, 'period' => '2026-12', 'engine' => 'chatgpt', 'mentioned' => true, 'source_url' => 'https://ornek.com/kaynak', 'note' => 'e2e not'], $H);
t('geo: aylik kayit kaydedilir', $c === 200 && !empty($b['id']));
$geoRunId = (int)($b['id'] ?? 0);
[$c, $b] = req('GET', '/admin/api/geo.php?period=2026-12', [], $H);
$geoRun = null;
foreach (($b['runs'] ?? []) as $r) if ((int)$r['id'] === $geoRunId) { $geoRun = $r; break; }
t('geo: donem matrisi kayit + kaynak URL doner', $c === 200 && $geoRun !== null && $geoRun['mentioned'] === true && $geoRun['source_url'] === 'https://ornek.com/kaynak' && in_array('https://ornek.com/kaynak', array_column($b['stats']['sources'] ?? [], 'url'), true));
[$c, $b] = req('POST', '/admin/api/geo.php', ['action' => 'run_save', 'prompt_id' => $geoNewId, 'period' => '2026-12', 'engine' => 'chatgpt', 'mentioned' => false, 'source_url' => '', 'note' => ''], $H);
t('geo: ayni soru+motor+ay guncellenir (upsert)', $c === 200 && (int)($b['id'] ?? 0) === $geoRunId);
[$c, $b] = req('GET', '/admin/api/geo.php?period=2026-12', [], $H);
$geoRun = null;
foreach (($b['runs'] ?? []) as $r) if ((int)$r['id'] === $geoRunId) { $geoRun = $r; break; }
t('geo: upsert alanlari gunceller', $geoRun !== null && $geoRun['mentioned'] === false && $geoRun['source_url'] === '');
[$c, $b] = req('POST', '/admin/api/geo.php', ['action' => 'run_save', 'prompt_id' => $geoNewId, 'period' => '2026-12', 'engine' => 'chatgpt', 'mentioned' => true, 'source_url' => 'javascript:alert(1)'], $H);
t('geo: gecersiz kaynak URL reddedilir', $c === 422 && ($b['field'] ?? '') === 'source_url');
[$c] = req('POST', '/admin/api/geo.php', ['action' => 'prompt_toggle', 'id' => $geoNewId], $H);
[$c, $b] = req('GET', '/admin/api/geo.php', [], $H);
$geoNew = null;
foreach (($b['prompts'] ?? []) as $gp) if ((int)$gp['id'] === $geoNewId) { $geoNew = $gp; break; }
t('geo: soru pasife alinir', $c === 200 && $geoNew !== null && $geoNew['active'] === false);
[$c] = req('POST', '/admin/api/geo.php', ['action' => 'prompt_delete', 'id' => $geoNewId], $H);
[$c2, $b2] = req('GET', '/admin/api/geo.php?period=2026-12', [], $H);
t('geo: soru silinince kayitlari da silinir', $c === 200 && $c2 === 200 && !in_array($geoNewId, array_map('intval', array_column($b2['prompts'] ?? [], 'id')), true) && !in_array($geoRunId, array_map('intval', array_column($b2['runs'] ?? [], 'id')), true));

// --- temizlik ---
// Marka ayarlari: test onceki haline doner (varsa o deger, yoksa silinir).
foreach (['site_name', 'domain', 'author_name'] as $k) {
    if (array_key_exists($k, $brandBefore)) {
        $pdo->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $brandBefore[$k]]);
    } else {
        $pdo->prepare('DELETE FROM settings WHERE k=?')->execute([$k]);
    }
}
$pdo->prepare('DELETE FROM comments WHERE post_id=(SELECT id FROM posts WHERE slug=?)')->execute(['e2e-yazi']);
$pdo->prepare('DELETE FROM posts WHERE slug IN (?,?,?,?)')->execute(['e2e-yazi', 'ornek-ilk-yazi', 'ornek-medya-kullanimi', 'e2e-taslak']);
$pdo->exec("DELETE FROM posts WHERE title='E2E taslak' OR slug IN ('e2e-ozel','e2e-admin-yazisi')");
$pdo->prepare('DELETE FROM form_submissions WHERE form_id=(SELECT id FROM forms WHERE slug=?)')->execute(['e2e-form']);
$pdo->prepare('DELETE FROM forms WHERE slug=?')->execute(['e2e-form']);
$pdo->prepare('DELETE FROM categories WHERE name=?')->execute(['E2E Kategori']);
$pdo->exec("DELETE FROM subscribers WHERE email LIKE 'e2e-%@example.com'");
$pdo->prepare('DELETE FROM api_keys WHERE name=?')->execute(['e2e']);
$pdo->prepare('DELETE pr FROM password_resets pr JOIN admins a ON a.id=pr.admin_id WHERE a.username=?')->execute(['e2e_admin']);
$pdo->prepare('DELETE FROM admins WHERE username IN (?,?,?,?)')->execute(['e2e_admin', 'e2e_editor', 'e2e_author', 'e2e_totp']);
$pdo->prepare('DELETE pr FROM password_resets pr JOIN admins a ON a.id=pr.admin_id WHERE a.username IN (?,?)')->execute(['e2e_mail', 'e2e_kopya']);
$pdo->prepare('DELETE FROM admins WHERE username IN (?,?)')->execute(['e2e_mail', 'e2e_kopya']);
@unlink($jar); @unlink($jarEd); @unlink($jarAu); @unlink($jarTo);
echo $fail === 0 ? "E2E TAMAM\n" : "E2E BASARISIZ: {$fail}\n";
exit($fail === 0 ? 0 : 1);
