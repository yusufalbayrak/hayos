<?php
declare(strict_types=1);

use MiniCms\Services\ThemeCapture;
use MiniCms\Services\ThemeAdapters\ThemeAdapterRegistry;

$__tmp25 = sys_get_temp_dir() . '/hayos-theme-isolation-' . bin2hex(random_bytes(4));
@mkdir($__tmp25, 0755, true);

$__pages25 = [
    'https://iso.test/' => <<<'HTML'
<!doctype html><html><head><title>Iso Site</title>
<link rel="stylesheet" href="/assets/css/main.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter">
<style>.home-only{color:red}</style>
</head><body class="home page"><header id="masthead"><a href="/about/">About</a></header><main><h1>Home</h1></main><footer id="colophon"><p>Foot</p></footer></body></html>
HTML,
    'https://iso.test/about/' => <<<'HTML'
<!doctype html><html><head><title>About</title>
<link rel="stylesheet" href="/assets/css/main.css">
<link rel="stylesheet" href="/assets/css/about.css">
<style>.about-only{color:blue}</style>
</head><body class="page"><header id="masthead"><a href="/">Home</a></header><main><h1>About</h1></main><footer id="colophon"><p>Foot</p></footer></body></html>
HTML,
    'https://iso.test/proje/work/' => <<<'HTML'
<!doctype html><html><head><title>Work</title>
<link rel="stylesheet" href="/assets/css/main.css">
<link rel="stylesheet" href="/assets/css/portfolio.css">
</head><body class="single-portfolio"><header id="masthead"><a href="/">Home</a></header><main><h1>Work</h1></main><footer id="colophon"><p>Foot</p></footer></body></html>
HTML,
];
$__assets25 = [
    'https://iso.test/assets/css/main.css' => 'body{color:#111}',
    'https://iso.test/assets/css/about.css' => '.about-page{background:#eee}',
    'https://iso.test/assets/css/portfolio.css' => '.portfolio-page{background:#ddd}',
    'https://fonts.googleapis.com/css?family=Inter' => '@font-face{font-family:Inter;src:url(https://iso.test/font.woff2)}',
];
$__fetcher25 = static function (string $url) use ($__pages25, $__assets25): ?string {
    if (isset($__pages25[$url])) return $__pages25[$url];
    if (isset($__assets25[$url])) return $__assets25[$url];
    return null;
};
$res25 = (new ThemeCapture($__fetcher25))->capture(
    'https://iso.test/',
    'Iso Site',
    $__tmp25,
    ['/about/', '/proje/work/'],
    ['rendered_content' => false]
);
$dir25 = (string)($res25['theme_dir'] ?? '');
$css25 = (string)@file_get_contents($dir25 . '/assets/css/site.css');
$tpl25 = (string)@file_get_contents($dir25 . '/page.html');

t('capture: sayfa bazli css ana sayfa stilini tasir', str_contains($css25, 'https://iso.test/assets/css/main.css'));
t('capture: ic sayfa stylesheet global site.css e sizmaz', !str_contains($css25, 'about.css') && !str_contains($css25, 'portfolio.css'));
t('capture: ic sayfa inline css global site.css e sizmaz', !str_contains($css25, '.about-only') && !str_contains($css25, '.about-page'));
t('capture: ana sayfa inline css korunur', str_contains($css25, '.home-only'));
t('capture: sayfa sablonu fontu sadece ana sayfaya kosullar', str_contains($tpl25, '{{#page.is_home}}') && str_contains($tpl25, '{{/page.is_home}}'));

$t7 = ThemeAdapterRegistry::detect('<body class="wp-theme-dt-the7">');
t('adapter: the7 algilanir ve govde kimligi verilir', $t7->family() === 'the7' && str_contains($t7->pageTemplate('x', ''), 'id="the7-body"'));
$av = ThemeAdapterRegistry::detect('<div class="fusion-builder">');
t('adapter: avada sarmalayici ve footer kabini verir', $av->family() === 'avada' && str_contains($av->pageTemplate('x', ''), 'fusion-wrapper') && str_contains($av->pageTemplate('x', ''), 'fusion-footer') && str_contains($av->wrapperHtml('page', 'BODY', '', []), 'width-100'));
$as = ThemeAdapterRegistry::detect('<body class="ast-header-break-point">');
t('adapter: astra post class ve icerik kabini verir', $as->family() === 'astra' && str_contains($as->postBodyClass('x'), 'wp-theme-astra') && str_contains($as->wrapperHtml('page', 'BODY', '', []), 'ast-container'));
$wm = ThemeAdapterRegistry::detect('<body class="woodmart">');
t('adapter: woodmart sarmalayicisi verilir', $wm->family() === 'woodmart' && str_contains($wm->pageTemplate('x', ''), 'wd-page-wrapper'));

@rmdir($dir25 . '/assets/captured/assets/css');
@rmdir($dir25 . '/assets/captured/assets');
@rmdir($dir25 . '/assets/captured');
@rmdir($dir25 . '/assets');
@rmdir($dir25 . '/blocks');
@rmdir($dir25);
@rmdir($__tmp25);
