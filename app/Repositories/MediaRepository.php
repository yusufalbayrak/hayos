<?php
declare(strict_types=1);

namespace MiniCms\Repositories;

final class MediaRepository
{
    public function __construct(private \PDO $pdo)
    {
    }

    // Secici `uploads/<dosya>` yazar, DB'ye oyle kaydolur; karsilastirma
    // daima iki tarafin da taban adiyla yapilir (yoksa kapak/OG
    // kullanimi kacirilip "Kullanilmiyor" yalanina duser).
    private function base(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        // Mutlak URL de gelebilir: yalnizca yol kismi alinir.
        if (str_contains($value, '://')) {
            $path = (string)parse_url($value, PHP_URL_PATH);
            if ($path !== '') $value = $path;
        }
        // Sorgu/parca kirpilir.
        $value = (string)preg_split('/[?#]/', $value, 2)[0];
        return basename(trim($value));
    }

    // WebP varyanti ayni gorselin ikinci adidir (foo.png -> foo.webp);
    // yayinda hangisi gecerse gecsin "kullanimda" sayilir.
    /** @return list<string> */
    private function names(string $filename): array
    {
        $fname = $this->base($filename);
        if ($fname === '') return [];
        $names = [$fname];
        $variant = (string)preg_replace('/\.\w+$/', '.webp', $fname);
        if ($variant !== '' && $variant !== $fname) $names[] = $variant;
        return $names;
    }

    /** @var array<string,mixed> */
    private ?array $usageTables = null;
    private ?array $usagePosts = null;
    private ?array $usagePages = null;
    private ?array $usageSettings = null;

    /** @return array{0:list<string>,1:list<array<string,mixed>>,2:list<array<string,mixed>>,3:list<array<string,mixed>>} */
    private function usageData(): array
    {
        if ($this->usageTables === null) {
            try {
                $this->usageTables = array_map('strval', (array)$this->pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN));
            } catch (\Throwable $e) {
                $this->usageTables = [];
            }
        }
        $tables = $this->usageTables;
        if ($this->usagePosts === null) {
            $this->usagePosts = [];
            if (in_array('posts', $tables, true)) {
                try {
                    $this->usagePosts = $this->pdo->query('SELECT id, title, cover_image, og_image, body FROM posts')->fetchAll();
                } catch (\Throwable $e) {}
            }
        }
        if ($this->usagePages === null) {
            $this->usagePages = [];
            if (in_array('pages', $tables, true)) {
                try {
                    $this->usagePages = $this->pdo->query('SELECT id, title, cover_image, og_image, body FROM pages')->fetchAll();
                } catch (\Throwable $e) {}
            }
        }
        if ($this->usageSettings === null) {
            $this->usageSettings = [];
            try {
                $stmt = $this->pdo->query("SELECT k, v FROM settings WHERE k IN ('logo','favicon','author_avatar')");
                if ($stmt) $this->usageSettings = $stmt->fetchAll();
            } catch (\Throwable $e) {}
        }
        return [$tables, $this->usagePosts, $this->usagePages, $this->usageSettings];
    }

    /** @return list<array{id:int,title:string,scope:string}> dosyanın geçtiği yazı, sayfa ve site ayarları */
    public function usedInPosts(string $filename): array
    {
        $names = $this->names($filename);
        if ($names === []) return [];
        $fname = $names[0];
        $used = [];
        $re = '~(^|[/"\'\s(=<>])' . preg_quote($fname, '~') . '(?=$|[/"\'\s)?#\]<>])~';
        $hit = function (?string $value) use ($names, $re): bool {
            $base = $this->base((string)$value);
            if ($base !== '' && in_array($base, $names, true)) return true;
            return preg_match($re, (string)$value) === 1;
        };
        // Ayni istekte 878 medya icin SQL calistirmamak uzere icerik bir kez
        // yuklenir; govde once hizli str_contains ile elenir, sonra sinir
        // kontrolu regex ile kesinlestirilir.
        [$tables, $posts, $pages, $settings] = $this->usageData();
        $bodyHit = function (?string $body) use ($names, $re): bool {
            $body = (string)$body;
            if ($body === '') return false;
            $seen = false;
            foreach ($names as $name) {
                if (str_contains($body, $name)) { $seen = true; break; }
            }
            return $seen && preg_match($re, $body) === 1;
        };
        foreach ($posts as $p) {
            if ($hit((string)($p['cover_image'] ?? '')) || $hit((string)($p['og_image'] ?? '')) || $bodyHit((string)($p['body'] ?? ''))) {
                $used[] = ['id' => (int)$p['id'], 'title' => (string)$p['title'], 'scope' => 'post'];
            }
        }
        foreach ($pages as $p) {
            if ($hit((string)($p['cover_image'] ?? '')) || $hit((string)($p['og_image'] ?? '')) || $bodyHit((string)($p['body'] ?? ''))) {
                $used[] = ['id' => (int)$p['id'], 'title' => (string)$p['title'], 'scope' => 'page'];
            }
        }
        // Site ayarlari: logo her sayfada, favicon sekmede, yazar
        // gorseli yazar kartinda yayinlanir.
        $labels = ['logo' => 'Logo', 'favicon' => 'Favicon', 'author_avatar' => 'Yazar görseli'];
        foreach ($settings as $row) {
            $k = (string)($row['k'] ?? '');
            if ($this->base((string)($row['v'] ?? '')) !== '' && in_array($this->base((string)($row['v'] ?? '')), $names, true)) {
                $used[] = ['id' => 0, 'title' => 'Site ayarları (' . ($labels[$k] ?? $k) . ')', 'scope' => 'setting'];
            }
        }
        return $used;
    }

    /** @return list<string> dosyanın geçtiği yer başlıkları */
    public function usedIn(string $filename): array
    {
        return array_map(static fn(array $p): string => $p['title'], $this->usedInPosts($filename));
    }

    // Kaynak tema dosyasi ETKIN TEMANIN KAYNAGINDA geciyor mu? (Sablon,
    // parca, CSS/JS/manifest.) Bu, yayin ciktisi bayat olsa bile dogru
    // sonucu verir: tema kaynagi yayinlanacak olandir. Silme korumasi
    // vermez (site tema dizinindeki dosyayi kullanir, kopyayi degil);
    // yalnizca "sitede yayinda" bilgisidir.
    public function themePathInTheme(string $themePath, string $themeRoot): bool
    {
        $themePath = trim($themePath);
        if ($themePath === '' || $themeRoot === '' || !is_dir($themeRoot)) return false;
        static $cache = [];
        if (!array_key_exists($themeRoot, $cache)) {
            $haystack = '';
            try {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($themeRoot, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
                foreach ($it as $file) {
                    if (strlen($haystack) > 2097152) break;
                    if (!$file->isFile() || $file->isLink()) continue;
                    $ext = strtolower((string)pathinfo($file->getFilename(), PATHINFO_EXTENSION));
                    if (!in_array($ext, ['html', 'css', 'js', 'json', 'xml', 'svg', 'txt', 'webmanifest'], true)) continue;
                    if ($file->getSize() > 524288) continue;
                    $chunk = @file_get_contents($file->getPathname());
                    if (is_string($chunk)) $haystack .= "\n" . $chunk;
                }
            } catch (\Throwable $e) {
                $haystack = '';
            }
            $cache[$themeRoot] = $haystack;
        }
        if ($cache[$themeRoot] === '') return false;
        foreach ($this->themePathVariants($themePath) as $variant) {
            if (str_contains($cache[$themeRoot], $variant)) return true;
        }
        return false;
    }

    // PWA manifesti `assets/` altindan gorece `img/...` yazar; ilk
    // bolumsuz suffix de ayni dosyayi gosterir.
    /** @return list<string> */
    private function themePathVariants(string $themePath): array
    {
        $variants = [$themePath];
        $pos = strpos($themePath, '/');
        if ($pos !== false) {
            $suffix = substr($themePath, $pos + 1);
            if ($suffix !== '' && $suffix !== $themePath) $variants[] = $suffix;
        }
        return $variants;
    }

    /** @var array<string,string> */
    private array $siteHaystackCache = [];

    private function siteHaystack(string $siteDir): string
    {
        $siteDir = rtrim($siteDir, '/');
        if (array_key_exists($siteDir, $this->siteHaystackCache)) return $this->siteHaystackCache[$siteDir];
        $haystack = '';
        if ($siteDir !== '' && is_dir($siteDir)) {
            foreach (glob($siteDir . '/*.html') ?: [] as $file) {
                if (!is_file($file)) continue;
                $chunk = @file_get_contents($file, false, null, 0, 524288);
                if (is_string($chunk)) $haystack .= "\n" . $chunk;
                if (strlen($haystack) > 2097152) break;
            }
        }
        return $this->siteHaystackCache[$siteDir] = $haystack;
    }

    // Kaynak tema dosyasi yayinlanmis sitede geciyor mu? (Kutuphanedeki kopya
    // icin degil, ayni gorselin tema kokeni icin bakilir.) Silme korumasi
    // vermez; yalnizca "sitede yayinda" bilgisidir.
    public function themePathOnSite(string $themePath, string $siteDir): bool
    {
        $themePath = trim($themePath);
        if ($themePath === '' || $siteDir === '' || !is_dir($siteDir)) return false;
        $haystack = $this->siteHaystack($siteDir);
        return $haystack !== '' && str_contains($haystack, $themePath);
    }

    // Kutuphane kopyasi yayinlanmis sitede geciyor mu? (`/uploads/<dosya>`
    // veya WebP varyanti.) DB referansi gozden kacsa bile yayin ciktisi
    // gercek kaynaktir.
    public function uploadOnSite(string $filename, string $siteDir): bool
    {
        $names = $this->names($filename);
        if ($names === [] || $siteDir === '' || !is_dir($siteDir)) return false;
        $haystack = $this->siteHaystack($siteDir);
        if ($haystack === '') return false;
        foreach ($names as $name) {
            if (str_contains($haystack, 'uploads/' . $name)) return true;
        }
        return false;
    }

    /** @return list<string> bozuk referanslar (DB'de kayıtlı ama dosyası yok) */
    public function brokenRefs(string $uploadDir): array
    {
        $out = [];
        try {
            foreach ($this->pdo->query('SELECT filename FROM media')->fetchAll(\PDO::FETCH_COLUMN) as $f) {
                if (!is_file(rtrim($uploadDir, '/') . '/' . basename((string)$f))) $out[] = (string)$f;
            }
        } catch (\Throwable $e) {
            error_log('MediaRepository::brokenRefs: ' . $e->getMessage());
            throw new \RuntimeException('media_scan_failed', 0, $e);
        }
        return $out;
    }
}
