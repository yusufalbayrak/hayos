<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Sayfalama (settings.posts_per_page) -------------------------------------
// Liste sayfalari: sayfa 1 = notlar.html, sayfa 2 = notlar-2.html ... ;
// sablon {{ pagination.* }} ve sitemap ayni URL'leri gorur.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';
$__pgPdo = new PDO('sqlite::memory:');
$__pgPdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__pgPdo->exec("INSERT INTO settings (k, v) VALUES ('posts_per_page', '10')");
$__pgPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__pgPdoProp = new ReflectionProperty('ThemePublisher', 'pdo');
$__pgPdoProp->setAccessible(true);
$__pgPdoProp->setValue($__pgPub, $__pgPdo);
$__pgPosts = [];
for ($i = 1; $i <= 26; $i++) $__pgPosts[] = ['title' => 'P' . $i];
$__pgM = new ReflectionMethod('ThemePublisher', 'paginateData');
$__pg1 = $__pgM->invoke($__pgPub, ['posts' => $__pgPosts, 'page' => []], 1, 'notlar.html', 'https://x.test');
t('sayfalama: 1. sayfa 10 yazi, toplam 3 sayfa', count($__pg1['posts']) === 10 && $__pg1['pagination']['total_pages'] === 3);
t('sayfalama: 1. sayfada prev yok next var', $__pg1['pagination']['has_prev'] === false && $__pg1['pagination']['has_next'] === true && $__pg1['pagination']['next_url'] === 'https://x.test/notlar-2');
$__pg2 = $__pgM->invoke($__pgPub, ['posts' => $__pgPosts, 'page' => []], 2, 'notlar.html', 'https://x.test');
t('sayfalama: 2. sayfa dogru dilim', $__pg2['posts'][0]['title'] === 'P11' && $__pg2['pagination']['prev_url'] === 'https://x.test/notlar' && $__pg2['page']['canonical'] === 'https://x.test/notlar-2');
$__pg3 = $__pgM->invoke($__pgPub, ['posts' => $__pgPosts, 'page' => []], 3, 'notlar.html', 'https://x.test');
t('sayfalama: son sayfa 6 yazi next yok', count($__pg3['posts']) === 6 && $__pg3['pagination']['has_next'] === false);
t('sayfalama: kok-goreli rel alanlari (prev_rel/next_rel/pages[].rel)', $__pg1['pagination']['prev_rel'] === '' && $__pg1['pagination']['next_rel'] === '/notlar-2' && ($__pg1['pagination']['pages'][1]['rel'] ?? '') === '/notlar-2' && $__pg2['pagination']['prev_rel'] === '/notlar' && $__pg2['pagination']['next_rel'] === '/notlar-3' && ($__pg2['pagination']['pages'][0]['rel'] ?? '') === '/notlar' && ($__pg2['pagination']['pages'][2]['rel'] ?? '') === '/notlar-3' && $__pg3['pagination']['prev_rel'] === '/notlar-2' && $__pg3['pagination']['next_rel'] === '');
$__pgFile = new ReflectionMethod('ThemePublisher', 'pageFile');
t('sayfalama: sayfa dosya adi', $__pgFile->invoke($__pgPub, 'kategori/boya.html', 2) === 'kategori/boya-2.html' && $__pgFile->invoke($__pgPub, 'notlar.html', 1) === 'notlar.html');
$__pgPdo->exec("UPDATE settings SET v = '0' WHERE k = 'posts_per_page'");
$__pgCache = new ReflectionProperty('ThemePublisher', 'settingsCache');
$__pgCache->setAccessible(true);
$__pgCache->setValue($__pgPub, null);
$__pg0 = $__pgM->invoke($__pgPub, ['posts' => $__pgPosts, 'page' => []], 1, 'notlar.html', 'https://x.test');
t('sayfalama: 0 iken tek sayfa (kesmez)', count($__pg0['posts']) === 26 && $__pg0['pagination']['total_pages'] === 1 && !$__pg0['pagination']['has_next']);


// --- Randevu ucu (/api/appointment) ------------------------------------------
t('randevu ucu: router rotasi var', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php'), "/api/appointment"));
require_once dirname(__DIR__, 2) . '/app/Http/PublicApi.php';
t('randevu ucu: PublicApi::appointment tanimli', method_exists(\MiniCms\Http\PublicApi::class, 'appointment'));
$__apSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Http/PublicApi.php');
t('randevu ucu: telefon zorunlu ve rate limit var', str_contains($__apSrc, "RateLimit::hit(\$pdo, 'appointment'") && str_contains($__apSrc, "feature_appointment_form"));


// --- HayOS SEO/GEO altyapisi: SchemaService + SeoGate + RedirectService + sitemap ---
require_once dirname(__DIR__, 2) . '/admin/lib/SchemaService.php';
require_once dirname(__DIR__, 2) . '/admin/lib/SeoGate.php';
require_once dirname(__DIR__, 2) . '/admin/lib/RedirectService.php';

// SchemaService: FAQ govde akordeonundan cikarim (numara rozeti temizlenir).
$__faqHtml = '<details class="kd-acc"><summary><span class="n">S1</span>Gözlük camı nasıl seçilir?</summary><div class="body">Ölçüm sonrası belirlenir.</div></details>'
    . '<details class="faq-item"><summary>Randevu gerekir mi?</summary><p>Evet, randevu alın.</p></details>'
    . '<details><summary>Ürün detayı</summary><p>Bu bir SSS değil.</p></details>';
$__faqPairs = SchemaService::faqFromHtml($__faqHtml);
t('schema: FAQ akordeonu 2 cift bulur', count($__faqPairs) === 2);
t('schema: FAQ sorusu numara rozeti tasimaz', ($__faqPairs[0][0] ?? '') === 'Gözlük camı nasıl seçilir?');
t('schema: FAQ cevabi tasir', str_contains((string)($__faqPairs[0][1] ?? ''), 'Ölçüm sonrası'));
t('schema: ikinci soru', ($__faqPairs[1][0] ?? '') === 'Randevu gerekir mi?');
t('schema: FAQ olmayan details atlanir', !in_array('Ürün detayı', array_column($__faqPairs, 0), true));
t('schema: details yoksa bos', SchemaService::faqFromHtml('<p>metin</p>') === []);

$__pairs = SchemaService::faqPairs(json_encode([['Soru 1?', 'Cevap 1'], ['q' => 'Soru 2?', 'a' => 'Cevap 2'], ['', 'bos']]));
t('schema: faqPairs demet ve nesne bicimi', count($__pairs) === 2 && $__pairs[1][0] === 'Soru 2?');

// Subeler: aktif sube LocalBusiness dugumu, parentOrganization + department bagi.
$__locSite = [
    'name' => 'Şenol Optik', 'domain' => 'https://x.test',
    'locations' => [
        ['name' => 'Antakya Şube', 'slug' => 'antakya', 'locality' => 'Antakya', 'street' => 'Atatürk Cd. No:1', 'country' => 'tr', 'lat' => '36.2', 'lng' => '36.16', 'phone' => '0326 111 22 33', 'opening_hours' => 'Pzt-Cum 08:00-18:00'],
        ['name' => 'Kapalı Şube', 'slug' => 'kapali', 'active' => 0],
    ],
];
$__locNodes = SchemaService::locationNodes($__locSite);
t('schema: yalniz aktif sube dugumu', count($__locNodes) === 1);
t('schema: sube @id kararli', ($__locNodes[0]['@id'] ?? '') === 'https://x.test/#location-antakya');
t('schema: sube parentOrganization', ($__locNodes[0]['parentOrganization']['@id'] ?? '') === 'https://x.test/#organization');
t('schema: sube adresi + geo + saat', ($__locNodes[0]['address']['addressLocality'] ?? '') === 'Antakya'
    && (float)($__locNodes[0]['geo']['latitude'] ?? 0) === 36.2
    && count($__locNodes[0]['openingHoursSpecification'] ?? []) === 1);
$__locOrg = SchemaService::organizationNode($__locSite);
t('schema: kurulus department referansi', ($__locOrg['department'][0]['@id'] ?? '') === 'https://x.test/#location-antakya');
$__locGraph = SchemaService::pageGraph(['title' => 'Ana Sayfa', 'description' => 'd'], ['site' => $__locSite], 'https://x.test/');
$__locTypes = array_map(static fn($n) => is_array($n) ? ($n['@type'] ?? '') : '', $__locGraph);
t('schema: grafik sube dugumunu tasir', count(array_filter($__locGraph, static fn($n) => ($n['@id'] ?? '') === 'https://x.test/#location-antakya')) === 1 && in_array('LocalBusiness', $__locTypes, true));
$__locJd = json_decode(SchemaService::encode($__locGraph), true);
t('schema: encode gecerli JSON-LD', is_array($__locJd) && ($__locJd['@context'] ?? '') === 'https://schema.org');

// FAQ semasi pageGraph icinde (faq_pairs verilince).
$__faqGraph = SchemaService::pageGraph(['title' => 'Hizmet', 'description' => 'd', 'faq_pairs' => [['Soru?', 'Cevap']]], ['site' => ['name' => 'X', 'domain' => 'https://x.test']], 'https://x.test/hizmet');
$__faqTypes = array_map(static fn($n) => is_array($n) ? ($n['@type'] ?? '') : '', $__faqGraph);
t('schema: FAQPage grafige girer', in_array('FAQPage', $__faqTypes, true));

// Sema genisletmesi: hizmet sayfasi Service dugumu + WebPage gorsel/@id baglari.
$__svcSite = ['name' => 'X Optik', 'domain' => 'https://x.test', 'author' => ['name' => 'Ali Veli']];
$__svcGraph = SchemaService::pageGraph(['title' => 'Gözlük Camı', 'description' => 'd', 'category' => 'Hizmetler', 'og_image' => '/assets/a.jpg', 'updated_at' => '2026-02-03 04:05:06'], ['site' => $__svcSite], 'https://x.test/gozluk-cami');
$__svcTypes = array_map(static fn($n) => is_array($n) ? ($n['@type'] ?? '') : '', $__svcGraph);
$__svcNode = null; $__svcPage = null;
foreach ($__svcGraph as $__n) { if (($__n['@type'] ?? '') === 'Service') $__svcNode = $__n; if (($__n['@type'] ?? '') === 'WebPage') $__svcPage = $__n; }
t('schema: hizmet sayfasi Service dugumu tasir (provider + alan)', in_array('Service', $__svcTypes, true) && ($__svcNode['@id'] ?? '') === 'https://x.test/gozluk-cami#service' && ($__svcNode['provider']['@id'] ?? '') === 'https://x.test/#organization' && ($__svcNode['areaServed']['name'] ?? '') === 'TR');
t('schema: WebPage sayfa gorselini ve Service bagini tasir', ($__svcPage['primaryImageOfPage']['url'] ?? '') === 'https://x.test/assets/a.jpg' && ($__svcPage['about']['@id'] ?? '') === 'https://x.test/gozluk-cami#service' && ($__svcPage['@id'] ?? '') === 'https://x.test/gozluk-cami#webpage' && ($__svcPage['dateModified'] ?? '') === '2026-02-03T04:05:06');

// Article zenginligi: gorsel, publisher, dateModified, bolum, kelime sayisi.
$__artPost = ['page_type' => 'insight', 'title' => 'Başlık', 'description' => 'd', 'url' => 'https://x.test/yazi', 'published_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-02-03 04:05:06', 'cover_image' => 'assets/c.jpg', 'category' => 'Sağlık', 'words' => 1200];
$__artGraph = SchemaService::postGraph($__artPost, $__svcSite);
$__artNode = null;
foreach ($__artGraph as $__n) if (($__n['@type'] ?? '') === 'Article') $__artNode = $__n;
t('schema: blog yazisi Article olarak zengin alanlarla cikar', is_array($__artNode) && ($__artNode['mainEntityOfPage']['@id'] ?? '') === 'https://x.test/yazi#webpage' && ($__artNode['image'][0] ?? '') === 'https://x.test/assets/c.jpg' && ($__artNode['publisher']['@id'] ?? '') === 'https://x.test/#organization' && ($__artNode['author']['name'] ?? '') === 'Ali Veli' && ($__artNode['dateModified'] ?? '') === '2026-02-03T04:05:06' && ($__artNode['articleSection'] ?? '') === 'Sağlık' && ($__artNode['wordCount'] ?? 0) === 1200);
$__svcPost = SchemaService::postGraph(['page_type' => 'service', 'title' => 'SEO Danışmanlığı', 'description' => 'd', 'url' => 'https://x.test/seo', 'cover_image' => '/assets/s.jpg'], $__svcSite);
$__svcPostNode = null;
foreach ($__svcPost as $__n) if (($__n['@type'] ?? '') === 'Service') $__svcPostNode = $__n;
t('schema: hizmet yazisi Service olur, provider kurulusa baglanir', is_array($__svcPostNode) && ($__svcPostNode['provider']['@id'] ?? '') === 'https://x.test/#organization' && ($__svcPostNode['serviceType'] ?? '') === 'SEO Danışmanlığı' && ($__svcPostNode['image'] ?? '') === 'https://x.test/assets/s.jpg');
$__idxGraph = SchemaService::postsIndexGraph(['site' => $__svcSite, 'posts' => [
    ['title' => 'A', 'url' => 'https://x.test/a', 'updated_at' => '2026-02-01 10:00:00'],
    ['title' => 'B', 'url' => 'https://x.test/b', 'published_at' => '2026-03-01 09:00:00'],
]], 'Yazılar', 'd', 'https://x.test/notlar');
$__idxColl = null; $__idxList = null;
foreach ($__idxGraph as $__n) { if (($__n['@type'] ?? '') === 'CollectionPage') $__idxColl = $__n; if (($__n['@type'] ?? '') === 'ItemList') $__idxList = $__n; }
t('schema: arsiv CollectionPage guncelleme tarihini en yeni yazidan alir', ($__idxColl['dateModified'] ?? '') === '2026-03-01T09:00:00' && ($__idxColl['@id'] ?? '') === 'https://x.test/notlar#collection' && ($__idxList['@id'] ?? '') === 'https://x.test/notlar#itemlist');

// validateJsonLd
t('schema: gecerli JSON-LD dogrulanir', SchemaService::validateJsonLd('{"@context":"https://schema.org","@type":"WebPage"}', [['WebPage']]) === []);
t('schema: zorunlu tip eksikse hata', count(SchemaService::validateJsonLd('{"@context":"https://schema.org","@type":"Article"}', [['WebPage']])) === 1);
t('schema: bozuk JSON hata', SchemaService::validateJsonLd('{bozuk', []) !== []);
t('schema: @context eksikse hata', SchemaService::validateJsonLd('{"@type":"WebPage"}', []) !== []);

// SeoGate: temiz sayfa hata/uyari vermez.
$__goodHtml = '<!doctype html><html lang="tr"><head><meta charset="utf-8">'
    . '<title>Şenol Optik Antakya Gözlükçü Hizmetleri</title>'
    . '<meta name="description" content="Antakya ve Kırıkhan şubelerimizde numaralı gözlük, güneş gözlüğü ve kontakt lens hizmetleri; randevu ile gelin.">'
    . '<link rel="canonical" href="https://x.test/hizmet">'
    . '<meta property="og:title" content="t"><meta property="og:description" content="d"><meta property="og:image" content="https://x.test/a.jpg"><meta property="og:url" content="https://x.test/hizmet">'
    . '<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"WebPage","name":"Hizmet"},{"@type":"LocalBusiness","name":"Şenol"}]}</script>'
    . '</head><body><h1>Hizmetler</h1><img src="a.jpg" alt="Gözlük"></body></html>';
$__gateGood = SeoGate::checkHtml('hizmet.html', $__goodHtml, 'https://x.test');
t('gate: temiz sayfa hatasiz', $__gateGood['errors'] === []);
t('gate: temiz sayfa uyarisiz', $__gateGood['warnings'] === []);
t('gate: H1 yoklugu hata', in_array('h1', array_column(SeoGate::checkHtml('hizmet.html', str_replace('<h1>Hizmetler</h1>', '', $__goodHtml), 'https://x.test')['errors'], 'code'), true));
t('gate: canonical kendi URL degilse hata', in_array('canonical_self', array_column(SeoGate::checkHtml('hizmet.html', str_replace('https://x.test/hizmet"', 'https://x.test/baska"', $__goodHtml), 'https://x.test')['errors'], 'code'), true));
t('gate: beklenmeyen noindex hata', in_array('noindex_unexpected', array_column(SeoGate::checkHtml('hizmet.html', str_replace('</head>', '<meta name="robots" content="noindex"></head>', $__goodHtml), 'https://x.test')['errors'], 'code'), true));
$__noindexOk = SeoGate::checkHtml('hizmet.html', str_replace('</head>', '<meta name="robots" content="noindex"></head>', $__goodHtml), 'https://x.test', ['noindex_allowed' => true]);
t('gate: izinli noindex hata degil', !in_array('noindex_unexpected', array_column($__noindexOk['errors'], 'code'), true));
$__noLd = SeoGate::checkHtml('hizmet.html', preg_replace('#<script type="application/ld\+json">.*?</script>#s', '', $__goodHtml), 'https://x.test');
t('gate: JSON-LD yoksa hata', in_array('jsonld_missing', array_column($__noLd['errors'], 'code'), true));
// Icerik-agirlikli ana tipler (HowTo/Recipe/Event/Course/VideoObject) sayfa
// duzeyi ana varlik sayilir; or. "surec" sayfasi HowTo + BreadcrumbList basar.
$__howtoHtml = str_replace('{"@type":"WebPage","name":"Hizmet"}', '{"@type":"HowTo","name":"Süreç"}', $__goodHtml);
$__howtoGate = SeoGate::checkHtml('hizmet.html', $__howtoHtml, 'https://x.test');
t('gate: HowTo grafigi ana tip sayilir', !in_array('jsonld_type', array_column($__howtoGate['errors'], 'code'), true));
$__recipeHtml = str_replace('{"@type":"WebPage","name":"Hizmet"}', '{"@type":"Recipe","name":"Tarif"}', $__goodHtml);
t('gate: Recipe grafigi ana tip sayilir', !in_array('jsonld_type', array_column(SeoGate::checkHtml('hizmet.html', $__recipeHtml, 'https://x.test')['errors'], 'code'), true));
$__crumbHtml = preg_replace('#<script type="application/ld\+json">.*?</script>#s', '<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"BreadcrumbList","itemListElement":[]},{"@type":"LocalBusiness","name":"X"}]}</script>', $__goodHtml);
t('gate: yalniz yardimci dugumler (Breadcrumb/LocalBusiness) ana tip icin yetmez', in_array('jsonld_type', array_column(SeoGate::checkHtml('hizmet.html', (string)$__crumbHtml, 'https://x.test')['errors'], 'code'), true));
$__badLd = SeoGate::checkHtml('hizmet.html', str_replace('"@graph":', '"@graph": {bozuk', $__goodHtml), 'https://x.test');
t('gate: bozuk JSON-LD hata', in_array('jsonld_invalid', array_column($__badLd['errors'], 'code'), true));
$__noAlt = SeoGate::checkHtml('hizmet.html', str_replace('alt="Gözlük"', '', $__goodHtml), 'https://x.test');
t('gate: alt eksigi uyari', in_array('img_alt', array_column($__noAlt['warnings'], 'code'), true));
// Meta description icindeki kesme isareti (2005'ten) uzunlugu kesmemeli.
$__aposDesc = "İbay Boya 2005'ten beri İkitelli İstanbul'da elektrostatik toz boya, kumlama ve fırın kürleme hizmeti veriyor.";
$__aposHtml = (string)preg_replace('/<meta name="description" content="[^"]*">/', '<meta name="description" content="' . $__aposDesc . '">', $__goodHtml, 1);
$__aposGate = SeoGate::checkHtml('hizmet.html', $__aposHtml, 'https://x.test');
t('gate: kesme isaretli aciklama dogru olculur (uyari yok)', !in_array('desc_len', array_column($__aposGate['warnings'], 'code'), true) && mb_strlen($__aposDesc) >= 70);
$__shortApos = "2005'ten beri";
$__shortAposHtml = (string)preg_replace('/<meta name="description" content="[^"]*">/', '<meta name="description" content="' . $__shortApos . '">', $__goodHtml, 1);
$__shortGate = SeoGate::checkHtml('hizmet.html', $__shortAposHtml, 'https://x.test');
$__shortMsgs = implode('|', array_column($__shortGate['warnings'], 'message'));
t('gate: kisa aciklama kesme isaretinde de dogru uzunlukla uyarir', str_contains($__shortMsgs, 'uzunlugu 13'));
// Ters nitelik sirasi (WP temalari: <meta content="..." name="description"/>) ve
// coklu meta: olcum ayni etikette kalmali, baska etikete sarkmamali.
$__revDesc = "Antakya gözlükçü Şenol Optik: numaralı gözlük, güneş gözlüğü, kontakt lens ve gözlük camı; Kırıkhan ve Reyhanlı şubeleri.";
$__revHtml = (string)preg_replace('/<meta name="description" content="[^"]*">/', '<meta content="' . $__revDesc . '" name="description"/>', $__goodHtml, 1);
$__revHtml = (string)preg_replace('#<meta property="(og:[a-z]+)" content="([^"]*)">#', '<meta content="$2" property="$1"/>', $__revHtml);
$__revGate = SeoGate::checkHtml('hizmet.html', $__revHtml, 'https://x.test');
$__revCodes = array_merge(array_column($__revGate['errors'], 'code'), array_column($__revGate['warnings'], 'code'));
t('gate: ters nitelik sirali aciklama ve og alanlari okunur', !in_array('description', $__revCodes, true) && !in_array('desc_len', $__revCodes, true) && !in_array('og', $__revCodes, true));
$__revMany = '<meta content="https://x.test/uzun-bir-gorsel-adi.jpg?x=1" property="og:image"/>' . $__revHtml;
$__revManyGate = SeoGate::checkHtml('hizmet.html', $__revMany, 'https://x.test');
t('gate: ters sirada aciklama olcumu baska etikete sarkmaz', !in_array('desc_len', array_column($__revManyGate['warnings'], 'code'), true));

t('gate: 404 noindex yoksa uyari', in_array('noindex_missing', array_column(SeoGate::checkHtml('404.html', '<html><head><title>x</title></head><body></body></html>', 'https://x.test')['warnings'], 'code'), true));

// FAQ gorunurluk: yalniz Question dugumlerinin adi soru sayilir (kurulus/WebPage adi degil).
$__qGraph = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'LocalBusiness', 'name' => 'Şenol Optik'],
    ['@type' => 'FAQPage', 'mainEntity' => [
        ['@type' => 'Question', 'name' => 'Randevu gerekir mi?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Evet.']],
    ]],
]];
$__qNames = SeoGate::questionNames($__qGraph);
t('gate: soru adlari yalniz Question dugumunden', $__qNames === ['Randevu gerekir mi?']);
$__faqGateBase = str_replace(
    '{"@context":"https://schema.org","@graph":[{"@type":"WebPage","name":"Hizmet"},{"@type":"LocalBusiness","name":"Şenol"}]}',
    json_encode($__qGraph, JSON_UNESCAPED_UNICODE),
    $__goodHtml
);
$__faqGateMissing = SeoGate::checkHtml('hizmet.html', $__faqGateBase, 'https://x.test');
$__faqMsgs = array_column(array_filter($__faqGateMissing['warnings'], static fn($w) => $w['code'] === 'faq_visible'), 'message');
t('gate: gorunmeyen FAQ sorusu uyarilir', count($__faqMsgs) === 1 && str_contains($__faqMsgs[0], 'Randevu gerekir mi?'));
t('gate: marka adi soru sanilmaz', !implode(' ', $__faqMsgs) || !str_contains(implode(' ', $__faqMsgs), 'Şenol'));
$__faqGateVisible = SeoGate::checkHtml('hizmet.html', str_replace('</h1>', '</h1><p>Randevu gerekir mi?</p>', $__faqGateBase), 'https://x.test');
t('gate: gorunur FAQ sorusu uyarisiz', !in_array('faq_visible', array_column($__faqGateVisible['warnings'], 'code'), true));

// checkRelease: tekrar eden title + izinli noindex, rapor kaydet/oku.
$__gateDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-gate-' . bin2hex(random_bytes(4));
@mkdir($__gateDir, 0777, true);
$__dupA = str_replace(['https://x.test/hizmet', 'Şenol Optik Antakya Gözlükçü Hizmetleri'], ['https://x.test/a', 'Aynı Başlık Aynı Sayfa Başlığı'], $__goodHtml);
$__dupB = str_replace(['https://x.test/hizmet', 'Şenol Optik Antakya Gözlükçü Hizmetleri'], ['https://x.test/b', 'Aynı Başlık Aynı Sayfa Başlığı'], $__goodHtml);
file_put_contents($__gateDir . '/a.html', $__dupA);
file_put_contents($__gateDir . '/b.html', $__dupB);
$__gateRep = SeoGate::checkRelease($__gateDir, 'https://x.test', ['noindex_allowed' => ['404.html' => true]]);
$__codesA = array_column($__gateRep['pages'][0]['errors'] ?? [], 'code');
t('gate: tekrar eden title hata', in_array('dup_title', $__codesA, true) && empty($__gateRep['ok']));
$__gateStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-gate-store-' . bin2hex(random_bytes(4));
$__gatePath = SeoGate::saveReport($__gateRep, $__gateStore);
t('gate: rapor dosyaya yazilir', is_file($__gatePath) && str_contains($__gatePath, 'gate-latest.json'));
t('gate: rapor geri okunur', (SeoGate::loadReport($__gateStore)['summary']['pages'] ?? 0) === 2);
t('gate: ayni URL eslestirme', SeoGate::sameUrl('https://x.test/hizmet/', 'https://x.test/hizmet'));
t('gate: farkli URL eslesmez', !SeoGate::sameUrl('https://x.test/baska', 'https://x.test/hizmet'));
array_map('unlink', glob($__gateDir . '/*') ?: []);
@rmdir($__gateDir);
array_map('unlink', glob($__gateStore . '/seo/*') ?: []);
@rmdir($__gateStore . '/seo'); @rmdir($__gateStore);

// RedirectService: normalize + birlesik kurallar (tablo + elle, elle ezer).
t('redirect: normalize .html ve buyuk harf', RedirectService::normalizePath('/Eski-Sayfa.html') === '/eski-sayfa');
t('redirect: normalize tam URL ve sorgu', RedirectService::normalizePath('https://x.test/Foo/?a=1') === '/foo');
t('redirect: normalize kok', RedirectService::normalizePath('/index.html') === '/');
$__rdPdo = new PDO('sqlite::memory:');
$__rdPdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__rdPdo->exec('CREATE TABLE redirects (id INTEGER PRIMARY KEY AUTOINCREMENT, from_path TEXT UNIQUE, to_path TEXT, source TEXT)');
$__rdPdo->exec("INSERT INTO settings (k, v) VALUES ('redirects_json', '" . str_replace("'", "''", json_encode([['from' => '/elle', 'to' => '/hedef'], ['from' => '/eski', 'to' => '/elle-hedef']])) . "')");
$__rdPdo->exec("INSERT INTO redirects (from_path, to_path, source) VALUES ('/eski', '/yeni', 'slug-change'), ('/diger', '/x', 'slug-change')");
$__rdRules = RedirectService::allRules($__rdPdo);
$__rdMap = [];
foreach ($__rdRules as $r) $__rdMap[$r['from']] = $r;
t('redirect: birlesik kural sayisi 3', count($__rdRules) === 3);
t('redirect: elle kural otomatigi ezer', ($__rdMap['/eski']['to'] ?? '') === '/elle-hedef' && ($__rdMap['/eski']['source'] ?? '') === 'manual');
t('redirect: tablo kurali korunur', ($__rdMap['/diger']['to'] ?? '') === '/x');
$__rdSet = RedirectService::sourceSet($__rdRules);
t('redirect: kaynak kumesi', RedirectService::isRedirectSource('https://x.test/eski/', $__rdSet) && !RedirectService::isRedirectSource('https://x.test/yeni', $__rdSet));
t('redirect: recordSlugChange kaynakta bagli', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/pages_save.php'), 'recordSlugChange')
    && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/posts_publish.php'), 'recordSlugChange'));

// Sitemap: lastmod icerik tarihi, 301 kaynagi URL'ler sitemap disi, changefreq/priority yok.
$__smPdo = new PDO('sqlite::memory:');
$__smPdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__smPdo->exec("INSERT INTO settings (k, v) VALUES ('domain', 'x.test')");
$__smPdo->exec("INSERT INTO settings (k, v) VALUES ('redirects_json', '" . str_replace("'", "''", json_encode([['from' => '/eski-sayfa', 'to' => '/hakkimizda']])) . "')");
$__smPub = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__smPdoP = new ReflectionProperty('ThemePublisher', 'pdo');
$__smPdoP->setAccessible(true);
$__smPdoP->setValue($__smPub, $__smPdo);
$__smDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-sm-' . bin2hex(random_bytes(4));
@mkdir($__smDir, 0777, true);
$__smData = [
    'site' => ['domain' => 'https://x.test'],
    'posts' => [[
        'url' => 'https://x.test/article-a', 'updated_at' => '2026-05-04 10:00:00', 'published_at' => '2026-01-01 09:00:00', 'file' => 'article-a.html',
        'title' => 'Atölye Yazısı', 'cover_image' => 'uploads/kapak.webp', 'cover_alt' => 'Kapak görseli',
        'body' => '<p>icerik</p><img src="assets/images/galeri/atolye-1.webp" alt="Atölye"><img src="assets/images/logo.png" alt="Logo">',
    ]],
    'pages' => [[
        'id' => 9, 'url' => 'https://x.test/hakkimizda', 'updated_at' => '2026-05-02 08:00:00', 'file' => 'hakkimizda.html',
        'title' => 'Hakkımızda', 'cover_image' => '/assets/images/olcum.webp',
    ]],
    'category_pages' => [],
];
(new ReflectionMethod('ThemePublisher', 'generateSitemap'))->invoke($__smPub, $__smDir, $__smData, ['eski-sayfa.html']);
$__smXml = (string)file_get_contents($__smDir . '/sitemap.xml');
t('sitemap: lastmod icerik guncelleme tarihi', str_contains($__smXml, '<loc>https://x.test/article-a</loc><lastmod>2026-05-04</lastmod>'));
t('sitemap: sayfa lastmod updated_at', str_contains($__smXml, '<loc>https://x.test/hakkimizda</loc><lastmod>2026-05-02</lastmod>'));
t('sitemap: anasayfa lastmod en yeni icerik', str_contains($__smXml, '<loc>https://x.test/</loc><lastmod>2026-05-04</lastmod>'));
t('sitemap: 301 kaynagi URL listelenmez', !str_contains($__smXml, 'eski-sayfa'));
t('sitemap: changefreq/priority yok', !str_contains($__smXml, '<changefreq>') && !str_contains($__smXml, '<priority>'));

// Image sitemap eki: kapak/og + galeri; tema logosu listelenmez.
t('sitemap: image namespace var', str_contains($__smXml, 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"'));
t('sitemap: kapak görseli listelenir', str_contains($__smXml, '<image:loc>https://x.test/uploads/kapak.webp</image:loc>') && str_contains($__smXml, '<image:title>Kapak görseli</image:title>'));
t('sitemap: galeri görseli listelenir', str_contains($__smXml, '<image:loc>https://x.test/assets/images/galeri/atolye-1.webp</image:loc>') && str_contains($__smXml, '<image:title>Atölye</image:title>'));
t('sitemap: tema logosu listelenmez', !str_contains($__smXml, 'logo.png'));
t('sitemap: sayfa kapak görseli mutlak', str_contains($__smXml, '<image:loc>https://x.test/assets/images/olcum.webp</image:loc>'));

// SitemapService yardimcilari.
require_once dirname(__DIR__, 2) . '/admin/lib/SitemapService.php';
t('image: goreli yol mutlaklasir', SitemapService::imageUrl('assets/a.webp', 'https://x.test') === 'https://x.test/assets/a.webp');
t('image: bastaki slash tekillenir', SitemapService::imageUrl('/uploads/b.jpg', 'https://x.test/') === 'https://x.test/uploads/b.jpg');
t('image: https uzak korunur', SitemapService::imageUrl('https://cdn.x.test/c.webp', 'https://x.test') === 'https://cdn.x.test/c.webp');
t('image: http uzak reddedilir', SitemapService::imageUrl('http://cdn.x.test/c.webp', 'https://x.test') === '');
t('image: data URI reddedilir', SitemapService::imageUrl('data:image/png;base64,AAAA', 'https://x.test') === '');
t('image: ../ reddedilir', SitemapService::imageUrl('../gizli.webp', 'https://x.test') === '');
t('image: svg ikon sitemap disi', !SitemapService::isImagePath('https://x.test/icon.svg') && SitemapService::isImagePath('https://x.test/a.WEBP?v=2'));
$__smi = SitemapService::imagesFromHtml(
    '<div class="gallery-grid"><img src="uploads/g1.webp" alt="Galeri 1"></div>'
    . '<img src="assets/images/galeri/g2.webp" alt="Galeri 2">'
    . '<img src="assets/images/galeri/g2.webp" alt="tekrar">'
    . '<img src="assets/images/logo.png" alt="Logo">',
    'https://x.test',
    'Sayfa'
);
$__smiLocs = array_column($__smi, 'loc');
$__smiCaps = array_column($__smi, 'caption');
t('image: galeri konvansiyonu + class birlikte', count($__smi) === 2 && in_array('https://x.test/uploads/g1.webp', $__smiLocs, true) && in_array('https://x.test/assets/images/galeri/g2.webp', $__smiLocs, true) && in_array('Galeri 2', $__smiCaps, true));
$__smItem = SitemapService::imagesForItem([
    'title' => 'Başlık', 'cover_image' => 'uploads/k.webp', 'cover_alt' => 'Kapak',
    'og_image' => 'uploads/k.webp', 'body' => '<img src="uploads/k.webp" alt="Kapak">',
], 'https://x.test');
t('image: ayni gorsel bir kez (cover+og+govde)', count($__smItem) === 1 && $__smItem[0]['loc'] === 'https://x.test/uploads/k.webp');
$__smXmlEmit = SitemapService::imageXml([['loc' => 'https://x.test/a.webp?x=1&y=2', 'title' => 'A & B', 'caption' => '']]);
t('image: XML kacis ve bos caption atlanir', str_contains($__smXmlEmit, 'a.webp?x=1&amp;y=2') && str_contains($__smXmlEmit, '<image:title>A &amp; B</image:title>') && !str_contains($__smXmlEmit, '<image:caption>'));
@unlink($__smDir . '/sitemap.xml'); @rmdir($__smDir);

// --- Kopya sayfa tespiti (DuplicateDetector) + tek tıkla 301 ----------------
require_once dirname(__DIR__, 2) . '/admin/lib/DuplicateDetector.php';
$__ddLong = str_repeat('Antakya gözlükçü numaralı gözlük ve lens hizmetleri. ', 6);
t('duplicate: esit HTML farkli etiket ayni hash', DuplicateDetector::contentHash('<p>' . $__ddLong . '</p>') === DuplicateDetector::contentHash('<div class="x">  ' . $__ddLong . "\n</div>"));
t('duplicate: farkli govde farkli hash', DuplicateDetector::contentHash($__ddLong) !== DuplicateDetector::contentHash($__ddLong . ' ek metin'));
$__ddPages = [
    ['id' => 1, 'title' => 'Gözlük Hizmetleri', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/gozluk-hizmetleri', 'status' => 'published', 'updated_at' => '2026-01-01 10:00:00'],
    ['id' => 2, 'title' => 'Gözlük  Hizmetleri', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/hizmetlerimiz', 'status' => 'published', 'updated_at' => '2026-03-01 10:00:00'],
    ['id' => 3, 'title' => 'Başka Başlık', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/baska-baslik', 'status' => 'published', 'updated_at' => '2026-01-01 10:00:00'],
    ['id' => 4, 'title' => 'Kısa Sayfa', 'body' => '<p>kısa</p>', 'path' => '/kisa', 'status' => 'published', 'updated_at' => '2026-01-01 10:00:00'],
    ['id' => 5, 'title' => 'Gözlük Hizmetleri', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/taslak', 'status' => 'draft', 'updated_at' => '2026-01-01 10:00:00'],
    ['id' => 6, 'title' => 'Gözlük Hizmetleri', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/gizli', 'status' => 'published', 'no_index' => 1, 'updated_at' => '2026-01-01 10:00:00'],
    ['id' => 7, 'title' => 'Gözlük Hizmetleri', 'body' => '<p>' . $__ddLong . '</p>', 'path' => '/', 'status' => 'published', 'purpose' => 'home', 'updated_at' => '2026-01-01 10:00:00'],
];
$__ddGroups = DuplicateDetector::findGroups($__ddPages, []);
t('duplicate: tek grup bulunur', count($__ddGroups) === 1);
t('duplicate: grup iki sayfa (taslak/noindex/home haric)', count($__ddGroups[0]['items'] ?? []) === 2);
t('duplicate: kanonik en eski tarihli sayfa', ($__ddGroups[0]['keep_path'] ?? '') === '/gozluk-hizmetleri');
t('duplicate: farkli baslik ve kisa govde grup olmaz', count(array_filter($__ddGroups[0]['items'], static fn($i) => in_array($i['path'], ['/baska-baslik', '/kisa'], true))) === 0);
// Sayfa + yazi ayni icerik: sayfa kanonik tercih edilir (esit tarih).
$__ddCross = DuplicateDetector::findGroups(
    [['id' => 11, 'title' => 'Aynı', 'body' => $__ddLong, 'path' => '/sayfa', 'status' => 'published', 'updated_at' => '2026-02-01 09:00:00']],
    [['id' => 12, 'title' => 'Aynı', 'body' => $__ddLong, 'path' => '/article-yazi', 'status' => 'published', 'published_at' => '2026-02-01 09:00:00']]
);
t('duplicate: sayfa+yazi kopyasi yakalanir', count($__ddCross) === 1 && count($__ddCross[0]['items']) === 2);
t('duplicate: esitlikte sayfa kanonik', ($__ddCross[0]['keep_path'] ?? '') === '/sayfa');
t('duplicate: Sistem kategorili yazi haric', DuplicateDetector::findGroups([], [['id' => 13, 'title' => 'Aynı', 'body' => $__ddLong, 'path' => '/a', 'status' => 'published', 'category' => 'Sistem'], ['id' => 14, 'title' => 'Aynı', 'body' => $__ddLong, 'path' => '/b', 'status' => 'published', 'category' => 'Sistem']]) === []);
t('duplicate: 301 kaynagi sayfa tespitten duser', DuplicateDetector::findGroups($__ddPages, [], 120, ['/hizmetlerimiz' => true]) === []);

// SeoGate skip_files: 301 kaynagi dosya olculmez (baslik tekrari da kalmaz).
$__skipDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-skip-' . bin2hex(random_bytes(4));
@mkdir($__skipDir, 0777, true);
file_put_contents($__skipDir . '/a.html', $__dupA);
file_put_contents($__skipDir . '/b.html', $__dupB);
$__skipRep = SeoGate::checkRelease($__skipDir, 'https://x.test', ['skip_files' => ['b.html' => true]]);
t('gate: skip_files dosyayi olcmez', count($__skipRep['pages']) === 1 && ($__skipRep['pages'][0]['file'] ?? '') === 'a.html');
t('gate: skip sonrasi baslik tekrari kalkar', empty($__skipRep['pages'][0]['errors']));
array_map('unlink', glob($__skipDir . '/*') ?: []);
@rmdir($__skipDir);
t('wiring: kopya ucu ve atlama listesi', is_file(dirname(__DIR__, 2) . '/admin/api/duplicates.php')
    && str_contains((string)themePublisherSource(), "'skip_files' => \$this->redirectSourceFiles()"));

// Wiring: kapı ve ayar anahtarlari.
$__pubSrc2 = (string)themePublisherSource();
t('wiring: publisher SchemaService kullanir', str_contains($__pubSrc2, 'SchemaService::organizationNode') && str_contains($__pubSrc2, 'SchemaService::pageGraph'));
t('wiring: publisher SeoGate kapisi', str_contains($__pubSrc2, 'SeoGate::checkRelease') && str_contains($__pubSrc2, 'seo_gate_mode'));
t('wiring: publisher JSON-LD enjekte eder', str_contains($__pubSrc2, 'injectJsonLd'));
t('wiring: ayar allowlist + varsayilan', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php'), "'seo_gate_mode'")
    && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/config/defaults.php'), "'seo_gate_mode' => 'warn'"));
t('wiring: sube ve rapor uclari var', is_file(dirname(__DIR__, 2) . '/admin/api/locations.php') && is_file(dirname(__DIR__, 2) . '/admin/api/seo_gate.php'));
t('wiring: migration 059/060 var', is_file(dirname(__DIR__, 2) . '/database/migrations/059_locations.php') && is_file(dirname(__DIR__, 2) . '/database/migrations/060_redirects.php'));

// --- Yazi arsivi URL'si: baslik/slug ayari -------------------------------------
$__afRef = new ReflectionClass(ThemePublisher::class);
$__afPub = $__afRef->newInstanceWithoutConstructor();
$__afProp = new ReflectionProperty(ThemePublisher::class, 'settingsCache');
$__afM = $__afRef->getMethod('postsFile');
$__afProp->setValue($__afPub, ['posts_page_title' => 'Yazılar']);
t('arsiv url: basliktan slug turetilir (Yazılar -> yazilar.html)', $__afM->invoke($__afPub) === 'yazilar.html');
$__afProp->setValue($__afPub, ['posts_page_title' => 'Yazılar', 'posts_page_slug' => 'blog']);
t('arsiv url: posts_page_slug basligi ezer', $__afM->invoke($__afPub) === 'blog.html');
$__afProp->setValue($__afPub, ['posts_page_title' => '', 'posts_page_slug' => '']);
t('arsiv url: ikisi de bossa notlar.html', $__afM->invoke($__afPub) === 'notlar.html');
$__afProp->setValue($__afPub, ['posts_page_slug' => '../kotu']);
t('arsiv url: gecersiz slug notlar.html e duser', $__afM->invoke($__afPub) === 'notlar.html');

// --- SEO aciklama: govde ozeti (menu/aria copu atilir) + og:description ------
$__pubDesc = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
$__bodyExcerpt = new ReflectionMethod('ThemePublisher', 'bodyExcerpt');
$__bodyExcerpt->setAccessible(true);
$__docDescr = new ReflectionMethod('ThemePublisher', 'documentDescription');
$__docDescr->setAccessible(true);
$__capBody = '<a class="skip-link screen-reader-text" href="#content">Skip to content</a>'
    . '<div class="masthead"><nav class="main-nav"><ul><li><a href="/">Anasayfa</a></li><li><a href="/hizmetler">Hizmetler</a> <span>page opens in new window</span></li></ul></nav></div>'
    . '<section id="content"><p>Kurumunuz icin e-ticaret ajansi arayisi mi? Skalalanabilir magaza kurulumu, donusum odakli tasarim.</p>'
    . '<p aria-hidden="true">Gizli menu kopyasi.</p>'
    . '<header class="card-header">Kart basligi</header>'
    . '<p>Google Analytics kurulumu ve SEO danismanligi da sunuyoruz.</p></section>'
    . '<script>var x = "<p>script metni</p>";</script>';
$__ex = $__bodyExcerpt->invoke($__pubDesc, $__capBody, 200);
t('seo aciklama: govde ozetinde menu/skip-link/aria-hidden/script yok', !str_contains($__ex, 'Skip to content') && !str_contains($__ex, 'page opens in new window') && !str_contains($__ex, 'Anasayfa') && !str_contains($__ex, 'Gizli menu') && !str_contains($__ex, 'script metni') && !str_contains($__ex, 'Kart basligi'));
t('seo aciklama: govde ozeti ilk anlamli paragraflardan gelir', str_contains($__ex, 'e-ticaret ajansi') && mb_strlen($__ex) <= 203);
$__exShort = $__bodyExcerpt->invoke($__pubDesc, '<p>' . str_repeat('kelime ', 60) . '</p>', 100);
t('seo aciklama: govde ozeti limitte kesilir ve ... eklenir', mb_strlen($__exShort) <= 103 && str_ends_with($__exShort, '...'));
$__docHtml = '<html><head><meta property="og:description" content="OG aciklamasi: Antakya gozluk"></head><body><p>govde</p></body></html>';
t('seo aciklama: meta description yoksa og:description alinir', $__docDescr->invoke($__pubDesc, $__docHtml, 'site') === 'OG aciklamasi: Antakya gozluk');
t('seo aciklama: documentDescription mustache degerini atlar', $__docDescr->invoke($__pubDesc, '<meta name="description" content="{{ page.description }}"><meta name="description" content="Gercek aciklama">', 'site') === 'Gercek aciklama');

// --- İç bağlantı: yetim sayfalar "İlgili sayfalar" bloğuyla bağlanır --------
require_once dirname(__DIR__, 2) . '/admin/lib/InternalLinks.php';
$__ilBase = [
    0 => ['file' => 'index.html', 'url' => 'https://ornek.test/', 'title' => 'Ana Sayfa', 'template' => 'default',
          'body' => '<p>Hoş geldiniz. <a href="/hizmetler">Hizmetler</a></p>'],
    1 => ['file' => 'hizmetler.html', 'url' => 'https://ornek.test/hizmetler', 'title' => 'Hizmetler', 'template' => 'default',
          'body' => '<p>Kurumsal web tasarım ve e-ticaret ajansı hizmetleri sunuyoruz. Mağaza kurulumu ve e-ticaret danışmanlığı yapıyoruz.</p>'],
    2 => ['file' => 'e-ticaret-ajansi.html', 'url' => 'https://ornek.test/e-ticaret-ajansi', 'title' => 'E-Ticaret Ajansı', 'template' => 'default',
          'body' => '<p>Sayfa içeriği burada.</p>'],
];
$__ilRep = InternalLinks::inject($__ilBase, 'https://ornek.test', true);
t('ic link: yetim sayfa tespit edilir ve baglanir', $__ilRep['orphans'] === 1 && $__ilRep['linked_orphans'] === 1 && $__ilRep['remaining_orphans'] === 0 && $__ilRep['injected_pages'] === 1 && $__ilRep['links'] === 1);
t('ic link: kaynak govdesine Ilgili sayfalar blogu eklenir', str_contains($__ilBase[1]['body'], 'class="hayos-related"') && str_contains($__ilBase[1]['body'], 'href="/e-ticaret-ajansi"') && str_contains($__ilBase[1]['body'], 'İlgili sayfalar'));
t('ic link: ev sayfasi ve hedef sayfa degismez', !str_contains($__ilBase[0]['body'], 'hayos-related') && $__ilBase[2]['body'] === '<p>Sayfa içeriği burada.</p>');
$__ilRep2 = InternalLinks::inject($__ilBase, 'https://ornek.test', true);
t('ic link: ikinci cagri idempotent (blok tekrar etmez)', $__ilRep2['links'] === 0 && substr_count($__ilBase[1]['body'], 'class="hayos-related"') === 1);
$__ilLinked = [
    1 => ['file' => 'a.html', 'url' => 'https://ornek.test/a', 'title' => 'A', 'template' => 'default', 'body' => '<p>e-ticaret ajansı için <a href="/b">b</a></p>'],
    2 => ['file' => 'b.html', 'url' => 'https://ornek.test/b', 'title' => 'E-Ticaret Ajansı', 'template' => 'default', 'body' => '<p>B</p>'],
];
$__ilRep3 = InternalLinks::inject($__ilLinked, 'https://ornek.test', true);
t('ic link: zaten linkli sayfaya tekrar link eklenmez', $__ilRep3['links'] === 0 && !str_contains($__ilLinked[1]['body'], 'hayos-related'));
$__ilNoidx = $__ilBase;
$__ilNoidx[2]['noindex'] = 1;
$__ilNoidx[1]['body'] = '<p>Kurumsal web tasarım ve e-ticaret ajansı hizmetleri.</p>';
$__ilRep4 = InternalLinks::inject($__ilNoidx, 'https://ornek.test', true);
t('ic link: noindex sayfa hedef secilmez', $__ilRep4['orphans'] === 0 && $__ilRep4['links'] === 0);
$__ilFallback = [
    0 => ['file' => 'index.html', 'url' => 'https://ornek.test/', 'title' => 'Ana Sayfa', 'template' => 'default', 'body' => '<p>Hoş geldiniz.</p>'],
    1 => ['file' => 'hesabim.html', 'url' => 'https://ornek.test/hesabim', 'title' => 'Hesabım', 'template' => 'default', 'body' => '<p>Hesap sayfası.</p>'],
];
$__ilRep5 = InternalLinks::inject($__ilFallback, 'https://ornek.test', true);
t('ic link: ortak kelime yoksa ev sayfasindan baglanir', $__ilRep5['linked_orphans'] === 1 && $__ilRep5['remaining_orphans'] === 0 && str_contains($__ilFallback[0]['body'], 'href="/hesabim"') && str_contains($__ilFallback[0]['body'], 'class="hayos-related"'));

// --- SEO başlık normalizasyonu (SeoTitle::fit, 25-65 aralığı) ----------------
require_once dirname(__DIR__, 2) . '/admin/lib/SeoTitle.php';
t('seo baslik: aralikta olan baslik degismez', SeoTitle::fit('Zaten Uygun Uzunluktaki Başlık', 'Grafin Medya', '') === 'Zaten Uygun Uzunluktaki Başlık');
t('seo baslik: kisa baslige marka eklenir', SeoTitle::fit('İletişim', 'Grafin Medya', '') === 'İletişim - Grafin Medya');
t('seo baslik: marka zaten varsa tekrar eklenmez', SeoTitle::fit('E-Ticaret - Grafin Medya', 'Grafin Medya', '') === 'E-Ticaret - Grafin Medya' && SeoTitle::fit('Blog - Grafin Medya', 'Grafin Medya', '') === 'Blog - Grafin Medya');
t('seo baslik: bos baslik marka olur', SeoTitle::fit('', 'Grafin Medya', '') === 'Grafin Medya');
$__stLong = SeoTitle::fit('Uzun Başlık Testi İçin Bir Yazı Başlığı Buraya Çok Uzun Olması Gereken Bir Başlık', 'Grafin Medya', '');
t('seo baslik: uzun baslik 65 sinirinda kelime sinirindan kesilir', mb_strlen($__stLong) <= 65 && !str_contains($__stLong, '  ') && !str_contains($__stLong, 'Gereken'));
$__stLongBrand = SeoTitle::fit('Uzun Başlık Testi İçin Bir Yazı Başlığı Buraya Çok Uzun Olması Gereken Bir Başlık - Grafin Medya', 'Grafin Medya', '');
t('seo baslik: uzun baslikta marka korunur', mb_strlen($__stLongBrand) <= 65 && str_ends_with($__stLongBrand, ' - Grafin Medya'));
$__stTag = SeoTitle::fit('İletişim', 'Grafin Medya', 'Dijital Pazarlama ve Web Tasarım Ajansı');
t('seo baslik: hala kisaysa slogandan eklenir ve araliga girer', mb_strlen($__stTag) >= 25 && mb_strlen($__stTag) <= 65 && str_contains($__stTag, 'İletişim - Grafin Medya – '));
t('seo baslik: marka eklenince 25 altinda kalan baslik kisa kalir (slogan yoksa)', mb_strlen(SeoTitle::fit('Blog', 'Grafin Medya', '')) === 19);

// --- Meta açıklama hattı (SeoDescription): 70-155 aralığı + çöp ayıklama -----
require_once dirname(__DIR__, 2) . '/admin/lib/SeoDescription.php';
t('seo aciklama: 70-155 araligindaki metne dokunulmaz', SeoDescription::fit('Kurumsal web tasarım ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz.') === 'Kurumsal web tasarım ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz.');
$__sdLong = SeoDescription::fit(str_repeat('Kurumsal web tasarım ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz. ', 3));
t('seo aciklama: uzun metin 155 sinirinda cumle/kelime sinirindan kesilir', mb_strlen($__sdLong) <= 155 && mb_strlen($__sdLong) >= 70 && preg_match('/[.!?]$/u', $__sdLong) === 1);
$__sdShort = SeoDescription::fit('Kısa açıklama.', ['Kurumsal web tasarım ve SEO hizmetleriyle işletmenizin dijital büyümesini destekliyoruz.']);
t('seo aciklama: kisa metin yedekten tamamlanir, ayni metin tekrar eklenmez', mb_strlen($__sdShort) >= 70 && str_starts_with($__sdShort, 'Kısa açıklama.') && substr_count($__sdShort, 'Kurumsal web tasarım') === 1);
t('seo aciklama: kopyalama artiklari ve entity temizlenir', SeoDescription::clean('Skip to content &amp; "Merhaba"&nbsp;dünya') === '& "Merhaba" dünya');
$__sdHtml = '<html><head><title>Dijital Mağaza - Marka</title></head><body><header><p>Menü öğesi uzun bir başlık burada</p></header><p>Sepetinizde ürün bulunmuyor. Devamını oku</p><p>Kurumsal e-ticaret altyapısı ve mağaza kurulumu için uçtan uca danışmanlık veriyoruz.</p><p>Tüm Hakları Saklıdır © 2025</p></body></html>';
$__sdOut = SeoDescription::applyToHtml($__sdHtml);
t('seo aciklama: meta yoksa head\'e eklenir, govde paragrafindan uretilir', str_contains($__sdOut, '<meta name="description" content="Kurumsal e-ticaret altyapısı ve mağaza kurulumu için uçtan uca danışmanlık veriyoruz.">'));
$__sdHtml2 = '<html><head><meta name="description" content=""><meta property="og:description" content=""></head><body><p>Eski bir açıklama buraya yazılmış olabilir ama biz doğru metni bulmalıyız.</p></body></html>';
$__sdOut2 = SeoDescription::applyToHtml($__sdHtml2);
t('seo aciklama: bos meta doldurulur, og:description ayni metne esitlenir', preg_match('/<meta name="description" content="([^"]+)"/', $__sdOut2, $m1) === 1 && preg_match('/og:description" content="([^"]+)"/', $__sdOut2, $m2) === 1 && $m1[1] === $m2[1] && mb_strlen($m1[1]) >= 70);
$__sdHtml3 = '<html><head><meta name="description" content="' . str_repeat('Çok uzun bir açıklama metni burada devam ediyor. ', 6) . '"></head><body></body></html>';
t('seo aciklama: asiri uzun mevcut aciklama kirpilir', mb_strlen(html_entity_decode(strip_tags((string)preg_replace('/.*content="([^"]*)".*/s', '$1', SeoDescription::applyToHtml($__sdHtml3))), ENT_QUOTES, 'UTF-8')) <= 155);
t('seo aciklama: 404 aciklamasi 70-155 araliginda', (function (): bool {
    $s = trim((string)preg_replace('/.*\$nfDescr = \'([^\']+)\';.*/s', '$1', (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/RenderTrait.php')));
    return mb_strlen($s) >= 70 && mb_strlen($s) <= 155;
})());

// --- Başlık: site tanıtımı (tagline) ile kısa başlık tamamlama + 404 ---------
t('seo baslik: site tanitimiyla kisa baslik 25-65 araligina girer', SeoTitle::fit('Grafin Medya', 'Grafin Medya', 'Profesyonel Web Tasarım Ajansı') === 'Grafin Medya – Profesyonel Web Tasarım Ajansı');
t('seo baslik: marka + tanitim eklenince sayfa basligi aralikta kalir', (function (): bool {
    $t = SeoTitle::fit('İletişim', 'Grafin Medya', 'Profesyonel Web Tasarım Ajansı');
    return $t === 'İletişim - Grafin Medya – Profesyonel Web Tasarım Ajansı' && mb_strlen($t) >= 25 && mb_strlen($t) <= 65;
})());
t('seo baslik: 404 basligi marka ile 25 karakteri gecer', SeoTitle::fit('Sayfa bulunamadı', 'Grafin Medya', '') === 'Sayfa bulunamadı - Grafin Medya' && mb_strlen(SeoTitle::fit('Sayfa bulunamadı', 'Grafin Medya', '')) >= 25);
t('seo baslik: arsiv baslik cakismasi icin "Yazilari" eki uzunluga girer', (function (): bool {
    $t = SeoTitle::fit('Blog Yazıları', 'Grafin Medya', '');
    return $t === 'Blog Yazıları - Grafin Medya' && mb_strlen($t) >= 25;
})());

// --- Arşiv iç bağlantıları (ArchiveLinks): öksüz arşivleri bağla ------------
require_once dirname(__DIR__, 2) . '/admin/lib/ArchiveLinks.php';
$__alSite = [
    'site' => ['posts_path' => '/notlar'],
    'category_pages' => [
        ['slug' => 'web-analitigi', 'name' => 'Web Analitiği'],
        ['slug' => 'seo', 'name' => 'SEO & İçerik'],
    ],
];
$__alTax = ArchiveLinks::postTaxonomy(['category' => 'Web Analitiği', 'category_slug' => 'web-analitigi'], $__alSite);
t('arsiv linkleri: yazi altinda kategori + tum yazilar baglantisi', str_contains($__alTax, 'href="/kategori/web-analitigi"') && str_contains($__alTax, 'href="/notlar"') && str_contains($__alTax, 'Web Analitiği') && str_contains($__alTax, 'hayos-taxonomy'));
t('arsiv linkleri: kategori yoksa yalniz tum yazilar baglantisi kalir', (function () use ($__alSite): bool {
    $b = ArchiveLinks::postTaxonomy(['category' => '', 'category_slug' => ''], $__alSite);
    return str_contains($b, 'href="/notlar"') && !str_contains($b, '/kategori/');
})() === true);
$__alNav = ArchiveLinks::categoriesNav($__alSite, 'web-analitigi');
t('arsiv linkleri: kategori gezinmesi tum kategorileri + yazi listesini baglar', str_contains($__alNav, 'href="/kategori/seo"') && str_contains($__alNav, '<span aria-current="page">Web Analitiği</span>') && !str_contains($__alNav, 'href="/kategori/web-analitigi"') && str_contains($__alNav, 'href="/notlar"'));
t('arsiv linkleri: ozel karakterli kategori adi kacirilir', str_contains($__alNav, 'SEO &amp; İçerik'));
$__alHtml = '<div class="content"><article id="post-1" class="single-post"><div class="thumb"></div></article></div>';
$__alOut = ArchiveLinks::insert($__alHtml, $__alTax, ArchiveLinks::TAXONOMY_CLASS, true);
t('arsiv linkleri: yazi blogu ilk article acilis etiketinden sonra eklenir', (bool)preg_match('/<article id="post-1" class="single-post"><div class="hayos-taxonomy"[^>]*>/', $__alOut));
t('arsiv linkleri: idempotent, ayni blok ikinci kez eklenmez', ArchiveLinks::insert($__alOut, $__alTax, ArchiveLinks::TAXONOMY_CLASS, true) === $__alOut);
$__alArch = '<html><body><div id="content"><div class="list"></div></div><footer class="site-footer">x</footer></body></html>';
t('arsiv linkleri: gezinme footer oncesine eklenir', (function () use ($__alArch, $__alNav): bool {
    $o = ArchiveLinks::insert($__alArch, $__alNav, ArchiveLinks::NAV_CLASS);
    return strpos($o, 'hayos-categories') < strpos($o, '<footer') && substr_count($o, 'hayos-categories') === 1;
})());
t('arsiv linkleri: footer yoksa </body> oncesine duser', str_contains(ArchiveLinks::insert('<html><body><p>x</p></body></html>', $__alNav, ArchiveLinks::NAV_CLASS), '</nav></body>'));

// --- Arşiv giriş metni (ArchiveLinks::introBlock / insertIntro) --------------
$__ai = ArchiveLinks::introBlock("Birinci paragraf metni burada yer alır.\n\nİkinci paragraf <script>alert(1)</script> ve & işareti.");
t('arsiv girisi: paragraflara bolunur, html kacirilir', substr_count($__ai, '<p ') === 2 && str_contains($__ai, 'Birinci paragraf') && str_contains($__ai, 'İkinci paragraf') && !str_contains($__ai, '<script>') && str_contains($__ai, '&lt;script&gt;') && str_contains($__ai, 'class="hayos-archive-intro"'));
t('arsiv girisi: bos metin bos blok doner', ArchiveLinks::introBlock("  \n\n ") === '');
$__aiHtml = '<html><body><div class="hayos-archive-hero"><h1>Kategori</h1></div><div class="hayos-archive-list"></div></body></html>';
$__aiOut = ArchiveLinks::insertIntro($__aiHtml, 'Kategori açıklaması burada.');
t('arsiv girisi: hero blogundan hemen sonra eklenir', (bool)preg_match('#</h1></div><div class="hayos-archive-intro"#', $__aiOut) && strpos($__aiOut, 'hayos-archive-intro') < strpos($__aiOut, 'hayos-archive-list'));
t('arsiv girisi: idempotent, ikinci kez eklenmez', ArchiveLinks::insertIntro($__aiOut, 'Başka metin.') === $__aiOut);
$__aiNoHero = '<html><body><div id="content"><div class="list"></div></div><footer>x</footer></body></html>';
t('arsiv girisi: hero yoksa footer oncesine eklenir', (function () use ($__aiNoHero): bool {
    $o = ArchiveLinks::insertIntro($__aiNoHero, 'Kategori açıklaması.');
    return strpos($o, 'hayos-archive-intro') < strpos($o, '<footer') && substr_count($o, 'hayos-archive-intro') === 1;
})());
t('arsiv girisi: metin yoksa html degismez', ArchiveLinks::insertIntro($__aiHtml, '') === $__aiHtml);

// --- Kayıp URL (404) izleme (MissingUrls) ------------------------------------
require_once dirname(__DIR__, 2) . '/admin/lib/MissingUrls.php';
t('kayip url: normalize sorgu ve blogu atar', MissingUrls::normalize('/eski-sayfa/?utm=1#bolum') === '/eski-sayfa');
t('kayip url: bastaki egik cizgi eklenir, tekrarli bolululer sadeleşir', MissingUrls::normalize('eski-sayfa') === '/eski-sayfa' && MissingUrls::normalize('/cok//lu///yol/') === '/cok/lu/yol');
t('kayip url: kok, bos ve .. iceren yollar reddedilir', MissingUrls::normalize('/') === '' && MissingUrls::normalize('') === '' && MissingUrls::normalize('/a/../b') === '' && MissingUrls::normalize('/bos luk') === '');
try {
    $__muPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $__muMig = require dirname(__DIR__, 2) . '/database/migrations/075_missing_urls.php';
    $__muMig($__muPdo);
    $__muPdo->exec("DELETE FROM missing_urls WHERE path LIKE '/test-mu-%'");
    MissingUrls::record($__muPdo, '/test-mu-eski?x=1', 'google.com');
    MissingUrls::record($__muPdo, '/test-mu-eski', '');
    $__muRow = null;
    foreach (MissingUrls::listOpen($__muPdo) as $r) if ($r['path'] === '/test-mu-eski') $__muRow = $r;
    t('kayip url: ayni yol tek satirda toplanir, referrer bos gelince korunur', $__muRow !== null && (int)$__muRow['hits'] === 2 && $__muRow['referrer_host'] === 'google.com' && $__muRow['status'] === 'open');
    $__muId = (int)($__muRow['id'] ?? 0);
    t('kayip url: yoksay durumu guncellenir ve yeni hit durumu bozmaz', MissingUrls::setStatus($__muPdo, $__muId, 'ignored') && MissingUrls::record($__muPdo, '/test-mu-eski') && (function () use ($__muPdo, $__muId): bool {
        foreach (MissingUrls::listOpen($__muPdo) as $r) if ((int)$r['id'] === $__muId) return $r['status'] === 'ignored' && (int)$r['hits'] === 3;
        return false;
    })());
    $__muBefore = (string)$__muPdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
    $__muOk = MissingUrls::addRedirect($__muPdo, '/test-mu-eski', '/yeni-adres');
    $__muList = json_decode((string)$__muPdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn(), true);
    $__muFound = false;
    foreach ((array)$__muList as $r) if (strtolower((string)($r['from'] ?? '')) === '/test-mu-eski' && ($r['to'] ?? '') === '/yeni-adres') $__muFound = true;
    t('kayip url: yonlendirme eklenir (redirects_json) ve gecersiz hedef reddedilir', $__muOk && $__muFound && !MissingUrls::addRedirect($__muPdo, '/test-mu-eski', 'javascript:alert(1)'));
    // temizlik: test kuralini ve ayari geri al
    $__muList = array_values(array_filter((array)$__muList, static fn($r) => strtolower((string)($r['from'] ?? '')) !== '/test-mu-eski'));
    $__muSave = $__muPdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $__muSave->execute(['redirects_json', $__muBefore !== '' ? json_encode($__muList, JSON_UNESCAPED_SLASHES) : '']);
    $__muPdo->exec("DELETE FROM missing_urls WHERE path LIKE '/test-mu-%'");
} catch (Throwable $e) {
    t('kayip url: veritabani testleri calisir (' . $e->getMessage() . ')', false);
}
