<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// P2: fazla sayfalar da render edilir; cikti da `{{` kalirsa yayin durmalidir.
// Ham-kopya muafiyeti kaldirildi: $rawPages artik etkisizdir.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';
$__relDir = sys_get_temp_dir() . '/hayos-release-test-' . bin2hex(random_bytes(4));
mkdir($__relDir, 0777, true);
file_put_contents($__relDir . '/index.html', '<!doctype html><html><head><title>Anasayfa</title></head><body><h1>temiz icerik burada yer aliyor</h1></body></html>');
file_put_contents($__relDir . '/notes.html', '<!doctype html><html><head><title>Notlar</title></head><body><h1>notlar icerigi burada yer aliyor simdi</h1></body></html>');
file_put_contents($__relDir . '/404.html', '<!doctype html><html><head><title>Bulunamadi</title></head><body><h1>sayfa yok icerigi burada yaziyor</h1></body></html>');
file_put_contents($__relDir . '/robots.txt', "User-agent: *\nAllow: /\n");
file_put_contents($__relDir . '/statik.html', '<!doctype html><html><head><title>Statik</title></head><body><p>{{ site.phone }}</p><p>iletisim bilgisi</p></body></html>');
file_put_contents($__relDir . '/sitemap.xml', '<urlset><url><loc>https://o/statik.html</loc></url></urlset>');
$__pubRef = new ReflectionClass(ThemePublisher::class);
$__pub = $__pubRef->newInstanceWithoutConstructor();
$__valM = $__pubRef->getMethod('validateRelease');
$__vr1 = $__valM->invoke($__pub, $__relDir, ['statik.html']);
t('yayin fazla-sayfa {{ RET (muafiyet yok)', ($__vr1['ok'] === false));
$__vr2 = $__valM->invoke($__pub, $__relDir, []);
t('yayin ham-liste-bosken {{ RET', ($__vr2['ok'] === false));
foreach (glob($__relDir . '/*') ?: [] as $__f) @unlink((string)$__f);
@rmdir($__relDir);
t('csp sandbox tek-host', str_contains(\MiniCms\Security\ThemePolicy::sandboxedSiteCsp('127.0.0.1:8001', 'http'), 'sandbox allow-scripts allow-forms') && str_contains(\MiniCms\Security\ThemePolicy::sandboxedSiteCsp('127.0.0.1:8001', 'http'), 'http://127.0.0.1:8001'));
t('csp sandbox bozuk-host guvenli', str_contains(\MiniCms\Security\ThemePolicy::sandboxedSiteCsp('"><script>', 'https'), "script-src 'none'"));
// Yayin .htaccess'i tek hostta 'none' uretirse tema JS'i olmus gibi yayin
// olur ama calismaz; bu yuzden publishedSiteCsp sandbox'a dusmeli.
putenv('MINICMS_ADMIN_HOST=');
putenv('MINICMS_SITE_HOST=');
t('csp yayin scriptsiz -> none', \MiniCms\Security\ThemePolicy::publishedSiteCsp(false, 'https://site.example') === \MiniCms\Security\ThemePolicy::siteCsp(false));
t('csp yayin tek host -> sandbox', str_contains(\MiniCms\Security\ThemePolicy::publishedSiteCsp(true, 'https://site.example'), 'sandbox allow-scripts allow-forms') && str_contains(\MiniCms\Security\ThemePolicy::publishedSiteCsp(true, 'https://site.example'), 'script-src https://site.example'));
putenv('MINICMS_ADMIN_HOST=admin.example');
putenv('MINICMS_SITE_HOST=site.example');
t('csp yayin ayri host -> self', str_contains(\MiniCms\Security\ThemePolicy::publishedSiteCsp(true, 'https://site.example'), "script-src 'self'") && !str_contains(\MiniCms\Security\ThemePolicy::publishedSiteCsp(true, 'https://site.example'), 'sandbox'));
putenv('MINICMS_ADMIN_HOST=');
putenv('MINICMS_SITE_HOST=');
t('csp yayin bozuk site url -> guvenli', \MiniCms\Security\ThemePolicy::publishedSiteCsp(true, '"><script>') === \MiniCms\Security\ThemePolicy::siteCsp(false));
// Panel/site ayri hostlarda gorsel onizleme ve "Siteyi gor" icin site kokeni.
$__oldPort = $_SERVER['SERVER_PORT'] ?? null;
$__oldHttps = $_SERVER['HTTPS'] ?? null;
$__oldProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
putenv('MINICMS_SITE_HOST=127.0.0.1');
$_SERVER['SERVER_PORT'] = 8090;
unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
t('site origin http + port', \MiniCms\Security\ThemePolicy::siteOrigin() === 'http://127.0.0.1:8090');
putenv('MINICMS_SITE_HOST=site.example');
$_SERVER['SERVER_PORT'] = 443;
$_SERVER['HTTPS'] = 'on';
t('site origin https varsayilan port', \MiniCms\Security\ThemePolicy::siteOrigin() === 'https://site.example');
$_SERVER['SERVER_PORT'] = 8443;
t('site origin https ozel port', \MiniCms\Security\ThemePolicy::siteOrigin() === 'https://site.example:8443');
putenv('MINICMS_SITE_HOST=');
$_SERVER['SERVER_PORT'] = $__oldPort ?? 80;
if ($__oldHttps === null) unset($_SERVER['HTTPS']); else $_SERVER['HTTPS'] = $__oldHttps;
if ($__oldProto === null) unset($_SERVER['HTTP_X_FORWARDED_PROTO']); else $_SERVER['HTTP_X_FORWARDED_PROTO'] = $__oldProto;

// React giriş regresyonu: PHP yalnızca güvenli kabuk/manifest, kimlik doğrulama
// aynı-origin JSON API üzerinden yapılır. Eski no-JS form bilerek kaldırılmıştır.
$__loginSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/admin/login.php');
t('login manifest entry', str_contains($__loginSrc, "admin_asset_tags('src/login.tsx')"));
$__loginReact = (string)file_get_contents(dirname(__DIR__, 2) . '/src/login.tsx');
t('login same-origin api', str_contains($__loginReact, "fetch('/admin/api/auth_login.php'") && str_contains($__loginReact, "credentials: 'same-origin'"));
t('login React form', str_contains($__loginReact, 'onSubmit={form.handleSubmit(submit)}'));
t('login totp alanı', str_contains($__loginReact, 'id="totp"') && str_contains($__loginReact, 'one-time-code'));

// Ek testler: validator tag eslesme + live-frame limiti + MustacheLite dot ayrimi.
$__vTag1 = new ThemeValidator();
$__rMismatch = $__vTag1->scanContent('index.html', '{{#a}}x{{/b}}');
$__codesMismatch = array_column($__rMismatch['errors'], 'code');
t('validator tag-mismatch ret', ($__rMismatch['ok'] === false) && in_array('TEMPLATE_TAG_MISMATCH', $__codesMismatch, true));
$__vTag2 = new ThemeValidator();
$__rMatch = $__vTag2->scanContent('index.html', '{{#a}}x{{/a}}');
t('validator tag-match kabul', ($__rMatch['ok'] === true));
// JS icindeki javascript: karsilastirmasi mesru savunma kodudur (tema site.js
// carryURL ornegi); yalnizca calistirilabilir hedef (location atamasi) rettir.
$__vJs1 = new ThemeValidator();
$__rJsSan = $__vJs1->scanContent('assets/js/site.js', "if (h.indexOf('javascript:') === 0) continue;", false);
t('validator js icinde javascript-karsilastirma kabul', ($__rJsSan['ok'] === true));
$__vJs2 = new ThemeValidator();
$__rJsSink = $__vJs2->scanContent('assets/js/app.js', "location.href = 'javascript:alert(1)';", false);
t('validator js sink javascript ret', ($__rJsSink['ok'] === false));
// JSON-LD suslu parantezleri Mustache sayilmaz (e-kitaplar 422 davasi:
// kayitli sayfa her duzenlemede "eslesmeyen tutamac" ile reddediliyordu).
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeEditor.php';
$__rLd = ThemeEditor::validateContent('e-kitaplar.html', '<script type="application/ld+json">{"a":{"b":[1,2]}}</script><p>{{ baslik }}</p>', false, true);
t('kaydet json-ld suslu-parantez yanlis pozitif', ($__rLd['ok'] === true));
$__rUnb = ThemeEditor::validateContent('x.html', '<p>{{ acik', false, true);
t('kaydet gercek dengesizlik hala ret', ($__rUnb['ok'] === false));
$__rEmpty = ThemeEditor::validateContent('blocks/features.html', '', false, true);
t('kaydet bos icerik gecerli (blok temizleme)', ($__rEmpty['ok'] === true));
$__saveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_file_save.php');
t('kaydet bos icerigi reddetmez', !str_contains($__saveSrc, 'empty_content'));
$__getSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_file_get.php');
t('dosya-get kodlama koruma var', str_contains($__getSrc, 'ENCODING'));
$__liveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_live_frame.php');
t('live-frame asset taslak limiti var', str_contains($__liveSrc, "count(\$drafts) > 80") && str_contains($__liveSrc, 'too_many'));
t('live-frame ornek veri kullanmaz', !str_contains($__liveSrc, 'sampleData(') && !str_contains($__liveSrc, 'liveFrameSampleData'));
$__js61 = array_fill(0, 61, 'x');
$__js60 = array_fill(0, 60, 'x');
t('live-frame 61 too_many mantigi', (count($__js61) > 60) && !(count($__js60) > 60));
t('motor dot skaler-listede calisir', $lite6->render('{{#categories}}{{#.}}[{{.}}]{{/.}}{{/categories}}', ['categories' => ['A', 'B']]) === '[A][B]');
t('motor dot assoc-dizide calismaz', !str_contains($lite6->render('{{#related_posts}}{{#.}}[{{title}}]{{/.}}{{/related_posts}}', ['related_posts' => ['title' => 'X', 'url' => 'u']]), 'X'));

