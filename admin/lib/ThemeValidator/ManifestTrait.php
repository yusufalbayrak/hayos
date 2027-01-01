<?php
declare(strict_types=1);

/** ThemeValidator concern: Manifest methods. */
trait ThemeValidatorManifestTrait
{
    /** Gorunum (tema) sozlesmesi. ThemePublisher::writeAppearance() ile
     *  birebir ayni kurallar: cookie adi, data- ozelligi ve degerler dogrudan
     *  HTML/header ciktisina yazildigi icin bicim serbest birakilamaz. Yayici
     *  gecersiz veriyi sessizce atlar; paket daha yuklemeden reddedilir. */
    private function validateAppearance(mixed $appearance): void
    {
        if (!is_array($appearance)) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance nesne olmalı'];
            return;
        }
        foreach (array_keys($appearance) as $k) {
            if (!in_array($k, ['cookie', 'attr', 'values'], true)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance bilinmeyen alanı: ' . $k];
            }
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', (string)($appearance['cookie'] ?? ''))) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance.cookie biçimi geçersiz (harf/rakam/tire, max 32)'];
        }
        if (!preg_match('/^data-[a-z0-9-]{1,32}$/', (string)($appearance['attr'] ?? ''))) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance.attr "data-*" olmalı (ör. data-theme)'];
        }
        $values = $appearance['values'] ?? null;
        if (!is_array($values) || $values === []) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance.values en az bir görünüm değeri içermeli'];
            return;
        }
        foreach ($values as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-z0-9-]{1,32}$/', $key)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'appearance.values anahtarı biçimi geçersiz: ' . (is_scalar($key) ? (string)$key : '?')];
                continue;
            }
            if (!is_scalar($value)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => "appearance.values.$key skaler olmalı"];
                continue;
            }
            $value = (string)$value;
            if ($value !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $value)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => "appearance.values.$key değeri HTML özniteliğine güvenle yazılamıyor"];
            }
        }
    }

    private function validateManifest(array $manifest): void
    {
        foreach (array_keys($manifest) as $key) {
            if (!in_array($key, self::ALLOWED_MANIFEST_KEYS, true)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'Bilinmeyen manifest alanı: ' . $key];
            }
        }
        if (!isset($manifest['schema_version']) || !in_array($manifest['schema_version'], self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'Desteklenmeyen schema_version. Desteklenen: ' . implode(', ', self::SUPPORTED_SCHEMA_VERSIONS)];
        }
        if (empty($manifest['name']) || strlen((string)$manifest['name']) > 100) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'name alanı zorunlu ve max 100 karakter'];
        }
        if (empty($manifest['slug']) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string)$manifest['slug'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'slug güvenli formatta olmalı (küçük harf/rakam, tire ile ayrılmış)'];
        }
        if (empty($manifest['version']) || !preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', (string)$manifest['version'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'version semver formatında olmalı (x.y.z)'];
        }
        if (isset($manifest['author']) && strlen((string)$manifest['author']) > 100) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'author max 100 karakter olmalı'];
        }
        if (isset($manifest['appearance'])) {
            $this->validateAppearance($manifest['appearance']);
        }
        if (isset($manifest['description']) && strlen((string)$manifest['description']) > 255) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'description max 255 karakter olmalı'];
        }
        if (isset($manifest['assets'])) {
            if (!is_array($manifest['assets'])) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'assets dizi olmalı'];
            } else {
                foreach ($manifest['assets'] as $asset) {
                    if (!is_string($asset) || $asset === '') {
                        $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'assets içinde boş yol olamaz'];
                        break;
                    }
                    if (!$this->isSafeEntryName($asset)) {
                        $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "assets yolu paket dışına çıkamaz: $asset"];
                        break;
                    }
                }
            }
        }
        if (isset($manifest['scripts_enabled']) && !is_bool($manifest['scripts_enabled'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'scripts_enabled boolean olmalı'];
        }
        if (isset($manifest['supports'])) {
            if (!is_array($manifest['supports']) || array_keys($manifest['supports']) !== range(0, count($manifest['supports']) - 1)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'supports düz bir dizi olmalı (örn: ["home","pages","posts"])'];
            } else {
                foreach ($manifest['supports'] as $mod) {
                    if (!is_string($mod) || !in_array($mod, self::ALLOWED_SUPPORTS, true)) {
                        $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'supports içinde geçersiz modül: ' . (is_string($mod) ? $mod : gettype($mod)) . '. İzinli: ' . implode(', ', self::ALLOWED_SUPPORTS)];
                        break;
                    }
                }
            }
        }
        if (isset($manifest['php_enabled']) && !is_bool($manifest['php_enabled'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'php_enabled boolean olmalı'];
        }
        if (isset($manifest['engine']) && !in_array($manifest['engine'], self::ALLOWED_ENGINES, true)) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'engine geçersiz. İzinli: ' . implode(', ', self::ALLOWED_ENGINES)];
        }
        if (($manifest['engine'] ?? 'mustache') === 'php' && empty($manifest['php_enabled'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'engine=php için php_enabled:true zorunlu'];
        }
        if (($manifest['engine'] ?? 'mustache') === 'raw' && !empty($manifest['php_enabled'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'engine=raw ile php_enabled birlikte kullanılamaz'];
        }
        if (isset($manifest['preview_image']) && $manifest['preview_image'] !== '') {
            $prev = (string)$manifest['preview_image'];
            if (!$this->isSafeEntryName($prev)) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "preview_image paket dışına çıkamaz: $prev"];
            }
        }
        if (!isset($manifest['templates']) || !is_array($manifest['templates'])) {
            $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'templates alanı zorunlu ve dizi olmalı'];
        } else {
            foreach (self::REQUIRED_TEMPLATES as $required) {
                if (!isset($manifest['templates'][$required])) {
                    $this->errors[] = ['code' => 'MISSING_TEMPLATE', 'message' => "Zorunlu şablon eksik: $required"];
                }
            }
            foreach ($manifest['templates'] as $tplPath) {
                if (!is_string($tplPath) || !$this->isSafeEntryName($tplPath)) {
                    $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => 'Şablon yolu paket dışına çıkamaz'];
                    break;
                }
            }
        }
    }

    /**
     * Ice aktarma modu: theme.json yoksa paketten otomatik uret.
     * - slug: zip adindan (guvenli format); name ayni.
     * - Roller dosya adindan eslesir (index->home, post->post, posts->posts,
     *   404->not_found); ilk HTML home olur.
     * - scripts_enabled: aktif <script> veya .js varsa true.
     * - php_enabled: sunucu kodu izi varsa true (Faz 2 yurutur).
     * @param list<string> $allFiles
     * @return array<string,mixed>
     */
    private function buildManifest(array $allFiles): array
    {
        $base = strtolower((string)pathinfo($this->originalName !== '' ? $this->originalName : 'imported-theme', PATHINFO_FILENAME));
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
        if ($slug === '') $slug = 'imported-theme';

        $htmls = [];
        foreach ($allFiles as $rel) {
            if (!str_ends_with(strtolower($rel), '.html')) continue;
            if (substr_count($rel, '/') > 1) continue;
            $htmls[] = $rel;
        }
        sort($htmls);

        $byBase = [];
        foreach ($htmls as $rel) {
            $byBase[strtolower(pathinfo($rel, PATHINFO_FILENAME))][] = $rel;
        }
        $pick = static function (array $names) use ($byBase): ?string {
            foreach ($names as $n) {
                if (!empty($byBase[$n])) return $byBase[$n][0];
            }
            return null;
        };
        $templates = [
            'home' => $pick(['index', 'home', 'main']) ?? ($htmls[0] ?? ''),
            'posts' => $pick(['posts', 'blog', 'notes']) ?? '',
            'post' => $pick(['post', 'article', 'single']) ?? '',
            'not_found' => $pick(['404', 'not-found', 'notfound']) ?? '',
        ];

        $hasScript = false;
        $hasPhp = false;
        foreach ($allFiles as $rel) {
            $lower = strtolower($rel);
            if (str_ends_with($lower, '.js')) { $hasScript = true; continue; }
            if (!str_ends_with($lower, '.html')) continue;
            $content = file_get_contents($this->extractPath . '/' . $rel);
            if ($content === false) continue;
            if (!$hasScript && $this->hasActiveScript($content)) $hasScript = true;
            if (!$hasPhp && preg_match('/<\?php|\<\?\=/i', $content)) $hasPhp = true;
        }

        // Blok otomatik algılama (Faz 1): blocks/ klasörü veya dosya adından
        $blocks = $this->detectBlocks($allFiles);

        $manifest = [
            'schema_version' => 1,
            'name' => substr($slug, 0, 100),
            'slug' => $slug,
            'version' => '1.0.0',
            'templates' => array_filter($templates, static fn($v) => $v !== ''),
            'blocks' => $blocks,
            'scripts_enabled' => $hasScript,
            'php_enabled' => $hasPhp,
        ];
        file_put_contents($this->extractPath . '/theme.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->warnings[] = ['code' => 'AUTO_MANIFEST', 'message' => "theme.json bulunamadı; paketten otomatik üretildi (slug: $slug)"];
        if ($blocks !== []) {
            $this->warnings[] = ['code' => 'BLOCKS_DETECTED', 'message' => 'Bloklar otomatik algılandı: ' . implode(', ', array_keys($blocks))];
        }
        return $manifest;
    }

    /**
     * Blok otomatik algılama (Faz 1).
     * - blocks/ klasöründeki HTML'ler doğrudan blok sayılır.
     * - Dosya adından rol tahmini yapılır (hero.html -> hero).
     * - Aynı rol için birden fazla dosya varsa ilkini alır.
     * @param list<string> $allFiles
     * @return array<string,string> role => relativePath
     */
    private function detectBlocks(array $allFiles): array
    {
        $found = [];

        // 1. blocks/ klasöründeki dosyalar (yeni konvansiyon)
        foreach ($allFiles as $rel) {
            if (!str_ends_with(strtolower($rel), '.html')) continue;
            if (!preg_match('#^blocks/([^/]+)$#', $rel, $m)) continue;
            $name = strtolower(pathinfo($m[1], PATHINFO_FILENAME));
            // "header.html" -> "header", "hero-section.html" -> "hero" (prefix eşleşmesi)
            foreach (self::BLOCK_ROLES as $role) {
                if (preg_match('/^' . preg_quote($role, '/') . '(\.|_|-|$)/', $name)) {
                    $found[$role] = $rel;
                    break;
                }
            }
        }

        // 2. Kök dizindeki dosyalardan rol tahmini (eski konvansiyonlu AI temaları)
        foreach ($allFiles as $rel) {
            if (!str_ends_with(strtolower($rel), '.html')) continue;
            if (substr_count($rel, '/') > 0) continue;
            $base = strtolower(pathinfo($rel, PATHINFO_FILENAME));
            foreach (self::BLOCK_FILE_PATTERNS as $role => $pattern) {
                if (isset($found[$role])) continue;
                if (preg_match($pattern, $base)) {
                    $found[$role] = $rel;
                    break;
                }
            }
        }

        // 3. Template olarak işaretlenmiş dosyalar blok listesinde TEKRAR GÖRÜNMEZ
        // (template home/posts/post/not_found blok değildir)
        return $found;
    }

    /**
     * Eksik zorunlu rolleri guvenli iskeletle tamamlar.
     * @param array<string,mixed> $manifest
     * @return array<string,mixed>
     */
    private function completeRoles(array $manifest): array
    {
        $templates = is_array($manifest['templates'] ?? null) ? $manifest['templates'] : [];
        $defaults = ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html'];
        foreach (self::REQUIRED_TEMPLATES as $role) {
            if (!empty($templates[$role]) && is_string($templates[$role])) continue;
            $path = $defaults[$role];
            if (!is_file($this->extractPath . '/' . $path)) {
                file_put_contents($this->extractPath . '/' . $path, $this->skeletonTemplate($role));
            } else {
                $path = 'auto-' . $role . '.html';
                file_put_contents($this->extractPath . '/' . $path, $this->skeletonTemplate($role));
            }
            $templates[$role] = $path;
            $this->warnings[] = ['code' => 'AUTO_TEMPLATE', 'message' => "'$role' şablonu pakette yoktu; boş iskelet eklendi ($path)"];
        }
        $manifest['templates'] = $templates;
        return $manifest;
    }

    private function skeletonTemplate(string $role): string
    {
        $head = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ site.name }}</title></head><body>';
        $tail = '</body></html>';
        return match ($role) {
            'posts' => $head . '<h1>{{ site.name }}</h1>{{#posts}}<article><h2><a href="{{ url }}">{{ title }}</a></h2><p>{{ description }}</p></article>{{/posts}}{{^posts}}<p>Henüz yazı yok.</p>{{/posts}}' . $tail,
            'post' => $head . '<article><h1>{{ post.title }}</h1><div>{{{ post.body_html }}}</div></article><script type="application/ld+json">{{{ post.json_ld }}}</script>' . $tail,
            'not_found' => '<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>404</title></head><body><h1>404</h1><p>Sayfa bulunamadı.</p><a href="/">Anasayfa</a></body></html>',
            default => $head . '<h1>{{ site.name }}</h1><p>{{ site.description }}</p>' . $tail,
        };
    }

    private function validateTemplates(array $templates): void
    {
        foreach ($templates as $path) {
            if (!is_string($path)) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'Şablon yolu metin olmalı'];
                return;
            }
            if (!$this->isSafeEntryName($path)) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Şablon yolu paket dışına çıkamaz: $path"];
                return;
            }
            if (str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path)) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Şablon yolu mutlak olamaz: $path"];
                return;
            }
            $fullPath = $this->extractPath . '/' . $path;
            $realExtract = realpath($this->extractPath);
            $realFull = realpath($fullPath) ?: realpath(dirname($fullPath));
            if ($realExtract && $realFull && strpos($realFull, $realExtract) !== 0) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Şablon paket dışına çıkıyor: $path"];
                return;
            }
        }
    }
}
