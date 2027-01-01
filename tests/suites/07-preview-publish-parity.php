<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Onizleme/yayin ayni format testi -------------------------------------
// Panel onizlemesi once her rol icin ORNEK veri basiyordu; yayin ise DB'deki
// gercek icerigi kullaniyordu (static_page_home sayfasi, gercek yazi listesi,
// gercek 404 metni). Boylece panelde "Anasayfa" ile canli site iki farkli
// format gosteriyordu. Artik onizleme de yayinla AYNI ThemePublisher
// metotlarini cagirir; asagidaki testler bu baglamayi korur.

// 1) Yazi veri baglami: canonical, related bayragi, yorum sayaci, hreflang.
$__pubRef2 = new ReflectionClass(ThemePublisher::class);
$__pub2 = $__pubRef2->newInstanceWithoutConstructor();
$__postView = $__pubRef2->getMethod('postView');
$__postComments = $__pubRef2->getMethod('postComments');
$__sd = [
    'site' => ['language' => 'tr', 'domain' => 'https://site.example', 'name' => 'Marka'],
    'page' => ['title' => 'varsayilan', 'canonical' => 'https://site.example/'],
];
// comments_by_post[id] DOGRUDAN yorum agacidir ({'comments'=>...} sarmalayicisi degil).
$__map = [
    7 => [
        ['body' => 'kok bir', 'replies' => [['id' => 3]]],
        ['body' => 'kok iki', 'replies' => [['id' => 4], ['id' => 5]]],
    ],
    8 => [],
];
$__p7 = ['id' => 7, 'title' => 'Yazi', 'description' => 'ozet', 'url' => 'https://site.example/yazi.html', 'file' => 'yazi.html', 'meta_title' => '  Yazi | Marka  ', 'meta_description' => '', 'tr_langs' => ['en']];
$__v = $__postView->invoke($__pub2, $__sd + [
    'related_posts_map' => [7 => [['id' => 9, 'title' => 'Ilgili']]],
    'comments_by_post' => $__map,
], $__p7);
// Sidebar kullanim bayraklari: eski semada tablo yoksa false; veri/ayar varsa true.
require_once dirname(__DIR__, 2) . '/admin/lib/NavUsage.php';
$__nu = new PDO('sqlite::memory:');
$__nu->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__nuEmptyDir = sys_get_temp_dir() . '/hayos-navusage-' . uniqid();
$__nf0 = NavUsage::flags($__nu, $__nuEmptyDir);
t('nav kullanim: bos veride magaza ve fleet kapali', $__nf0['store'] === false && $__nf0['fleet'] === false);
$__nu->exec("INSERT INTO settings (k, v) VALUES ('fleet_key', 'hf_test')");
$__nf1 = NavUsage::flags($__nu, $__nuEmptyDir);
t('nav kullanim: fleet anahtari fleet bayragini acar', $__nf1['fleet'] === true && $__nf1['store'] === false);
$__nu->exec("INSERT INTO settings (k, v) VALUES ('store_catalog_url', 'https://example.test/catalog.json')");
$__nf2 = NavUsage::flags($__nu, $__nuEmptyDir);
t('nav kullanim: magaza ayari magaza bayragini acar', $__nf2['store'] === true && $__nf2['fleet'] === true);
$__nu2 = new PDO('sqlite::memory:');
$__nu2->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__nu2->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY)');
$__nu2->exec('INSERT INTO store_orders (id) VALUES (1)');
$__nf3 = NavUsage::flags($__nu2, $__nuEmptyDir);
t('nav kullanim: magaza siparisi satiri magaza bayragini acar', $__nf3['store'] === true && $__nf3['fleet'] === false);
@mkdir($__nuEmptyDir . '/store', 0775, true);
@file_put_contents($__nuEmptyDir . '/store/catalog-latest.json', '{}');
$__nu3 = new PDO('sqlite::memory:');
$__nu3->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__nf4 = NavUsage::flags($__nu3, $__nuEmptyDir);
t('nav kullanim: yerel katalog dosyasi magaza bayragini acar', $__nf4['store'] === true);
@unlink($__nuEmptyDir . '/store/catalog-latest.json');
@rmdir($__nuEmptyDir . '/store');
@rmdir($__nuEmptyDir);

// JSON kolon normalizasyonu: ice aktarilmis yazilarda posts.faq NULL olabiliyor;
// autosave revizyon kopyasi (string)NULL = '' yazinca MySQL 3140 Invalid JSON veriyordu.
t('PostRepository::faqJson NULL ve bos degeri [] yapar', \MiniCms\Repositories\PostRepository::faqJson(null) === '[]' && \MiniCms\Repositories\PostRepository::faqJson('') === '[]' && \MiniCms\Repositories\PostRepository::faqJson('   ') === '[]');
t('PostRepository::faqJson gecerli JSON ve diziyi korur', \MiniCms\Repositories\PostRepository::faqJson('[]') === '[]' && \MiniCms\Repositories\PostRepository::faqJson('[["Soru","Cevap"]]') === '[["Soru","Cevap"]]' && \MiniCms\Repositories\PostRepository::faqJson([['Soru','Cevap']]) === '[["Soru","Cevap"]]');
t('PostRepository::faqJson bozuk JSON metnini [] yapar', \MiniCms\Repositories\PostRepository::faqJson('{bozuk') === '[]');
t('posts_autosave revizyon faqini faqJson ile normalize eder', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/posts_autosave.php'), 'PostRepository::faqJson($old[\'faq\'] ?? null)'));
t('yazi baglami canonical', ($__v['data']['page']['canonical'] ?? '') === 'https://site.example/yazi.html');
t('yazi baglami page.title post basligi', ($__v['data']['page']['title'] ?? '') === 'Yazi');
t('yazi baglami meta basligi kirpildi', ($__v['meta_title'] ?? null) === 'Yazi | Marka');
t('yazi baglami aciklama yazi ozetine dustu', ($__v['data']['page']['description'] ?? '') === 'ozet');
t('yazi baglami related_posts doldu', ($__v['data']['related_posts'][0]['id'] ?? null) === 9);
t('yazi baglami has_related_posts ACIK', ($__v['data']['has_related_posts'] ?? null) === true);
t('yazi baglami yorum sayaci cevaplarla', ($__v['data']['post']['comments_count'] ?? null) === 5);
t('yazi baglami has_comments ACIK', ($__v['data']['post']['has_comments'] ?? null) === true);
t('yazi baglami hreflang tr+en+x-default', count($__v['data']['page']['hreflangs'] ?? []) === 3);

$__v2 = $__postView->invoke($__pub2, $__sd + [
    'related_posts_map' => [],
    'comments_by_post' => $__map,
], ['id' => 8, 'title' => 'Yoksuz', 'description' => '', 'url' => 'https://site.example/yok.html', 'file' => 'yok.html', 'meta_title' => '', 'meta_description' => '', 'tr_langs' => []]);
t('yazi baglami has_related_posts KAPALI', ($__v2['data']['has_related_posts'] ?? null) === false);
$__v3 = $__postView->invoke($__pub2, $__sd + [
    'page' => ['title' => '', 'description' => '', 'canonical' => '', 'language' => 'tr', 'hreflangs' => []],
    'site' => $__sd['site'] ?? [],
], ['id' => 9, 'title' => 'Yazi', 'descr' => 'kisa ozet', 'description' => 'kisa ozet', 'url' => 'https://site.example/yazi.html', 'file' => 'yazi.html', 'meta_title' => '', 'meta_description' => 'SEO aciklamasi burada', 'tr_langs' => []]);
t('postView: post.description SEO meta aciklamasini kullanir', ($__v3['data']['post']['description'] ?? '') === 'SEO aciklamasi burada');
t('yazi baglami has_comments KAPALI', ($__v2['data']['post']['has_comments'] ?? null) === false);
t('yazi baglami bos yorum sayaci 0', ($__v2['data']['post']['comments_count'] ?? null) === 0);
t('yazi baglami bos hreflang tr+x-default', count($__v2['data']['page']['hreflangs'] ?? []) === 2);

// 1b) Onceki/sonraki yazi gezinmesi: liste yeni->eski; onceki=eski (i+1), sonraki=yeni (i-1).
$__navPosts = [
    ['id' => 30, 'title' => 'En yeni', 'url' => 'https://site.example/en-yeni', 'link' => '/en-yeni'],
    ['id' => 20, 'title' => 'Orta yazi', 'url' => 'https://site.example/orta', 'link' => '/orta'],
    ['id' => 10, 'title' => 'En eski', 'url' => 'https://site.example/en-eski', 'link' => '/en-eski'],
];
$__sdNav = $__sd + ['related_posts_map' => [], 'comments_by_post' => [], 'posts' => $__navPosts];
$__navPost = fn(int $id, string $slug, string $title): array => ['id' => $id, 'title' => $title, 'description' => '', 'url' => 'https://site.example/' . $slug, 'file' => $slug . '.html', 'meta_title' => '', 'meta_description' => '', 'tr_langs' => []];
$__navNew = $__postView->invoke($__pub2, $__sdNav, $__navPost(30, 'en-yeni', 'En yeni'));
$__navMid = $__postView->invoke($__pub2, $__sdNav, $__navPost(20, 'orta', 'Orta yazi'));
$__navOld = $__postView->invoke($__pub2, $__sdNav, $__navPost(10, 'en-eski', 'En eski'));
$__navAlone = $__postView->invoke($__pub2, $__sd + ['related_posts_map' => [], 'comments_by_post' => []], $__navPost(99, 'tek', 'Tek'));
t('yazi gezinme: ortada onceki=eski, sonraki=yeni', ($__navMid['data']['post']['prev_post']['title'] ?? '') === 'En eski' && ($__navMid['data']['post']['prev_post']['link'] ?? '') === '/en-eski' && ($__navMid['data']['post']['prev_post']['url'] ?? '') === 'https://site.example/en-eski' && ($__navMid['data']['post']['next_post']['title'] ?? '') === 'En yeni' && ($__navMid['data']['post']['next_post']['link'] ?? '') === '/en-yeni');
$__navNewPost = $__navNew['data']['post'] ?? [];
$__navOldPost = $__navOld['data']['post'] ?? [];
$__navAlonePost = $__navAlone['data']['post'] ?? [];
t('yazi gezinme: en yeni yazida onceki var sonraki yok; en eskide tersi', ($__navNewPost['prev_post']['title'] ?? '') === 'Orta yazi' && array_key_exists('next_post', $__navNewPost) && $__navNewPost['next_post'] === null && array_key_exists('prev_post', $__navOldPost) && $__navOldPost['prev_post'] === null && ($__navOldPost['next_post']['title'] ?? '') === 'Orta yazi');
t('yazi gezinme: listede olmayan yazida iki yon de null', array_key_exists('prev_post', $__navAlonePost) && $__navAlonePost['prev_post'] === null && array_key_exists('next_post', $__navAlonePost) && $__navAlonePost['next_post'] === null);
$r6->setData(['post' => ['title' => 'Orta', 'prev_post' => ['title' => 'En eski', 'link' => '/en-eski'], 'next_post' => ['title' => 'En yeni', 'link' => '/en-yeni']]]);
$__navHtml = $r6->renderString('{{#post.prev_post}}<a href="{{ link }}">{{ title }}</a>{{/post.prev_post}}{{#post.next_post}}<a href="{{ link }}">{{ title }}</a>{{/post.next_post}}');
t('motor: yazi onceki/sonraki gezinme blogu kok-goreli link basar', str_contains($__navHtml, 'href="/en-eski"') && str_contains($__navHtml, 'En eski') && str_contains($__navHtml, 'href="/en-yeni"') && str_contains($__navHtml, 'En yeni'));

// 2) Kablolama korumasi: onizleme YAYINLA ayni servisi kullanmali
//    (ThemeRenderService), hicbir rol icin ornek veriye dusmemeli.
//    Onceki kural ("rol tabli sayfalar yayin metodlarini cagirir, file=
//    ornek veride kalir") bu hatayi yaratti: ayni preview icinde iki farkli
//    site gorunuyordu. Simdi dosya gezinmesi de gercek veride.
$__prevSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_preview.php');
$__svcSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemeRenderService.php');
t('onizleme ortak render servisini kullanir', str_contains($__prevSrc, 'new ThemeRenderService('));
t('onizleme rol tabli sayfalari servise baglar', str_contains($__prevSrc, '$service->renderRole('));
t('onizleme dosya gezinmesini de servise baglar', str_contains($__prevSrc, '$service->renderTemplate('));
t('onizleme ornek veriye dusmez', !str_contains($__prevSrc, '$renderer = new ThemeRenderer(') && !str_contains($__prevSrc, 'previewSampleData('));
// Servis icinde dort rolun tamami yayin metoduna gider.
foreach (['renderHomeHtml', 'renderPostsHtml', 'renderPostHtml', 'renderNotFoundHtml'] as $__m) {
    t("onizleme servisi yayin metodunu cagirir: $__m", str_contains($__svcSrc, 'render' . substr($__m, 6) . '(') || str_contains($__svcSrc, '->' . $__m . '('));
}
t('onizleme servisi gercek site verisini toplar', str_contains($__svcSrc, 'collectSiteData('));
t('onizleme servisi bloklari doldurur', str_contains($__svcSrc, 'populateBlocks('));
t('onizleme servisi taslak katmanini gecerir', str_contains($__svcSrc, 'new ThemeRenderer($themePath, null, $this->filterDrafts('));
t('onizleme servisi taslak yolunu dogrular', str_contains($__svcSrc, 'function filterDrafts('));

// 2a-bis) Sayfa sablonu onizlemesinde GOVDE dolmali. collectSiteData()
// 'page' icin yalniz title/description/canonical uretir; govde (`page.body`)
// yalniz pageView/homeContext ile gelir. Ham baglam kullanilinca CSS/JS
// duzenlenirken cercevede yalniz header+footer gorunuyordu.
t('onizleme servisi sayfa baglamini doldurur', str_contains($__svcSrc, 'function hydratePageContext(') && str_contains($__svcSrc, 'homeContext($data, $manifest)'));
t('onizleme servisi sayfa sablonunu hydrate eder', str_contains($__svcSrc, '$this->hydratePageContext($publisher, $data, $manifest, $template)'));
t('onizleme servisi govde alanini her zaman tanimlar', str_contains($__svcSrc, "\$data['page']['body'] = (string)(\$data['page']['body'] ?? '')"));
t('onizleme servisi hydrate sadece page sablonunda calisir', str_contains($__svcSrc, "basename(\$template) !== (\$manifest['templates']['page'] ?? 'page.html')"));

// 2b) Ayni kural editor canli cercevesi icin: istemci HTML uretmemeli,
//     taslaklar sunucuya gitmeli.
$__frameSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_live_frame.php');
t('canli cerceve gercek veri + taslak render eder', str_contains($__frameSrc, '$service->renderTemplate('));
t('canli cerceve ham HTML kabul etmez', !str_contains($__frameSrc, "\$b['html']"));
t('canli cerceve taslak dosyalarini dogrular', str_contains($__frameSrc, 'themePathIsSafe(') && str_contains($__frameSrc, 'validateContent('));
// Istemci drafts'i LISTE halinde gonderiyor ([{path, content}]), sunucu
// once yalniz HARITA ({path: content}) bekliyordu. Uyumsuzluk PHP uyarisi
// uretip JSON'u bozuyordu ("Sunucu gecersiz bir yanit dondurdu") ve tum
// taslaklar sessizce dusuyordu. Iki bicim de kabul edilir.
t('canli cerceve liste bicimli taslagi kabul eder', str_contains($__frameSrc, "is_array(\$v)") && str_contains($__frameSrc, "\$v['path']"));
t('canli cerceve harita bicimli taslagi kabul eder', str_contains($__frameSrc, "(\$v['content'] ?? (\$v['value'] ?? ''))"));
t('canli cerceve CSS taslaklarini inline eder', str_contains($__frameSrc, "'<style>' . \$safe . '</style>'"));
// GET dalinda da taslak gomulmeli. Aksi halde kullanici cercevi yol-tabanli
// jeton adresine gecince (CSS dosyasi acma, cerceve icinde gezinme) KAYDEDILMEMIS
// stiller kaybolur ve onizleme aniden kaydedilmis CSS'e geri doner.
t('canli cerceve gezilen sayfaya da taslak gomer', str_contains($__frameSrc, "\$inlineDraftAssets(\$pageHtml, \$liveDrafts)"));
$__inlineDraft = null;
if (preg_match('/\$inlineDraftAssets = static function \(string \$html, array \$clean\): string \{.*?\n\};/s', $__frameSrc, $__inl)) {
    $__inlineDraft = eval('return ' . substr($__inl[0], strlen('$inlineDraftAssets = ')));
}
t('taslak gomici davranis testi icin cikarilabilir', is_callable($__inlineDraft));
if (is_callable($__inlineDraft)) {
    $__got = $__inlineDraft('<html><head><link rel="stylesheet" href="assets/css/site.css"></head></html>', ['assets/css/site.css' => 'body{color:red}']);
    t('gezilen sayfaya CSS taslagi inline edilir', str_contains($__got, '<style>body{color:red}</style>'));
    t('CSS link etiketi taslakla degistirilir', !str_contains($__got, 'href="assets/css/site.css"'));
    $__gotJs = $__inlineDraft('<html><head><script src="assets/js/site.js"></script></head></html>', ['assets/js/site.js' => 'var a=1']);
    t('gezilen sayfaya JS taslagi inline edilir', str_contains($__gotJs, '<script>var a=1</script>'));
    $__gotV = $__inlineDraft('<html><head><link rel="stylesheet" href="assets/css/site.css?v=abc123"></head></html>', ['assets/css/site.css' => 'body{color:red}']);
    t('damgali (?v=) asset adresi de eslesir', str_contains($__gotV, '<style>body{color:red}</style>'));
    $__gotKeep = $__inlineDraft('<html><head><link rel="stylesheet" href="assets/css/other.css"></head></html>', ['assets/css/site.css' => 'body{color:red}']);
    t('ilgisiz asset etiketi korunur', str_contains($__gotKeep, 'href="assets/css/other.css"'));
}
// Yayindaki asset adlari "?v=<hash>" ile damgalanir; esleme regexp'i sorgu
// dizesini de kapsamazsa hicbir CSS/JS taslagi cerceveye giremiyor.
t('canli cerceve asset damgasini (?v=) eslestirir', substr_count($__frameSrc, '$quoted . $q .') === 2 && str_contains($__frameSrc, "\$q = '(?:\\?[^"));
t('canli cerceve betiksiz temayi da kabul eder', !str_contains($__frameSrc, "fail('scripts_disabled'"));

// 2b-bis) Onizleme ici sayfa GECISI. Yayin temiz URL'leri (/notlar,
// /kategori/<slug>) uzantisizdir; onceki yeniden-yazim kalibi yalnizca
// .html + /assets/ kapsiyordu, boylece cerceve YAYINLANMIS siteye kaciyor,
// orada inspector.js olmadigi icin "Incele" modu oluyordu (tiklama secim
// yerine gezinmeye donusuyordu; gercek panelde CDP ile yeniden uretildi).
// Burada davranis testi: yeniden-yazim closure'i kaynaktan alinip cagrilir.
$__relativize = null;
if (preg_match('/\$relativizePreviewLinks = static function \(string \$doc, string \$prefix = \'\'\): string \{.*?\n\};/s', $__frameSrc, $__rel)) {
    $__relativize = eval('return ' . substr($__rel[0], strlen('$relativizePreviewLinks = ')) . ';');
}
t('canli cerceve baglanti yeniden-yazim closure i var', is_callable($__relativize));
if (is_callable($__relativize)) {
    t('canli cerceve temiz URL jeton tabanina goreerli yapar', $__relativize('<a href="/notlar">N</a>') === '<a href="notlar">N</a>');
    t('canli cerceve kok baglantiyi anasayfaya cevirir', $__relativize('<a href="/">Y</a>') === '<a href="index.html">Y</a>');
    t('canli cerceve alt dizinli temiz URL korunur', $__relativize('<a href="/kategori/yazi">K</a>') === '<a href="kategori/yazi">K</a>');
    t('canli cerceve sorgu ve canca korunur', $__relativize('<a href="/notlar?a=1#b">S</a>') === '<a href="notlar?a=1#b">S</a>');
    t('canli cerceve .html baglantilari da goreerli', $__relativize('<a href="/notlar.html">H</a>') === '<a href="notlar.html">H</a>');
    t('canli cerceve kanca baglantisina dokunmaz', $__relativize('<a href="#kanca">K</a>') === '<a href="#kanca">K</a>');
    t('canli cerceve harici adreslere dokunmaz', $__relativize('<a href="https://x.com/a">H</a>') === '<a href="https://x.com/a">H</a>');
    // Kritik: base ve inspector.js /admin ile mutlak yazilir; yeniden
    // yazilirsa denetci hic yuklenmez ve cerceve hicbir sayfada calismaz.
    t('canli cerceve inspector betigini yeniden-yazmaz', $__relativize('<script src="/admin/inspector.js" data-hayos-inspect></script>') === '<script src="/admin/inspector.js" data-hayos-inspect></script>');
    t('canli cerceve medya yolu mutlak kalir', $__relativize('<img src="/uploads/a.png">') === '<img src="/uploads/a.png">');
    t('canli cerceve asset yollarini goreerli yapar', $__relativize('<link href="/assets/css/site.css" rel="stylesheet">') === '<link href="assets/css/site.css" rel="stylesheet">');
    // Ikinci tiklamada da kacmasin diye GEZILEN sayfa da ayni kurala tabi.
    t('canli cerceve gezilen sayfa baglantilarini da goreli yapar', str_contains($__frameSrc, '$pageHtml = $relativizePreviewLinks($pageHtml'));
    // Uretimde sayfa baglantilari jeton kokunden MUTLAK yazilir: alt dizinli
    // sayfada taban kendi dizininde oldugu icin goreli yol "kategori/..."
    // onekini iki kez alirdi.
    $__px = '/admin/api/live/' . str_repeat('a', 24) . '/';
    t('canli cerceve sayfa baglantisini jeton kokunden mutlastirir', $__relativize('<a href="/notlar">N</a>', $__px) === '<a href="' . $__px . 'notlar">N</a>');
    t('canli cerceve alt dizinli baglantida onek tekrarlanmaz', $__relativize('<a href="/kategori/yazi">K</a>', $__px) === '<a href="' . $__px . 'kategori/yazi">K</a>');
    t('canli cerceve kok baglanti jetonlu anasayfaya gider', $__relativize('<a href="/">Y</a>', $__px) === '<a href="' . $__px . 'index.html">Y</a>');
    t('canli cerceve prefixli ikide asset goreli kalir', $__relativize('<link href="/assets/css/site.css" rel="stylesheet">', $__px) === '<link href="assets/css/site.css" rel="stylesheet">');
}
// Canli rota uzantısız yolu once dogrudan, olmazsa .html'e birlestirerek
// dener; yayin yonlendirmesi (router.php) ile ayni normalizasyon.
t('canli cerceve uzantısız yola .html dener', str_contains($__frameSrc, "\$candidates[] = \$fPath . '.html';"));
t('canli cerceve temiz URL yolunu yayinla ayni sinirla', str_contains($__frameSrc, "preg_match('#^[a-z0-9-]+(?:/[a-z0-9-]+)?\$#', \$fPath)"));
t('canli cerceve cozulen yolu render eder', str_contains($__frameSrc, 'renderTemplate($themeRoot, $resolved,'));
// Anasayfa: "/" -> index.html yayinda homeContext + DB govdesi baglar;
// dogrudan index.html render etmek govdeyi dusururdu.
t('canli cerceve anasayfayi yayin yoluyla basar', str_contains($__frameSrc, "renderRole(\$themeRoot, 'home'"));
t('canli cerceve alt dizinli sayfada taban kendi dizininde', str_contains($__frameSrc, "dirname(\$resolved)"));
// Jeton, sayfa baglantilari mutlastirilirken kullaniliyor; tanim kullanimdan
// sonra kalirsa PHP sessizce '/admin/api/live//notlar' uretir ve onizleme
// tum sayfalarda kacir (beyaz ekran). Sirayi mekanik olarak denetle.
$__tokDef = strpos($__frameSrc, '$token = bin2hex(random_bytes(12));');
$__tokUse = strpos($__frameSrc, "\$relativizePreviewLinks(\$html, '/admin/api/live/' . \$token");
t('canli cerceve jetonu baglanti yazimindan once uretir', $__tokDef !== false && $__tokUse !== false && $__tokDef < $__tokUse);
$__edSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/theme-editor-page.tsx');
foreach (glob(dirname(__DIR__, 2) . '/src/features/operations/use-theme-*.ts') ?: [] as $__edHook) {
    $__edSrc .= (string)file_get_contents($__edHook);
}
t('editor istemcide render yapmaz', !str_contains($__edSrc, 'renderThemePreview') && !str_contains($__edSrc, 'srcDoc='));
t('editor sunucuya path + drafts gonderir', str_contains($__edSrc, "themes_live_frame.php', { path: previewTemplatePath, drafts: previewDrafts }"));
t('istemci JS render motoru silindi', !is_file(dirname(__DIR__, 2) . '/src/lib/theme-preview.ts'));

// 2c) Editor <-> panel bütünlüğü. Yayin, `page.html` + `pages.body`
// kullanir ve temadaki ayni adli statik dosyayi bilinçli OLARAK ATLAR
// (ThemePublisher::publishExtraPages -> pageBases). Bu yüzden editorde
// e-kitaplar.html gibi bir dosyayi kaydetmek once sessizce yeniyordu:
// kaydetme basarili diyordu, site degismiyordu. Artik:
//   - okuma  : gercek kaynak (DB govdesi) gosterilir (page_backed)
//   - yazma  : govde pages.body'ye yazilir (page_synced)
$__getSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_file_get.php');
$__saveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_file_save.php');
t('editor DB destekli dosyada gercek kaynagi gosterir', str_contains($__getSrc, 'ThemeEditor::backingPage(') && str_contains($__getSrc, 'page_backed'));
t('editor kaydetmede govdeyi sayfaya yazar', str_contains($__saveSrc, 'ThemeEditor::backingPage(') && str_contains($__saveSrc, 'UPDATE pages SET body = ?'));
t('editor kaydetmede sayfa senkronunu bildirir', str_contains($__saveSrc, "'page_synced' => \$backing !== null"));
t('editor govdesiz kaydetmeyi reddeder', str_contains($__saveSrc, 'Sayfa gövdesi bulunamadı'));

// Eşleme kuralı: yalnız aynı slug'da DB sayfası olan, ROL OLMAYAN kök
// sayfa dosyaları. index/posts/page/404 bir rol şablonudur ve DB'ye
// yazılmamalıdır (yoksa yayın mimarisi bozulur).
$__pubSrc = (string)themePublisherSource();
t('editor yazma sadece publishExtraPages ile ayni kurala uyar', str_contains($__pubSrc, 'if (isset($pageBases[$base])) continue;'));
$__themedir = dirname(__DIR__, 2) . '/storage/themes';
$__active = null;
foreach (glob($__themedir . '/*', GLOB_ONLYDIR) ?: [] as $__d) {
    if (is_file($__d . '/theme.json')) { $__active = $__d; break; }
}
if ($__active !== null) {
    $__mf = json_decode((string)file_get_contents($__active . '/theme.json'), true);
    $__roleFiles = array_map('basename', (array)($__mf['templates'] ?? []));
    t('editor rol sablonlarini DB sayfasi sanmaz', count(array_intersect(['index.html', 'posts.html', 'post.html', 'page.html', '404.html'], $__roleFiles)) === 5);
    t('editor backingPage index.html icin null doner', ThemeEditor::backingPage(new PDO('sqlite::memory:'), $__active, 'index.html') === null);
    t('editor backingPage alt dizini reddeder', ThemeEditor::backingPage(new PDO('sqlite::memory:'), $__active, 'assets/partials/header.html') === null);
    // e-kitaplar.html baska bir projenin tema dosyasi; HayOS'un icinde gelen
    // tema icermiyor. Dosya yoksa extractBody dogrulaması anlamsizdir.
    if (!is_file($__active . '/e-kitaplar.html')) {
        echo "  not: editor extractBody (tema dosyasi yok, atlandi)\n";
    } else {
    t('editor extractBody govdeyi cikarir', (function () use ($__active) {
        $h = (string)file_get_contents($__active . '/e-kitaplar.html');
        $b = ThemeEditor::extractBody($h);
        return $b !== null && $b !== '' && !str_contains($b, '<main');
    })());
    }
    t('editor extractBody isaretsiz dosyada null doner', ThemeEditor::extractBody('<html><body><p>x</p></body></html>') === null);
}

// 3) Onizlemede asset sunumu. Logolarin tamami SVG; izin listesinde svg
//    yoksa hepsi 404 doner ve panel canli siteyi gostermez (HTML ayni kalsan
//    bile).once bir regresyonda "iki format" sanildi, gercekte 60 logo eksikti.
$__prevMime = [
    'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml',
];
$__prevSrc2 = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_preview.php');
$__assetSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/theme-asset.php');
foreach (['themes_preview.php (jetonlu cerceve)', 'theme-asset.php (auth li)'] as $__which) {
    $__src = str_contains($__which, 'theme-asset') ? $__assetSrc : $__prevSrc2;
    $__has = [];
    foreach ($__prevMime as $__ext => $__mime) {
        $__has[$__ext] = str_contains($__src, "'" . $__ext . "' => '" . $__mime . "'");
    }
    $__missing = array_keys(array_filter($__has, static fn($v) => !$v));
    t('onizleme asset MIME: ' . $__which, $__missing === []);
    t('onizleme SVG betik sertlestirmesi: ' . $__which, str_contains($__src, "default-src 'none'; style-src 'unsafe-inline'; sandbox"));
}

// 4) Tek tasarim: paketlenen temalar tek gorunumle gelir. Gorunum sozlesmesi
//    (manifest.appearance -> .hayos-theme.json -> router) opsiyoneldir,
//    sunucu tarafinda yonetilir; asagidaki reflection testleri ve yukaridaki
//    HTTP blogundaki router entegrasyon testleri onu ayakta tutar. Eski
//    istemci tarafli Chromium<->Mono secici (ya-theme/theme-toggle JS,
//    localStorage, window.name) bir gelistirme temasiyla kalkti; burada
//    paketlenen ornek temalarda o eski sozlesmenin izinin kalmadigini
//    dogruluyoruz.
$__exThemes = glob(dirname(__DIR__, 2) . '/examples/*/theme.json') ?: [];
$__legacyTokens = ['ya_theme', 'ya-theme', 'initAppearance', 'hayos-theme-sync', 'data-theme='];
$__legacyHits = [];
foreach ($__exThemes as $__mj) {
    $__tdir = dirname($__mj);
    $__slug = basename($__tdir);
    $__rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($__tdir, FilesystemIterator::SKIP_DOTS));
    foreach ($__rit as $__f) {
        if (!$__f->isFile() || !preg_match('/\.(html|css|js)$/i', $__f->getFilename())) continue;
        $__body = (string)file_get_contents($__f->getPathname());
        foreach ($__legacyTokens as $__tok) {
            if (str_contains($__body, $__tok)) $__legacyHits[] = $__slug . '/' . $__f->getFilename() . ' -> ' . $__tok;
        }
    }
}
t('tek tasarim: paketlenen temalarda eski gorunum secici izi yok', $__exThemes !== [] && $__legacyHits === []);
// Gorunum sozlesmesi (.hayos-theme.json) manifest'ten uretilir; tema
// `appearance` bildirmiyorsa dosya YAZILMAZ ve router hicbir seye dokunmaz.
// Alanlar oznitelik/cookie adina dogrudan yazildigi icin siki dogrulanir.
$__wa = new ReflectionMethod('ThemePublisher', 'writeAppearance');
$__pubA = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__adir = sys_get_temp_dir() . '/hayos-appearance-' . bin2hex(random_bytes(4));
@mkdir($__adir, 0755, true);
$__wa->invoke($__pubA, $__adir, ['appearance' => ['cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['chromium' => 'default', 'mono' => '']]]);
$__acontract = (string)@file_get_contents($__adir . '/.hayos-theme.json');
$__adecoded = json_decode($__acontract, true);
t('gorunum: sozlesme yazilir', is_array($__adecoded));
t('gorunum: sozlesme cookie/attr/degerleri tasir', ($__adecoded['cookie'] ?? '') === 'ya_theme' && ($__adecoded['attr'] ?? '') === 'data-theme'
    && ($__adecoded['values']['chromium'] ?? null) === 'default' && ($__adecoded['values']['mono'] ?? null) === '');
@unlink($__adir . '/.hayos-theme.json');
$__wa->invoke($__pubA, $__adir, []);
t('gorunum: manifestte appearance yoksa sozlesme yazilmaz', !is_file($__adir . '/.hayos-theme.json'));
@unlink($__adir . '/.hayos-theme.json');
$__wa->invoke($__pubA, $__adir, ['appearance' => ['cookie' => 'bad name;', 'attr' => 'data-theme', 'values' => ['mono' => '']]]);
t('gorunum: gecersiz cookie adi reddedilir', !is_file($__adir . '/.hayos-theme.json'));
@unlink($__adir . '/.hayos-theme.json');
$__wa->invoke($__pubA, $__adir, ['appearance' => ['cookie' => 'ya_theme', 'attr' => 'onclick="x', 'values' => ['mono' => '']]]);
t('gorunum: gecersiz oznitelik adi reddedilir', !is_file($__adir . '/.hayos-theme.json'));
@unlink($__adir . '/.hayos-theme.json');
$__wa->invoke($__pubA, $__adir, ['appearance' => ['cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['mono' => '"><script>alert(1)</script>']]]);
$__aevil = (string)@file_get_contents($__adir . '/.hayos-theme.json');
t('gorunum: deger kacisi (tirnak/etiket) sozlesmeye girmez', !str_contains($__aevil, 'alert'));
@unlink($__adir . '/.hayos-theme.json');
$__wa->invoke($__pubA, $__adir, ['appearance' => ['cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => []]]);
t('gorunum: deger yoksa sozlesme yazilmaz', !is_file($__adir . '/.hayos-theme.json'));
@unlink($__adir . '/.hayos-theme.json');
@rmdir($__adir);

t('tek tasarim: onizlemede varyant parametresi kalmadi', !str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_preview.php'), 'yatheme'));

// 5) Tema yolu ortamdan bagimsiz cozulmeli. themes.storage_path kurulum
//    aninda yazilan MUTLAK yol; host (/Users/...) ve container
//    (/var/www/html/...) farkli oldugu icin kayitli yol digerinde yok ve
//    tema bulunamayinca onizleme 500 donuyor. Ayni veritabani iki ortamda
//    da calismali; hicbir kayit yazilmamali.
$__repo = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemeRepository.php');
t('tema yolu: kayitli yol yoksa themes_dir + slug_version dusulur', str_contains($__repo, "themesDir . '/' . \$slug . '_' . \$version"));
t('tema yolu: yol dogrulamasi is_dir ile yapilir', (bool)preg_match('/resolvePath|is_dir\(\$stored\)/', $__repo));
foreach (['getActive', 'getBySlugAndVersion', 'getAll'] as $__m) {
    $__i = strpos($__repo, 'function ' . $__m);
    $__j = strpos($__repo, 'function ', $__i + 10);
    t('tema yolu: ' . $__m . ' cozulmus yol donuyor', str_contains(substr($__repo, $__i, ($__j ?: strlen($__repo)) - $__i), 'resolvePath'));
}

// 5) Ortak metotlar tek kaynak: yayin dongusu de ayni yardimcilari kullanmali
//    (post veri baglami iki yerde kopyalanirsa yeniden iki format dogar).
$__pubSrc = (string)themePublisherSource();
t('yayin post dongusu postView kullanir', str_contains($__pubSrc, '$view = $this->postView($siteData, $p);'));
t('yayin 404 metodu kullanir', str_contains($__pubSrc, "\$this->renderNotFoundHtml(\$siteData, \$manifest, \$domain)"));
t('yayin posts metodu kullanir', str_contains($__pubSrc, "\$this->renderPostsHtml(\$siteData, \$manifest, \$domain)"));
t('yazi tarih alani dogru (published_at, date degil)', !str_contains($__pubSrc, "\$p['date']"));

// 4) ONIZLEME/YAYIN PARITYESI (asil regresyon testi).
//    Onceki mimaride ayni sayfanin uc ayri basimi vardi: yayin
//    (ThemePublisher + gercek DB), editor canli onizlemesi (tarayicida
//    yeniden yazilmis Mustache + ORNEK veri) ve tema listesi onizlemesi
//    (ThemeRenderer::sampleData). Bu test ayni tema + ayni veri icin
//    ThemeRenderService ciktisinin yayin ciktisiyla ayni oldugunu dogrular.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRenderService.php';
$__tmpTheme = sys_get_temp_dir() . '/hayos_parity_' . bin2hex(random_bytes(4));
@mkdir($__tmpTheme . '/blocks', 0755, true);
file_put_contents($__tmpTheme . '/index.html', '<h1>{{ site.name }}</h1>{{{ blocks.header }}}<p>{{ post.title }}</p>');
file_put_contents($__tmpTheme . '/blocks/header.html', '<header>{{ site.name }}</header>');
$__manifestP = ['engine' => 'mustache', 'templates' => ['home' => 'index.html'], 'blocks' => ['header' => 'blocks/header.html']];
$__pdoP = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$__pdoP->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__pdoP->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, slug TEXT, title TEXT, excerpt TEXT, file TEXT, meta_title TEXT, meta_description TEXT, status TEXT, published_at TEXT, cover_image TEXT, cover_alt TEXT, category_id INTEGER, sort_order INTEGER)');
$__pdoP->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY, slug TEXT, name TEXT)');
$__pdoP->exec('CREATE TABLE theme_blocks (id INTEGER PRIMARY KEY, theme_id INTEGER, role TEXT, content TEXT)');
$__pdoP->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, post_id INTEGER, parent_id INTEGER, body TEXT)');
$__pdoP->exec("INSERT INTO settings (k,v) VALUES ('site_name','Marka'),('site_domain','site.example'),('role','Yazici')");
// DB'de bir ESKI blok kaydi var: acik taslak onu ezmelidir (yoksa panelde
// kaydedilmemis blog gorunurken yayin eskisini basar).
$__pdoP->exec("INSERT INTO theme_blocks (theme_id, role, content) VALUES (7,'header','<header>ESKI DB BLOGU</header>')");
$__svc = new ThemeRenderService($__pdoP, ['paths' => ['themes_dir' => $__tmpTheme, 'public' => $__tmpTheme . '/pub', 'releases_dir' => $__tmpTheme . '/rel']], null);

$__svcDisk = $__svc->renderTemplate($__tmpTheme, 'index.html', [], $__manifestP, 7);
t('parity: onizleme sablonu okur', $__svcDisk['ok'] === true && str_contains($__svcDisk['html'], '<h1>Marka</h1>'));
t('parity: DB blogu onizlemede de gecerli', str_contains($__svcDisk['html'], 'ESKI DB BLOGU'));

$__draftsP = ['index.html' => '<h1>{{ site.name }} DRAFT</h1>{{{ blocks.header }}}', 'blocks/header.html' => '<header>DRAFT BLOG</header>'];
$__svcDraft = $__svc->renderTemplate($__tmpTheme, 'index.html', $__draftsP, $__manifestP, 7);
t('parity: taslak sablonu ezer', str_contains($__svcDraft['html'], 'DRAFT</h1>') && !str_contains($__svcDraft['html'], '<h1>Marka</h1>'));
t('parity: taslak blogu DB blogunu ezer', str_contains($__svcDraft['html'], 'DRAFT BLOG') && !str_contains($__svcDraft['html'], 'ESKI DB BLOGU'));
t('parity: taslak blogu motordan gecer (yer tutucu cozulur)', !str_contains($__svcDraft['html'], '{{'));

// Yayin tarafi ayni overlay ile ayni sonucu vermeli.
$__rendererP = new ThemeRenderer($__tmpTheme, null, $__draftsP);
$__rendererP->setEngine('mustache');
$__pubP = (new ReflectionClass(ThemePublisher::class))->newInstanceWithoutConstructor();
foreach (['pdo' => $__pdoP, 'renderer' => $__rendererP] as $__propP => $__valP) {
    $__rpP = (new ReflectionClass(ThemePublisher::class))->getProperty($__propP);
    $__rpP->setValue($__pubP, $__valP);
}
$__dataP = $__pubP->collectSiteData();
$__pubP->populateBlocks($__dataP, $__tmpTheme, $__manifestP, 7);
$__rendererP->setData($__dataP);
t('parity: yayin ve onizleme ayni blogu basar', $__rendererP->render('index.html') === $__svcDraft['html']);

// Rol sablonu bos kalmaz (onceki surumde posts/post/not_found icin
// `template` hep '' idi).
$__manifestRoles = $__manifestP;
$__manifestRoles['templates'] = ['home' => 'index.html', 'posts' => 'index.html', 'post' => 'index.html', 'not_found' => 'index.html'];
foreach (['posts', 'post', 'not_found'] as $__roleP) {
    $__rP = $__svc->renderRole($__tmpTheme, $__roleP, [], $__manifestRoles, 7);
    t("parity: $__roleP rolu sablon bildirir", $__rP['ok'] === true && $__rP['template'] === 'index.html');
}
$__hP = $__svc->homeTemplate($__tmpTheme, $__manifestP);
t('parity: home sablonu manifestten gelir', $__hP === 'index.html');
t('parity: editor acilis sablonu yayinla ayni', $__hP === $__svc->renderRole($__tmpTheme, 'home', [], $__manifestRoles, 7)['template']);

// Guvenlik: kok disi taslak reddedilir.
t('parity: taslak kok disina cikamaz', $__svc->renderTemplate($__tmpTheme, 'index.html', ['../dis.md' => 'x'], $__manifestP, 7)['ok'] === false);

$__rmP = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($__tmpTheme, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($__rmP as $__fP) { $__fP->isDir() ? @rmdir($__fP->getPathname()) : @unlink($__fP->getPathname()); }
@rmdir($__tmpTheme);

// Migration zinciri: kasti silinen numaralar (RETIRED) bosluk sayilmaz.
// Once assertNoGaps() ozellik kaldirmalarinin biraktigi delikleri de sorun
// sayiyordu ve yalnizca error_log yazdigindan hicbir kapi onu yakalamiyordu.
// Artik gercek bosluk listesi test edilebilir.
$__mg = new \MiniCms\DB\Migrations(new PDO('sqlite::memory:'), dirname(__DIR__, 2) . '/database/migrations');
$__gaps = $__mg->expectedGaps();
t('migration: kasti silinen numaralar bosluk sayilmaz', !in_array('008', $__gaps, true) && !in_array('014', $__gaps, true) && !in_array('016', $__gaps, true) && !in_array('051', $__gaps, true));
t('migration: gercek bosluk yalniz 006', $__gaps === ['006']);
// Yeni bir migration eklendiginde capraz kontrol: RETIRED olmayan her delik yakalanir.
$__allNums = [];
foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*') ?: [] as $__mf) {
    if (preg_match('/^(\d{3})_/', basename($__mf), $__m2)) $__allNums[(int)$__m2[1]] = true;
}
$__expectedReal = [];
for ($__n = min(array_keys($__allNums)); $__n <= max(array_keys($__allNums)); $__n++) {
    if (isset($__allNums[$__n])) continue;
    $__s = sprintf('%03d', $__n);
    if (in_array($__s, ['008', '014', '016', '051'], true)) continue;
    $__expectedReal[] = $__s;
}
t('migration: bosluk listesi dosya sistemiyle tutarli', $__gaps === $__expectedReal);


