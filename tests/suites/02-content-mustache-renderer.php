<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// Cekirdek uclar: yorum formu (/api/comments) ve sayfa SSS ham HTML'i (page.faq_html)
// render tarafinda zaten ham birakilir; yukleme dogrulamasi birebir olmali.
$checkTheme('tema yorum-formu kabul', array_merge($goodTheme, ['post.html' => '<!doctype html><html><body><form method="post" action="/api/comments"><input name="body"></form></body></html>']), true);
$checkTheme('tema sayfa-faq-html kabul', array_merge($goodTheme, ['index.html' => '<!doctype html><html><body>{{#page.has_faq}}{{{ page.faq_html }}}{{/page.has_faq}}</body></html>']), true);
$checkTheme('tema yabanci-form ret', array_merge($goodTheme, ['post.html' => '<!doctype html><html><body><form method="post" action="/api/evil"><input name="body"></form></body></html>']), false);
$checkTheme('tema izinsiz-raw ret', array_merge($goodTheme, ['index.html' => '<!doctype html><html><body>{{{ page.admin_secret }}}</body></html>']), false);
// Onizleme menusu: ornek veri menu tasimadigi icin menu.* temalarda cerceve
// bos cikiyordu; yayinla ayni kaynaktan (menus tablosu) beslenmeli.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';
$__pvEmpty = new PDO('sqlite::memory:');
$__pvFallback = ThemePublisher::previewMenu($__pvEmpty);
t('onizleme menusuz DB ornek menuye duser', isset($__pvFallback['menu']['header'], $__pvFallback['menu']['mobile'], $__pvFallback['menu']['footer']) && ($__pvFallback['menu']['header']['items'][0]['url'] ?? '') === 'index.html');
$__pvDb = new PDO('sqlite::memory:');
$__pvDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$__pvDb->exec('CREATE TABLE menus (id INTEGER PRIMARY KEY, slug TEXT, location TEXT, columns INTEGER)');
$__pvDb->exec("INSERT INTO menus VALUES (1,'header','primary',4),(2,'mobile','mobile',3)");
$__pvMenu = ThemePublisher::previewMenu($__pvDb);
t('onizleme gercek menu konumlarini kullanir', isset($__pvMenu['menu']['header'], $__pvMenu['menu']['mobile']) && !isset($__pvMenu['menu']['footer']));
// Tek kaynak: FormPolicy allowlist her tüketiciyle birebir olmalı.
require_once dirname(__DIR__, 2) . '/app/Support/FormPolicy.php';
t('formpolicy tek kaynak', \MiniCms\Support\FormPolicy::allows('/api/comments') && !\MiniCms\Support\FormPolicy::allows('/api/evil'));

// Faz 6: sablon motoru (MustacheLite) - dongu/kosul/escape/ceviri/asset/SEO.
require_once dirname(__DIR__, 2) . '/app/Theme/MustacheLite.php';
use MiniCms\Theme\MustacheLite as Lite6;
$lite6 = new Lite6();
t('motor dongu 2 kart', $lite6->render('{{#posts}}[{{ title }}]{{/posts}}', ['posts' => [['title' => 'A'], ['title' => 'B']]]) === '[A][B]');
t('motor ic-ice kosul', $lite6->render('{{#posts}}{{#is_first}}F:{{ title }}{{/is_first}}{{^is_first}}G:{{ title }}{{/is_first}}{{/posts}}', ['posts' => [['title' => 'A', 'is_first' => true], ['title' => 'B']]]) === 'F:AG:B');
t('motor escape', $lite6->render('{{ title }}', ['title' => '<b>X</b>']) === '&lt;b&gt;X&lt;/b&gt;');
t('motor raw-beyazliste', str_contains($lite6->render('{{{ post.body_html }}}', ['post' => ['body_html' => '<p>g</p>']]), '<p>g</p>'));
t('motor raw-red', $lite6->render('{{{ site.name }}}', ['site' => ['name' => '<b>X</b>']]) === '');
t('motor asset-url', $lite6->render('<link href="{{ assets.css }}">', ['assets' => ['css' => 'assets/css/style.css']]) === '<link href="assets/css/style.css">');
t('motor ceviri-dil', $lite6->render('<html lang="{{ page.language }}">', ['page' => ['language' => 'en']]) === '<html lang="en">');
// Asama 9: stored-XSS - clean_body DOM allowlist (kayit) + MustacheLite escape (render).
require_once dirname(__DIR__, 2) . '/app/Support/Content.php';
t('xss script-drop', !str_contains(clean_body('<p>m</p><script>alert(1)</script>'), 'alert'));
t('xss on-handler-strip', !str_contains(clean_body('<p onclick="x()">t</p>'), 'onclick'));
t('xss iframe-drop', !str_contains(clean_body('<p>a</p><iframe src="https://e.example"></iframe>'), 'iframe'));
t('xss js-href-strip', !str_contains(clean_body('<a href="javascript:alert(1)">t</a>'), 'javascript:'));
// style: icerik lead/kutu gibi yerlesik bloklar icin sinirli serbest
// (guvenli degerler korunur); tehlikeli degerler yine atilir.
t('xss style-guvenli-korunur', str_contains(clean_body('<p style="color:red">t</p>'), 'style="color:red"'));
t('xss style-url-strip', !str_contains(clean_body('<p style="background:url(javascript:alert(1))">t</p>'), 'style='));
t('xss style-expression-strip', !str_contains(clean_body('<p style="width:expression(alert(1))">t</p>'), 'style='));
t('xss strong-korunur', str_contains(clean_body('<p>s <strong>k</strong></p>'), '<strong>k</strong>'));
t('xss a-https-korunur', str_contains(clean_body('<a href="https://ornek.com">t</a>'), 'https://ornek.com'));
t('xss img-disari-drop', !str_contains(clean_body('<img src="https://e.example/a.png">'), 'e.example'));
t('xss svg-viewbox-korunur', str_contains(clean_body('<p><svg viewBox="0 0 24 24"><path d="M12 7v5l3 2"/></svg></p>'), 'viewBox="0 0 24 24"'));
t('xss yorum-form-action-korunur', str_contains(clean_body('<form action="/api/comments" method="post"><input type="text" name="message"></form>'), '/api/comments'));
// Ornek tema: iki yazi iki kart + her yazi kendi baslik/govde/SEO.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRenderer.php';
$r6 = new ThemeRenderer(dirname(__DIR__, 2) . '/examples/minimal-theme');
$r6->setData([
  'site' => ['name' => 'S', 'description' => 'D', 'domain' => 'https://e.example', 'language' => 'tr', 'logo' => '', 'favicon' => '', 'theme_color' => '', 'author' => ['name' => 'A', 'bio' => '', 'avatar' => ''], 'email' => '', 'phone' => '', 'location' => '', 'social' => ['x' => '', 'linkedin' => '', 'instagram' => ''], 'ga_id' => ''],
  'page' => ['title' => 'T', 'description' => 'D', 'canonical' => 'https://e.example/', 'language' => 'tr'],
  'posts' => [
    ['title' => 'Yazi 1', 'description' => 'D1', 'url' => 'u1', 'cover_image' => '', 'cover_alt' => '', 'category' => 'R', 'published_at' => '2026-01-01', 'published_at_formatted' => '1 Oca 2026', 'reading_minutes' => 3, 'is_first' => true],
    ['title' => 'Yazi 2', 'description' => 'D2', 'url' => 'u2', 'cover_image' => '', 'cover_alt' => '', 'category' => 'R', 'published_at' => '2026-01-02', 'published_at_formatted' => '2 Oca 2026', 'reading_minutes' => 4],
  ],
  'navigation' => [], 'translations' => [], 'assets' => [], 'related_posts' => [], 'categories' => [],
]);
$home6 = $r6->render('index.html');
t('ornek 2 yazi 2 baslik', str_contains($home6, 'Yazi 1') && str_contains($home6, 'Yazi 2'));
$r6->setData([
  'site' => ['name' => 'S', 'domain' => 'https://e.example', 'language' => 'tr', 'logo' => '', 'favicon' => '', 'theme_color' => ''],
  'page' => ['title' => 'Yazi 1', 'description' => 'D1', 'canonical' => 'u1', 'language' => 'tr', 'hreflangs' => [['lang' => 'tr', 'href' => 'u1']]],
  'post' => ['title' => 'Yazi 1', 'description' => 'D1', 'url' => 'u1', 'cover_image' => '', 'cover_alt' => '', 'category' => 'R', 'published_at' => '2026-01-01', 'published_at_formatted' => '1 Oca 2026', 'reading_minutes' => 3, 'body_html' => '<p>govde 1</p>', 'json_ld' => '{"@context":"https://schema.org"}'],
  'related_posts' => [], 'navigation' => [], 'translations' => [], 'assets' => [],
]);
$post6 = $r6->render('post.html');
t('ornek yazi kendi baslik+govde', str_contains($post6, 'Yazi 1') && str_contains($post6, 'govde 1'));
t('ornek yazi SEO (canonical+hreflang+jsonld)', str_contains($post6, 'rel="canonical"') && str_contains($post6, 'hreflang') && str_contains($post6, 'application/ld+json'));

// P1: scriptsiz varsayilan + MIME/filename guvenligi.
$__noJsBase = [
  'theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'p1-theme', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html'], 'scripts_enabled' => false]),
  'index.html' => '<!doctype html><html><body>{{ site.name }}</body></html>',
  'posts.html' => '<!doctype html><html><body>x</body></html>',
  'post.html' => '<!doctype html><html><body><h1>{{ post.title }}</h1><div>{{{ post.body_html }}}</div><script type="application/ld+json">{{{ post.json_ld }}}</script></body></html>',
  '404.html' => '<!doctype html><html><body>404</body></html>',
  'assets/css/style.css' => 'body{}',
];
$__checkP1 = function (string $name, array $files, bool $expectOk, string $expectCode = '') use ($checkTheme) {
  $v = new ThemeValidator();
  $zip = themeZip($files);
  $r = $v->validate($zip);
  $codes = array_column($r['errors'], 'code');
  if (!empty($r['extract_path']) && is_dir($r['extract_path'])) $v->cleanup();
  @unlink($zip);
  t($name, ($r['ok'] === $expectOk) && ($expectCode === '' || in_array($expectCode, $codes, true)));
};
$__checkP1('p1 scriptsiz gecerli (json-ld serbest)', $__noJsBase, true);
$__checkP1('p1 scriptsiz + js RET', array_merge($__noJsBase, ['assets/js/main.js' => 'console.log(1)']), false, 'SCRIPTS_DISABLED');
$__checkP1('p1 scriptsiz + inline-script RET', array_merge($__noJsBase, ['index.html' => '<!doctype html><html><body><script>alert(1)</script></body></html>']), false, 'SCRIPTS_DISABLED');
$__checkP1('p1 iletisim formu kabul', array_merge($__noJsBase, ['index.html' => '<!doctype html><html><body><form method="post" action="/api/contact"><input name="email"></form></body></html>']), true);
$__checkP1('p1 keyfi form RET', array_merge($__noJsBase, ['index.html' => '<!doctype html><html><body><form method="post" action="/admin/api/settings_save.php"></form></body></html>']), false, 'XSS_RISK');
$__risky = $__noJsBase;
$__rm = json_decode($__risky['theme.json'], true);
$__rm['scripts_enabled'] = true;
$__risky['theme.json'] = json_encode($__rm);
$__risky['index.html'] = '<!doctype html><html><body><script>alert(1)</script></body></html>';
$__checkP1('p1 riskli-mod script kabul', $__risky, true);
$__checkP1('p1 png-icinde-php RET', array_merge($__noJsBase, ['x.png' => '<?php echo 1;']), false, 'MIME_MISMATCH');
$__checkP1('p1 uzun-dosya-adi RET', array_merge($__noJsBase, [str_repeat('a', 201) . '.css' => 'x']), false, 'INVALID_FILENAME');
$__checkP1('p1 bidi-dosya-adi RET', array_merge($__noJsBase, ["x\xE2\x80\xAEy.css" => 'x']), false, 'INVALID_FILENAME');
// Ice aktarma modu + sandbox yayin CSP + PHP guven taramasi.
$__checkImport = function (string $name, array $files, bool $expectOk, string $expectCode = '', string $expectWarn = '') {
    $v = new ThemeValidator();
    $zip = themeZip($files);
    $r = $v->validate($zip);
    $codes = array_column($r['errors'], 'code');
    $warns = array_column($r['warnings'] ?? [], 'code');
    $man = is_array($r['manifest'] ?? null) ? $r['manifest'] : [];
    if (!empty($r['extract_path']) && is_dir($r['extract_path'])) $v->cleanup();
    @unlink($zip);
    $ok = ($r['ok'] === $expectOk)
        && ($expectCode === '' || in_array($expectCode, $codes, true))
        && ($expectWarn === '' || in_array($expectWarn, $warns, true));
    t($name, $ok);
    return $man;
};
$__aiBase = ['landing.html' => '<!doctype html><html><head><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400&display=swap" rel="stylesheet"></head><body><h1>Merhaba</h1><img src="https://ornek-cdn.com/a.png"><form method="post" action="contact.php"><input name="email"></form></body></html>'];
$__man = $__checkImport('ice-aktarma manifestsiz kabul', $__aiBase, true, '', 'AUTO_MANIFEST');
t('ice-aktarma roller tamam', isset($__man['templates']['home'], $__man['templates']['posts'], $__man['templates']['post'], $__man['templates']['not_found']));
$__checkImport('ice-aktarma form yeniden-yazim', $__aiBase, true, '', 'FORM_REWRITTEN');
$__checkImport('ice-aktarma uzak img uyari', $__aiBase, true, '', 'REMOTE_IMAGE');
$__checkImport('uzak script ozel-ip ret', array_merge($goodTheme, ['index.html' => '<!doctype html><html><body><script src="https://127.0.0.1:9/x.js"></script></body></html>', 'theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'good-theme', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html'], 'scripts_enabled' => true])]), false, 'EXTERNAL_RESOURCE');
$__phpBase = ['theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'php-t', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html'], 'php_enabled' => true]), 'index.html' => '<!doctype html><html><body><h1><?= $data["site"]["name"] ?></h1></body></html>', 'posts.html' => '<!doctype html><html><body>x</body></html>', 'post.html' => '<!doctype html><html><body>y</body></html>', '404.html' => '<!doctype html><html><body>404</body></html>'];
$__checkImport('php temiz kabul', array_merge($__phpBase, ['inc/hello.php' => '<?php echo strtoupper("hi"); ?>']), true);
$__checkImport('php webshell ret', array_merge($__phpBase, ['inc/evil.php' => '<?php system($_GET["c"]); ?>']), false, 'UNSAFE_PHP');
$__checkImport('php backtick ret', array_merge($__phpBase, ['inc/evil.php' => '<?php $x = `id`; ?>']), false, 'UNSAFE_PHP');
$__checkImport('php bayraksiz ret', array_merge($goodTheme, ['inc/hello.php' => '<?php echo 1; ?>']), false, 'FORBIDDEN_EXTENSION');
$__checkImport('php inline bayraksiz ret', array_merge($goodTheme, ['index.html' => '<!doctype html><html><body><?php echo 1; ?></body></html>']), false, 'FORBIDDEN_EXTENSION');
// Statik SEO/metin dosyalari (.xml/.txt): yayinci copyAssets zaten *.xml/*.txt
// kopyalar; dogrulayici da kabul etmeli (sitemap.xml/robots.txt ret olmamali).
$__checkImport('seo sitemap+robots kabul', array_merge($goodTheme, ['sitemap.xml' => '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://ornek.com/</loc></url></urlset>', 'robots.txt' => "User-agent: *\nAllow: /\n", 'humans.txt' => 'Tasarim: Ornek']), true, '', 'SEO_REGENERATED');
$__checkImport('seo xml-icinde-php RET', array_merge($goodTheme, ['feed.xml' => '<?xml version="1.0"?><?php echo 1; ?>']), false, 'FORBIDDEN_EXTENSION');
$__checkImport('seo txt-icinde-php RET', array_merge($goodTheme, ['notlar.txt' => 'merhaba <?= $x ?>']), false, 'FORBIDDEN_EXTENSION');
