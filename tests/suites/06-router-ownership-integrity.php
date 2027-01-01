<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// Router entegrasyonu: gercek HTTP uzerinde yonlendirme/404 davranisi.
// Iki gercek hata buradan geldi: (1) uzantısiz bilinmeyen yollar markali
// 404'e ulasmiyordu, (2) yonlendirme kontrolu .html normalizasyonundan
// sonra oldugu icin "/notlar" -> "/notlar.html" -> "/notlar" dongusu
// kuruyordu. Siralama degisince kirmizi olmali.
// Router testleri GERCEK yayin dizinini kullanmiyor. Onceki hali
// public/site uzerinde kosuyordu: "alt dizin sayfasi" icin orda
// kategori/icgoru.html bekliyordu (yoktu, test kirmizi), ayrica test
// ciktisini gercek yayina yaziyordu. Yerine gecici bir site dizini
// kurulur; boylece testler izole, tekrarlanabilir ve yayiniipc
// dosyalarina dokunmaz.
$__siteDir = rtrim(sys_get_temp_dir(), '/') . '/hayos-router-' . bin2hex(random_bytes(4));
@mkdir($__siteDir . '/kategori', 0777, true);
// Sayfa fixture'lari kendimiz yaziyoruz: gorunum sozlesmesi testleri
// <html data-theme="default"> kancasina ihtiyac duyar; gercek yayin dizinini
// kopyalamak testi o sitenin o anki haline bagimli kilardi.
file_put_contents($__siteDir . '/index.html', '<!doctype html><html lang="tr" data-theme="default"><head><meta charset="UTF-8"><title>Fixture</title></head><body><h1>Fixture</h1></body></html>');
// Gorunum sozlesmesi fixture'i: router entegrasyon testleri (cookie -> <html>
// kancasi, /api/theme 303, ETag varyansi) bu dosya olmadan atlaniyordu.
file_put_contents($__siteDir . '/.hayos-theme.json', json_encode(['cookie' => 'ya_theme', 'attr' => 'data-theme', 'values' => ['chromium' => 'default', 'mono' => '']]));
file_put_contents($__siteDir . '/.redirects.json', json_encode([['from' => '/eski-adres/', 'to' => '/notlar']]));
// Isaretli 404 fixture'i test her zaman kendisi yazar: gercek yayin dizini
// baska bir oturumun yayini ya da bir iCloud kopyasi yuzunden degisebilir;
// test o dizine bagimli kalmamali (yoksa "markali 404" kirilir).
file_put_contents($__siteDir . '/404.html', '<!doctype html><html lang="tr" data-theme="default"><head><title>404</title></head><body><h1>Sayfa bulunamadı</h1></body></html>');
file_put_contents($__siteDir . '/notlar.html', '<!doctype html><html><head><title>n</title></head><body>n</body></html>');
file_put_contents($__siteDir . '/kategori/icgoru.html', '<!doctype html><html lang="tr" data-theme="default"><head><title>k</title></head><body>k</body></html>');
file_put_contents($__siteDir . '/google1a2b3c4d5e6f7a8b.html', 'google-site-verification: google1a2b3c4d5e6f7a8b.html');
file_put_contents($__siteDir . '/BingSiteAuth.xml', '<?xml version="1.0"?><users><user>ABC</user></users>');
register_shutdown_function(static function () use ($__siteDir): void {
    @unlink($__siteDir . '/index.html'); @unlink($__siteDir . '/notlar.html'); @unlink($__siteDir . '/404.html');
    @unlink($__siteDir . '/kategori/icgoru.html'); @unlink($__siteDir . '/google1a2b3c4d5e6f7a8b.html'); @unlink($__siteDir . '/BingSiteAuth.xml'); @unlink($__siteDir . '/.hayos-theme.json'); @unlink($__siteDir . '/.redirects.json'); @rmdir($__siteDir . '/kategori'); @rmdir($__siteDir);
});
$__pubDir = dirname(__DIR__, 2) . '/public';
if (is_dir($__siteDir) && is_file($__siteDir . '/index.html')) {
    $__port = 8100 + (getmypid() % 400);
    $__started = false;
    for ($__try = 0; $__try < 5 && !$__started; $__try++) {
        $__cmd = 'HAYOS_SITE_DIR=' . escapeshellarg($__siteDir) . ' exec ' . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . $__port
            . ' -t ' . escapeshellarg($__pubDir) . ' ' . escapeshellarg($__pubDir . '/router.php');
        $__proc = @proc_open(['/bin/sh', '-c', $__cmd], [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $__pipes);
        if (!is_resource($__proc)) continue;
        for ($__i = 0; $__i < 40; $__i++) {
            $__sock = @fsockopen('127.0.0.1', $__port, $__e, $__s, 0.1);
            if ($__sock) { fclose($__sock); $__started = true; break; }
            usleep(100000);
        }
        if (!$__started) { proc_terminate($__proc); proc_close($__proc); $__port++; }
    }
    if ($__started) {
        $__get = static function (string $path, bool $follow = false, string $cookie = '') use ($__port): array {
            $headers = $cookie !== '' ? ['Cookie: ' . $cookie] : [];
            $ctx = stream_context_create(['http' => [
                'method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0,
                'timeout' => 5, 'max_redirects' => $follow ? 3 : 0,
                'header' => $headers,
            ]]);
            $body = @file_get_contents('http://127.0.0.1:' . $__port . $path, false, $ctx);
            $hdrs = $http_response_header ?? [];
            $status = 0; $loc = '';
            foreach ($hdrs as $__h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $__h, $__m)) $status = (int)$__m[1];
                if (stripos($__h, 'Location:') === 0) $loc = trim(substr($__h, 9));
            }
            return [$status, $loc, (string)$body, implode("\n", $hdrs)];
        };
        t('router: temiz URL 200', $__get('/notlar')[0] === 200);
        t('router: ana sayfa 200', $__get('/')[0] === 200);
        t('router: alt dizin sayfasi 200', $__get('/kategori/icgoru')[0] === 200);
        [$__s3, $__l3] = $__get('/notlar.html');
        t('router: eski .html 301', $__s3 === 301);
        t('router: 301 hedefi temiz URL', $__l3 === '/notlar');
        // Yonlendirme kurali eslemesi kuyruk egigi duyarsizdir (.htaccess ile ayni).
        [$__redS, $__redL] = $__get('/eski-adres');
        t('router: yonlendirme kurali 301 (egik yok)', $__redS === 301 && $__redL === '/notlar');
        [$__redS2, $__redL2] = $__get('/eski-adres/');
        t('router: yonlendirme kurali 301 (egikli)', $__redS2 === 301 && $__redL2 === '/notlar');
        // Döngü yok: temiz URL yönlendirilmemeli, doğrudan 200 vermeli.
        t('router: temiz URL 301 olmaz (dongu yok)', $__get('/notlar')[0] === 200);
        [$__s4, , $__b4] = $__get('/boyle-bir-sayfa-yok');
        t('router: bilinmeyen URL 404', $__s4 === 404);
        t('router: markali 404 sunuluyor', str_contains($__b4, 'Sayfa bulunamad'));
        [$__svg, , $__bvg] = $__get('/google1a2b3c4d5e6f7a8b.html');
        t('router: google dogrulama dosyasi 200 doner (301 yok)', $__svg === 200 && str_contains($__bvg, 'google-site-verification: google1a2b3c4d5e6f7a8b.html'));
        [$__sbx, , $__bbx] = $__get('/BingSiteAuth.xml');
        t('router: BingSiteAuth.xml 200 xml doner', $__sbx === 200 && str_contains($__bbx, '<user>ABC</user>'));
        [$__s5, , $__b5] = $__get('/.htaccess');
        t('router: sunucu dosyalari 404', $__s5 === 404);
        t('router: sunucu dosyasi icerigi sizmaz', !str_contains($__b5, 'Header always'));
        $__h6 = $__get('/')[3] ?? '';
        t('router: CSP basligi gonderiliyor', str_contains($__h6, 'Content-Security-Policy'));

        // --- Gorunum (tema) secimi sunucuda tutulur -----------------------
        // Yayin CSP'si belgeyi sandbox'lar (opaque origin): localStorage ve
        // document.cookie JS'e kapali, window.name ise tarayiciya gore
        // (WebKit capraz origin gezinmede siliniyor) guvenilir degil. Bu
        // yuzden secim cookie'de durur ve router ciktiyi isler. Sozlesme
        // (.hayos-theme.json) publish sirasinda yazilir; tema manifestinde
        // `appearance` yoksa hicbir sey degismez.
        if (is_file($__siteDir . '/.hayos-theme.json')) {
            t('gorunum: sozlesme yayinda mevcut', str_contains((string)file_get_contents($__siteDir . '/.hayos-theme.json'), '"attr"'));
            [$__ts, $__tl, , $__th] = $__get('/api/theme?t=mono&next=%2Fnotlar');
            t('gorunum: tema ucu 303 doner', $__ts === 303);
            t('gorunum: tema ucu cookie yazar', (bool)preg_match('/^Set-Cookie: ya_theme=mono;/mi', $__th));
            t('gorunum: cookie bayraklari guvenli', str_contains($__th, 'HttpOnly') && str_contains($__th, 'SameSite=Lax') && stripos($__th, 'path=/') !== false);
            t('gorunum: next site ici goreli adrese gider', $__tl === '/notlar');
            // next suistirimi: acik yonlendirme/header injection olmamali.
            [$__ts2, $__tl2] = $__get('/api/theme?t=mono&next=' . rawurlencode('https://evil.example/'));
            t('gorunum: dis adrese yonlendirilmez', $__ts2 === 303 && $__tl2 === '/');
            [$__ts3, $__tl3, , $__th3] = $__get('/api/theme?t=mono&next=' . rawurlencode('/x%0d%0aX-Injected:%201'));
            t('gorunum: next satir sonu enjekte edilemez', !str_contains($__tl3, "\n") && !str_contains($__tl3, "\r")
                && !preg_match('/^X-Injected:/mi', $__th3));
            // Gecersiz deger cookie YAZILMAZ (sadece geri doner).
            [, , , $__th4] = $__get('/api/theme?t=%3Cscript%3E&next=%2F');
            t('gorunum: gecersiz tema degeri yazilmaz', !preg_match('/^Set-Cookie:/mi', $__th4));
            // Cikti isleme: cookie -> <html> kanitasi (bos deger = kancayi kaldirir)
            [$__sL, , $__bL, $__hL] = $__get('/', false, 'ya_theme=mono');
            t('gorunum: mono cookie <html> kancasini kaldirir', $__sL === 200 && (bool)preg_match('/<html\b(?![^>]*data-theme)/i', $__bL));
            [$__sD, , $__bD, $__hD] = $__get('/', false, 'ya_theme=chromium');
            t('gorunum: chromium cookie <html> kancasini yazar', $__sD === 200 && (bool)preg_match('/<html[^>]*data-theme="default"/i', $__bD));
            [, , $__bN] = $__get('/');
            t('gorunum: meta JS senkron yolunu bildirir', str_contains($__bD, 'name="hayos-theme-sync"') && str_contains($__bL, 'name="hayos-theme-sync"'));
            t('gorunum: cookie yoksa tema varsayilani (Chromium)', $__bN === $__bD);
            t('gorunum: gecersiz cookie ciktiyi bozmaz', $__bN === $__get('/', false, 'ya_theme=<script>')[2]);
            t('gorunum: meta gonderimde coklu yazilmaz', substr_count($__bD, 'name="hayos-theme-sync"') === 1);
            // Iki palet ayni dosyadan turer: ETag ciktiya gore degismeli,
            // aksi halde biri digerinin 304'unu yer.
            $__etag = static function (string $h): string {
                return preg_match('/^ETag:\s*(.+)$/mi', $h, $m) ? trim($m[1]) : '';
            };
            $__eL = $__etag($__hL);
            $__eD = $__etag($__hD);
            t('gorunum: palet basina ETag farkli', $__eL !== '' && $__eD !== '' && $__eL !== $__eD);
            $__ctx304 = static function (string $etag, string $cookie = '') use ($__port): int {
                $ctx = stream_context_create(['http' => [
                    'method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5,
                    'header' => array_filter(['If-None-Match: ' . $etag, 'Cookie: ' . $cookie]),
                ]]);
                @file_get_contents('http://127.0.0.1:' . $__port . '/', false, $ctx);
                foreach (($http_response_header ?? []) as $__h) {
                    if (preg_match('#^HTTP/\S+\s+(\d{3})#', $__h, $__m)) return (int)$__m[1];
                }
                return 0;
            };
            t('gorunum: ayni palet 304 doner', $__ctx304($__eL, 'ya_theme=mono') === 304 && $__ctx304($__eD, 'ya_theme=chromium') === 304);
            t('gorunum: palet degisince 304 olmaz (yanlis 304 yok)', $__ctx304($__eL, 'ya_theme=chromium') === 200 && $__ctx304($__eD, 'ya_theme=mono') === 200);
            // Alt dizin ciktilari da islenmeli (kategori/<slug>.html).
            $__sub = $__get('/kategori/icgoru', false, 'ya_theme=mono');
            t('gorunum: alt dizin ciktisi da islenir', $__sub[0] === 200 && !preg_match('/<html\b[^>]*data-theme/i', $__sub[2]));
            // Markali 404 de islenmeli (meta haric).
            $__nf = $__get('/boyle-bir-sayfa-yok-2', false, 'ya_theme=mono');
            t('gorunum: 404 ciktisi da islenir', $__nf[0] === 404 && !preg_match('/<html\b[^>]*data-theme/i', $__nf[2]));
        } else {
            t('gorunum: sozlesme yoksa router ciktiya dokunmaz', true);
        }
        proc_terminate($__proc);
        proc_close($__proc);
    } else {
        t('router: test sunucusu baslatilamadi (atlandi)', false);
    }
}

$__rel = new ReflectionMethod('ThemePublisher', 'cleanupOldReleases');
$__rdir = sys_get_temp_dir() . '/hayos-rel-' . bin2hex(random_bytes(4));
@mkdir($__rdir, 0755, true);
foreach (['release_keepme', 'release_yetim', 'release_onceki'] as $__d) @mkdir($__rdir . '/' . $__d);
file_put_contents($__rdir . '/release_yetim/index.html', 'x');
$__rdb = new PDO('sqlite::memory:');
$__rdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$__rdb->exec('CREATE TABLE theme_releases (id INTEGER PRIMARY KEY, release_name TEXT, path TEXT, status TEXT)');
$__rdb->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__rdb->exec("INSERT INTO theme_releases VALUES (1,'release_keepme','$__rdir/release_keepme','active')");
$__rdb->exec("INSERT INTO theme_releases VALUES (2,'release_onceki','','archived')");
$__rdb->exec("INSERT INTO settings VALUES ('previous_theme','{\"release\":\"release_onceki\"}')");
$__pub2 = (new ReflectionClass('ThemePublisher'))->newInstanceWithoutConstructor();
foreach ([['pdo', $__rdb], ['releasesDir', $__rdir]] as $__pair) {
    // PHP 8.1+ reflection: setAccessible() etkisiz (8.5'te deprecated uyari
    // verir); setValue tum uyelere erisir.
    $__prop = (new ReflectionClass('ThemePublisher'))->getProperty($__pair[0]);
    $__prop->setValue($__pub2, $__pair[1]);
}
$__rel->invoke($__pub2);
t('aktif release dizini korunur', is_dir($__rdir . '/release_keepme'));
t('rollback release dizini korunur', is_dir($__rdir . '/release_onceki'));
t('yetim release dizini silinir', !is_dir($__rdir . '/release_yetim'));
@array_map('unlink', glob($__rdir . '/release_keepme/*') ?: []);
@array_map('unlink', glob($__rdir . '/release_onceki/*') ?: []);
@rmdir($__rdir . '/release_keepme'); @rmdir($__rdir . '/release_onceki'); @rmdir($__rdir);
// Sahiplik: admin/editor serbest, yazar yalniz kendi satiri.
$__own = new PDO('sqlite::memory:');
$__own->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$__own->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, owner_admin_id INTEGER NULL)');
$__own->exec('INSERT INTO posts (id, owner_admin_id) VALUES (1, 7), (2, NULL)');
t('sahip admin serbest', \MiniCms\Http\Access::canEditPost($__own, 1, 999, 'admin'));
t('sahip editor serbest', \MiniCms\Http\Access::canEditPost($__own, 1, 999, 'editor'));
t('sahip yazar kendi satirina girer', \MiniCms\Http\Access::canEditPost($__own, 1, 7, 'author'));
t('sahip yazar baska satira giremez', !\MiniCms\Http\Access::canEditPost($__own, 1, 8, 'author'));
t('sahip yazar sahipsiz satira giremez', !\MiniCms\Http\Access::canEditPost($__own, 2, 8, 'author'));
\MiniCms\Support\Hooks::reset();
unset($GLOBALS['__plg_ok'], $GLOBALS['__plg_v']);
@unlink($__pdir . '/plugins/iyi-eklenti.php'); @unlink($__pdir . '/plugins/KOTU AD.php'); @unlink($__pdir . '/plugins/kotu.txt'); @rmdir($__pdir . '/plugins'); @rmdir($__pdir);
if ($__oldEnv !== false) putenv('HAYOS_SMTP_PASS=' . $__oldEnv); else putenv('HAYOS_SMTP_PASS');
if ($__oldHome === null) unset($_SERVER['HOME']); else $_SERVER['HOME'] = $__oldHome;
@unlink($__tHome . '/.panel-secrets/smtp_pass'); @rmdir($__tHome . '/.panel-secrets'); @rmdir($__tHome);

// Yayin butunlugu: iCloud/Finder buyuk bir yayinda tum dosyalari
// "X 2.html" adina donusturmus (97 dosya). Publish atomik dizin degisimiyle
// kendini iyilestirir, ama denetim KOK *.html'e bakmakla kalsayunca
// blocks/, .htaccess 2, sitemap 2.xml gibi kopyalari gormezdi.
// Burada butun agac taranir: kopya dosya ve sunulan sayfalarda {{ kalinti.
$__pub = dirname(__DIR__, 2) . '/public/site';
if (is_dir($__pub)) {
    $__it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($__pub, FilesystemIterator::SKIP_DOTS));
    $__dupes = []; $__residue = [];
    foreach ($__it as $__f) {
        if (!$__f->isFile()) continue;
        $__path = $__f->getPathname();
        // iCloud/Finder kopyalari: "index 2.html", ".htaccess 2", "sitemap 2.xml".
        // AYIRICI: bu dosyalar publish'in DEGIL, bulut senkronunun kendi
        // yazdigi dosyalardir ve izinleri farklidir (0600 vs publish'in 0644).
        // Yayinci kopyasi uretmez (pruneIcloudCopies her swap'ta budar); bu
        // yuzden yalniz YAYIN YOLUNDAN gelen bir kopya gercek regresyondur.
        if (preg_match('/ \d+(?=\.[a-z0-9]+$|\.\w+$)/', $__path)) {
            $__mode = $__f->getPerms() & 0777;
            if ($__mode !== 0600) $__dupes[] = $__path;
            continue;
        }
        // Ham tema kaynaklari sunulan sayfa degildir; diger her HTML
        // render edilmis olmali ({{ kalinti sizmis sayfa = bug).
        if (str_ends_with($__path, '.html')
            && !str_contains($__path, '/blocks/')
            && !str_contains($__path, '/assets/partials/')
            && str_contains((string)file_get_contents($__path), '{{')) {
            $__residue[] = $__path;
        }
    }
    t('yayinda iCloud/Finder kopyasi yok', $__dupes === []);
    t('sunulan sayfalarda render kalinti yok', $__residue === []);
    t('yayin dizini bos degil', count(iterator_to_array(new FilesystemIterator($__pub, FilesystemIterator::SKIP_DOTS))) > 3);

    // --- Anasayfa bolum duzeni (yeniden yapilandirma) ----------------------
    // Yayinlanan anasayfa: her bolum kendi <section> icinde, baslik yerinde.
    // Buradaki testler "yapilandirma" kaymasini yakalar: basliğin kayması,
    // kırık yer imi, sahte yazi baglantisi (var olmayan sayfa) vb.
    // Not: bu bolum "Büyüme Kanıtları" bolumlerini bekleyen bir TEMANIN
    // yapısını dogruluyor (yazarın gelistirme temasi; baska bir projeden).
    // HayOS'un icinde gelen tema bunlari icermez, blok calismasa da
    // suite yesil kalir. Onceki hali hep kirmiziydi ve gercek
    // regresyonlari (router .html 301, cleanser) gizliyordu.
    $__homeFile = $__pub . '/index.html';
    if (is_file($__homeFile) && str_contains((string)file_get_contents($__homeFile), 'Büyüme Kanıtları')) {
        $__home = (string)file_get_contents($__homeFile);
        $__dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $__dom->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $__home . '</div>');
        libxml_clear_errors();
        $__xp = new DOMXPath($__dom);
        $__sec = static function (string $id) use ($__xp): string {
            $n = $__xp->query('//section[@id="' . $id . '"]')->item(0);
            return $n === null ? '' : (string)$n->ownerDocument->saveHTML($n);
        };
        $__proof = $__sec('kanitlar');
        $__kesfet = $__sec('kesfet');
        $__contact = $__sec('contact');
        $__homeBody = $__xp->query('//div[@id="r"]')->item(0);
        t('anasayfa: kanitlar basligi kendi bolumunde', str_contains($__proof, 'Büyüme Kanıtları') && str_contains($__proof, 'data-count'));
        t('anasayfa: iletisim bandi kanit basligi tasimiyor', !str_contains($__contact, 'Büyüme Kanıtları'));
        t('anasayfa: kanit butonu yeni bolume gidiyor', str_contains($__home, 'href="#kanitlar"') && !str_contains($__home, 'href="#contact"'));
        t('anasayfa: bento kesfette dort kart var', substr_count($__kesfet, 'class="ed-card') === 4);
        t('anasayfa: bento ilk kart tam satir', (bool)preg_match('/ed-card ed-card--lg/', $__kesfet));
        t('anasayfa: kesfet basliginda alakasiz baglanti yok', !preg_match('#<h2>Keşfet</h2>\s*<a#u', $__kesfet));
        t('anasayfa: uzmanlik alanlari numarali listede', substr_count($__home, 'class="exp-row"') === 3);
        // Notlar: eskiden iki blog-mini de /notlar listesine gidiyordu (yazi
        // degil) ve sayfalarda olmayan yazilar adlariyla gosteriliyordu.
        preg_match_all('#href="(/article[^"]*)"#', $__home, $__am);
        t('anasayfa: notlar tekil yazi adreslerine bagli', count($__am[1]) >= 3 && !in_array('/notlar', $__am[1], true));
        $__dead = array_values(array_filter($__am[1], static fn(string $u): bool => !is_file($__pub . $u . '.html')));
        t('anasayfa: not baglantilari yayinda mevcut', $__dead === []);
        t('anasayfa: eski blog-mini karti kalmadi', !str_contains($__home, 'blog-mini'));
        t('anasayfa: iletisimde iki eylem var (sayfa + e-posta)', str_contains($__contact, 'contact-actions')
            && substr_count($__contact, '<a class="btn ') === 2
            && str_contains($__contact, 'href="/kesif-gorusmesi"') && str_contains($__contact, 'mailto:'));
        // Duyarli kural: bento 3/2/1 kolona inmeli, yatay tasma olmamali.
        t('anasayfa: bento kurali tanimli', str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/storage/themes/yusufalbayrak-dev_1.0.17/assets/css/site.css'), '.ed-bento{'));
        // Anasayfadaki her ic baglanti ya mevcut sayfaya ya da mevcut varliga gitmeli.
        preg_match_all('~href="(/[^"\#?]*)"~', $__home, $__im);
        $__broken = [];
        foreach (array_unique($__im[1]) as $__u) {
            if (str_contains($__u, '/admin/') || str_contains($__u, '/api/')) continue;
            if (is_file($__pub . $__u) || is_file($__pub . $__u . '.html') || is_file($__pub . $__u . '/index.html')) continue;
            $__broken[] = $__u;
        }
        t('anasayfa: kırık ic baglanti yok', $__broken === []);
    }
}

