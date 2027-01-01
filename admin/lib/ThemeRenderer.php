<?php
/**
 * ThemeRenderer - Canonical sablon motoru (Faz 6).
 * Regex motoru kaldirildi; tum render MiniCms\Theme\MustacheLite uzerinden.
 * - Degiskenler varsayilan escape; raw yalnizca sanitize edilmis alanlarda.
 * - Sablon PHP/keyfi fonksiyon calistiramaz.
 * - Sablon yolu tema koku disina cikamaz (realpath kontrolu).
 * - Taslak katmani: verilen yol->icerik eslemesi diskteki dosyayı gecer.
 *   Tema editoru kaydedilmemis degisiklikleri bu katmanla onizler; motor
 *   ve veri hatti degismez, yalnizca dosya kaynagi onceliklenir.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Theme/MustacheLite.php';
require_once __DIR__ . '/ThemeValidator.php';

use MiniCms\Theme\MustacheLite;

class ThemeRenderer
{
    private array $data = [];
    private string $themePath = '';
    private bool $phpEnabled = false;
    private string $engine = 'mustache';
    private MustacheLite $mustacheEngine;
    /** @var array<string,string> tema-relative yol => taslak icerik */
    private array $overrides = [];
    /** @var array<string,string>|null partial adi => icerik (tembel, tema diski + taslak) */
    private ?array $partialsCache = null;

    public function __construct(string $themePath, ?ThemeValidator $validator = null, array $overrides = [])
    {
        $this->themePath = rtrim($themePath, '/');
        unset($validator);
        $this->mustacheEngine = new MustacheLite(array_merge(
            ThemeValidator::ALLOWED_RAW_VARS,
            ['page.body', 'page.faq', 'page.faq_html', 'page.cta.title_html', 'page.intro']
        ));
        $this->setOverrides($overrides);
    }

    /**
     * Taslak katmanini degistir. Anahtarlar tema-relative yol olmalidir;
     * yol dogrulamasi resolve() icinde yapilir, bu yuzden kotu anahtar
     * dosya okunmadan once reddedilir.
     *
     * @param array<string,string> $overrides
     */
    public function setOverrides(array $overrides): void
    {
        $clean = [];
        foreach ($overrides as $path => $content) {
            $path = ltrim(str_replace('\\', '/', (string)$path), '/');
            if ($path === '' || !is_string($content)) continue;
            $clean[$path] = $content;
        }
        $this->overrides = $clean;
        $this->partialsCache = null;
    }

    /**
     * Tema partial'lari: partials/ altindaki tum .html dosyalari (ad: 'partials/' ve '.html' atilmis)
     * + taslak katmanindaki partials/ kayitlari (diski ezer).
     * @return array<string,string>
     */
    private function partials(): array
    {
        if ($this->partialsCache !== null) return $this->partialsCache;
        $map = [];
        $dir = $this->themePath . '/partials';
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                $name = MustacheLite::normalizePartialName($rel);
                if ($name === '') continue;
                $content = @file_get_contents($file->getPathname());
                if (is_string($content)) $map[$name] = $content;
            }
        }
        foreach ($this->overrides as $path => $content) {
            if (!str_starts_with($path, 'partials/') || !str_ends_with(strtolower($path), '.html')) continue;
            $name = MustacheLite::normalizePartialName(substr($path, strlen('partials/')));
            if ($name !== '') $map[$name] = $content;
        }
        return $this->partialsCache = $map;
    }

    /** @return array<string,string> */
    public function overrides(): array
    {
        return $this->overrides;
    }

    public function themePath(): string
    {
        return $this->themePath;
    }

    /** Şablon motoru (Faz 2): mustache | raw | php */
    public function setEngine(string $engine): void
    {
        if (!in_array($engine, ThemeValidator::ALLOWED_ENGINES, true)) {
            throw new \InvalidArgumentException('Invalid engine: ' . $engine);
        }
        $this->engine = $engine;
    }

    public function setData(array $data): void
    {
        $this->data = $data;
    }

    /** Tema PHP'si yurutulsun mu (manifest php_enabled + global izin). */
    public function setPhpEnabled(bool $enabled): void
    {
        $this->phpEnabled = $enabled;
    }

    public function render(string $templateName): string
    {
        $content = $this->source($templateName, true);

        return match ($this->engine) {
            'raw' => $content,
            'php' => $this->evaluatePhp($content),
            default => $this->mustacheEngine->render($content, $this->data, $this->partials()),
        };
    }

    public function renderString(string $template): string
    {
        return match ($this->engine) {
            'raw' => $template,
            'php' => $this->evaluatePhp($template),
            default => $this->mustacheEngine->render($template, $this->data, $this->partials()),
        };
    }

    /**
     * Blok render (Faz 1 + Faz 2): motoruna göre render et.
     */
    public function renderBlock(string $blockPath): string
    {
        // Blok yoksa sessizce bos duser (populateBlocks) yolu korunur; taslak
        // katmani sayesinde editorde henuz kaydedilmemis blok da render edilir.
        try {
            $content = $this->source($blockPath, false);
        } catch (RuntimeException $e) {
            return '';
        }

        return match ($this->engine) {
            'raw' => $content,
            'php' => $this->evaluatePhp($content),
            default => $this->mustacheEngine->render($content, $this->data, $this->partials()),
        };
    }

    /**
     * Blok render (Faz 1): birden fazla bloğu birleştir.
     * @param list<string> $blockPaths
     * @return string
     */
    public function renderBlocks(array $blockPaths): string
    {
        $out = '';
        foreach ($blockPaths as $path) {
            $out .= $this->renderBlock($path);
        }
        return $out;
    }

    /**
     * Sablon ici PHP bloklarini yurutur (guvenilir tema + global izin).
     * Kapsam: $data (site/page/posts/...), $themePath, $asset() yardimcisi.
     * include/require tema kokune gore cozulur (gecici chdir).
     */
    public function evaluatePhp(string $template): string
    {
        // Kill anahtari: PHP motoru yalnizca manifest php_enabled + global
        // izin (theme_php) acikken calisir. setPhpEnabled(false) iken sunucu
        // tarafli degerlendirme YAPILMAZ; aksi halde bayrak olumsuz olur.
        if (!$this->phpEnabled) {
            throw new RuntimeException('Theme PHP execution is disabled');
        }
        if (!preg_match('/<\?(php|=)/i', $template)) return $template;
        $data = $this->data;
        $themePath = $this->themePath;
        $asset = static fn(string $p): string => 'assets/' . ltrim($p, '/');
        $prev = getcwd();
        @chdir($themePath);
        try {
            ob_start();
            $runner = static function () use ($template, $data, $themePath, $asset): void {
                eval('?>' . $template);
            };
            $runner();
            $out = (string)ob_get_clean();
        } catch (Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            throw new RuntimeException('Template PHP error: ' . $e->getMessage());
        } finally {
            if (is_string($prev)) @chdir($prev);
        }
        return $out;
    }

    /** Onizleme/canli-cerceve icin ornek veri (AI sablonlarinda $data kapsami). */
    public static function sampleData(): array
    {
        $domain = 'https://ornek.com';
        $posts = [];
        for ($i = 1; $i <= 2; $i++) {
            $posts[] = [
                'id' => $i, 'slug' => 'ornek-yazi-' . $i, 'title' => 'Sample Post ' . $i,
                'descr' => 'Sample description ' . $i, 'description' => 'Sample description ' . $i,
                'summary' => 'Sample summary ' . $i, 'category' => $i === 1 ? 'Reklam' : 'SEO',
                'cover_image' => '', 'cover_alt' => '', 'url' => $domain . '/ornek-yazi-' . $i . '.html',
                'body' => '<p>Sample body ' . $i . '</p>', 'body_html' => '<p>Sample body ' . $i . '</p>',
                'faq' => [], 'faq_html' => '',
                'json_ld' => '{"@context":"https://schema.org","@type":"BlogPosting","headline":"Sample Post ' . $i . '"}',
                'published_at' => date('Y-m-d H:i:s', strtotime('-' . $i . ' days')),
                'published_at_formatted' => date('d M Y', strtotime('-' . $i . ' days')),
                'reading_minutes' => 3 + $i, 'reading_min' => 3 + $i, 'is_first' => ($i === 1),
            ];
        }
        $brand = [
            'site_name' => 'Preview Site', 'site_desc' => 'Sample content for the theme preview',
            'author_name' => 'Sample Author', 'author_bio' => 'This is a preview biography.',
            'author_avatar' => '', 'logo' => '', 'favicon' => '', 'theme_color' => '#6c5cff',
            'email' => '', 'phone' => '', 'location' => '',
            'social_x' => '', 'social_linkedin' => '', 'social_instagram' => '',
        ];
        return [
            'site' => array_merge(
                ['name' => $brand['site_name'], 'domain' => $domain, 'language' => 'tr', 'description' => $brand['site_desc'], 'posts_path' => '/notlar', 'posts_url' => $domain . '/notlar'],
                $brand,
                ['author' => ['name' => $brand['author_name'], 'bio' => $brand['author_bio'], 'avatar' => $brand['author_avatar']]],
                ['ga_id' => '', 'social' => ['x' => '', 'linkedin' => '', 'instagram' => '']]
            ),
            'page' => ['title' => $brand['site_name'], 'description' => $brand['site_desc'], 'canonical' => $domain . '/', 'language' => 'tr'],
            'post' => $posts[0],
            'posts' => $posts,
            'categories' => ['Reklam', 'SEO'],
            'navigation' => [
                ['label' => 'Ana Sayfa', 'url' => $domain . '/index.html', 'is_active' => true],
                ['label' => 'Notlar', 'url' => $domain . '/notlar', 'is_active' => false],
            ],
            'related_posts' => [$posts[1]],
            'has_related_posts' => true,
            'translations' => [],
            'assets' => ['css' => 'assets/css/style.css', 'js' => 'assets/js/main.js'],
            'brand' => $brand,
        ];
    }

    /**
     * Sablon govdesi: taslak katmani varsa o, yoksa disk. Yol her iki
     * durumda da tema kokune haps olmak zorundadir.
     *
     * @param bool $mustExist true ise eksik dosya RuntimeException firlatir
     */
    private function source(string $name, bool $mustExist): string
    {
        $this->assertSafeName($name);
        $key = ltrim(str_replace('\\', '/', $name), '/');
        if (array_key_exists($key, $this->overrides)) return $this->overrides[$key];

        $full = $this->resolve($name);
        $content = file_get_contents($full);
        if ($content === false) {
            if ($mustExist) throw new RuntimeException("Template could not be read: $name");
            return '';
        }
        return $content;
    }

    /** Yalnizca ad sekli dogrular (tema kokunden cikmayi engeller). */
    private function assertSafeName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0")) {
            throw new RuntimeException('Invalid template name');
        }
        $base = realpath($this->themePath);
        if ($base === false) throw new RuntimeException('Theme folder missing');
        $full = $base . '/' . ltrim(str_replace('\\', '/', $name), '/');
        $real = realpath($full);
        // Dosya henuz uretilmemisse dirname uzerinden kok kontrolu.
        // NOT: ham önek eşleşmesi yetmez (mytheme-evil, mytheme ile başlar);
        // ayraç-sınırlı karşılaştırma gerekir.
        $check = $real ?: realpath(dirname($full));
        if ($check === false || ($check !== $base && !str_starts_with($check, $base . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException("Template cannot escape the theme: $name");
        }
    }

    private function resolve(string $name): string
    {
        $this->assertSafeName($name);
        $base = (string)realpath($this->themePath);
        $full = $base . '/' . ltrim(str_replace('\\', '/', $name), '/');
        if (!is_file($full)) {
            throw new RuntimeException("Template file not found: $name");
        }
        return $full;
    }
}
