<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Yerel is schema.org dugumu (LocalBusiness) ------------------------------
// Amac: her sayfada tek bir kurulus varligi (@id ile) tanimlamak; adres,
// koordinat, calisma saati, iletisim ve sosyal hesaplari tasiyan dugum.
// Bos alanlar cikmaz: schema.org'da bos deger gurultudur, zenginlik uretmez.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';
$__lbRef = new ReflectionClass('ThemePublisher');
$__lb = $__lbRef->newInstanceWithoutConstructor();
$__lbM = $__lbRef->getMethod('localBusinessNode');

$__lbSite = [
    'name' => 'İbay Boya',
    'domain' => 'https://ibayboya.com/',
    'description' => 'Elektrostatik toz boya',
    'logo' => 'uploads/logo.png',
    'phone' => '0212 485 05 58',
    'email' => 'info@ibayboya.com',
    'location' => 'Pik Dökümcüler Sanayi Sitesi, B1 Blok No:4, 34490 Başakşehir / İstanbul',
    'social' => ['x' => 'https://x.com/ibayboya', 'linkedin' => '', 'instagram' => 'https://instagram.com/ibayboya'],
    'local' => [
        'street' => 'Pik Dökümcüler Sanayi Sitesi B1 Blok No:4',
        'locality' => 'Başakşehir',
        'region' => 'İstanbul',
        'postal_code' => '34490',
        'country' => 'tr',
        'lat' => '41.090386',
        'lng' => '28.796772',
        'hours' => 'Pzt-Cum 08:00-18:00; Cmt 09:00-13:00',
        'price_range' => '$$',
        'area_served' => 'İstanbul, Ankara',
    ],
];
$__lbNode = $__lbM->invoke($__lb, $__lbSite);

t('lb: dugum uretilir', is_array($__lbNode));
t('lb: tip LocalBusiness', ($__lbNode['@type'] ?? '') === 'LocalBusiness');
t('lb: @id kararli ve tek', ($__lbNode['@id'] ?? '') === 'https://ibayboya.com/#organization');
t('lb: url kok', ($__lbNode['url'] ?? '') === 'https://ibayboya.com/');
t('lb: isim', ($__lbNode['name'] ?? '') === 'İbay Boya');
t('lb: description', ($__lbNode['description'] ?? '') === 'Elektrostatik toz boya');
t('lb: logo mutlak', ($__lbNode['logo'] ?? '') === 'https://ibayboya.com/uploads/logo.png');
t('lb: image logo ile ayni', isset($__lbNode['image']) && $__lbNode['image'] === $__lbNode['logo']);
t('lb: telefon', ($__lbNode['telephone'] ?? '') === '0212 485 05 58');
t('lb: eposta', ($__lbNode['email'] ?? '') === 'info@ibayboya.com');
t('lb: ulke iki harf buyuk', ($__lbNode['address']['addressCountry'] ?? '') === 'TR');
t('lb: adres parcalari', ($__lbNode['address']['@type'] ?? '') === 'PostalAddress'
    && ($__lbNode['address']['streetAddress'] ?? '') === 'Pik Dökümcüler Sanayi Sitesi B1 Blok No:4'
    && ($__lbNode['address']['addressLocality'] ?? '') === 'Başakşehir'
    && ($__lbNode['address']['addressRegion'] ?? '') === 'İstanbul'
    && ($__lbNode['address']['postalCode'] ?? '') === '34490');
t('lb: geo koordinatlar', isset($__lbNode['geo'])
    && abs((float)($__lbNode['geo']['latitude'] ?? 0) - 41.090386) < 1e-9
    && abs((float)($__lbNode['geo']['longitude'] ?? 0) - 28.796772) < 1e-9);
t('lb: geo tip', ($__lbNode['geo']['@type'] ?? '') === 'GeoCoordinates');
t('lb: fiyat araligi', ($__lbNode['priceRange'] ?? '') === '$$');
t('lb: ulasilan alan listesi', ($__lbNode['areaServed'] ?? []) === ['İstanbul', 'Ankara']);
t('lb: sameAs bos olmayan', ($__lbNode['sameAs'] ?? []) === ['https://x.com/ibayboya', 'https://instagram.com/ibayboya']);

// Calisma saatleri: "Pzt-Cum 08:00-18:00; Cmt 09:00-13:00"
$__hrs = $__lbNode['openingHoursSpecification'] ?? [];
t('lb: iki saat blogu', count($__hrs) === 2);
t('lb: hafta ici bes gun', ($__hrs[0]['dayOfWeek'] ?? []) === ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
t('lb: hafta ici saat', ($__hrs[0]['opens'] ?? '') === '08:00' && ($__hrs[0]['closes'] ?? '') === '18:00');
t('lb: cumartesi tek gun', ($__hrs[1]['dayOfWeek'] ?? null) === 'Saturday');
t('lb: saat dugum tipi', ($__hrs[0]['@type'] ?? '') === 'OpeningHoursSpecification');

// Asgari veri: yalnizca isim + alan adi. Bos alanlar hiç cikmamali.
$__lbMin = $__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com']);
t('lb: asgari veri uretilir', is_array($__lbMin) && ($__lbMin['@type'] ?? '') === 'LocalBusiness');
t('lb: asgari adres yok', !isset($__lbMin['address']));
t('lb: asgari geo yok', !isset($__lbMin['geo']));
t('lb: asgari sameAs yok', !isset($__lbMin['sameAs']));
t('lb: asgari logo yok', !isset($__lbMin['logo']));
t('lb: asgari telefon yok', !isset($__lbMin['telephone']));
t('lb: asgari description yok', !isset($__lbMin['description']));

// Uretilemeyen haller: isim veya gecerli alan adi yoksa dugum olmaz.
t('lb: isim yoksa null', $__lbM->invoke($__lb, ['domain' => 'https://x.com']) === null);
t('lb: domain yoksa null', $__lbM->invoke($__lb, ['name' => 'X']) === null);
t('lb: bozuk domain null', $__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'javascript:alert(1)']) === null);
t('lb: domain bosluklu null', $__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x .com']) === null);

// Serbest adres metni (settings.location) streetAddress'e duser.
$__lbFree = $__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'location' => 'Atatürk Cd. No:5']);
t('lb: serbest adres streetAddress', ($__lbFree['address']['streetAddress'] ?? '') === 'Atatürk Cd. No:5');
t('lb: serbest adres yerel yok', !isset($__lbFree['address']['addressLocality']));

// Gecersiz koordinatlar sessizce atlanir (tek basina geo da yazilmaz).
t('lb: aşırı lat atlanir', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'local' => ['lat' => '999', 'lng' => '28.7']])['geo']));
t('lb: sayi olmayan lng atlanir', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'local' => ['lat' => '41.0', 'lng' => 'abc']])['geo']));
t('lb: tek koordinat yazilmaz', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'local' => ['lat' => '41.0']])['geo']));

// Guvenlik: http logo ve `..` yolu reddedilir, bozuk eposta yazilmaz.
t('lb: http logo reddedilir', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'logo' => 'http://x.com/l.png'])['logo']));
t('lb: ../ yolu reddedilir', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'logo' => '../etc/passwd'])['logo']));
t('lb: bozuk eposta yazilmaz', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'email' => 'bozuk@'])['email']));
t('lb: https logo korunur', ($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'logo' => 'https://cdn.x.com/l.png'])['logo'] ?? '') === 'https://cdn.x.com/l.png');
t('lb: ulke kodu iki harf degilse atlanir', !isset($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'local' => ['country' => 'TUR']])['address']['addressCountry']));
t('lb: aşırı uzun fiyat kisaltılır', mb_strlen((string)($__lbM->invoke($__lb, ['name' => 'X', 'domain' => 'https://x.com', 'local' => ['price_range' => str_repeat('A', 40)]])['priceRange'] ?? '')) === 16);

// Calisma saati ayrıştırıcı: bicim "Gun-Gun SS:SS-SS:SS".
$__oh = $__lbRef->getMethod('openingHours');
t('saat: bos girdi', $__oh->invoke($__lb, '') === []);
t('saat: bosluk ve noktali virgul', $__oh->invoke($__lb, ' ; ') === []);
t('saat: tek gun', ($__oh->invoke($__lb, 'Paz 10:00-12:00')[0]['dayOfWeek'] ?? null) === 'Sunday');
t('saat: ingilizce kisaltilma', ($__oh->invoke($__lb, 'Mon-Fri 9:00-17:00')[0]['dayOfWeek'] ?? []) === ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
t('saat: tek haneli basla sifirlanir', ($__oh->invoke($__lb, 'Mon 9:00-17:00')[0]['opens'] ?? '') === '09:00');
t('saat: yedi gunluk aralik', count($__oh->invoke($__lb, 'Pzt-Paz 08:00-18:00')[0]['dayOfWeek'] ?? []) === 7);
t('saat: cğ varsa da calisir', ($__oh->invoke($__lb, 'Çar 08:00-18:00')[0]['dayOfWeek'] ?? null) === 'Wednesday');
t('saat: bilinmeyen gun atlanir', $__oh->invoke($__lb, 'salam 10:00-12:00') === []);
t('saat: saat aralik disi atlanir', $__oh->invoke($__lb, 'Pzt 25:00-26:00') === []);
t('saat: esit saat atlanir', $__oh->invoke($__lb, 'Pzt 08:00-08:00') === []);
t('saat: format yanlis atlanir', $__oh->invoke($__lb, 'Pzt 08.00-18.00') === []);
t('saat: gun yok atlanir', $__oh->invoke($__lb, '08:00-18:00') === []);

// Grafik: LocalBusiness ilk dugum, WebSite publisher uzerinden bagli.
$__pgM = $__lbRef->getMethod('pageJsonLd');
$__lbJd = json_decode($__pgM->invoke($__lb, ['title' => 'Ana Sayfa', 'description' => 'd'], ['site' => $__lbSite], 'https://ibayboya.com/'), true);
$__lbTypes = array_map(static fn($n) => is_array($n) ? ($n['@type'] ?? '') : '', $__lbJd['@graph'] ?? []);
t('jsonld: graph ilk dugum LocalBusiness', ($__lbTypes[0] ?? '') === 'LocalBusiness');
t('jsonld: WebPage publisher baglanir', ($__lbJd['@graph'][1]['isPartOf']['publisher']['@id'] ?? '') === 'https://ibayboya.com/#organization');
t('jsonld: WebSite isPartOf korunur', ($__lbJd['@graph'][1]['isPartOf']['@type'] ?? '') === 'WebSite');
t('jsonld: context schema.org', ($__lbJd['@context'] ?? '') === 'https://schema.org');
t('jsonld: gecerli JSON', is_array($__lbJd));

// Kurulus tanimlanamiyorsa graph degeneresyon etmez: sadece WebPage kalir.
$__lbJd2 = json_decode($__pgM->invoke($__lb, ['title' => 'S', 'description' => ''], ['site' => ['domain' => 'https://x.com']], 'https://x.com/'), true);
$__lbTypes2 = array_map(static fn($n) => is_array($n) ? ($n['@type'] ?? '') : '', $__lbJd2['@graph'] ?? []);
t('jsonld: isim yoksa LocalBusiness yok', !in_array('LocalBusiness', $__lbTypes2, true));
t('jsonld: isim yoksa WebPage kalir', in_array('WebPage', $__lbTypes2, true));
t('jsonld: publisher yoksa isPartOf sade', !isset($__lbJd2['@graph'][0]['isPartOf']['publisher']));

// Ayar anahtarlari sitesinden kurulus dugumune tasinmali (yazim hatasi korumasi).
$__pubSrc = (string)themePublisherSource();
t('lb: ayar anahtarlari tasinir', str_contains($__pubSrc, "\$settings['address_street']")
    && str_contains($__pubSrc, "\$settings['address_locality']")
    && str_contains($__pubSrc, "\$settings['address_region']")
    && str_contains($__pubSrc, "\$settings['postal_code']")
    && str_contains($__pubSrc, "\$settings['address_country']")
    && str_contains($__pubSrc, "\$settings['geo_lat']")
    && str_contains($__pubSrc, "\$settings['geo_lng']")
    && str_contains($__pubSrc, "\$settings['opening_hours']")
    && str_contains($__pubSrc, "\$settings['price_range']")
    && str_contains($__pubSrc, "\$settings['area_served']"));
t('lb: local blogu site verisine girer', str_contains($__pubSrc, "'local' => ["));
// Ayar kaydi: yeni anahtarlar API allowlist'inde olmali (panelden yazilabilsin).
$__setSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
t('lb: ayarlar kayda acik', str_contains($__setSrc, "'address_street'")
    && str_contains($__setSrc, "'geo_lat'") && str_contains($__setSrc, "'opening_hours'"));
$__cfgSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/config/defaults.php');
t('lb: varsayilanlar tanimli', str_contains($__cfgSrc, "'address_locality' => ''")
    && str_contains($__cfgSrc, "'opening_hours' => ''"));

t('mevcut onek tekrarlanmaz', $__fix('<a href="../article">a</a>') === '<a href="../article">a</a>');
t('bos deger eklenmez', $__fix('<a href="">a</a>') === '<a href="">a</a>');

// Asset cache-busting surumu elle tutuluyordu (site.css?v=136). CSS
// degistiginde sayi artmadigi icin tarayici eski dosyayi onbellekten
// sunuyor, yeni tasarim canliya hic yuklenmiyordu. Artik surum
// yayinlanan dosyanin icerik ozetinden turetiliyor.
$__sv = new ReflectionMethod('ThemePublisher', 'stampAssetVersions');
$__dir = sys_get_temp_dir() . '/hayos-stamp-' . bin2hex(random_bytes(4));
@mkdir($__dir . '/assets/css', 0777, true);
@mkdir($__dir . '/assets/js', 0777, true);
@mkdir($__dir . '/kategori', 0777, true);
file_put_contents($__dir . '/assets/css/site.css', 'body{color:red}');
file_put_contents($__dir . '/assets/js/site.js', 'var a=1;');
file_put_contents($__dir . '/index.html', '<link rel="stylesheet" href="assets/css/site.css?v=136"><script src="assets/js/site.js?v=132" defer></script>');
file_put_contents($__dir . '/kategori/x.html', '<link rel="stylesheet" href="../assets/css/site.css?v=136">');
$__sv->invoke($__pub, $__dir);
$__idx = (string)file_get_contents($__dir . '/index.html');
$__cat = (string)file_get_contents($__dir . '/kategori/x.html');
$__want = substr(hash_file('sha256', $__dir . '/assets/css/site.css'), 0, 12);
$__wantJs = substr(hash_file('sha256', $__dir . '/assets/js/site.js'), 0, 12);
t('asset surumu elle yazilan sayidan bagimsiz', !str_contains($__idx, 'site.css?v=136'));
t('asset surumu dosya icerik ozetidir', str_contains($__idx, 'site.css?v=' . $__want) && str_contains($__idx, 'site.js?v=' . $__wantJs));
t('alt dizinde de surum islenir', str_contains($__cat, '../assets/css/site.css?v=' . $__want));
// Icerik degisince surum degismeli, ayni icerikte degismemeli.
$__sv->invoke($__pub, $__dir);
t('ayni icerikte surum degismez', str_contains((string)file_get_contents($__dir . '/index.html'), 'site.css?v=' . $__want));
file_put_contents($__dir . '/assets/css/site.css', 'body{color:blue}');
$__sv->invoke($__pub, $__dir);
t('icerik degisince surum yenilenir', str_contains((string)file_get_contents($__dir . '/index.html'), 'site.css?v=' . substr(hash_file('sha256', $__dir . '/assets/css/site.css'), 0, 12)));
array_map('unlink', glob($__dir . '/kategori/*') ?: []);
array_map('unlink', glob($__dir . '/assets/css/*') ?: []);
array_map('unlink', glob($__dir . '/assets/js/*') ?: []);
@unlink($__dir . '/index.html');
@rmdir($__dir . '/kategori'); @rmdir($__dir . '/assets/css'); @rmdir($__dir . '/assets/js'); @rmdir($__dir . '/assets'); @rmdir($__dir);
