<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

$s = Totp::secret();
t('totp üret/doğrula', Totp::verify($s, Totp::code($s)));
t('totp yanlış red', !Totp::verify($s, '000000'));
t('slug tr', Str::slugify('Küçük Bütçeyle Reklam 5 Kural!') === 'kucuk-butceyle-reklam-5-kural');
t('kelime', Str::words('bir iki üç') === 3);
t('okuma süresi', Str::readingMin(str_repeat('kelime ', 400)) === 2);
t('eposta ok', Validator::email('a@ornek.com'));
t('eposta bozuk', !Validator::email('a@'));
t('slug ok', Validator::slug('ornek-baslik-1'));
t('slug bozuk', !Validator::slug('Örnek Başlık'));
t('url boş geç', Validator::url(''));
t('url https', Validator::url('https://ornek.com/k'));
t('url bozuk', !Validator::url('javascript:alert(1)'));
t('log maskeleme', !str_contains(Log::scrub('mail a@ornek.com parola'), 'a@ornek.com'));

// Faz 5: kotu niyetli tema paketleri reddedilmeli (ThemeValidator).
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeValidator.php';

/** ThemePublisher ana dosyası + tema trait dosyalarının birleşik kaynağı. */
function themePublisherSource(): string
{
    static $src = null;
    if ($src !== null) return $src;
    $base = dirname(__DIR__, 2) . '/admin/lib';
    $files = [$base . '/ThemePublisher.php'];
    foreach (glob($base . '/ThemePublisher/*.php') ?: [] as $file) $files[] = $file;
    sort($files);
    $src = '';
    foreach ($files as $file) $src .= (string)file_get_contents($file) . "\n";
    return $src;
}

/** ThemeValidator ana dosyası + validator trait dosyalarının birleşik kaynağı. */
function themeValidatorSource(): string
{
    static $src = null;
    if ($src !== null) return $src;
    $base = dirname(__DIR__, 2) . '/admin/lib';
    $files = [$base . '/ThemeValidator.php'];
    foreach (glob($base . '/ThemeValidator/*.php') ?: [] as $file) $files[] = $file;
    sort($files);
    $src = '';
    foreach ($files as $file) $src .= (string)file_get_contents($file) . "\n";
    return $src;
}
/** Settings page source: page + hook + schema + fields + maintenance card. */
function settingsPageSource(): string
{
    static $src = null;
    if ($src !== null) return $src;
    $dir = dirname(__DIR__, 2) . '/src/features/operations';
    $files = array_merge(glob($dir . '/settings-*.ts*') ?: [], [$dir . '/settings-page.tsx', $dir . '/use-settings-page.ts']);
    sort($files);
    $src = '';
    foreach (array_unique($files) as $file) $src .= (string)file_get_contents($file) . "\n";
    return $src;
}

/** Fleet page source: page + hook + types + components. */
function fleetPageSource(): string
{
    static $src = null;
    if ($src !== null) return $src;
    $dir = dirname(__DIR__, 2) . '/src/features/operations';
    $files = array_merge(glob($dir . '/fleet-*.ts*') ?: [], [$dir . '/fleet-page.tsx', $dir . '/use-fleet.ts']);
    sort($files);
    $src = '';
    foreach (array_unique($files) as $file) $src .= (string)file_get_contents($file) . "\n";
    return $src;
}

/** SEO dashboard source: page + hook + types + cards/tables. */
function seoDashboardPageSource(): string
{
    static $src = null;
    if ($src !== null) return $src;
    $dir = dirname(__DIR__, 2) . '/src/features/operations';
    $files = array_merge(glob($dir . '/seo-dashboard-*.ts*') ?: [], [$dir . '/seo-dashboard-page.tsx', $dir . '/gsc-table.tsx', $dir . '/use-seo-dashboard.ts']);
    sort($files);
    $src = '';
    foreach (array_unique($files) as $file) $src .= (string)file_get_contents($file) . "\n";
    return $src;
}

function themeZip(array $files): string
{
    $out = sys_get_temp_dir() . '/hayos-theme-test-' . bin2hex(random_bytes(4)) . '.zip';
    $z = new ZipArchive();
    $z->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) $z->addFromString($name, $content);
    $z->close();
    return $out;
}
$goodTheme = [
    'theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'good-theme', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html']]),
    'index.html' => '<!doctype html><html><body>{{ site.name }}</body></html>',
    'posts.html' => '<!doctype html><html><body>{{#posts}}{{ title }}{{/posts}}</body></html>',
    'post.html' => '<!doctype html><html><body><h1>{{ post.title }}</h1><div>{{{ post.body_html }}}</div></body></html>',
    '404.html' => '<!doctype html><html><body>404</body></html>',
    'assets/css/style.css' => 'body{color:#000}',
];
$checkTheme = function (string $name, array $files, bool $expectOk) {
    $v = new ThemeValidator();
    $zip = themeZip($files);
    $r = $v->validate($zip);
    if (!empty($r['extract_path']) && is_dir($r['extract_path'])) $v->cleanup();
    @unlink($zip);
    t($name, ($r['ok'] === $expectOk));
};
$checkTheme('tema gecerli kabul', $goodTheme, true);
$checkTheme('tema zipslip ret', array_merge($goodTheme, ['../evil.php' => '<?php']), false);
$checkTheme('tema php ret', array_merge($goodTheme, ['shell.php' => '<?php']), false);
$checkTheme('tema htaccess ret', array_merge($goodTheme, ['.htaccess' => 'x']), false);
$checkTheme('tema user.ini ret', array_merge($goodTheme, ['.user.ini' => 'x']), false);
$checkTheme('tema cift-uzanti ret', array_merge($goodTheme, ['img.jpg.php' => 'x']), false);
$checkTheme('tema bilinmeyen-uzanti ret', array_merge($goodTheme, ['readme.xyz' => 'x']), false);
$checkTheme('tema svg ret', array_merge($goodTheme, ['icon.svg' => '<svg></svg>']), false);
$checkTheme('tema icice-zip ret', array_merge($goodTheme, ['inner.zip' => 'PK']), false);
// Gorunum (tema) sozlesmesi: ThemePublisher::writeAppearance() bunu okuyor,
// bu yuzden manifest ALLOWED_MANIFEST_KEYS icinde olmali (yoksa yuklenemez).
$withAppearance = function (array $appearance) use ($goodTheme) {
    $t = $goodTheme;
    $m = json_decode((string)$t['theme.json'], true);
    $m['appearance'] = $appearance;
    $t['theme.json'] = json_encode($m);
    return $t;
};
$checkTheme('gorunum sozlesmesi kabul', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['chromium' => 'default', 'mono' => ''],
]), true);
$checkTheme('gorunum bos deger kabul (mono oznitik yok)', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['mono' => ''],
]), true);
$checkTheme('gorunum cookie adi kotu ret', $withAppearance([
    'cookie' => 'a b; c', 'attr' => 'data-theme', 'values' => ['mono' => ''],
]), false);
$checkTheme('gorunum attr data- degil ret', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'theme', 'values' => ['mono' => ''],
]), false);
$checkTheme('gorunum degeri tirnakli ret', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['x' => 'a" onload="1'],
]), false);
$checkTheme('gorunum degerler bos ret', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => [],
]), false);
$checkTheme('gorunum bilinmeyen alan ret', $withAppearance([
    'cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['mono' => ''], 'js' => 'evil.js',
]), false);
$checkTheme('tema xss-handler ret', array_merge($goodTheme, ['index.html' => '<body onload="x">{{ site.name }}</body>']), false);
$checkTheme('tema xss-js-url ret', array_merge($goodTheme, ['index.html' => '<a href="javascript:x">{{ site.name }}</a>']), false);
$checkTheme('tema xss-iframe ret', array_merge($goodTheme, ['index.html' => '<iframe src="https://e.example"></iframe>']), false);
$checkTheme('tema xss-srcdoc ret', array_merge($goodTheme, ['index.html' => '<div><iframe srcdoc="<p>x</p>"></iframe></div>']), false);
$checkTheme('tema xss-data-url ret', array_merge($goodTheme, ['index.html' => '<a href="data:text/html,<script>alert(1)</script>">x</a>']), false);
// GERCEK paket kapisi: theme-packages/*.zip gercekten yuklenebilir mi?
// Uretim ZIP'i elle kurulup "gecerli" varsayiliyordu; bir manifest/sablon
// hatasi panelde ancak yukleme aninda ortaya cikiyordu. Buradaki her paket
// GERCEK validator'dan gecirilir. Paket yoksa kapı atlanır (gecici kurulum).
$__pkgs = glob(dirname(__DIR__, 2) . '/theme-packages/*.zip') ?: [];
foreach ($__pkgs as $__pkg) {
    $__v = new ThemeValidator();
    $__r = $__v->validate($__pkg);
    if (!empty($__r['extract_path']) && is_dir($__r['extract_path'])) $__v->cleanup();
    $__name = basename($__pkg);
    if (($__r['ok'] ?? false) === true) {
        t('paket dogrulanir: ' . $__name, true);
    } else {
        t('paket dogrulanir: ' . $__name, false);
        foreach (array_slice((array)($__r['errors'] ?? []), 0, 3) as $__e) {
            echo '    ' . (is_array($__e) ? (string)($__e['message'] ?? json_encode($__e)) : (string)$__e) . "\n";
        }
    }
}
$checkTheme('tema xss-srcset ret', array_merge($goodTheme, ['index.html' => '<img srcset="javascript:alert(1)">']), false);
$checkTheme('tema unsafe-js-eval ret', array_merge($goodTheme, ['assets/js/main.js' => 'eval(location.hash.slice(1))']), false);
$checkTheme('tema unsafe-js-innerhtml ret', array_merge($goodTheme, ['assets/js/main.js' => 'el.innerHTML = location.hash']), false);
$checkTheme('tema manifest-bilinmeyen-alan ret', array_merge($goodTheme, ['theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'good-theme', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html'], 'features' => ['x' => true]])]), false);

// Paketleyici kapisi: icerik kaybi (SVG vb.) sessizce gecmemeli, paket
// yazilmamali. Aksi halde eksik varlikli paket "gecerli" sayilir ve sorun
// ancak canliya cikinca fark edilir. --allow-missing bilerek istisnadir.
$__packTheme = function (array $extra, array $args = []) use ($goodTheme): array {
    $dir = sys_get_temp_dir() . '/hayos-pack-' . bin2hex(random_bytes(4));
    mkdir($dir, 0775, true);
    foreach ($goodTheme as $n => $c) {
        if (!is_dir(dirname($dir . '/' . $n))) mkdir(dirname($dir . '/' . $n), 0775, true);
        file_put_contents($dir . '/' . $n, $c);
    }
    foreach ($extra as $n => $c) {
        if (!is_dir(dirname($dir . '/' . $n))) mkdir(dirname($dir . '/' . $n), 0775, true);
        file_put_contents($dir . '/' . $n, $c);
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/admin/lib/pack-theme.php')
        . ' ' . escapeshellarg($dir);
    foreach ($args as $a) $cmd .= ' ' . escapeshellarg($a);
    exec($cmd . ' 2>&1', $out, $code);
    $zip = dirname(__DIR__, 2) . '/theme-packages/good-theme-1.0.0.zip';
    $made = is_file($zip);
    if ($made) @unlink($zip);
    $rc = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($rc as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
    return ['code' => $code, 'made' => $made, 'out' => implode("\n", $out)];
};
$__p = $__packTheme([]);
t('paketleyici temiz temayi kabul', $__p['code'] === 0 && $__p['made']);
$__p = $__packTheme(['assets/img/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>']);
t('paketleyici SVG icerik kaybinda paketi YAZMAZ', $__p['code'] === 1 && !$__p['made']);
$__p = $__packTheme(['shell.php' => '<?php']);
t('paketleyici yasakli uzantida paketi YAZMAZ', $__p['code'] === 1 && !$__p['made']);
$__p = $__packTheme(['assets/img/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>'], ['--allow-missing']);
t('paketleyici --allow-missing istisnasi calisir', $__p['code'] === 0 && $__p['made']);
$__p = $__packTheme(['.DS_Store' => 'junk', '.htaccess.bak' => 'x']);
t('paketleyici nokta dosyalarina HATA VERMEZ (macOS)', $__p['code'] === 0 && $__p['made']);
