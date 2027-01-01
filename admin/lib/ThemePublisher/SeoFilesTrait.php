<?php
declare(strict_types=1);

/** ThemePublisher concern: SeoFiles methods. */
trait ThemePublisherSeoFilesTrait
{
    /** @param array<string,mixed> $p @param array<string,mixed> $siteData @return list<array{lang:string,href:string}> */
    private function hreflangs(array $p, array $siteData): array
    {
        $out = [['lang' => $siteData['site']['language'] ?? 'tr', 'href' => (string)$p['url']]];
        $base = (string)$p['file'];
        foreach (($p['tr_langs'] ?? []) as $lang) {
            $pos = strrpos($base, '.html');
            $f = $pos === false ? $base . '.' . $lang : substr($base, 0, $pos) . '.' . $lang . '.html';
            $out[] = ['lang' => (string)$lang, 'href' => $siteData['site']['domain'] . '/' . $this->prettyPath($f)];
        }
        $out[] = ['lang' => 'x-default', 'href' => (string)$p['url']];
        return $out;
    }

    /**
     * noindex almasina izin verilen cikti dosyalari (SeoGate icin). 404 her
     * zaman; Sistem kategorili/no_index yazilar, checkout/home/no_index
     * sayfalari. Burada olmayan bir sayfada noindex = hata.
     * @return array<string,bool>
     */
    private function noindexAllowedFiles(): array
    {
        $allowed = ['404.html' => true];
        try {
            // Bos yazi arsivi (0 yayinlanmis yazi) yayinci tarafindan bilerek noindex
            // yapilir (applyEmptyArchivePolicy); kapi bunu beklenmeyen noindex sanmasin.
            $publishedPosts = (int)$this->pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
            if ($publishedPosts === 0) $allowed[$this->postsFile()] = true;
            foreach ($this->pdo->query("SELECT slug, file FROM posts WHERE status = 'published' AND (category = 'Sistem' OR no_index = 1)")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $f = basename((string)($row['file'] ?? ''));
                if ($f !== '') $allowed[$f] = true;
                $pslug = trim((string)($row['slug'] ?? ''));
                if ($pslug !== '') { $allowed['article-' . $pslug . '.html'] = true; $allowed[$pslug . '.html'] = true; }
            }
            foreach ($this->pdo->query("SELECT slug FROM pages WHERE (purpose IN ('checkout','home') OR no_index = 1) AND status = 'published'")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
                $slug = trim((string)$slug);
                if ($slug !== '') $allowed[$slug . '.html'] = true;
            }
            // IndexPolicy ile otomatik noindex alan sayfalar (sepet/odeme/hesap/
            // istek listesi/teklif/404 kopyasi...) ve ince kategori arsivleri:
            // kapi bu noindex'leri beklenmeyen noindex saymasin.
            foreach ($this->pdo->query("SELECT slug, title, purpose, no_index FROM pages WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (IndexPolicy::autoNoindexPage($row)) {
                    $slug = trim((string)($row['slug'] ?? ''));
                    if ($slug !== '') $allowed[$slug . '.html'] = true;
                }
            }
            foreach ($this->pdo->query("SELECT c.slug, COUNT(p.id) AS n FROM categories c LEFT JOIN posts p ON p.category = c.name AND p.status = 'published' GROUP BY c.slug")->fetchAll(PDO::FETCH_ASSOC) as $crow) {
                if (!IndexPolicy::isThinArchive((int)($crow['n'] ?? 0))) continue;
                $cslug = trim((string)($crow['slug'] ?? ''));
                if ($cslug !== '') $allowed['kategori/' . $cslug . '.html'] = true;
            }
        } catch (Throwable $e) {
        }
        return $allowed;
    }

    /**
     * 301 kaynagi olan URL'lerin cikti dosyalari (SeoGate atlama listesi).
     * '/kopya' -> 'kopya.html', '/kategori/x' -> 'kategori/x.html'.
     * @return array<string,bool>
     */
    private function redirectSourceFiles(): array
    {
        $out = [];
        try {
            if (!isset($this->pdo)) return [];
            foreach (RedirectService::allRules($this->pdo) as $r) {
                $from = trim((string)($r['from'] ?? ''));
                if ($from === '') continue;
                $norm = RedirectService::normalizePath($from);
                if ($norm === '' || $norm === '/') continue;
                $out[ltrim($norm, '/') . '.html'] = true;
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /** Yukleme dizini (storage/uploads). */
    private function uploadsDir(): string
    {
        $dir = (string)($this->config['paths']['uploads_dir'] ?? '');
        if ($dir === '') $dir = dirname($this->releasesDir) . '/uploads';
        return rtrim($dir, '/');
    }

    /**
     * Yerel gorsel yolunu (site koku goreli) diskteki dosyaya cevirir.
     * Uzak URL / data: / '..' ve bulunamayan dosya icin ''.
     */
    private function resolveImageFile(string $src): string
    {
        $src = trim($src);
        if ($src === '' || preg_match('#^(?:https?:)?//#i', $src) || str_starts_with(strtolower($src), 'data:')) return '';
        $path = (string)preg_replace('/[?#].*$/', '', $src);
        if (str_contains($path, '..')) return '';
        $rel = ltrim(str_replace('\\', '/', $path), '/');
        if ($rel === '') return '';
        $cands = [];
        if (str_starts_with($rel, 'uploads/')) {
            $cands[] = $this->uploadsDir() . '/' . substr($rel, strlen('uploads/'));
        }
        if ($this->renderReleasePath !== '') $cands[] = rtrim($this->renderReleasePath, '/') . '/' . $rel;
        $themePath = $this->renderThemePath;
        if ($themePath === '' && isset($this->renderer) && $this->renderer instanceof ThemeRenderer) {
            $themePath = $this->renderer->themePath();
        }
        if ($themePath !== '') $cands[] = rtrim($themePath, '/') . '/' . $rel;
        foreach ($cands as $c) {
            if (is_file($c)) return $c;
        }
        return '';
    }

    /**
     * Bir gorsel icin sablon tokenlari: gercek width/height + varyantlardan
     * srcset. Dosya yoksa 0/'' doner (sablon eski davranisini korur).
     * @return array{srcset:string,width:int,height:int}
     */
    private function imageTokens(string $src): array
    {
        $file = $this->resolveImageFile($src);
        $w = 0;
        $h = 0;
        if ($file !== '') {
            $info = @getimagesize($file);
            if (is_array($info)) {
                $w = (int)$info[0];
                $h = (int)$info[1];
            }
        }
        $srcset = '';
        if ($w > 0 && $file !== '') {
            $widths = ImageHelper::WIDTHS;
            $names = @scandir(dirname($file));
            if (is_array($names)) $widths = array_values(array_unique(array_merge($widths, ImageHelper::widthsFromNames($src, $names))));
            sort($widths);
            $srcset = ImageHelper::srcset($src, $w, function (string $cand): ?int {
                $f = $this->resolveImageFile($cand);
                if ($f === '') return null;
                $i = @getimagesize($f);
                return is_array($i) ? (int)$i[0] : 0;
            }, $widths);
            // Tema gorselleri bazen dogrudan -WxH varyantini src yapar
            // (or. foto-1536x768.webp). Ayni kokun kardes varyantlarini srcset'e ekle.
            if ($srcset === '' && isset($names) && is_array($names)) {
                $srcset = $this->namedVariantSrcset($src, $names);
            }
        }
        return ['srcset' => $srcset, 'width' => $w, 'height' => $h];
    }

    /**
     * -WxH adli tema varyantlari icin srcset (or. genis-1536x768.webp ->
     * genis-768x512.webp 768w, genis-1152x768.webp 1152w, genis-1536x768.webp 1536w).
     * @param list<string> $names ayni klasordeki dosya adlari
     */
    private function namedVariantSrcset(string $src, array $names): string
    {
        $noQ = (string)preg_replace('/[?#].*$/', '', trim($src));
        $base = basename($noQ);
        if (!preg_match('/^(.+)-(\d+)x(\d+)\.[a-z0-9]+$/i', $base, $bm)) return '';
        $stem = $bm[1];
        $mainW = (int)$bm[2];
        $ext = pathinfo($base, PATHINFO_EXTENSION);
        $dirUrl = dirname($noQ);
        $cands = [];
        foreach ($names as $n) {
            if (!preg_match('/^' . preg_quote($stem, '/') . '-(\d+)x(\d+)\.' . preg_quote($ext, '/') . '$/i', (string)$n, $nm)) continue;
            $vw = (int)$nm[1];
            if ($vw < 100 || $vw > 4000) continue;
            $url = ($dirUrl === '.' || $dirUrl === '' ? '' : rtrim($dirUrl, '/') . '/') . $n;
            $cands[$vw] = $url . ' ' . $vw . 'w';
        }
        if ($mainW > 0) $cands[$mainW] = trim($src) . ' ' . $mainW . 'w';
        if (count($cands) < 2) return '';
        ksort($cands);
        return implode(', ', $cands);
    }

    /**
     * Kardes varyanti olmayan yerel tema gorseli icin yayin klasorunde kucuk
     * WebP varyantlari uretir ve srcset dondurur (or. 960px -> -480/-720).
     * Yalnizca release kopyasina yazar; kaynak tema dosyasina dokunmaz.
     */
    private function generatedSrcset(string $main, string $src, int $w, int $h): string
    {
        if ($w < 200 || $h < 100) return '';
        $ext = strtolower((string)pathinfo($main, PATHINFO_EXTENSION));
        if (!in_array($ext, ['webp', 'jpg', 'jpeg', 'png'], true)) return '';
        if (!function_exists('imagecreatefrom' . ($ext === 'webp' ? 'webp' : ($ext === 'png' ? 'png' : 'jpeg')))) return '';
        $loader = $ext === 'webp' ? 'imagecreatefromwebp' : ($ext === 'png' ? 'imagecreatefrompng' : 'imagecreatefromjpeg');
        $im = @$loader($main);
        if (!$im) return '';
        $noQ = (string)preg_replace('/[?#].*$/', '', trim($src));
        $dirUrl = dirname($noQ);
        $base = basename($noQ);
        $stem = (string)preg_replace('/\.[a-z0-9]+$/i', '', $base);
        $dir = dirname($main);
        $cands = [$w => trim($src) . ' ' . $w . 'w'];
        $targets = [];
        foreach ([0.5, 0.75] as $ratio) {
            $tw = (int)round($w * $ratio);
            if ($tw >= 100 && $tw <= $w - 40) $targets[$tw] = true;
        }
        foreach (array_keys($targets) as $tw) {
            $file = $dir . '/' . $stem . '-' . $tw . '.webp';
            if (!is_file($file)) {
                $sc = @imagescale($im, $tw, max(1, (int)round($h * $tw / $w)));
                if ($sc) {
                    @imagewebp($sc, $file, 82);
                    imagedestroy($sc);
                }
            }
            if (is_file($file)) {
                $url = ($dirUrl === '.' || $dirUrl === '' ? '' : rtrim($dirUrl, '/') . '/') . $stem . '-' . $tw . '.webp';
                $cands[$tw] = $url . ' ' . $tw . 'w';
            }
        }
        imagedestroy($im);
        if (count($cands) < 2) return '';
        ksort($cands);
        return implode(', ', $cands);
    }

    /**
     * Icon fontlari SVG sprite'a cevirir. storage/icon-sprite.json (sinif ->
     * sembol eslemesi) varsa ikon <i>/<span> etiketleri <svg><use> ile
     * degistirilir, sprite release/assets'e kopyalanir, icon font aileleri
     * CSS'ten temizlenir. $final=true yalnizca override CSS'i yazar + linki basar.
     */
    private function applyIconSprite(string $releasePath, bool $final = false): int
    {
        $storage = rtrim((string)($this->config['paths']['storage'] ?? dirname($this->releasesDir)), '/');
        $cfgFile = $storage . '/icon-sprite.json';
        $spriteFile = $storage . '/icon-sprite.svg';
        $cssFile = $storage . '/icon-sprite.css';
        if (!is_file($cfgFile) || !is_file($spriteFile)) return 0;
        $cfg = json_decode((string)@file_get_contents($cfgFile), true);
        if (!is_array($cfg)) return 0;
        $releasePath = rtrim($releasePath, '/');
        $assets = $releasePath . '/assets';
        if (!is_dir($assets)) @mkdir($assets, 0755, true);
        $spriteUrl = (string)($cfg['sprite_url'] ?? '/assets/icons-sprite.svg');
        $cssUrl = (string)($cfg['css_url'] ?? '/assets/icons-sprite.css');

        if (!$final) {
            @copy($spriteFile, $assets . '/icons-sprite.svg');
            $classes = (array)($cfg['classes'] ?? []);
            $fa = (array)($cfg['fa'] ?? []);
            $faBases = (array)($cfg['fa_bases'] ?? []);
            $drop = array_values(array_filter(array_map('strval', (array)($cfg['drop_families'] ?? []))));
            $ctxByClass = [];
            foreach ((array)($cfg['contexts'] ?? []) as $c) {
                if (is_array($c) && isset($c['class'], $c['parent'], $c['symbol'])) {
                    $ctxByClass[(string)$c['class']][] = ['parent' => (string)$c['parent'], 'symbol' => (string)$c['symbol']];
                }
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath) + 1));
                if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
                $path = $file->getPathname();
                $html = (string)file_get_contents($path);
                $orig = $html;
                if (preg_match_all('/<(i|span)\b([^>]*)>\s*<\/\1>/i', $html, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    for ($i = count($mm) - 1; $i >= 0; $i--) {
                        $tag = strtolower((string)$mm[$i][1][0]);
                        $attrs = (string)$mm[$i][2][0];
                        $offset = (int)$mm[$i][0][1];
                        $whole = (string)$mm[$i][0][0];
                        if (preg_match('/\bhi-icon\b/i', $attrs)) continue;
                        if (!preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/i', $attrs, $cm)) continue;
                        $cls = preg_split('/\s+/', trim($cm[2])) ?: [];
                        $symbol = null;
                        foreach ($cls as $c) if (isset($classes[$c])) { $symbol = (string)$classes[$c]; break; }
                        if ($symbol === null) {
                            $fam = null;
                            foreach ($cls as $c) if (isset($faBases[$c])) { $fam = (string)$faBases[$c]; break; }
                            if ($fam !== null) {
                                $kind = stripos($fam, 'Brands') !== false ? 'brands' : 'free';
                                foreach ($cls as $c) {
                                    if (isset($fa[$c]) && is_array($fa[$c]) && !empty($fa[$c][$kind])) { $symbol = (string)$fa[$c][$kind]; break; }
                                }
                            }
                        }
                        if ($symbol === null) {
                            foreach ($cls as $c) {
                                if (empty($ctxByClass[$c])) continue;
                                $pre = substr($html, max(0, $offset - 900), min(900, $offset));
                                $bestPos = -1;
                                foreach ($ctxByClass[$c] as $rule) {
                                    if (preg_match_all('/class\s*=\s*["\'][^"\']*\b' . preg_quote($rule['parent'], '/') . '\b[^"\']*["\']/i', $pre, $pm, PREG_OFFSET_CAPTURE)) {
                                        $pos = (int)end($pm[0])[1];
                                        if ($pos > $bestPos) { $bestPos = $pos; $symbol = $rule['symbol']; }
                                    }
                                }
                                if ($symbol !== null) break;
                            }
                        }
                        if ($symbol === null) continue;
                        $styleAttr = '';
                        if (preg_match('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $attrs, $sm)) $styleAttr = ' style="' . $sm[2] . '"';
                        $repl = '<' . $tag . ' class="hi-icon" aria-hidden="true"' . $styleAttr
                            . '><svg class="hi-svg" width="1em" height="1em" aria-hidden="true" focusable="false"><use href="' . htmlspecialchars($spriteUrl, ENT_QUOTES) . '#' . htmlspecialchars($symbol, ENT_QUOTES) . '"></use></svg></' . $tag . '>';
                        $html = substr($html, 0, $offset) . $repl . substr($html, $offset + strlen($whole));
                    }
                }
                if ($drop !== []) {
                    $html = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', function (array $sm) use ($drop): string {
                        return $sm[1] . $this->stripIconFamiliesCss($sm[2], $drop) . $sm[3];
                    }, $html) ?? $html;
                }
                if ($html !== $orig) file_put_contents($path, $html);
            }
            if ($drop !== []) {
                $it2 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assets, FilesystemIterator::SKIP_DOTS));
                foreach ($it2 as $file) {
                    if (!$file->isFile() || strtolower($file->getExtension()) !== 'css') continue;
                    if ($file->getFilename() === 'icons-sprite.css') continue;
                    $path = $file->getPathname();
                    $css = (string)file_get_contents($path);
                    $new = $this->stripIconFamiliesCss($css, $drop);
                    if ($new !== $css) file_put_contents($path, $new);
                }
            }
            return 1;
        }

        if (is_file($cssFile)) @copy($cssFile, $assets . '/icons-sprite.css');
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath) + 1));
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            $path = $file->getPathname();
            $html = (string)file_get_contents($path);
            if (stripos($html, $cssUrl) !== false || stripos($html, '</head>') === false) continue;
            $link = '<link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES) . '">' . "\n";
            $html = (string)preg_replace('#</head>#i', $link . '</head>', $html, 1);
            file_put_contents($path, $html);
        }
        return 1;
    }

    /**
     * Sayfada yuklenen yerel script'lerden biri digerinin tamamini zaten
     * iceriyorsa (or. i18n.js -> main.js icine gomulmus) ya da ayni dosya iki
     * kez cagriliyorsa gereksiz etiketi kaldirir. Iki etiket arasinda inline
     * script varsa erken bagimlilik bozulmasin diye dokunmaz.
     */
    private function pruneRedundantScripts(string $releasePath): int
    {
        $releasePath = rtrim($releasePath, '/');
        $cache = [];
        $changed = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath) + 1));
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            $path = $file->getPathname();
            $html = (string)file_get_contents($path);
            if (!preg_match_all('/<script\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1[^>]*>\s*<\/script>/i', $html, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
            $entries = [];
            foreach ($mm as $m) {
                $url = html_entity_decode((string)$m[2][0]);
                $clean = (string)preg_replace('/[?#].*$/', '', $url);
                if ($clean === '') continue;
                $cands = [];
                if (str_starts_with($clean, '/')) $cands[] = $releasePath . '/' . ltrim($clean, '/');
                else {
                    $cands[] = dirname($path) . '/' . $clean;
                    $cands[] = $releasePath . '/' . ltrim($clean, '/');
                }
                $local = '';
                foreach ($cands as $cand) {
                    if (is_file($cand)) { $local = realpath($cand) ?: $cand; break; }
                }
                if ($local === '') continue;
                if (!isset($cache[$local])) $cache[$local] = (string)file_get_contents($local);
                $content = $cache[$local];
                if (strlen($content) < 100) continue;
                $entries[] = [
                    'offset' => (int)$m[0][1],
                    'len' => strlen((string)$m[0][0]),
                    'path' => $local,
                    'content' => $content,
                ];
            }
            $n = count($entries);
            if ($n < 2) continue;
            $remove = [];
            for ($i = 0; $i < $n; $i++) {
                if (isset($remove[$i])) continue;
                for ($j = $i + 1; $j < $n; $j++) {
                    if (isset($remove[$j])) continue;
                    $ci = $entries[$i]['content'];
                    $cj = $entries[$j]['content'];
                    if ($ci === $cj) { $remove[$j] = true; continue; }
                    if (strlen($ci) >= 200 && strpos($cj, $ci) !== false) {
                        $from = $entries[$i]['offset'] + $entries[$i]['len'];
                        $between = substr($html, $from, max(0, $entries[$j]['offset'] - $from));
                        if (stripos($between, '<script') === false) { $remove[$i] = true; break; }
                    }
                    if (strlen($cj) >= 200 && strpos($ci, $cj) !== false) { $remove[$j] = true; continue; }
                }
            }
            if ($remove === []) continue;
            $ks = array_keys($remove);
            rsort($ks);
            foreach ($ks as $k) {
                $html = substr($html, 0, $entries[$k]['offset']) . substr($html, $entries[$k]['offset'] + $entries[$k]['len']);
            }
            file_put_contents($path, $html);
            $changed++;
        }
        return $changed;
    }

    /** Inline HTML style'lari (style="..." ve <style>) font_family_map ile cevirir. */
    private function applyFontFamilyMapToHtml(string $releasePath): int
    {
        try {
            $raw = (string)$this->pdo->query("SELECT v FROM settings WHERE k = 'font_family_map' LIMIT 1")->fetchColumn();
            $map = $raw !== '' ? json_decode($raw, true) : null;
        } catch (Throwable $e) {
            return 0;
        }
        if (!is_array($map) || $map === []) return 0;
        $releasePath = rtrim($releasePath, '/');
        $changed = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath) + 1));
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            $path = $file->getPathname();
            $html = (string)file_get_contents($path);
            $orig = $html;
            $html = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', static function (array $m) use ($map): string {
                return $m[1] . FontPipeline::applyFamilyMap($m[2], $map) . $m[3];
            }, $html) ?? $html;
            $html = preg_replace_callback('/(\bstyle\s*=\s*)(["\'])(.*?)\2/is', static function (array $m) use ($map): string {
                $val = str_replace(['&quot;', '&#39;'], ["'", "'"], $m[3]);
                return $m[1] . $m[2] . FontPipeline::applyFamilyMap($val, $map) . $m[2];
            }, $html) ?? $html;
            if ($html !== $orig) { file_put_contents($path, $html); $changed++; }
        }
        return $changed;
    }

    /** @param list<string> $families */
    private function stripIconFamiliesCss(string $css, array $families): string
    {
        if ($families === [] || $css === '') return $css;
        $css = preg_replace_callback('/@font-face\s*\{[^}]*\}/i', static function (array $m) use ($families): string {
            foreach ($families as $f) {
                if (preg_match('/font-family\s*:\s*["\']?' . preg_quote($f, '/') . '["\']?\s*(?:;|\})/i', $m[0])) return '';
            }
            return $m[0];
        }, $css) ?? $css;
        $css = preg_replace_callback('/([;{])\s*font-family\s*:\s*([^;}]+)/i', static function (array $m) use ($families): string {
            foreach ($families as $f) {
                if (stripos($m[2], $f) !== false) return $m[1];
            }
            return $m[0];
        }, $css) ?? $css;
        return $css;
    }

    /**
     * CSS hatti (Katman 3): yayindaki assets/**\/*.css dosyalarini kucultur,
     * tum yayin metninde (HTML + CSS) aile adi hic gecmeyen @font-face
     * bloklarini siler, sayfalarda karsiligi olmayan kural/secicileri budar ve
     * gomulu data-URI fontlari raporlar. Kuculmeyen dosyanin uzerine yazmaz.
     * @return array<string,mixed> rapor (optimizeCss raporu)
     */
    private function optimizeCss(string $releasePath): array
    {
        $report = [
            'version' => 1,
            'generated_at' => date('c'),
            'files' => 0,
            'bytes_before' => 0,
            'bytes_after' => 0,
            'saved_bytes' => 0,
            'removed_faces' => 0,
            'data_uri_fonts' => [],
            'extracted_fonts' => [],
            'extracted_count' => 0,
            'extracted_bytes' => 0,
            'extract_skipped' => 0,
            'prune' => ['files' => 0, 'skipped_files' => 0, 'removed_rules' => 0, 'kept_rules' => 0, 'removed_bytes' => 0, 'removed_keyframes' => 0, 'removed_vars' => 0],
            'fonts' => ['faces' => 0, 'removed_unicode' => 0, 'removed_unused' => 0, 'display_added' => 0, 'sources_trimmed' => 0],
            'empty_css_links' => 0,
            'merged_css' => ['pages' => 0, 'bundles' => 0, 'files_removed' => 0, 'links_removed' => 0],
            'dead_css' => ['files' => 0, 'bytes' => 0],
        ];
        $extractedFonts = [];
        $fontFamilyMap = [];
        try {
            $rawMap = (string)$this->pdo->query("SELECT v FROM settings WHERE k = 'font_family_map' LIMIT 1")->fetchColumn();
            $decodedMap = $rawMap !== '' ? json_decode($rawMap, true) : null;
            if (is_array($decodedMap)) $fontFamilyMap = $decodedMap;
        } catch (Throwable $e) {
        }
        $releasePath = rtrim($releasePath, '/');
        $assetsDir = $releasePath . '/assets';
        if (!is_dir($assetsDir)) return $report;

        // HTML belgeleri (CssUsage + karakter kumesi + bos link temizligi icin).
        $htmlDocs = [];        // rel => html
        $htmlPaths = [];       // rel => mutlak yol
        $htmlIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($htmlIt as $f) {
            if (!$f->isFile() || strtolower($f->getExtension()) !== 'html') continue;
            $rel = ltrim(substr($f->getPathname(), strlen($releasePath)), '/');
            $htmlDocs[$rel] = (string)@file_get_contents($f->getPathname());
            $htmlPaths[$rel] = $f->getPathname();
        }
        // JS metni: runtime'da eklenen sinif adlari (capture.js map, tema JS).
        $jsCorpus = '';
        $jsIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($jsIt as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'js') $jsCorpus .= "\n" . (string)@file_get_contents($f->getPathname());
        }
        $cssFiles = [];
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assetsDir, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'css') $cssFiles[] = $f->getPathname();
        }
        sort($cssFiles);
        // Kullanim corpus'u (33 MB HTML+CSS) artik tutulmuyor: kullanilmayan
        // font yuzleri asagida FontPipeline::usage() aile/agirlik kumesiyle
        // belirleniyor (CLI bellek limiti 128 MB; corpus kopyasi limiti asiyordu).
        // Hangi CSS hangi sayfalarda kullaniliyor? <link> baglantilari + JS'in
        // enjekte ettigi sayfa CSS haritasi (capture.js: pageAssets).
        $cssPages = self::cssPageMap($htmlDocs, $htmlPaths, $jsCorpus, $releasePath);
        $usageAll = null;
        $allCount = count($htmlDocs);
        $htmlText = implode("\n", $htmlDocs);
        // Karakter kumesi sayfalarin HTML metninden cikarilir (unicode-range elemesi).
        $fontCodes = CssPipeline::textCodepoints($htmlText);

        $prunedCss = [];   // rel => pass-1 sonucu (kural/degisken budama sonrasi CSS)
        $origBytes = [];   // rel => dosyanin bastaki bayt sayisi
        $pathByRel = [];
        // Kullanilmayan sayfa CSS'leri (capture kalintisi): hicbir HTML ya da JS
        // haritasinda gecmeyen assets/css/pages/*.css dosyalari. Simdi silinir;
        // aksi halde pass-2 font kullanim taramasina girip silinmesi gereken
        // @font-face'leri "kullaniliyor" gosterirler.
        $deadSet = [];
        foreach ($cssFiles as $cf) {
            $rel = ltrim(substr($cf, strlen($releasePath)), '/');
            if (str_starts_with($rel, 'assets/css/pages/') && !isset($cssPages[$rel])) $deadSet[$rel] = true;
        }
        foreach ($cssFiles as $cf) {
            $orig = (string)@file_get_contents($cf);
            if (trim($orig) === '') continue;
            $rel = ltrim(substr($cf, strlen($releasePath)), '/');
            if (isset($deadSet[$rel])) {
                $report['dead_css']['files']++;
                $report['dead_css']['bytes'] += strlen($orig);
                @unlink($cf);
                continue;
            }
            $pathByRel[$rel] = $cf;
            $origBytes[$rel] = strlen($orig);
            $min = CssPipeline::minify($orig);
            // Gomulu (data-URI) @font-face fontlari release icindeki gercek
            // dosyaya cikar: CSS kuculur, font ayri onbelleklenir, PerfGate'in
            // font_data_uri + css_size uyarilari kaynaktan susar.
            $ex = CssPipeline::extractDataUriFonts($min, $rel, $releasePath);
            $new = $ex['css'];
            if ($fontFamilyMap !== []) $new = FontPipeline::applyFamilyMap($new, $fontFamilyMap);
            $new = CssPipeline::dedupe($new);
            foreach ($ex['files'] as $ef) $extractedFonts[$ef['file']] = $ef;
            $report['extracted_count'] += $ex['replaced'];
            $report['extract_skipped'] += $ex['skipped'];

            // Kullanilmayan kural budama: dosyayi yalnizca onu kullanan
            // sayfalarin DOM'una karsi olc (site.css -> tum sayfalar,
            // sayfa CSS'i -> o sayfa). Sayfa eslesmesi yoksa dokunma.
            $pages = $cssPages[$rel] ?? [];
            if ($pages !== [] && $new !== '') {
                if (count($pages) >= $allCount) {
                    if ($usageAll === null) $usageAll = new CssUsage(array_values($htmlDocs), $jsCorpus);
                    $usage = $usageAll;
                } else {
                    $docs = [];
                    foreach ($pages as $pr) { if (isset($htmlDocs[$pr])) $docs[] = $htmlDocs[$pr]; }
                    $usage = new CssUsage($docs, $jsCorpus);
                }
                $rulePrune = CssPipeline::pruneUnused($new, $usage);
                $new = $rulePrune['css'];
                $report['prune']['files']++;
                $report['prune']['removed_rules'] += $rulePrune['removed'];
                $report['prune']['kept_rules'] += $rulePrune['kept'];
                $report['prune']['removed_bytes'] += $rulePrune['removed_bytes'];
                $report['prune']['removed_keyframes'] += $rulePrune['removed_keyframes'];
                // Kullanilmayan CSS ozel degiskenleri (--x): tanim var, var(--x) yok.
                $varPrune = CssPipeline::pruneUnusedVars($new, $htmlText . "\n" . $jsCorpus);
                if ($varPrune['removed'] > 0) {
                    $new = $varPrune['css'];
                    $report['prune']['removed_vars'] += $varPrune['removed'];
                }
            } else {
                $report['prune']['skipped_files']++;
            }

            $du = CssPipeline::dataUriFonts($new);
            if ($du['count'] > 0) {
                $report['data_uri_fonts'][] = ['file' => $rel, 'count' => $du['count'], 'bytes' => $du['bytes']];
            }
            $report['files']++;
            $report['bytes_before'] += strlen($orig);
            $prunedCss[$rel] = $new;
        }

        // Pass 2: @font-face ince ayar. Kullanim (aile/agirlik) ARTIK BUDANMIS
        // CSS'ten hesaplanir: kural budamasi bir ikon ailesinin son kullanimini
        // sildiyse o ailenin @font-face'leri de duser (yoksa PerfGate'in
        // font_unused uyarisi kalir). Sayfa icindeki inline style font-family
        // beyanlari da (ornek: style="font-family:'FontAwesome'") kullanima girer.
        $fontFams = [];
        $fontWeightSet = [];
        $famWeights = [];
        foreach ($prunedCss as $cssText) {
            $u = FontPipeline::usage($cssText);
            foreach ((array)$u['families'] as $f) $fontFams[(string)$f] = true;
            foreach ((array)$u['weights'] as $w) $fontWeightSet[(int)$w] = true;
            // Aile bazli agirliklar: her ailenin gercekten kullandigi font-weight
            // kumesi (font: kisayolu dahil). Global kume, ikon ailelerinin
            // kullanmadigi agirliklari (ör. FA regular 400) canli tutuyordu.
            foreach (FontPipeline::familyWeights($cssText) as $fam => $ws) {
                foreach ($ws as $w => $_) $famWeights[(string)$fam][(int)$w] = true;
            }
        }
        $uHtml = FontPipeline::usage($htmlText);
        foreach ((array)$uHtml['families'] as $f) $fontFams[(string)$f] = true;
        foreach ((array)$uHtml['weights'] as $w) $fontWeightSet[(int)$w] = true;
        $fontUsage = ['families' => array_keys($fontFams), 'weights' => array_keys($fontWeightSet), 'root_family' => '', 'family_weights' => $famWeights];
        foreach ($prunedCss as $rel => $cssText) {
            $faceOpt = CssPipeline::optimizeFontFaces($cssText, $fontCodes, $fontUsage);
            foreach (['faces', 'removed_unicode', 'removed_unused', 'display_added', 'sources_trimmed'] as $fk) {
                $report['fonts'][$fk] += $faceOpt[$fk];
            }
            // removed_faces: kullanimda olmadigi icin silinen @font-face sayisi
            // (eski corpus-taramali sayimin yerini alir).
            $report['removed_faces'] += $faceOpt['removed_unused'];
            $prunedCss[$rel] = $faceOpt['css'];
        }

        // Yazim: yalniz kuculen dosyanin uzerine yaz.
        foreach ($prunedCss as $rel => $final) {
            $origLen = $origBytes[$rel] ?? 0;
            if (strlen($final) < $origLen) {
                file_put_contents($pathByRel[$rel], $final);
                $report['bytes_after'] += strlen($final);
            } else {
                $report['bytes_after'] += $origLen;
            }
        }
        $report['saved_bytes'] = $report['bytes_before'] - $report['bytes_after'];
        $report['extracted_fonts'] = array_values($extractedFonts);
        $report['extracted_bytes'] = array_sum(array_column($report['extracted_fonts'], 'bytes'));

        // CSS birleştirme: bir sayfadaki yerel stylesheet linkleri (ayni dizinde
        // ve media'si ekran/print disi degilse) LINK SIRASINI koruyarak tek
        // dosyada toplanir. Amac: render-blocking stylesheet sayisini 2'nin
        // altina indirmek (PerfGate css_files butcesi). Bundle dosyasi: varsa
        // assets/css/site.css, yoksa ilk linklenen dosya. Baska sayfada hala
        // linklenen dosyalar silinmez.
        $mergedCss = self::mergeLinkedCss($releasePath, $htmlDocs, $htmlPaths);
        if ($mergedCss !== null) {
            foreach ($mergedCss as $k => $v) $report['merged_css'][$k] += $v;
        }

        // Bos CSS baglantisi: 0 baytlik (ya da dosyasi olmayan) stylesheet
        // <link>'i tarayicida bosuna render-blocking istek. HTML'den dusur.
        foreach ($htmlDocs as $rel => $html) {
            if (!isset($htmlPaths[$rel])) continue;
            $newHtml = $html;
            $removedLinks = 0;
            $newHtml = (string)preg_replace_callback('/[ \t]*<link\b[^>]*>/i', static function (array $lm) use ($rel, $htmlPaths, $releasePath, &$removedLinks): string {
                $tag = $lm[0];
                if (!preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) return $tag;
                if (!preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $hm)) return $tag;
                $href = html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (preg_match('#^(?:https?:)?//#i', $href)) return $tag;
                $cssRel = self::resolveReleasePath($href, $rel, $htmlPaths, $releasePath);
                if ($cssRel === '') return $tag;
                $path = $releasePath . '/' . $cssRel;
                if (is_file($path) && (int)filesize($path) > 0) return $tag;
                $removedLinks++;
                return '';
            }, $newHtml);
            if ($removedLinks > 0) {
                file_put_contents($htmlPaths[$rel], $newHtml);
                $report['empty_css_links'] += $removedLinks;
            }
        }

        // Ikon fontlari -> SVG sprite (assets/icons/sprite.svg): @font-face
        // bloklari ve font dosyalari duser, kurallar mask'li ikona doner.
        // fontTools yoksa (or. CI) hicbir seye dokunmaz, rapor 'skipped' der.
        $iconCss = [];
        $iconCssPaths = [];
        $cssIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($cssIt as $cf) {
            if (!$cf->isFile() || strtolower($cf->getExtension()) !== 'css') continue;
            $rel = ltrim(substr($cf->getPathname(), strlen($releasePath)), '/');
            $iconCss[$rel] = (string)@file_get_contents($cf->getPathname());
            $iconCssPaths[$rel] = $cf->getPathname();
        }
        if ($iconCss !== []) {
            $iconStats = IconSpritePipeline::convert($releasePath, $iconCss, $htmlDocs, $htmlPaths);
            foreach ($iconCss as $rel => $text) {
                if (!isset($iconCssPaths[$rel])) continue;
                if ($text !== (string)@file_get_contents($iconCssPaths[$rel])) {
                    file_put_contents($iconCssPaths[$rel], $text);
                }
            }
            $report['icons'] = $iconStats;
        }

        // Kullanilmayan sayfa CSS'leri dongunun basinda silinmisti (dead_css).
        return $report;
    }

    /**
     * Sayfa basina yerel stylesheet linklerini (ayni dizindeki, ekran/print
     * media'si olan ya da media'si olmayan) LINK SIRASINI koruyarak tek
     * dosyada birlestirir. PerfGate `css_files` butcesi (<=2) icin render-
     * blocking stylesheet sayisini dusurur.
     *
     * Bundle dosyasi: linklenenler arasinda assets/css/site.css varsa o, yoksa
     * ilk linklenen dosya. Sayfanin ilk mergeable link etiketi bundle'in
     * etiketiyle degistirilir, digerleri HTML'den cikarilir. Birlesen dosya
     * baska bir sayfada hala linkliyse silinmez.
     *
     * @param array<string,string> $htmlDocs rel => html (guncellenir)
     * @param array<string,string> $htmlPaths rel => mutlak yol
     * @return array{pages:int,bundles:int,files_removed:int,links_removed:int}|null
     */
    private static function mergeLinkedCss(string $releasePath, array &$htmlDocs, array $htmlPaths): ?array
    {
        $releasePath = rtrim($releasePath, '/');
        $stat = ['pages' => 0, 'bundles' => 0, 'files_removed' => 0, 'links_removed' => 0];
        $bundleOrder = [];     // bundleRel => [rel, ...] (link sirasi)
        $referencedAfter = []; // rel => true (birlesme sonrasi bir sayfada linkli)

        foreach ($htmlDocs as $htmlRel => $html) {
            if (stripos($html, 'stylesheet') === false) continue;
            $order = [];
            $tagByRel = [];
            if (preg_match_all('/<link\b[^>]*>/i', $html, $m)) {
                foreach ($m[0] as $tag) {
                    if (!preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) continue;
                    if (preg_match('/\bmedia\s*=\s*["\'][^"\']*\b(print|speech)\b/i', $tag)) continue;
                    if (!preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $hm)) continue;
                    $href = html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (preg_match('#^(?:https?:)?//#i', $href) || stripos($href, 'data:') === 0) continue;
                    $cssRel = self::resolveReleasePath($href, $htmlRel, $htmlPaths, $releasePath);
                    if ($cssRel === '') continue;
                    if (!isset($tagByRel[$cssRel])) {
                        $tagByRel[$cssRel] = $tag;
                        $order[] = $cssRel;
                    }
                }
            }
            $canMerge = count($order) >= 2 && count(array_unique(array_map('dirname', $order))) === 1;
            if (!$canMerge) {
                foreach ($order as $r) $referencedAfter[$r] = true;
                continue;
            }
            $bundleRel = in_array('assets/css/site.css', $order, true) ? 'assets/css/site.css' : $order[0];
            if (!isset($bundleOrder[$bundleRel])) $bundleOrder[$bundleRel] = $order;
            $survivorTag = $tagByRel[$bundleRel];
            $relByTag = [];
            foreach ($tagByRel as $r => $t) if (!isset($relByTag[$t])) $relByTag[$t] = $r;
            $firstDone = false;
            $linksRemoved = 0;
            $html2 = (string)preg_replace_callback('/[ \t]*<link\b[^>]*>/i', static function (array $lm) use (&$firstDone, &$linksRemoved, $relByTag, $order, $survivorTag): string {
                $tag = ltrim($lm[0], " \t");
                $rel = $relByTag[$tag] ?? null;
                if ($rel === null || !in_array($rel, $order, true)) return $lm[0];
                if (!$firstDone) {
                    $firstDone = true;
                    return $survivorTag;
                }
                $linksRemoved++;
                return '';
            }, $html);
            if ($linksRemoved > 0) {
                $htmlDocs[$htmlRel] = $html2;
                if (isset($htmlPaths[$htmlRel])) file_put_contents($htmlPaths[$htmlRel], $html2);
                $stat['pages']++;
                $stat['links_removed'] += $linksRemoved;
                $referencedAfter[$bundleRel] = true;
            } else {
                foreach ($order as $r) $referencedAfter[$r] = true;
            }
        }

        foreach ($bundleOrder as $bundleRel => $rels) {
            if (!isset($referencedAfter[$bundleRel])) continue;
            $css = '';
            foreach ($rels as $rel) {
                $css .= "\n" . (string)@file_get_contents($releasePath . '/' . $rel);
            }
            file_put_contents($releasePath . '/' . $bundleRel, ltrim($css, "\n"));
            $stat['bundles']++;
            foreach ($rels as $rel) {
                if ($rel === $bundleRel || isset($referencedAfter[$rel])) continue;
                if (is_file($releasePath . '/' . $rel) && @unlink($releasePath . '/' . $rel)) $stat['files_removed']++;
            }
        }
        return $stat['bundles'] > 0 ? $stat : null;
    }

    /**
     * CSS dosyasi (release'e gore rel) -> onu kullanan HTML dosyalari (rel).
     * Iki kaynak: HTML'deki <link rel=stylesheet href> ve JS'in sayfa CSS
     * haritasi (capture.js pageAssets: "slug":["/assets/css/pages/x.css"]).
     * @param array<string,string> $htmlDocs rel => html
     * @param array<string,string> $htmlPaths rel => mutlak yol
     * @return array<string,array<int,string>>
     */
    public static function cssPageMap(array $htmlDocs, array $htmlPaths, string $jsCorpus, string $releasePath): array
    {
        $map = [];
        $slugToRel = [];
        foreach (array_keys($htmlDocs) as $rel) {
            $slug = $rel === 'index.html' ? 'home' : (string)preg_replace('/\.html$/i', '', $rel);
            $slugToRel[$slug] = $rel;
        }
        foreach ($htmlDocs as $rel => $html) {
            if (!preg_match_all('/<link\b[^>]*>/i', $html, $m)) continue;
            foreach ($m[0] as $tag) {
                if (!preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) continue;
                if (!preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $hm)) continue;
                $href = html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $cssRel = self::resolveReleasePath($href, $rel, $htmlPaths, $releasePath);
                if ($cssRel !== '') $map[$cssRel][$rel] = true;
            }
        }
        // capture.js pageAssets: "slug":["/assets/css/pages/sheet-x.css", ...]
        if ($jsCorpus !== '' && preg_match_all('/"([^"{}]+)"\s*:\s*\[([^\]]+)\]/', $jsCorpus, $jm, PREG_SET_ORDER)) {
            foreach ($jm as $hit) {
                $slug = trim($hit[1]);
                $rel = $slugToRel[$slug] ?? '';
                if ($rel === '') continue;
                if (!preg_match_all('/"([^"]+\.css(?:\?[^"]*)?)"/i', $hit[2], $cm)) continue;
                foreach ($cm[1] as $href) {
                    $cssRel = ltrim((string)preg_replace('/[?#].*$/', '', $href), '/');
                    if ($cssRel !== '' && isset($htmlDocs[$rel])) $map[$cssRel][$rel] = true;
                }
            }
        }
        $out = [];
        foreach ($map as $cssRel => $rels) $out[$cssRel] = array_keys($rels);
        return $out;
    }

    /** href'i release icindeki CSS yoluna cevirir (kok ya da sayfa dizini goreli, `..` destekli). */
    private static function resolveReleasePath(string $href, string $htmlRel, array $htmlPaths, string $releasePath): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('#^(?:https?:)?//#i', $href) || str_starts_with($href, 'data:')) return '';
        $path = (string)preg_replace('/[?#].*$/', '', $href);
        $path = rawurldecode($path);
        $candidates = [];
        $candidates[] = ltrim($path, '/');
        if ($htmlRel !== '' && !str_starts_with($path, '/')) {
            // Alt dizin sayfalari (kategori/x.html) "../assets/css/site.css" yazar;
            // goreli yolu normalestir (.. pop) ki birlesme/budama bu sayfalari da kapsasin.
            $dir = dirname($htmlRel);
            $joined = ($dir === '.' || $dir === '' ? '' : $dir . '/') . $path;
            $norm = self::normalizeRelPath($joined);
            if ($norm !== '') $candidates[] = $norm;
        }
        foreach ($candidates as $cand) {
            if ($cand !== '' && str_contains($cand, '..')) continue;
            if (is_file($releasePath . '/' . $cand)) return $cand;
        }
        return '';
    }

    /** 'kategori/../assets/css/x.css' -> 'assets/css/x.css'; kok disina cikan yol -> ''. */
    private static function normalizeRelPath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') {
                if ($parts === []) return '';
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    /**
     * Kritik font preload'u: sayfada as="font" preload yoksa, CSS'teki
     * @font-face analizine gore govde ailesinin TEK woff2 dosyasini <head>'e
     * preload olarak ekler. Tema zaten preload koyduysa dokunmaz; data-URI
     * ya da uzak font kullanan sayfalar atlanir. stampAssetVersions'tan once
     * calisir; boylece eklenen URL de surumlenir.
     * @return int Degisen HTML dosyasi sayisi
     */
    private function injectFontPreloads(string $releasePath): int
    {
        $changed = 0;
        $releasePath = rtrim($releasePath, '/');
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $path = $file->getPathname();
            $rel = ltrim(str_replace('\\', '/', substr($path, strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/') || $rel === '404.html') continue;
            $html = (string)@file_get_contents($path);
            if ($html === '' || stripos($html, '<html') === false) continue;
            if (preg_match('/<link\b[^>]*\bas\s*=\s*["\']?font/i', $html)) continue; // tema preload koymus
            if (!preg_match('#<head[^>]*>(.*?)</head>#is', $html, $hm)) continue;
            $head = $hm[1];

            // CSS kaynaklari: bagli yerel stil dosyalari + inline <style>.
            $cssSources = []; // [release_rel css yolu, icerik]
            if (preg_match_all('/<link\b[^>]*>/i', $head, $links)) {
                foreach ($links[0] as $tag) {
                    if (!preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) continue;
                    $href = ImageHelper::attr($tag, 'href');
                    if ($href === '' || str_starts_with($href, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) continue;
                    $p = (string)preg_replace('/[?#].*$/', '', $href);
                    $cssRel = str_starts_with($p, '/') ? ltrim($p, '/') : ImageHelper::normalizeRelative(dirname($rel) === '.' ? '' : dirname($rel) . '/', $p);
                    if ($cssRel === '' || !is_file($releasePath . '/' . $cssRel)) continue;
                    $cssSources[] = [$cssRel, (string)@file_get_contents($releasePath . '/' . $cssRel)];
                }
            }
            if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $head, $st)) {
                foreach ($st[1] as $inlineCss) $cssSources[] = [$rel, $inlineCss];
            }
            if ($cssSources === []) continue;

            $faces = [];
            $allCss = '';
            foreach ($cssSources as [$cssRel, $css]) {
                $allCss .= "\n" . $css;
                $dir = dirname($cssRel);
                $baseDir = ($dir === '.' ? '' : $dir . '/');
                foreach (FontPipeline::parseFaces($css) as $face) {
                    // CSS icindeki url'yi o CSS dosyasinin dizinine gore coz.
                    foreach ($face['srcs'] as $i => $src) {
                        $u = (string)preg_replace('/[?#].*$/', '', $src['url']);
                        $face['srcs'][$i]['rel'] = (!empty($src['data']) || str_starts_with($u, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $u))
                            ? ''
                            : (str_starts_with($u, '/') ? ltrim($u, '/') : ImageHelper::normalizeRelative($baseDir, $u));
                    }
                    $faces[] = $face;
                }
            }
            $usage = FontPipeline::usage($allCss);
            $critical = FontPipeline::criticalFile($faces, $usage, static fn(string $url): string => '');
            if ($critical === '' || !is_file($releasePath . '/' . $critical)) continue;

            $ext = strtolower(pathinfo($critical, PATHINFO_EXTENSION));
            $type = $ext === 'woff2' ? 'font/woff2' : ($ext === 'woff' ? 'font/woff' : '');
            $link = '<link rel="preload" href="/' . htmlspecialchars($critical, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" as="font"'
                . ($type !== '' ? ' type="' . $type . '"' : '')
                . ' crossorigin>';
            if (preg_match('/<link\b[^>]*\brel\s*=\s*["\']?stylesheet/i', $head)) {
                $newHead = (string)preg_replace('/(<link\b[^>]*\brel\s*=\s*["\']?stylesheet)/i', $link . "\n$1", $head, 1);
            } elseif (stripos($head, '</title>') !== false) {
                $newHead = (string)preg_replace('/<\/title>/i', "</title>\n" . $link, $head, 1);
            } else {
                $newHead = $link . "\n" . $head;
            }
            if ($newHead === $head) continue;
            $newHtml = str_replace($head, $newHead, $html);
            if ($newHtml !== $html) {
                file_put_contents($path, $newHtml);
                $changed++;
            }
        }
        return $changed;
    }

    /**
     * Yayin sonrasi gorsel optimizasyonu: her yerel <img> etiketine eksik
     * width/height (CLS 0), varyantlardan srcset, loading="lazy" (LCP'den
     * injectHeroPreloads temizler) ve decoding="async" ekler. Var olan
     * ozniteliklere dokunmaz; uzak/data gorseller degismez.
     * @return int Degisen HTML dosyasi sayisi
     */
    private function optimizeImages(string $releasePath): int
    {
        $changed = 0;
        $releasePath = rtrim($releasePath, '/');
        $uploads = $this->uploadsDir();
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $path = $file->getPathname();
            $rel = ltrim(str_replace('\\', '/', substr($path, strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            $html = (string)@file_get_contents($path);
            if ($html === '' || stripos($html, '<img') === false) continue;
            $dir = dirname($rel);
            $baseDir = ($dir === '.' || $dir === '') ? '' : $dir . '/';

            // Alt metni eksik resimler icin sayfa ipucu: h1, yoksa <title>.
            // Dosya adi anlamsizsa (IMG_1234.jpg) alt metni bundan uretilir.
            $pageAltHint = '';
            if (preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $html, $hm)) $pageAltHint = trim(html_entity_decode(strip_tags((string)preg_replace('#<[^>]+>#', ' ', $hm[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($pageAltHint === '' && preg_match('#<title\b[^>]*>(.*?)</title>#is', $html, $tm)) {
                $t = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $parts = preg_split('/\s+[-–—|]\s+/u', $t) ?: [];
                $pageAltHint = trim((string)($parts[0] ?? $t));
            }
            $resolve = static function (string $cand) use ($releasePath, $baseDir, $uploads): string {
                $c = trim($cand);
                if ($c === '' || preg_match('#^(?:https?:)?//#i', $c) || str_starts_with(strtolower($c), 'data:')) return '';
                $c = (string)preg_replace('/[?#].*$/', '', $c);
                if ($c === '') return '';
                if (str_starts_with($c, '/')) {
                    $relc = ltrim(str_replace('\\', '/', $c), '/');
                } else {
                    $relc = ImageHelper::normalizeRelative($baseDir, $c);
                }
                if ($relc === '' || str_contains($relc, '..')) return '';
                if (str_starts_with($relc, 'uploads/')) {
                    $u = $uploads . '/' . substr($relc, strlen('uploads/'));
                    if (is_file($u)) return $u;
                }
                $f = $releasePath . '/' . $relc;
                return is_file($f) ? $f : '';
            };
            $new = (string)preg_replace_callback('/<img\b[^>]*>/i', function (array $m) use ($resolve, $pageAltHint): string {
                $tag = $m[0];
                $src = ImageHelper::attr($tag, 'src');
                if ($src === '') return $tag;
                // Alt metni cozumlemeden bagimsiz ele alinir: dis kaynakli ya da
                // dosyasi bulunamayan resim de alt/aria-hidden kuralindan gecer.
                $attrs = ImageHelper::altAttrs($tag, $src, $pageAltHint);
                $main = $resolve($src);
                if ($main === '') return ImageHelper::addAttr($tag, $attrs);
                $info = @getimagesize($main);
                if (!is_array($info) || (int)$info[0] <= 0) return ImageHelper::addAttr($tag, $attrs);
                $w = (int)$info[0];
                $h = (int)$info[1];
                if (ImageHelper::attr($tag, 'width') === '') $attrs['width'] = (string)$w;
                if (ImageHelper::attr($tag, 'height') === '') $attrs['height'] = (string)$h;
                if (!ImageHelper::hasAttr($tag, 'srcset')) {
                    $widths = ImageHelper::WIDTHS;
                    $mainDir = dirname($main);
                    $names = @scandir($mainDir);
                    if (is_array($names)) $widths = array_values(array_unique(array_merge($widths, ImageHelper::widthsFromNames($src, $names))));
                    sort($widths);
                    $srcset = ImageHelper::srcset($src, $w, static function (string $cand) use ($resolve): ?int {
                        $f = $resolve($cand);
                        if ($f === '') return null;
                        $i = @getimagesize($f);
                        return is_array($i) ? (int)$i[0] : 0;
                    }, $widths);
                    if ($srcset === '' && is_array($names)) $srcset = $this->namedVariantSrcset($src, $names);
                    if ($srcset === '') $srcset = $this->generatedSrcset($main, $src, $w, $h);
                    if ($srcset !== '') $attrs['srcset'] = $srcset;
                }
                if (!ImageHelper::hasAttr($tag, 'loading') && !ImageHelper::hasAttr($tag, 'fetchpriority')) $attrs['loading'] = 'lazy';
                if (!ImageHelper::hasAttr($tag, 'decoding')) $attrs['decoding'] = 'async';
                return ImageHelper::addAttr($tag, $attrs);
            }, $html);
            if ($new !== $html) {
                file_put_contents($path, $new);
                $changed++;
            }
        }
        return $changed;
    }

    /**
     * Yayindaki her HTML dosyasinda meta aciklamayi 70-155 araligina oturtur
     * (bos olani sayfanin kendi metninden uretir, og/twitter description da
     * ayni metne esitlenir). Degisen dosya sayisini dondurur.
     */
    private function normalizeDescriptions(string $releasePath, array $siteData = []): int
    {
        $siteDesc = trim((string)($siteData['site']['description'] ?? ''));
        $siteFallbacks = [];
        if ($siteDesc !== '') $siteFallbacks[] = $siteDesc;
        // Cok kisa aciklamalari 70+ karaktere tamamlayan notr kuyruk cumlesi.
        $siteFallbacks[] = 'Güncel bilgiler, hizmetler ve iletişim bilgileri.';
        $changed = 0;
        $releasePath = rtrim($releasePath, '/');
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $path = $file->getPathname();
            $rel = ltrim(str_replace('\\', '/', substr($path, strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            $html = (string)@file_get_contents($path);
            if ($html === '') continue;
            $new = SeoDescription::applyToHtml($html, $siteFallbacks);
            if ($new !== $html) {
                file_put_contents($path, $new);
                $changed++;
            }
        }
        return $changed;
    }

    /** IndexNow anahtari: settings'te yoksa uretir ve kaydeder (kalici). */
    private function indexNowKey(): string
    {
        $key = $this->siteSetting('indexnow_key');
        if (IndexNow::isValidKey($key)) return $key;
        $key = IndexNow::newKey();
        try {
            $stmt = $this->pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
            $stmt->execute(['indexnow_key', $key]);
            if (is_array($this->settingsCache)) $this->settingsCache['indexnow_key'] = $key;
        } catch (Throwable $e) {
            error_log('indexnow key save: ' . $e->getMessage());
        }
        return $key;
    }

    /** Dogrulama dosyasi: <release>/<anahtar>.txt icinde anahtarin kendisi. */
    private function writeIndexNowKey(string $releasePath): void
    {
        $key = $this->indexNowKey();
        if ($key === '') return;
        @file_put_contents($releasePath . '/' . IndexNow::keyFileName($key), $key, LOCK_EX);
    }

    /** @return list<string> release sitemap.xml icindeki mutlak URL'ler */
    private function sitemapUrls(string $releasePath): array
    {
        $file = rtrim($releasePath, '/') . '/sitemap.xml';
        if (!is_file($file)) return [];
        $xml = (string)@file_get_contents($file);
        $urls = [];
        if (preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $xml, $m)) {
            foreach ($m[1] as $u) $urls[] = html_entity_decode(trim($u), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        return array_values(array_unique($urls));
    }

    /**
     * Yeni release'te icerigi degisen (ya da onceki release'te olmayan)
     * sitemap URL'leri. Onceki release dizini yoksa bütün URL'ler doner.
     * @return list<string>
     */
    private function changedSitemapUrls(string $releasePath, string $previousReleaseDir): array
    {
        $urls = $this->sitemapUrls($releasePath);
        if ($urls === []) return [];
        if ($previousReleaseDir === '' || !is_dir($previousReleaseDir)) return $urls;
        $releasePath = rtrim($releasePath, '/');
        $previousReleaseDir = rtrim($previousReleaseDir, '/');
        $changed = [];
        foreach ($urls as $url) {
            $path = (string)(parse_url($url, PHP_URL_PATH) ?? '/');
            $rel = trim($path, '/');
            $rel = $rel === '' ? 'index.html' : $rel . '.html';
            $newFile = $releasePath . '/' . $rel;
            $oldFile = $previousReleaseDir . '/' . $rel;
            if (!is_file($oldFile) || !is_file($newFile) || md5_file($newFile) !== md5_file($oldFile)) {
                $changed[] = $url;
            }
        }
        return $changed;
    }

    /**
     * IndexNow anahtar dosyasi canli adreste yayinda mi? (icerik anahtarla
     * birebir olmali). Kisa polling: switchPublic sonrasi CDN/onbellek gecikmesi
     * olabilir; en fazla 3 deneme.
     */
    private function keyLocationLive(string $url, string $key): bool
    {
        if (!function_exists('curl_init')) return true; // dogrulama yapamiyorsak engelleme
        for ($i = 0; $i < 3; $i++) {
            $ch = curl_init($url);
            if ($ch === false) return false;
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code === 200 && is_string($body) && trim($body) === $key) return true;
            usleep(400000);
        }
        return false;
    }

    /**
     * Yayin sonrasi IndexNow bildirimi (Bing/Yandex). Terminal adimdir: hata
     * yayini geri almaz; sonuc storage/seo/indexnow-latest.json'e yazilir.
     * @param array<string,mixed> $siteData
     */
    private function pingIndexNow(string $releasePath, array $siteData, string $previousRelease): void
    {
        $report = [
            'version' => 1,
            'generated_at' => date('c'),
            'domain' => (string)($siteData['site']['domain'] ?? ''),
            'enabled' => $this->siteSetting('indexnow_enabled', '1') !== '0',
            'status' => 'skipped',
            'reason' => '',
            'urls' => 0,
            'http' => 0,
        ];
        try {
            if (!IndexNow::shouldPing($report['domain'], (bool)$report['enabled'])) {
                $report['reason'] = $report['enabled'] ? 'domain_skipped' : 'disabled';
            } else {
                $key = $this->indexNowKey();
                $this->writeIndexNowKey($releasePath);
                $prevDir = $previousRelease !== '' ? rtrim($this->releasesDir, '/') . '/' . $previousRelease : '';
                $changed = $this->changedSitemapUrls($releasePath, $prevDir);
                if ($changed === [] || !IndexNow::isValidKey($key)) {
                    $report['reason'] = !IndexNow::isValidKey($key) ? 'invalid_key' : 'unchanged';
                } else {
                    $host = IndexNow::host($report['domain']);
                    $keyUrl = 'https://' . $host . '/' . IndexNow::keyFileName($key);
                    // Anahtar dosyasi yayinda erisilebilir olmadan ping atmak
                    // IndexNow tarafinda 403'e ve anahtar icin negatif onbellege
                    // yol acar; kisa bir polling ile dogrula, olmadiysa ertele.
                    if (!$this->keyLocationLive($keyUrl, $key)) {
                        $report['reason'] = 'key_not_live';
                    } else {
                        $payload = IndexNow::payload($host, $key, $changed);
                        $res = IndexNow::send(IndexNow::endpoint(), $payload);
                        $report['urls'] = count($payload['urlList']);
                        $report['http'] = $res['status'];
                        $report['status'] = $res['ok'] ? 'sent' : 'error';
                        $report['reason'] = $res['error'];
                    }
                }
            }
        } catch (Throwable $e) {
            $report['status'] = 'error';
            $report['reason'] = $e->getMessage();
        }
        try {
            $storageDir = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
            IndexNow::saveReport($report, $storageDir);
        } catch (Throwable $e) {
            error_log('indexnow report: ' . $e->getMessage());
        }
    }

    private function generateSitemap(string $releasePath, array $siteData, array $extraPages = []): void
    {
        $domain = $siteData['site']['domain'];
        // Site geneli arama kapaliysa bos urlset yazilir (eski sitemap kalmasin).
        if ($this->siteSetting('seo_robots') === '0') {
            file_put_contents($releasePath . '/sitemap.xml', '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>');
            return;
        }
        $homeId = $this->homepageId();
        // 301 kaynagi olan URL'ler sitemap'e girmez: yayin haritasi yalniz
        // kanonik, 200 donen adresleri listeler. Kaynaklar RedirectService'ten
        // (tablo + elle kurallar) gelir; router/.htaccess ile ayni kume.
        $redirSet = RedirectService::sourceSet(RedirectService::allRules($this->pdo));
        $contentDate = $this->latestContentDate($siteData);
        $today = date('Y-m-d');
        // Image sitemap eki: kapak/og + galeri gorselleri (SitemapService).
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        $emit = static function (string $loc, string $lastmod, array $images = []) use (&$xml, $redirSet, $today): void {
            if ($loc === '') return;
            if (RedirectService::isRedirectSource($loc, $redirSet)) return;
            $lastmod = preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastmod) ? $lastmod : $today;
            $xml .= '  <url><loc>' . $loc . '</loc><lastmod>' . $lastmod . '</lastmod>';
            if ($images !== []) $xml .= SitemapService::imageXml($images);
            $xml .= '</url>' . "\n";
        };
        // Ana sayfa gorselleri: home olarak secili sayfanin kapak/galerisi.
        $homeImages = [];
        if ($homeId > 0) {
            foreach (($siteData['pages'] ?? []) as $hpg) {
                if ((int)($hpg['id'] ?? 0) === $homeId) {
                    $homeImages = SitemapService::imagesForItem($hpg, $domain);
                    break;
                }
            }
        }
        $emit($domain . '/', $contentDate, $homeImages);
        // Yazı arşivi YALNIZCA yazı varsa sitemap'e girer (bos arsiv kalinlik cezasidir).
        if (!empty($siteData['posts'])) {
            $postsDate = $contentDate;
            foreach ($siteData['posts'] as $pp) {
                $d = substr((string)($pp['updated_at'] ?? ''), 0, 10) ?: substr((string)($pp['published_at'] ?? ''), 0, 10);
                if ($d !== '' && ($postsDate === '' || $d > $postsDate)) $postsDate = $d;
            }
            $emit($domain . '/' . $this->prettyPath($this->postsFile()), $postsDate);
            // Sayfalama: 2..N (rel=prev/next ile birlikte sitemap'e de girer).
            foreach ($this->extraPageNumbers($siteData['posts']) as $pn) {
                $emit($domain . '/' . $this->prettyPath($this->pageFile($this->postsFile(), $pn)), $postsDate);
            }
        }
        foreach ($siteData['posts'] as $p) {
            if (!empty($p['noindex']) || !empty($p['no_index'])) continue;
            // lastmod = icerigin son guncellenme tarihi; yayin tarihi degil.
            $lm = substr((string)($p['updated_at'] ?? ''), 0, 10) ?: (substr((string)($p['published_at'] ?? ''), 0, 10) ?: $today);
            $emit((string)$p['url'], $lm, SitemapService::imagesForItem($p, $domain));
            $base = (string)$p['file'];
            foreach (($p['tr_langs'] ?? []) as $lang) {
                $pos = strrpos($base, '.html');
                $f = $pos === false ? $base . '.' . $lang : substr($base, 0, $pos) . '.' . $lang . '.html';
                // Ceviri varyantlari ayni gorselleri paylasir, image ekini
                // yalniz kanonik (varsayilan dil) girdisinde tutmak yeterli.
                $emit($domain . '/' . $this->prettyPath($f), $lm);
            }
        }
        foreach (($siteData['pages'] ?? []) as $pg) {
            if (!empty($pg['no_index']) || !empty($pg['noindex'])) continue;
            if ($homeId > 0 && (int)($pg['id'] ?? 0) === $homeId) continue;
            if (($pg['file'] ?? '') === $this->postsFile()) continue;
            $plm = substr((string)($pg['updated_at'] ?? ''), 0, 10) ?: $contentDate;
            $emit((string)$pg['url'], $plm, SitemapService::imagesForItem($pg, $domain));
            $pbase = (string)($pg['file'] ?? '');
            foreach (($pg['tr_langs'] ?? []) as $tlang) {
                $ppos = strrpos($pbase, '.html');
                $vf = $ppos === false ? $pbase . '.' . $tlang : substr($pbase, 0, $ppos) . '.' . $tlang . '.html';
                $emit($domain . '/' . $this->prettyPath($vf), $plm);
            }
        }
        foreach (($siteData['category_pages'] ?? []) as $catPage) {
            $cfile = (string)($catPage['file'] ?? '');
            if ($cfile === '') continue;
            // Ince arsiv noindex alir (IndexPolicy): sitemap'e girmez.
            if (IndexPolicy::isThinArchive((int)($catPage['total'] ?? 0))) continue;
            $emit($domain . '/' . $this->prettyPath($cfile), $contentDate);
            foreach ($this->extraPageNumbersByCount((int)($catPage['total'] ?? 0)) as $pn) {
                $emit($domain . '/' . $this->prettyPath($this->pageFile($cfile, $pn)), $contentDate);
            }
        }
        foreach ($extraPages as $f) {
            $emit($domain . '/' . $this->prettyPath($f), $contentDate);
        }
        $xml .= '</urlset>';
        file_put_contents($releasePath . '/sitemap.xml', $xml);
    }

    /**
     * Sitedeki en yeni icerik tarihi (Y-m-d). Sitemap'te ana sayfa/liste
     * lastmod'u "bugun" degil gercek icerik tazeligi olur; icerik yoksa ''.
     * @param array<string,mixed> $siteData
     */
    private function latestContentDate(array $siteData): string
    {
        $max = '';
        foreach (($siteData['posts'] ?? []) as $p) {
            if (!is_array($p)) continue;
            foreach (['updated_at', 'published_at'] as $k) {
                $d = substr((string)($p[$k] ?? ''), 0, 10);
                if ($d !== '' && $d > $max) $max = $d;
            }
        }
        foreach (($siteData['pages'] ?? []) as $pg) {
            if (!is_array($pg)) continue;
            $d = substr((string)($pg['updated_at'] ?? ''), 0, 10);
            if ($d !== '' && $d > $max) $max = $d;
        }
        return $max;
    }

    /** @param array<string,mixed> $siteData */
    private function generateRobots(string $releasePath, array $siteData): void
    {
        $domain = rtrim((string)$siteData['site']['domain'], '/');
        // RSS robots.txt'ten BAGIMSIZ uretilir: arama kapaliyken geri
        // donmeden once cagrilir, aksi halde seo_robots='0' kurulumlarinda
        // besleme dosyasi hic olusmaz (validateRelease "Eksik dosya" verir).
        $this->generateRss($releasePath, $siteData);
        // Site geneli arama kapaliysa tum taramayi engelle (noindex).
        $closed = $this->siteSetting('seo_robots') === '0';
        // AI tarayici politikasi: panelden engellenen botlar Disallow grubunda,
        // digerleri acikca Allow grubunda listelenir (izin varsayilan olsa da).
        $disallowCsv = $closed ? '' : (string)($this->siteSetting('seo_ai_disallow') ?? '');
        file_put_contents(
            $releasePath . '/robots.txt',
            RobotsPolicy::render($domain, $disallowCsv, $closed),
            LOCK_EX
        );
        // GEO varliklari: llms.txt + llms-full.txt (AI asistanlari icin site ozeti).
        try {
            GeoAssets::write(
                $releasePath,
                $domain,
                (string)($siteData['site']['name'] ?? ''),
                (string)($siteData['site']['description'] ?? ''),
                $closed
            );
        } catch (Throwable $e) {
            error_log('geo assets: ' . $e->getMessage());
        }
    }

    /**
     * RSS 2.0 beslemesi (rss.xml): yayinlanmis yazilar, en yeni once.
     * Feedly/NetNewsWire gibi okuyucular icin; sitemap'in canli muadili.
     * Arayuzde "okuyuculara sun" baglantilari bu dosyaya isaret eder.
     *
     * @param array<string,mixed> $siteData
     */
    private function generateRss(string $releasePath, array $siteData): void
    {
        $site = is_array($siteData['site'] ?? null) ? $siteData['site'] : [];
        $domain = rtrim((string)($site['domain'] ?? ''), '/');
        if ($domain === '') return;

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $rfc = static fn (string $ts): string => date(DATE_RSS, strtotime($ts) ?: time());

        $items = '';
        foreach (($siteData['posts'] ?? []) as $p) {
            if (!is_array($p)) continue;
            $url = (string)($p['url'] ?? '');
            if ($url === '') continue;
            $items .= "    <item>\n"
                . '      <title>' . $esc((string)($p['title'] ?? '')) . "</title>\n"
                . '      <link>' . $esc($url) . "</link>\n"
                . '      <guid isPermaLink="true">' . $esc($url) . "</guid>\n"
                . '      <description>' . $esc((string)($p['description'] ?? '')) . "</description>\n"
                . '      <pubDate>' . $rfc((string)($p['published_at'] ?? '')) . "</pubDate>\n"
                . "    </item>\n";
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n"
            . "  <channel>\n"
            . '    <title>' . $esc((string)($site['name'] ?? '')) . "</title>\n"
            . '    <link>' . $esc($domain . '/') . "</link>\n"
            . '    <description>' . $esc((string)($site['description'] ?? ($site['role'] ?? ''))) . "</description>\n"
            . '    <language>' . $esc((string)($site['language'] ?? 'tr')) . "</language>\n"
            . '    <lastBuildDate>' . $rfc((string)date('Y-m-d H:i:s')) . "</lastBuildDate>\n"
            . '    <atom:link href="' . $esc($domain . '/rss.xml') . '" rel="self" type="application/rss+xml" />' . "\n"
            . $items
            . "  </channel>\n"
            . "</rss>\n";

        file_put_contents($releasePath . '/rss.xml', $xml, LOCK_EX);
    }

    // Yonlendirmeler settings(redirects_json) -> release/.redirects.json.
    // Router DB'siz okur (statik yayin hizi korunur); bozuk girdi yayini
    // durdurmaz, atlanir (kurallar admin API'de zaten dogrulanir).
    private function exportRedirects(string $releasePath): void
    {
        // Tablo (otomatik slug degisiklikleri) + settings.redirects_json (elle)
        // tek listede birlesir; elle girilen ayni kaynagi ezer.
        $out = [];
        foreach (RedirectService::allRules($this->pdo) as $r) {
            $from = trim((string)($r['from'] ?? ''));
            $to = trim((string)($r['to'] ?? ''));
            if ($from === '' || $to === '' || $from === $to) continue;
            if (!str_starts_with($from, '/')) continue;
            if (!str_starts_with($to, '/') && !str_starts_with(strtolower($to), 'https://')) continue;
            // 'from' kuyruk egigi olmadan yazilir (.htaccess/router iki bicimi de esler).
            $norm = rtrim(strtolower($from), '/');
            if ($norm === '' || $norm === '/') continue;
            $out[$norm] = ['from' => $norm, 'to' => $to];
        }
        $out = $this->applyPostsArchiveRedirects(array_values($out));
        $keyed = [];
        foreach ($out as $r) { $keyed[rtrim(strtolower((string)($r['from'] ?? '')), '/')] = $r; }
        @file_put_contents($releasePath . '/.redirects.json', json_encode(array_values($keyed), JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
