<?php
/**
 * ThemePublisher - Atomik statik site yayinlama (Faz 8).
 *
 * Lifecycle: installed -> validating -> ready -> building -> active
 * Hata: validating/building -> failed. Eski aktif tema, yeni surum tamamen
 * dogrulanana kadar active kalir.
 *
 * Akis:
 * 1. publish(slug, version): hedef tema acik parametre (aktif tema degil).
 * 2. Yayin kilidi (storage/releases/.publish.lock, non-blocking flock).
 * 3. Gecici klasorde build + HTML/asset dogrulama.
 * 4. Eski release bilgisi switch ONCESI kaydedilir (previous_theme).
 * 5. Dosya sistemi switch atomik (public/ tek canonical document root).
 * 6. DB active durumu ancak basarili switch SONRASI guncellenir.
 * 7. DB guncelleme basarisiz olursa dosya sistemi eski release'e doner.
 * 8. En az 3 saglam release saklanir; basarisiz release otomatik temizlenir.
 */
declare(strict_types=1);

// Temiz gövde yardımcıları CLI/önizleme kodlarında da hazır olsun:
// bootstrap.php olmadan htmlspecialchars fallback'i gövdeyi sessizce escape ederdi.
if (!function_exists('clean_body')) {
    $__hayosContent = dirname(__DIR__, 2) . '/app/Support/Content.php';
    if (is_file($__hayosContent)) require_once $__hayosContent;
    unset($__hayosContent);
}

// Menü önbelleği tek kaynağı: menu_cache_file() (MINICMS_STORAGE'a saygılı).
// previewMenu() statik ve publish() dışından da çağrılabilir; bu yüzden burada
// yüklenir, fonksiyon varken publish() içindeki require_once zararsızdır.
require_once __DIR__ . '/menu-cache.php';
// Sema, SEO kapisi ve yonlendirme tek kaynaktan: HayOS'un "yonetilen site
// kusursuz dogar" altyapisinin uclu omurgasi (bkz. HayOS SEO/GEO plani).
require_once __DIR__ . '/SchemaService.php';
require_once __DIR__ . '/SeoGate.php';
require_once __DIR__ . '/RedirectService.php';
require_once __DIR__ . '/PostsArchive.php';
require_once __DIR__ . '/SitemapService.php';
require_once __DIR__ . '/PerfGate.php';
require_once __DIR__ . '/ImageHelper.php';
require_once __DIR__ . '/FontPipeline.php';
require_once __DIR__ . '/CssPipeline.php';
require_once __DIR__ . '/IconSpritePipeline.php';
require_once __DIR__ . '/InternalLinks.php';
require_once __DIR__ . '/SeoTitle.php';
require_once __DIR__ . '/SeoDescription.php';
require_once __DIR__ . '/ArchiveLinks.php';
require_once __DIR__ . '/IndexPolicy.php';
require_once __DIR__ . '/LinkChecker.php';
require_once __DIR__ . '/RobotsPolicy.php';
require_once __DIR__ . '/GeoAssets.php';
require_once __DIR__ . '/IndexNow.php';
require_once __DIR__ . '/VerificationFiles.php';

require_once __DIR__ . '/ThemePublisher/SupportTrait.php';
require_once __DIR__ . '/ThemePublisher/PublishTrait.php';
require_once __DIR__ . '/ThemePublisher/ContentTrait.php';
require_once __DIR__ . '/ThemePublisher/AssetsTrait.php';
require_once __DIR__ . '/ThemePublisher/SiteTrait.php';
require_once __DIR__ . '/ThemePublisher/RenderTrait.php';
require_once __DIR__ . '/ThemePublisher/SeoFilesTrait.php';
require_once __DIR__ . '/ThemePublisher/LifecycleTrait.php';
class ThemePublisher
{
    use ThemePublisherSupportTrait;
    use ThemePublisherPublishTrait;
    use ThemePublisherContentTrait;
    use ThemePublisherAssetsTrait;
    use ThemePublisherSiteTrait;
    use ThemePublisherRenderTrait;
    use ThemePublisherSeoFilesTrait;
    use ThemePublisherLifecycleTrait;

    private PDO $pdo;
    private string $publicDir;
    private string $releasesDir;
    private ThemeRenderer $renderer;
    private ThemeRepository $repo;
    private int $maxReleases = 3;
    /**
     * Yazi listesi varsayilan cikti dosyasi (`posts_page_slug` bos ve baslik
     * bosken). Guncel yol `postsFile()` ile cozulur; eski temalar '/notlar'
     * baglantisi kullanabilir, yayin eski yolu yeni slug'a 301'ler.
     */
    private const POSTS_FILE = 'notlar.html';
    /** @var array<string,mixed> */
    private array $config;
    /** Render sirasinda gorsel varyanti cozumleme icin aktif yollar. */
    private string $renderReleasePath = '';
    private string $renderThemePath = '';
    /** @var array<string,string>|null govde gorseli baslik eslemesi (tembel) */
    private ?array $captionMap = null;
    private bool $captionMapLoaded = false;
    /** @var array<string,string>|null site ayarlari onbellegi (tembel) */
    private ?array $settingsCache = null;

    /** Sitemap icin maksimum URL siniri (performans). */
    private const SITEMAP_MAX_URLS = 50000;

    public function __construct(
        PDO $pdo,
        string $publicDir,
        string $releasesDir,
        ThemeRenderer $renderer,
        ThemeRepository $repo,
        array $config = []
    ) {
        $this->pdo = $pdo;
        $this->publicDir = rtrim($publicDir, '/');
        $this->releasesDir = rtrim($releasesDir, '/');
        $this->renderer = $renderer;
        $this->repo = $repo;
        $this->config = $config;
    }

}

if (!function_exists('tr_date_faz8')) {
    function tr_date_faz8(?string $iso): string
    {
        if (!$iso) return '';
        $d = substr($iso, 0, 10);
        $p = explode('-', $d);
        if (count($p) !== 3) return '';
        $ay = ['', 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        return ltrim($p[2], '0') . ' ' . ($ay[(int)$p[1]] ?? '') . ' ' . $p[0];
    }
}