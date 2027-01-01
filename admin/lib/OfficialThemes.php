<?php
declare(strict_types=1);

require_once __DIR__ . '/ThemeValidator.php';
require_once __DIR__ . '/ThemeRepository.php';
require_once __DIR__ . '/ThemeMediaSync.php';
require_once __DIR__ . '/ThemeRenderer.php';

/**
 * Resmi HayOS tema galerisi: depoyla gelen baslangic temalari, tasarim tokenlari
 * (renk/olcek) ve tek tik kurulum. Resmi olmayan klasorler galeriye girmez.
 */
final class OfficialThemes
{
    /** Yayin paketine dahil resmi temalar (MIT lisansli modern acik kaynak temalar). */
    public const OFFICIAL = [
        'devtools', 'cocoon', 'astrowind',
        'pulse', 'sprout', 'ember-olive', 'meridian', 'volt', 'wildcard',
        'iris', 'shift', 'amelia-james', 'mara-lind', 'celestial', 'lawgroup',
        'saasai', 'saasydark', 'brickproperty', 'bistro', 'nutrio', 'jrdev',
        'project-africa', 'chatorigin',
    ];

    private const META = [
        'devtools' => [
            'title' => 'DevTools',
            'categories' => ['SaaS', 'Geliştirici'],
            'tags' => ['Modern', 'Kod odaklı'],
            'appearance' => 'light',
            'accent' => 'Monokrom, kod odaklı modern SaaS düzeni',
        ],
        'cocoon' => [
            'title' => 'Cocoon',
            'categories' => ['Yapay Zekâ', 'Danışmanlık'],
            'tags' => ['Animasyonlu', 'Geist'],
            'appearance' => 'dark',
            'accent' => 'Derin siyah, animasyonlu gradyan ve Geist fontu',
        ],
        'astrowind' => [
            'title' => 'AstroWind',
            'categories' => ['SaaS', 'Kurumsal'],
            'tags' => ['Koyu/Açık', 'Tailwind'],
            'appearance' => 'mixed',
            'accent' => 'Canlı mavi vurgu, zengin bölümler ve dark mode',
        ],
        'pulse' => [
            'title' => 'Pulse',
            'categories' => ['SaaS', 'Analitik'],
            'tags' => ['Dashboard', 'Karanlık'],
            'appearance' => 'dark',
            'accent' => 'Mor-cyan gradyan, dashboard görselli hero',
        ],
        'sprout' => [
            'title' => 'Sprout',
            'categories' => ['Mobil Uygulama'],
            'tags' => ['Parlak', 'Telefon mockup'],
            'appearance' => 'light',
            'accent' => 'Sıcak turuncu, CSS telefon mockup’ları',
        ],
        'ember-olive' => [
            'title' => 'Ember & Olive',
            'categories' => ['Restoran', 'Kafe'],
            'tags' => ['Menü', 'Rezervasyon'],
            'appearance' => 'light',
            'accent' => 'Kiremit tonları, menü ve rezervasyon',
        ],
        'meridian' => [
            'title' => 'Meridian',
            'categories' => ['Kurumsal', 'Danışmanlık'],
            'tags' => ['Veri panolu', 'Lacivert'],
            'appearance' => 'light',
            'accent' => 'Lacivert, veri panolu kurumsal düzen',
        ],
        'volt' => [
            'title' => 'Volt',
            'categories' => ['Spor', 'Fitness'],
            'tags' => ['Neon', 'BMI'],
            'appearance' => 'dark',
            'accent' => 'Neon yeşil, enerjik gym tasarımı',
        ],
        'wildcard' => [
            'title' => 'Wildcard',
            'categories' => ['Ajans', 'Kreatif'],
            'tags' => ['Büyük tipografi', 'Kırmızı'],
            'appearance' => 'light',
            'accent' => 'Büyük tipografi, kırmızı-turuncu vurgu',
        ],
        'iris' => [
            'title' => 'Iris',
            'categories' => ['Blog', 'Kişisel'],
            'tags' => ['Editoryal', 'Sıcak ton'],
            'appearance' => 'mixed',
            'accent' => 'Sıcak toprak tonları, dergi ritmi',
        ],
        'shift' => [
            'title' => 'SHIFT/26',
            'categories' => ['Etkinlik', 'Konferans'],
            'tags' => ['Program', 'Bilet'],
            'appearance' => 'dark',
            'accent' => 'Mor neon, etkinlik programı düzeni',
        ],
        'amelia-james' => [
            'title' => 'Amelia & James',
            'categories' => ['Düğün', 'Etkinlik'],
            'tags' => ['Zarif', 'RSVP'],
            'appearance' => 'light',
            'accent' => 'Adaçayı yeşili, romantik tipografi',
        ],
        'mara-lind' => [
            'title' => 'Mara Lind',
            'categories' => ['Portfolyo', 'Tasarım'],
            'tags' => ['İllüstrasyon', 'Editoryal'],
            'appearance' => 'light',
            'accent' => 'Sıcak turuncu, editoryal portfolyo',
        ],
        'celestial' => [
            'title' => 'Celestial',
            'categories' => ['SaaS', 'Yapay Zekâ'],
            'tags' => ['Yıldız temalı', 'Canlı mor'],
            'appearance' => 'light',
            'accent' => 'Yıldız temalı koyu hero, canlı mor vurgu',
        ],
        'lawgroup' => [
            'title' => 'Law Group',
            'categories' => ['Hukuk', 'Kurumsal'],
            'tags' => ['Lacivert', 'Güven'],
            'appearance' => 'light',
            'accent' => 'Koyu lacivert, güven odaklı hukuk düzeni',
        ],
        'saasai' => [
            'title' => 'SaaS AI',
            'categories' => ['SaaS', 'Yapay Zekâ'],
            'tags' => ['Gradyan', 'AI'],
            'appearance' => 'dark',
            'accent' => 'Mor-mavi gradyan, yapay zekâ ürün vitrini',
        ],
        'saasydark' => [
            'title' => 'SaaSy Dark',
            'categories' => ['SaaS'],
            'tags' => ['Koyu', 'Minimal'],
            'appearance' => 'dark',
            'accent' => 'Saf siyah, güçlü tipografi',
        ],
        'brickproperty' => [
            'title' => 'Brick Property',
            'categories' => ['Emlak'],
            'tags' => ['Portföy', 'Sıcak bakır'],
            'appearance' => 'light',
            'accent' => 'Sıcak bakır tonları, emlak vitrini',
        ],
        'bistro' => [
            'title' => 'Bistro',
            'categories' => ['Restoran'],
            'tags' => ['Sıcak', 'Menü'],
            'appearance' => 'light',
            'accent' => 'Krem zemin, iştah açan restoran düzeni',
        ],
        'nutrio' => [
            'title' => 'Nutrio',
            'categories' => ['Restoran', 'Yemek'],
            'tags' => ['Sağlıklı', 'Taze'],
            'appearance' => 'light',
            'accent' => 'Taze yeşil, beslenme odaklı düzen',
        ],
        'jrdev' => [
            'title' => 'Jr Dev',
            'categories' => ['Portfolyo', 'Geliştirici'],
            'tags' => ['Karanlık', 'Kod'],
            'appearance' => 'light',
            'accent' => 'Koyu kod teması, cyan vurgu',
        ],
        'project-africa' => [
            'title' => 'Project Africa',
            'categories' => ['STK', 'Kurumsal'],
            'tags' => ['Misyon', 'Bağış'],
            'appearance' => 'light',
            'accent' => 'Sıcak toprak tonları, bağış odaklı düzen',
        ],
        'chatorigin' => [
            'title' => 'Chat Origin',
            'categories' => ['Yapay Zekâ', 'SaaS'],
            'tags' => ['Sohbet', 'Koyu mor'],
            'appearance' => 'light',
            'accent' => 'Koyu mor, sohbet ürünü vitrini',
        ],
    ];

    public static function examplesDir(array $config): string
    {
        $dir = (string)($config['paths']['examples_dir'] ?? dirname(__DIR__, 2) . '/examples');
        return rtrim($dir, '/');
    }

    /** @return list<array<string,mixed>> */
    public static function catalog(array $config): array
    {
        $root = self::examplesDir($config);
        $out = [];
        foreach (self::OFFICIAL as $slug) {
            $dir = $root . '/' . $slug;
            $manifestPath = $dir . '/theme.json';
            if (!is_file($manifestPath)) continue;
            $manifest = json_decode((string)file_get_contents($manifestPath), true);
            if (!is_array($manifest)) continue;
            $tokens = self::tokens($dir, $manifest);
            $meta = self::META[$slug] ?? [];
            $out[] = [
                'slug' => (string)($manifest['slug'] ?? $slug),
                'folder' => $slug,
                'name' => (string)($manifest['name'] ?? $slug),
                'version' => (string)($manifest['version'] ?? '1.0.0'),
                'author' => (string)($manifest['author'] ?? 'HayOS Core'),
                'description' => (string)($manifest['description'] ?? ''),
                'engine' => (string)($manifest['engine'] ?? 'mustache'),
                'supports' => array_values((array)($manifest['supports'] ?? ['home'])),
                'blocks' => count((array)($manifest['blocks'] ?? [])),
                'scripts_enabled' => !empty($manifest['scripts_enabled']),
                'php_enabled' => !empty($manifest['php_enabled']),
                'tags' => $meta['tags'] ?? [],
                'categories' => $meta['categories'] ?? [],
                'appearance' => (string)($meta['appearance'] ?? 'light'),
                'accent' => $meta['accent'] ?? '',
                'tokens' => $tokens,
                'preview_url' => '/admin/api/themes_gallery.php?preview=' . rawurlencode($slug),
            ];
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function tokens(string $dir, array $manifest): array
    {
        $fallback = [
            'bg' => '#0a0a12', 'surface' => '#141421', 'surface-2' => '#1b1b2c',
            'ink' => '#f2f2f7', 'muted' => '#9a9cb4', 'brand' => '#6c5cff',
            'brand-ink' => '#ffffff', 'line' => '#2a2a3f', 'radius' => '12px',
        ];
        $cssFiles = [];
        foreach ((array)($manifest['assets'] ?? []) as $asset) {
            if (is_string($asset) && str_ends_with(strtolower($asset), '.css')) $cssFiles[] = $asset;
        }
        if (isset($manifest['templates']) && is_array($manifest['templates'])) {
            $cssFiles[] = 'assets/css/style.css';
        }
        $css = '';
        foreach (array_unique($cssFiles) as $rel) {
            $safe = self::safeRel($rel);
            if ($safe === '') continue;
            $path = $dir . '/' . $safe;
            if (is_file($path)) { $css = (string)file_get_contents($path); if ($css !== '') break; }
        }
        $tokens = $fallback;
        if ($css !== '' && preg_match_all('/--([a-z0-9-]+)\s*:\s*([^;]+);/i', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $key = strtolower($match[1]);
                // Bazi temalar --ink yerine --fg, --brand yerine --accent,
                // --surface-2 yerine --soft kullanir; galeri ayni token adlariyla
                // calistigi icin esdegerlerini esleyelim.
                $alias = ['fg' => 'ink', 'accent' => 'brand', 'soft' => 'surface-2'][$key] ?? $key;
                if (array_key_exists($alias, $tokens)) {
                    $value = trim($match[2]);
                    if ($value !== '' && strlen($value) <= 120 && !str_contains($value, '/*')) $tokens[$alias] = $value;
                }
            }
        }
        return $tokens;
    }

    public static function find(string $folder, array $config): ?array
    {
        if (!in_array($folder, self::OFFICIAL, true)) return null;
        $item = null;
        foreach (self::catalog($config) as $theme) {
            if ($theme['folder'] === $folder) { $item = $theme; break; }
        }
        return $item;
    }

    /** @return list<array<string,mixed>> */
    public static function withInstallState(PDO $pdo, array $config): array
    {
        $themes = self::catalog($config);
        $rows = [];
        try {
            foreach ($pdo->query('SELECT slug, version, status FROM themes') as $row) {
                $rows[(string)$row['slug']] = $row;
            }
        } catch (Throwable $e) {
        }
        foreach ($themes as &$theme) {
            $row = $rows[$theme['slug']] ?? null;
            $theme['installed'] = $row !== null;
            $theme['installed_version'] = $row['version'] ?? null;
            $theme['active'] = $row !== null && ($row['status'] ?? '') === 'active';
        }
        unset($theme);
        return $themes;
    }

    private static function assetUrl(string $folder, string $path): string
    {
        return '/admin/api/themes_gallery.php?preview_asset=' . rawurlencode($folder) . '&path=' . rawurlencode(ltrim($path, '/'));
    }

    private static function normalizeRel(string $rel): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $rel)) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($parts); continue; }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    /** Resmi temanin gercek ana sayfasini ornek icerikle render eder (galeri onizlemesi). */
    public static function previewHtml(string $folder, array $config): string
    {
        $theme = self::find($folder, $config);
        if ($theme === null) return '<!doctype html><meta charset="utf-8"><p>Tema bulunamadı</p>';
        $dir = self::examplesDir($config) . '/' . $folder;
        $manifest = json_decode((string)@file_get_contents($dir . '/theme.json'), true);
        if (!is_array($manifest)) $manifest = [];
        require_once __DIR__ . '/ThemeRenderer.php';
        $renderer = new ThemeRenderer($dir);
        $renderer->setEngine((string)($manifest['engine'] ?? 'mustache'));
        $data = self::previewData($folder, $theme, $manifest, $config);
        $renderer->setData($data);
        if (!empty($manifest['blocks']) && is_array($manifest['blocks'])) {
            $blocks = [];
            foreach ($manifest['blocks'] as $role => $path) {
                $blocks[(string)$role] = $renderer->renderBlock((string)$path);
            }
            $data['blocks'] = $blocks;
            $renderer->setData($data);
        }
        $home = (string)($manifest['templates']['home'] ?? 'index.html');
        try {
            $html = $renderer->render($home);
        } catch (Throwable $e) {
            return '<!doctype html><meta charset="utf-8"><p>Önizleme hazırlanamadı.</p>';
        }
        // Onizleme statik calisir: JS yok, form gonderimi yok.
        $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html) ?? $html;
        $prefix = '/admin/api/themes_gallery.php?preview_asset=' . rawurlencode($folder) . '&path=';
        $baseReal = realpath($dir) ?: $dir;
        $html = preg_replace_callback(
            '~(src|href|poster)="(?!https?:|//|data:|#|mailto:|tel:)([^"]+)"~i',
            static function (array $m) use ($prefix, $baseReal): string {
                $raw = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rel = self::normalizeRel($raw);
                if ($rel === '' || str_contains($rel, '..')) return $m[0];
                $real = realpath($baseReal . '/' . $rel);
                if ($real === false || !is_file($real) || !str_starts_with($real, $baseReal . DIRECTORY_SEPARATOR)) return $m[0];
                return $m[1] . '="' . $prefix . rawurlencode($rel) . '"';
            },
            $html
        ) ?? $html;
        $html = preg_replace_callback(
            '~url\((["\']?)([^)"\']+)\1\)~i',
            static function (array $m) use ($prefix, $baseReal): string {
                $raw = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_starts_with($raw, 'data:') || str_starts_with($raw, 'http')) return $m[0];
                $rel = self::normalizeRel($raw);
                $real = realpath($baseReal . '/' . $rel);
                if ($real === false || !is_file($real) || !str_starts_with($real, $baseReal . DIRECTORY_SEPARATOR)) return $m[0];
                return 'url(\'' . $prefix . rawurlencode($rel) . '\')';
            },
            $html
        ) ?? $html;
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; script-src 'none'; form-action 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
            header('Cache-Control: no-store, max-age=0');
        }
        return $html;
    }

    /** @return array<string,mixed> */
    private static function previewData(string $folder, array $theme, array $manifest, array $config = []): array
    {
        $domain = 'https://ornek.com';
        $coverMap = [
            'cocoon' => ['assets/img/teammember3.webp', 'assets/img/teammember11.webp', 'assets/img/og-image.png'],
            'astrowind' => ['assets/img/aw-1.webp', 'assets/img/aw-2.webp', 'assets/img/aw-3.webp'],
        ];
        $covers = $coverMap[$folder] ?? [];
        $dir = self::examplesDir($config) . '/' . $folder;
        $titles = [
            'Yeni bir başlangıç için sade bir yayın rehberi',
            'İçerik, tasarım ve hızı aynı masada buluşturmak',
            'Küçük bir ekiple sürdürülebilir dijital ürün üretmek',
        ];
        $cats = ['Rehber', 'Tasarım', 'Üretim'];
        $bodies = [
            '<p>İyi bir yayın deneyimi, okurun ne aradığını bulmasını kolaylaştıran sade bir düzenle başlar. Başlık, kapak ve okuma ritmi birlikte çalıştığında içerik kendini gösterir.</p><h2>Önce okurun yolculuğu</h2><p>Her sayfanın tek bir amacı olmalı: okuru bir sonraki adıma götürmek. Net başlıklar, kısa paragraflar ve görsel nefes alanları bunu mümkün kılar.</p><blockquote>İyi tasarım, içeriğin önüne geçmeden ona eşlik edendir.</blockquote><p>Yayınladıktan sonra ölçmek, tahmin etmekten her zaman daha öğreticidir.</p>',
            '<p>Tasarım ve mühendislik aynı hedefe baktığında ortaya hızlı, erişilebilir ve ölçeklenebilir işler çıkar. İyi bir tema bu dengeyi görünmez biçimde kurar.</p><h2>Tek bir tasarım dili</h2><p>Renk, tipografi ve boşluklar tutarlı olduğunda yeni sayfalar eklemek dakikalar alır. İçerik ekibi de tasarım ekibinin hızına yetişir.</p><ul><li>Net bir ızgara sistemi</li><li>Okunabilir tipografi</li><li>Hızlı yüklenen görseller</li></ul><p>Sonuçta ortaya çıkan site hem güven verir hem de yönetmesi kolay olur.</p>',
            '<p>Her proje birkaç küçük kararın toplamıdır. Doğru soruları sormak, doğru çözümü bulmaktan daha uzun sürebilir; ama sonunda işi sağlam kılan da budur.</p><h2>Yayın sonrası</h2><p>Site yayına girdiğinde iş bitmez. Ziyaretçi davranışını izlemek, geri bildirim toplamak ve içeriği düzenli güncellemek gerekir.</p><blockquote>İyi ürünler yayınlandıktan sonra olgunlaşır.</blockquote><p>Doğru araçlarla bu döngü keyifli bir alışkanlığa dönüşür.</p>',
        ];
        $posts = [];
        for ($i = 0; $i < 3; $i++) {
            $cover = '';
            if (isset($covers[$i]) && is_file($dir . '/' . $covers[$i])) $cover = self::assetUrl($folder, $covers[$i]);
            $ts = strtotime('-' . ($i * 4 + 1) . ' days');
            $posts[] = [
                'id' => $i + 1, 'slug' => 'ornek-yazi-' . ($i + 1),
                'title' => $titles[$i], 'descr' => 'Örnek yazı açıklaması ' . ($i + 1), 'description' => 'Örnek yazı açıklaması ' . ($i + 1),
                'summary' => 'Örnek özet ' . ($i + 1), 'category' => $cats[$i],
                'cover_image' => $cover, 'cover_alt' => $titles[$i],
                'url' => $domain . '/notlar/ornek-yazi-' . ($i + 1) . '.html',
                'body' => $bodies[$i], 'body_html' => $bodies[$i],
                'faq' => [], 'faq_html' => '',
                'json_ld' => '', 'published_at' => date('Y-m-d H:i:s', $ts),
                'published_at_formatted' => date('d M Y', $ts),
                'reading_minutes' => 3 + $i, 'reading_min' => 3 + $i, 'is_first' => $i === 0,
            ];
        }
        $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
        $brand = (string)($tokens['brand'] ?? '#1f2937');
        $siteName = 'HayOS';
        $site = [
            'name' => $siteName, 'domain' => $domain, 'language' => 'tr',
            'description' => 'Modern, hızlı ve yönetilebilir içerik sitesi',
            'logo' => '', 'favicon' => '', 'theme_color' => $brand,
            'author' => ['name' => 'HayOS Ekibi', 'bio' => '', 'avatar' => ''],
            'ga_id' => '', 'social' => ['x' => '', 'linkedin' => '', 'instagram' => ''],
            'email' => '', 'phone' => '', 'location' => '',
            'posts_path' => '/notlar', 'posts_url' => $domain . '/notlar',
        ];
        $page = [
            'title' => $theme['name'] . ' · ' . $siteName,
            'h1' => $theme['name'], 'subtitle' => 'HayOS resmi tema',
            'description' => (string)$theme['description'],
            'canonical' => $domain . '/', 'language' => 'tr',
        ];
        $nav = [
            ['label' => 'Ana Sayfa', 'url' => $domain . '/', 'is_active' => true],
            ['label' => 'Yazılar', 'url' => $domain . '/notlar', 'is_active' => false],
            ['label' => 'Hakkımızda', 'url' => $domain . '/hakkimizda', 'is_active' => false],
            ['label' => 'İletişim', 'url' => $domain . '/iletisim', 'is_active' => false],
        ];
        return [
            'site' => $site, 'page' => $page, 'post' => $posts[0], 'posts' => $posts,
            'categories' => $cats, 'navigation' => $nav,
            'related_posts' => [$posts[1], $posts[2]], 'has_related_posts' => true,
            'translations' => [], 'assets' => ['css' => 'assets/css/styles.css', 'js' => 'assets/js/scripts.js'],
            'brand' => ['site_name' => $siteName, 'site_desc' => $site['description']],
        ];
    }

    /** Galeri onizlemesi icin resmi tema asset'lerini guvenli bicimde sunar. */
    public static function serveAsset(string $folder, string $path, array $config): void
    {
        if (!in_array($folder, self::OFFICIAL, true)) { http_response_code(404); exit('Bulunamadı.'); }
        $base = realpath(self::examplesDir($config) . '/' . $folder);
        $rel = self::normalizeRel($path);
        if ($base === false || $rel === '' || str_contains($rel, '..')) { http_response_code(404); exit('Bulunamadı.'); }
        $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
        $types = [
            'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
            'woff' => 'font/woff', 'woff2' => 'font/woff2',
        ];
        if (!isset($types[$ext])) { http_response_code(404); exit('Bulunamadı.'); }
        $real = realpath($base . '/' . $rel);
        if ($real === false || !is_file($real) || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) { http_response_code(404); exit('Bulunamadı.'); }
        header('Content-Type: ' . $types[$ext]);
        header('X-Content-Type-Options: nosniff');
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store, max-age=0');
        if ($ext === 'css') {
            $css = (string)file_get_contents($real);
            $prefix = '/admin/api/themes_gallery.php?preview_asset=' . rawurlencode($folder) . '&path=';
            $css = preg_replace_callback(
                '~url\((["\']?)(?!data:|https?:|//|#)([^)"\']+)\1\)~i',
                static function (array $m) use ($prefix, $rel, $base): string {
                    $target = self::normalizeRel(dirname($rel) . '/' . rawurldecode($m[2]));
                    $full = realpath($base . '/' . $target);
                    if ($full === false || !is_file($full) || !str_starts_with($full, $base . DIRECTORY_SEPARATOR)) return $m[0];
                    return 'url(\'' . $prefix . rawurlencode($target) . '\')';
                },
                $css
            ) ?? $css;
            echo $css;
            exit;
        }
        readfile($real);
        exit;
    }

    /** Resmi klasoru ZIPleyip dogrular ve kurar (slug+version zaten varsa tekrar yazmaz). */
    public static function install(PDO $pdo, array $config, string $folder): array
    {
        $theme = self::find($folder, $config);
        if ($theme === null) return ['ok' => false, 'error' => 'not_found', 'message' => 'Resmi tema bulunamadı'];
        $slug = (string)$theme['slug'];
        $version = (string)$theme['version'];
        $repo = new ThemeRepository($pdo, (string)($config['paths']['themes_dir'] ?? dirname(__DIR__, 2) . '/storage/themes'));
        $existing = $repo->getBySlugAndVersion($slug, $version);
        if ($existing) {
            return ['ok' => true, 'already_installed' => true, 'message' => 'Tema zaten kurulu', 'theme' => ['slug' => $slug, 'version' => $version, 'name' => $theme['name']]];
        }
        if (!class_exists('ZipArchive')) return ['ok' => false, 'error' => 'zip_missing', 'message' => 'ZIP eklentisi bulunamadı'];
        $dir = self::examplesDir($config) . '/' . $folder;
        $zipPath = sys_get_temp_dir() . '/hayos-official-' . $slug . '-' . bin2hex(random_bytes(5)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'zip_failed', 'message' => 'Tema paketi hazırlanamadı'];
        }
        $base = rtrim($dir, '/') . '/';
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $file) {
            if ($file->isDir() || $file->isLink()) continue;
            $name = str_replace($base, '', $file->getPathname());
            if (str_starts_with($name, '.') || str_contains($name, '/.')) continue;
            $zip->addFile($file->getPathname(), $name);
        }
        $zip->close();

        $validator = new ThemeValidator();
        $result = $validator->validate($zipPath, basename($dir) . '.zip');
        @unlink($zipPath);
        if (!$result['ok']) {
            $validator->cleanup();
            return [
                'ok' => false, 'error' => 'validation_failed',
                'message' => (string)($result['errors'][0]['message'] ?? 'Tema doğrulanamadı'),
                'issues' => $result['errors'] ?? [],
            ];
        }
        $manifest = $result['manifest'];
        $slug = (string)$manifest['slug'];
        $version = (string)$manifest['version'];
        $themesDir = (string)($config['paths']['themes_dir'] ?? dirname(__DIR__, 2) . '/storage/themes');
        if (!is_dir($themesDir)) @mkdir($themesDir, 0755, true);
        $themeDir = $themesDir . '/' . $slug . '_' . $version;
        $extractPath = (string)$result['extract_path'];
        if (is_dir($themeDir)) {
            $validator->cleanup();
            return ['ok' => false, 'error' => 'theme_dir_exists', 'message' => 'Tema klasörü zaten var: ' . basename($themeDir)];
        }
        try {
            if (!@rename($extractPath, $themeDir)) {
                self::copyDir($extractPath, $themeDir);
                self::removeDir($extractPath);
            }
            chmod($themeDir, 0755);
            $hashes = [];
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($themeDir, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!$file->isDir() && !$file->isLink()) $hashes[] = hash_file('sha256', $file->getPathname());
            }
            sort($hashes);
            $checksum = hash('sha256', implode('', $hashes));
            $repo->create([
                'slug' => $slug, 'name' => (string)$manifest['name'], 'version' => $version,
                'author' => (string)($manifest['author'] ?? ''), 'description' => (string)($manifest['description'] ?? ''),
                'manifest' => $manifest, 'storage_path' => $themeDir, 'checksum' => $checksum, 'status' => 'installed',
            ]);
            $sync = ThemeMediaSync::sync($pdo, (string)($config['paths']['uploads_dir'] ?? ''), $themeDir, $slug);
            if (function_exists('audit')) audit('theme.gallery_install', $slug . ' ' . $version . ' media:' . (int)($sync['imported'] ?? 0));
            $validator->cleanup();
            return [
                'ok' => true, 'already_installed' => false,
                'message' => 'Tema kuruldu ve doğrulandı',
                'theme' => ['slug' => $slug, 'version' => $version, 'name' => (string)$manifest['name'], 'warnings' => $result['warnings'] ?? []],
            ];
        } catch (Throwable $e) {
            if (is_dir($themeDir)) self::removeDir($themeDir);
            $validator->cleanup();
            return ['ok' => false, 'error' => 'store_failed', 'message' => 'Tema kurulamadı: ' . $e->getMessage()];
        }
    }

    private static function safeRel(string $rel): string
    {
        $rel = trim(str_replace('\\', '/', $rel));
        if ($rel === '' || str_starts_with($rel, '/') || preg_match('~(^|/)\.\.($|/)~', $rel)) return '';
        return $rel;
    }

    private static function copyDir(string $src, string $dst): void
    {
        if (!is_dir($dst)) @mkdir($dst, 0755, true);
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $item) {
            $target = $dst . '/' . $it->getSubPathName();
            if ($item->isDir()) @mkdir($target, 0755, true);
            else @copy($item->getPathname(), $target);
        }
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) {
            if ($item->isDir()) @rmdir($item->getPathname());
            else @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
