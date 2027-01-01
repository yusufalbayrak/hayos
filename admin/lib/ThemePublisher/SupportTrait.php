<?php
declare(strict_types=1);

/** ThemePublisher concern: Support methods. */
trait ThemePublisherSupportTrait
{
    // Basligi olan govde gorsellerini figure/figcaption ile sarar.
    // Baslik yoksa metin aynen doner; tam belge sablonlar el degmeden gecer.
    // Kisa kodlar (<img> kontrolunden once) govdede DB formuna genisletilir.
    private function withCaptions(string $html): string
    {
        if (str_contains($html, '[form=') && function_exists('render_form_shortcodes')) {
            $html = render_form_shortcodes($html, $this->pdo);
        }
        if ($html === '' || !str_contains($html, '<img')) return $html;
        if (!$this->captionMapLoaded) {
            $this->captionMapLoaded = true;
            $this->captionMap = function_exists('media_caption_map') ? media_caption_map($this->pdo) : [];
        }
        if ($this->captionMap === []) return $html;
        return function_exists('wrap_media_captions') ? wrap_media_captions($html, $this->captionMap) : $html;
    }

    /** Site ayari okur (tembel, deme basina bir kez). */
    private function siteSetting(string $key, string $default = ''): string
    {
        if ($this->settingsCache === null) {
            $this->settingsCache = [];
            try {
                foreach ($this->pdo->query('SELECT k, v FROM settings')->fetchAll() as $r) {
                    $this->settingsCache[(string)$r['k']] = (string)$r['v'];
                }
            } catch (Throwable $e) {
            }
        }
        return (string)($this->settingsCache[$key] ?? $default);
    }

    /**
     * Yazı arşivi çıktı dosyası. Hesap PostsArchive'da tek yerde tutulur;
     * ayar kaydı ve yönlendirmeler de aynı kuralı okur.
     */
    private function postsFile(): string
    {
        return PostsArchive::file(
            (string)$this->siteSetting('posts_page_slug', ''),
            (string)$this->siteSetting('posts_page_title', '')
        );
    }

    /** Eski /notlar (ve sayfalı) yollarından yeni slug'a 301 çiftleri. */
    private function postsArchiveRedirects(): array
    {
        $newFile = $this->postsFile();
        if ($newFile === self::POSTS_FILE) return [];
        $pageCount = 0;
        $per = (int)$this->siteSetting('posts_per_page', '12');
        if ($per > 0) {
            try {
                $total = (int)$this->pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
                $pageCount = (int)ceil($total / $per);
            } catch (Throwable $e) {
            }
        }
        return PostsArchive::redirectPairs(
            (string)pathinfo(self::POSTS_FILE, PATHINFO_FILENAME),
            (string)pathinfo($newFile, PATHINFO_FILENAME),
            $pageCount
        );
    }

    /**
     * Mevcut 301 listesine arşiv slug değişikliğini işler: hedefi eski
     * /notlar olan kuralları yeni adrese çevirir, eksik olanları ekler.
     *
     * @param list<array{from:string,to:string,source?:string}> $list
     * @return list<array{from:string,to:string,source?:string}>
     */
    private function applyPostsArchiveRedirects(array $list): array
    {
        $pairs = $this->postsArchiveRedirects();
        if ($pairs === []) return $list;
        $oldBase = $pairs[0]['from'];
        $newBase = $pairs[0]['to'];
        $byFrom = [];
        foreach ($list as $r) {
            if (!is_array($r)) continue;
            if (($r['to'] ?? '') === $oldBase) $r['to'] = $newBase;
            $key = strtolower(rtrim((string)($r['from'] ?? ''), '/'));
            if ($key !== '') $byFrom[$key] = $r;
        }
        foreach ($pairs as $pair) {
            if (!isset($byFrom[$pair['from']])) {
                $byFrom[$pair['from']] = $pair + ['source' => 'posts-slug'];
            }
        }
        return array_values($byFrom);
    }

    /**
     * Yayin hedefi. HAYOS_SITE_DIR ortam degiskeni veya app/site_dir.txt
     * dosyasi ayarlisysa o kullanilir; yoksa standart public/site.
     *
     * Paylasilmis hostinglerde DOCUMENT_ROOT public/site degil de ayri bir
     * klasor olabildigi icin yayin hedefi tanimli olmali.
     */
    private function siteDir(): string
    {
        $env = getenv('HAYOS_SITE_DIR');
        if ($env !== false && trim($env) !== '') {
            return rtrim(trim($env), '/');
        }
        $f = dirname(__DIR__, 3) . '/app/site_dir.txt';
        if (is_file($f)) {
            $v = trim((string)@file_get_contents($f));
            if ($v !== '') {
                return rtrim($v, '/');
            }
        }
        return $this->publicDir . '/site';
    }

    // Menü öğesine (ve çocuklarına) url son parçasından slug türetir.
    // Ana sayfa '/' -> 'home'; başka türlü uzantısız son parça kullanılır.
    // Aktif link işareti (data-nav) şablonlarda bu slug'ı okur.
    private static function menuSlugUpsert(array &$item): void
    {
        $item['slug'] = self::urlSlug((string)($item['url'] ?? ''), (string)($item['label'] ?? ''));
        if (isset($item['children']) && is_array($item['children'])) {
            foreach ($item['children'] as &$c) self::menuSlugUpsert($c);
            unset($c);
        }
    }

    private static function urlSlug(string $url, string $label): string
    {
        $url = trim($url);
        if ($url === '/' || $url === '') return 'home';
        $segment = strtok(parse_url($url, PHP_URL_PATH) ?: $url, '?');
        $last = $segment === false || $segment === '' ? '' : basename(rtrim($segment, '/'));
        $last = trim((string)$last, '/');
        if ($last === '' || $last === '.html' || $last === 'index.html') return 'home';
        $last = preg_replace('/\.html?$/', '', (string)$last);
        $last = trim($last, '/');
        if ($last === '') return 'home';
        return $last;
    }

    /**
     * Onizleme cercevesi icin menu agaclari (yayinla birebir kaynak: menus
     * tablosu + storage/cache/menus.json). Ornek veri `menu` tasimadigi icin
     * menu.* tabanli temalarda onizleme menusu bos cikiyordu. DB/cache bossa
     * tema ici .html baglantili ornek menu doner (cerceve ici gezinme calisir).
     * @return array{menu:array<string,array{columns:int,location:string,items:array}>,navigation:array}
     */
    public static function previewMenu(PDO $pdo): array
    {
        $menuData = [];
        $cacheFile = menu_cache_file();
        if (is_file($cacheFile)) {
            $decoded = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($decoded)) $menuData = $decoded;
        }
        $navigation = [];
        foreach ((array)($menuData['primary'] ?? []) as $item) {
            if (!is_array($item)) continue;
            $navigation[] = [
                'label' => (string)($item['label'] ?? ''),
                'url' => (string)($item['url'] ?? '/'),
                'is_active' => false,
            ];
        }
        $menu = [];
        try {
            $menuRows = $pdo->query('SELECT slug, location, columns FROM menus ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $menuRows = [];
        }
        if (!is_array($menuRows)) $menuRows = [];
        foreach ($menuRows as $m) {
            if (!is_array($m)) continue;
            $slug = (string)($m['slug'] ?? '');
            if ($slug === '') continue;
            $tree = $menuData[(string)($m['location'] ?? '')] ?? [];
            if (!is_array($tree)) $tree = [];
            foreach ($tree as &$it) {
                if (is_array($it)) self::menuSlugUpsert($it);
            }
            unset($it);
            $menu[$slug] = [
                'columns' => (int)($m['columns'] ?? 4),
                'location' => (string)($m['location'] ?? ''),
                'items' => array_values(array_filter($tree, 'is_array')),
            ];
        }
        if ($menu === []) {
            $sample = [
                ['label' => 'Ana Sayfa', 'url' => 'index.html', 'slug' => 'home'],
                ['label' => 'Yazılar', 'url' => 'posts.html', 'slug' => 'posts'],
            ];
            $menu = [
                'header' => ['columns' => 4, 'location' => 'primary', 'items' => $sample],
                'mobile' => ['columns' => 3, 'location' => 'mobile', 'items' => $sample],
                'footer' => ['columns' => 4, 'location' => 'footer', 'items' => $sample],
            ];
            $navigation = [
                ['label' => 'Ana Sayfa', 'url' => 'index.html', 'is_active' => true],
                ['label' => 'Yazılar', 'url' => 'posts.html', 'is_active' => false],
            ];
        }
        return ['menu' => $menu, 'navigation' => $navigation];
    }
}
