<?php
/**
 * ThemeValidator - Tema paketi dogrulama (guvenilmeyen girdi).
 *
 * Guven modeli: tema dosyalari guvenilmeyen girdi kabul edilir.
 * - PHP/sunucu kodu ve yapilandirma dosyalari kesinlikle reddedilir.
 * - Bilinmeyen uzantilar uyari degil, kesin ret alir.
 * - SVG v1'de reddedilir (sanitize kutuphanesi yok).
 * - Ayni-origin keyfi tema JS'i guvenli kabul edilmez: varsayilan
 *   scripts_enabled=false modunda pakette .js OLAMAZ, sablonlarda <script>
 *   YASAKTIR (yalnizca <script type="application/ld+json"> JSON-LD serbest).
 *   scripts_enabled=true yalnızca admin ve site farklı hostlardaysa kabul
 *   edilir; canlı sitede script-src 'self' uygulanır, önizlemede JS kapalıdır.
 * - JS statik taramasi "tam guvenlik garantisi" degildir; derinlik savunmasidir.
 * - Dogrulama bitmeden kalici alana/DB'ye yazilmaz.
 */
declare(strict_types=1);

require_once __DIR__ . '/ContrastChecker.php';
require_once dirname(__DIR__, 2) . '/app/Theme/MustacheLite.php';

require_once __DIR__ . '/ThemeValidator/ArchiveTrait.php';
require_once __DIR__ . '/ThemeValidator/ManifestTrait.php';
require_once __DIR__ . '/ThemeValidator/ScanTrait.php';
require_once __DIR__ . '/ThemeValidator/VendorTrait.php';
require_once __DIR__ . '/ThemeValidator/PathTrait.php';
class ThemeValidator
{
    use ThemeValidatorArchiveTrait;
    use ThemeValidatorManifestTrait;
    use ThemeValidatorScanTrait;
    use ThemeValidatorVendorTrait;
    use ThemeValidatorPathTrait;

    // Sıkıştırılmış ZIP üst sınırı + açılmış toplam + tek dosya + adet + oran.
    const MAX_ZIP_BYTES = 10 * 1024 * 1024;       // 10 MB sıkıştırılmış
    const MAX_TOTAL_SIZE = 50 * 1024 * 1024;      // 50 MB açılmış toplam
    const MAX_FILE_SIZE = 10 * 1024 * 1024;       // 10 MB tek dosya
    const MAX_FILE_COUNT = 500;
    const MAX_RATIO = 100;                        // sıkıştırma oranı (zip bomb)
    const SUPPORTED_SCHEMA_VERSIONS = [1];

    const ALLOWED_EXTENSIONS = [
        'html', 'css', 'js', 'json', 'php',
        'xml', 'txt',
        'png', 'jpg', 'jpeg', 'webp', 'gif', 'ico',
        'woff', 'woff2',
    ];

    // Sunucu kodu uzantilari: preScan'den gecer, manifest php_enabled
    // yoksa upload reddedilir; varsa guven taramasindan gecer (Faz 2).
    // Guven modeli WordPress siniri: temayi yukleyen admin'e guvenilir.
    const PHP_EXTENSIONS = ['php', 'php3', 'php4', 'php5', 'phtml', 'phar'];

    const FORBIDDEN_EXTENSIONS = [
        'cgi', 'pl', 'py', 'pyc', 'pyo',
        'sh', 'bash', 'zsh', 'ksh', 'exe', 'dll', 'so', 'dylib', 'bin', 'elf', 'o', 'a',
        'htaccess', 'htpasswd', 'user.ini', 'env',
    ];

    const FORBIDDEN_BASENAMES = [
        '.htaccess', '.htpasswd', '.user.ini', '.env', 'nginx.conf', 'httpd.conf',
        '.gitignore', '.gitattributes', 'composer.json', 'composer.lock', 'package.json',
        'dockerfile', 'docker-compose.yml', 'makefile',
    ];

    const REQUIRED_TEMPLATES = ['home', 'posts', 'post', 'not_found'];
    const REQUIRED_FILES = ['theme.json', 'index.html', 'posts.html', 'post.html', '404.html'];

    // Blok rolleri: AI temalarında tekrar eden bölümler.
    const BLOCK_ROLES = ['header', 'hero', 'features', 'content', 'cta', 'testimonials', 'contact', 'footer'];

    // Dosya adından blok rolü tahmini (otomatik algılama).
    const BLOCK_FILE_PATTERNS = [
        'header' => '/^header(\.|_|-)/i',
        'hero' => '/^hero(\.|_|-)|^banner(\.|_|-)|^main(\.|_|-)/i',
        'features' => '/^features(\.|_|-)|^services(\.|_|-)|^grid(\.|_|-)/i',
        'content' => '/^content(\.|_|-)|^about(\.|_|-)/i',
        'cta' => '/^cta(\.|_|-)|^call-?to-?action(\.|_|-)/i',
        'testimonials' => '/^testimonials(\.|_|-)|^reviews(\.|_|-)/i',
        'contact' => '/^contact(\.|_|-)|^form(\.|_|-)/i',
        'footer' => '/^footer(\.|_|-)/i',
    ];

    /**
     * Şablon motoru (Faz 2): mustache | raw | php
     * - mustache: varsayılan, MustacheLite ile render
     * - raw: saf HTML, render yapılmadan olduğu gibi yayınlanır (CSS/JS/asset referansları otomatik düzeltilir)
     * - php: saf PHP, sunucuda yürütülür (php_enabled zorunlu)
     */
    const ALLOWED_ENGINES = ['mustache', 'raw', 'php'];

    // Beyaz liste: raw HTML izin verilen alanlar (CMS tarafindan sanitize edilmis).
    const ALLOWED_RAW_VARS = [
        'post.body',
        'post.body_html',
        'post.faq',
        'post.faq_html',
        'post.json_ld',
        'page.body',
        'page.faq',
        'page.faq_html',
        'page.intro',
        // Yayincinin urettigi, guvenli schema.org grafigi (ThemePublisher::pageJsonLd).
        // Kullanici govdesinden degil; ham JSON string seri. Yazi tarafi
        // 'post.json_ld' ile ayni sozlesmeyi paylasir.
        'page.json_ld',
        'blocks.header',
        'blocks.hero',
        'blocks.features',
        'blocks.content',
        'blocks.cta',
        'blocks.testimonials',
        'blocks.contact',
        'blocks.footer',
    ];

    // Bilinmeyen kritik alanlar reddedilir (sessiz gecis yok): manifest sozlesmesi
    // docs/THEMES.md ile birebir; kod disi alan paketi durdurur.
    const ALLOWED_MANIFEST_KEYS = [
        'schema_version', 'name', 'slug', 'version', 'author', 'description',
        'templates', 'blocks', 'assets', 'engine', 'scripts_enabled', 'php_enabled', 'preview_image',
        'supports', 'appearance',
    ];

    // Panelin otomatik eslemede kullandigi modul anahtarlari (config/modules.php
    // + modules_list.php ile birebir). Tema `supports` bu kumeden secer;
    // bilinmeyen deger sessizce gecmez, upload'i durdurur.
    const ALLOWED_SUPPORTS = ['home', 'pages', 'posts', 'categories'];

    // Izinli harici hostlar: Google Fonts (validator + yayin CSP allowlist'i).
    const FONT_HOSTS = ['fonts.googleapis.com', 'fonts.gstatic.com'];

    // Uzak dosya yerellestirme (auto-vendor) sinirlari.
    const VENDOR_MAX_BYTES = 2 * 1024 * 1024;   // tek dosya 2 MB
    const VENDOR_MAX_TOTAL = 10 * 1024 * 1024;  // toplam 10 MB
    const VENDOR_TIMEOUT = 10;                  // saniye
    const VENDOR_MAX_REDIRECTS = 3;

    private array $errors = [];
    private array $warnings = [];
    private string $extractPath = '';
    // Editor kayitlarinda (scanContent) uzak referanslar serttir; upload
    // dogrulamasinda vendor gecisi karar verir.
    private bool $strictExternal = true;
    /** Site kendi alan adi (ornegin "https://ibayboya.com"). Bossa muafiyet yok. */
    public string $siteDomain = '';
    // Ayni URL icin tekrar uyari/indir yok.
    private array $seenRemote = [];
    private array $vendored = [];
    private array $vendoredAssets = [];
    private int $vendoredBytes = 0;
    private int $vendorCounter = 0;
    private string $originalName = '';

    // Komut/RCE, islem kontrolu, dis baglanti ve dosya mute bitleri: kara liste.
    // Tema betiginin sunucuya erisimi olmamali; kontrol/sanal alan yok.
    const PHP_DANGEROUS = ['exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'proc_close', 'proc_get_status', 'proc_terminate', 'pcntl_exec', 'pcntl_fork', 'pcntl_alarm', 'eval', 'assert', 'create_function', 'dl', 'expect_popen', 'ssh2_exec', 'mail', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'stream_socket_accept', 'socket_create', 'socket_connect', 'socket_write', 'socket_send', 'socket_bind', 'socket_listen', 'file_put_contents', 'unlink', 'rmdir', 'rename', 'link', 'symlink', 'mkdir', 'touch', 'copy'];
    // Bilgi/aciklama sezdirme + ortam kurcalama: uyari. PHP_DANGEROUS icinde
    // olmayanlar da burada; move_uploaded_file gorsel okuyan temalari etki-
    // lemek yerine uyarir (upload yolu theme.php islemez, gorsel akista user kontrollu).
    const PHP_SUSPICIOUS = ['phpinfo', 'base64_decode', 'gzinflate', 'str_rot13', 'curl_init', 'curl_exec', 'get_headers', 'get_meta_tags', 'putenv', 'getenv', 'ini_set', 'ini_alter', 'set_time_limit', 'chmod', 'chown', 'header', 'setcookie', 'extract', 'parse_str', 'tempnam', 'tmpfile', 'fopen', 'fwrite', 'file_get_contents', 'readfile', 'highlight_file', 'show_source', 'php_uname', 'phpversion', 'disk_free_space', 'disk_total_space'];

}