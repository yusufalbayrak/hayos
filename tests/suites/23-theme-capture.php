<?php
declare(strict_types=1);

use MiniCms\Services\ThemeCapture;

$__tmp = sys_get_temp_dir() . '/hayos-theme-capture-' . bin2hex(random_bytes(4));
@mkdir($__tmp, 0755, true);

$__pages = [
    'https://source.test/' => <<<'HTML'
<!doctype html><html><head><title>Source Site - Tagline</title>
<link rel="stylesheet" href="/assets/css/main.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Open+Sans">
<style>.inline{background:url('/assets/img/a.png')}</style>
</head><body class="home page wp-theme-astra ast-header-break-point">
<header id="masthead"><a href="https://source.test/about/">About</a><img src="/assets/img/logo.png" srcset="x 2x"><script>evil()</script></header>
<main><h1>Kaynak</h1></main>
<footer id="colophon"><p>Footer</p></footer>
</body></html>
HTML,
];
$__assets = [
    'https://source.test/assets/css/main.css' => 'body{color:#111;background:url("../img/bg.png")} h1{font-family:Open Sans}',
    'https://source.test/assets/img/bg.png' => 'PNG-BG',
    'https://source.test/assets/img/logo.png' => 'PNG-LOGO',
    'https://source.test/assets/img/a.png' => 'PNG-A',
];
$__fetcher = static function (string $url) use ($__pages, $__assets): ?string {
    if (isset($__pages[$url])) return $__pages[$url];
    if (isset($__assets[$url])) return $__assets[$url];
    return null;
};
$res = (new ThemeCapture($__fetcher))->capture('https://source.test/', 'Demo Site', $__tmp);
$dir = (string)($res['theme_dir'] ?? '');
t('capture: tema dizini olusur', $dir !== '' && is_dir($dir) && str_ends_with($dir, 'demo-site_1.0.0'));
t('capture: manifest ve sablonlar', is_file($dir . '/theme.json') && is_file($dir . '/page.html') && is_file($dir . '/post.html') && is_file($dir . '/blocks/header.html') && is_file($dir . '/blocks/footer.html'));
$manifest = json_decode((string)@file_get_contents($dir . '/theme.json'), true);
t('capture: manifest alanlari', ($manifest['slug'] ?? '') === 'demo-site' && ($manifest['name'] ?? '') === 'Source Site' && ($manifest['blocks']['header'] ?? '') === 'blocks/header.html');
$css = (string)@file_get_contents($dir . '/assets/css/site.css');
t('capture: css varlik yolu duzeltilir', str_contains($css, '/assets/captured/assets/img/bg.png') && !str_contains($css, '../img'));
t('capture: inline css ve font korunur', str_contains($css, '/assets/captured/assets/img/a.png'));
$header = (string)@file_get_contents($dir . '/blocks/header.html');
t('capture: header baglantisi temizlenir', str_contains($header, 'href="/about"'));
t('capture: header gorseli indirilir', str_contains($header, 'src="/assets/captured/assets/img/logo.png"'));
t('capture: script ve srcset temizlenir', !str_contains($header, '<script') && !str_contains($header, 'srcset'));
$fix = (string)@file_get_contents($dir . '/assets/css/capture-fix.css');
t('capture: astra uyumlulugu otomatik eklenir', ($res['astra_adapter'] ?? false) === true && str_contains($fix, '#ast-desktop-header'));
$tpl = (string)@file_get_contents($dir . '/page.html');
t('capture: sablon hayos govde ve google font icerir', str_contains($tpl, '{{{ page.body }}}') && str_contains($tpl, 'fonts.googleapis.com'));
t('capture: en az 3 varlik indirilir', (int)($res['assets'] ?? 0) >= 3 && ($res['css_bytes'] ?? 0) > 0);
try { (new ThemeCapture(fn() => null))->capture('https://empty.test/', 'x', $__tmp); t('capture: bos kaynak reddedilir', false); } catch (RuntimeException $e) { t('capture: bos kaynak reddedilir', true); }

@rmdir($__tmp . '/demo-site_1.0.0/assets/captured/assets/css');
