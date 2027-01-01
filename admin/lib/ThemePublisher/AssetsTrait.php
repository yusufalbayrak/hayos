<?php
declare(strict_types=1);

/** ThemePublisher concern: Assets methods. */
trait ThemePublisherAssetsTrait
{
    /**
     * Yayin HTML'lerindeki ic baglantilarda ".html" uzantisini kaldirir:
     *   href="hizmetler.html"            -> href="hizmetler"
     *   href="/hakkimizda.html#sss"      -> href="/hakkimizda#sss"
     *   href="hizmetler.html?x=1"        -> href="hizmetler?x=1"
     *   href="https://alan/hizmetler.html" -> href="https://alan/hizmetler"
     *   href="index.html" / "/index.html" / "../index.html" -> "./" / "/" / "../"
     *
     * Yalniz hedef dosya release'te GERCEKTEN varsa cevrilir; kirik .html
     * baglantisi oldugu gibi kalir (LinkChecker raporunda "broken" gorunur).
     * Harici host, sema disi adresler (mailto/tel/javascript) ve .html
     * olmayan linkler dokunulmaz. Yalniz a[href] taranir (canonical/og
     * meta ve varlik adresleri degismez). Idempotenttir.
     *
     * @return int Degistirilen href sayisi
     */
    private function normalizeHtmlLinks(string $releasePath, string $domain): int
    {
        $releasePath = rtrim($releasePath, '/');
        $host = '';
        if (trim($domain) !== '') {
            $d = preg_match('#^https?://#i', $domain) ? $domain : 'https://' . ltrim($domain, '/');
            $host = strtolower((string)(parse_url($d, PHP_URL_HOST) ?? ''));
            if (str_starts_with($host, 'www.')) $host = substr($host, 4);
        }
        if (!is_dir($releasePath)) return 0;
        // .redirects.json: eski adres -> hedef (kucuk harf, kuyruk egigi atilmis anahtar).
        $redirects = [];
        $rf = $releasePath . '/.redirects.json';
        if (is_file($rf)) {
            $dec = json_decode((string)@file_get_contents($rf), true);
            if (is_array($dec)) {
                foreach ($dec as $rule) {
                    if (!is_array($rule)) continue;
                    $from = rtrim(strtolower(trim((string)($rule['from'] ?? ''))), '/');
                    $to = trim((string)($rule['to'] ?? ''));
                    if ($from !== '' && $from !== '/' && str_starts_with($from, '/') && $to !== '') $redirects[$from] = $to;
                }
            }
        }

        $files = [];
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            if (VerificationFiles::engine(basename($rel)) !== '') continue;
            $files[$rel] = $file->getPathname();
        }
        ksort($files);

        $changed = 0;
        foreach ($files as $rel => $path) {
            $html = @file_get_contents($path);
            // .html olmayan adaylar da var: kuyruk egik ve .redirects.json kurallari.
            if (!is_string($html) || stripos($html, 'href') === false) continue;
            $pageDir = dirname('/' . $rel);
            $pageDir = $pageDir === '/' ? '' : $pageDir;
            $pageChanged = 0;
            $new = preg_replace_callback('/<a\b[^>]*>/i', function (array $tag) use ($releasePath, $host, $pageDir, $redirects, &$pageChanged): string {
                $out = (string)preg_replace_callback(
                    '/(\bhref\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
                    function (array $m) use ($releasePath, $host, $pageDir, $redirects, &$pageChanged): string {
                        $quote = isset($m[2]) && $m[2] !== '' ? '"' : (isset($m[3]) && $m[3] !== '' ? "'" : '');
                        if (isset($m[2]) && $m[2] !== '') $raw = $m[2];
                        elseif (isset($m[3]) && $m[3] !== '') $raw = $m[3];
                        else $raw = (string)($m[4] ?? '');
                        if ($raw === '') return $m[0];
                        $clean = $this->cleanHtmlHref($raw, $releasePath, $host, $pageDir, $redirects);
                        if ($clean === null || $clean === $raw) return $m[0];
                        $pageChanged++;
                        return $m[1] . ($quote !== '' ? $quote . $clean . $quote : $clean);
                    },
                    $tag[0]
                );
                return $out !== '' ? $out : $tag[0];
            }, $html);
            if (is_string($new) && $new !== $html && $pageChanged > 0) {
                $html = $new;
            }
            // Govdedeki eski wp-content/uploads gorsellerini yakalanan kopyaya cevir.
            $srcNew = preg_replace_callback('/(\\bsrc\\s*=\\s*)(["\'])([^"\']*wp-content\\/uploads\\/[^"\']*)\\2/i', function (array $m) use ($releasePath, $host): string {
                $raw = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $pp = parse_url($raw);
                if (!is_array($pp)) return $m[0];
                if (isset($pp['host']) && $pp['host'] !== '') {
                    $h = strtolower((string)$pp['host']);
                    if (str_starts_with($h, 'www.')) $h = substr($h, 4);
                    if ($host !== '' && $h !== $host) return $m[0];
                }
                $path = (string)($pp['path'] ?? '');
                if (str_starts_with($path, '/wp-content/uploads/') && is_file($releasePath . '/assets/captured' . $path)) {
                    return $m[1] . $m[2] . '/assets/captured' . $path . $m[2];
                }
                return $m[0];
            }, (string)$html);
            if (is_string($srcNew) && $srcNew !== $html) { $html = $srcNew; $pageChanged++; }
            // <link rel="preload" href="/wp-content/uploads/..."> da captured kopyaya baglanir.
            $linkNew = preg_replace_callback('/(<link\b[^>]*?\bhref\s*=\s*)(["\'])([^"\']*wp-content\/uploads\/[^"\']*)\2/i', function (array $m) use ($releasePath): string {

                $path = (string)parse_url(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
                if (str_starts_with($path, '/wp-content/uploads/') && is_file($releasePath . '/assets/captured' . $path)) {
                    return $m[1] . $m[2] . '/assets/captured' . $path . $m[2];
                }
                return $m[0];
            }, (string)$html);
            if (is_string($linkNew) && $linkNew !== $html) { $html = $linkNew; $pageChanged++; }
            if ($pageChanged > 0) {
                file_put_contents($path, $html);
                $changed += $pageChanged;
            }
        }
        return $changed;
    }

    /**
     * Tek href degerini temiz URL'ye cevirir; degismeyecekse/uygun degilse null.
     * Uc durum: (1) .html uzantisi (2) kuyruk egik (/randevu-al/) (3) .redirects.json
     * kurali (eski adres -> nihai hedef; zincir izlenir, dongu/hedefsiz atlanir).
     * Her durumda hedefin release'te gercekten cozuldugu dogrulanir.
     * (normalizeHtmlLinks yardimcisi)
     */
    private function cleanHtmlHref(string $raw, string $releasePath, string $host, string $pageDir, array $redirects = []): ?string
    {
        $val = trim($raw);
        if ($val === '' || $val[0] === '#') return null;
        $cut = strcspn($val, '?#');
        $main = substr($val, 0, $cut);
        $suffix = substr($val, $cut);
        if ($main === '') return null;

        $isAbs = false;
        $absPrefix = '';
        $pathPart = $main;
        if (preg_match('#^((?:https?:)?//[^/]+)(/.*)?$#i', $main, $um)) {
            if ($host === '') return null;
            $h = strtolower((string)parse_url((str_starts_with($um[1], '//') ? 'https:' : '') . $um[1], PHP_URL_HOST));
            if (str_starts_with($h, 'www.')) $h = substr($h, 4);
            if ($h !== $host) return null; // harici
            $isAbs = true;
            $absPrefix = $um[1];
            $pathPart = $um[2] ?? '/';
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $main)) {
            return null; // mailto:, tel:, javascript:, data: ...
        }

        $resolveFile = function (string $p) use ($pageDir, $isAbs): string {
            $rel = ($isAbs || str_starts_with($p, '/')) ? ltrim($p, '/') : ltrim($pageDir . '/' . $p, '/');
            return $this->collapseDots($rel);
        };

        // 1) .html uzanti -> temiz URL (hedef dosya varsa)
        if (strtolower(substr($main, -5)) === '.html') {
            $fileRel = $resolveFile($pathPart);
            if ($fileRel === '' || !is_file($releasePath . '/' . $fileRel)) return null;
            if (basename(strtolower($main)) === 'index.html') {
                $dirPart = substr($main, 0, -10);
                if ($dirPart === '') return './' . $suffix;
                return $dirPart . $suffix;
            }
            return substr($main, 0, -5) . $suffix;
        }

        // 1.5) wp-content/uploads -> captured kopya (varsa)
        if (str_starts_with($pathPart, '/wp-content/uploads/') && is_file($releasePath . '/assets/captured' . $pathPart)) {
            return ($isAbs ? $absPrefix : '') . '/assets/captured' . $pathPart . $suffix;
        }

        // 2) kuyruk egik -> temiz adres: /randevu-al/ -> /randevu-al
        if ($main !== '/' && str_ends_with($main, '/') && $pathPart !== '/') {
            $trimMain = rtrim($main, '/');
            $trimPath = rtrim($pathPart, '/');
            if ($trimPath !== '' && is_file($releasePath . '/' . $resolveFile($trimPath . '.html'))) {
                return $trimMain . $suffix;
            }
        }

        // 3) .redirects.json kurali: eski adres -> nihai hedef
        if ($redirects !== []) {
            $lookupPath = ($isAbs || str_starts_with($pathPart, '/'))
                ? $pathPart
                : '/' . $this->collapseDots(ltrim($pageDir . '/' . $pathPart, '/'));
            $key = rtrim(strtolower((string)preg_replace('#/+#', '/', $lookupPath)), '/');
            if ($key !== '' && $key !== '/' && isset($redirects[$key])) {
                $cur = $key;
                $seen = [$cur => true];
                for ($i = 0; $i < 8; $i++) {
                    $next = trim((string)($redirects[$cur] ?? ''));
                    if ($next === '' || preg_match('#^https?://#i', $next)) return null;
                    $destPath = (string)preg_split('/[?#]/', $next)[0];
                    if ($destPath === '' || $destPath[0] !== '/') $destPath = '/' . $destPath;
                    $nk = rtrim(strtolower($destPath), '/');
                    if (isset($redirects[$nk]) && !isset($seen[$nk])) {
                        $seen[$nk] = true;
                        $cur = $nk;
                        continue;
                    }
                    $cand = ltrim($destPath, '/');
                    $ok = $cand === ''
                        ? is_file($releasePath . '/index.html')
                        : (is_file($releasePath . '/' . $cand) || is_file($releasePath . '/' . $cand . '.html'));
                    if (!$ok) return null;
                    return ($isAbs ? $absPrefix : '') . $destPath . $suffix;
                }
            }
        }
        return null;
    }

    /** 'a/b/../c' -> 'a/c' (normalizeHtmlLinks icin dosya yolu sadeleştirme). */
    private function collapseDots(string $rel): string
    {
        $out = [];
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($out); continue; }
            $out[] = $seg;
        }
        return implode('/', $out);
    }

    private function prefixRelativeUrls(string $html, string $prefix): string
    {
        if ($prefix === '' || $prefix === '/') return $html;
        return (string)preg_replace_callback(
            '~\b(href|src|action|poster|data-src)="([^"]*)"~i',
            function (array $m) use ($prefix): string {
                $v = $m[2];
                if ($v === '') return $m[0];
                if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|/|\#|\?|\.\.?/)~i', $v)) return $m[0];
                return $m[1] . '="' . $prefix . $v . '"';
            },
            $html
        );
    }

    /**
     * Asset cache-busting surumunu dosya iceriginden turetir.
     *
     * Temalar `assets/css/site.css?v=136` yaziyor ve bu sayi elle
     * guncelleniyor. CSS/JS degistiginde sayi artmadigi icin tarayici
     * (ve CDN) eski dosyayi onbellekten sunmaya devam ediyordu; yeni
     * tasarim canliya hic yuklenmiyordu. Surum artik gercekten
     * yayinlanan dosyanin icerik ozetinden hesaplanir: elle tutulacak
     * sayi kalmaz, icerik degistikce URL kendiliginden degisir.
     *
     * @return int Isaretlenen HTML dosyasi sayisi
     */
    /**
     * Her sayfaya LCP goruntusune ait <link rel="preload" as="image"> ekler.
     *
     * Yalnizca anasayfada elle yazilmis preload vardi; ic sayfalarda ilk
     * boyama görseli "keşfedilene" kadar bekliyordu. Yayin sonrası gecisinde
     * ilk <img> (loading="lazy" ve logo disinda) bulunur ve <head> basina
     * yazilir. srcset/sizes varsa imagesrcset/imagesizes ile birlikte gider,
     * boylece tarayici dogru cozunurlulugu ilk fontlardan once ister.
     */
    /**
     * Bos yazı arşivini (0 yazı) noindex yapar.
     *
     * Arşiv sayfası theme'den gelir ve "0 yazı" durumunda içerik taşımaz;
     * arama motoru buna "dolu liste" diye bakar. Sitemap'ten cikarilmasi
     * (generateSitemap) ile birlikte robots da kapatilir, boylece iki kanali
     * da temizleriz.
     */
    private function applyEmptyArchivePolicy(string $releasePath): void
    {
        $file = $releasePath . '/' . $this->postsFile();
        if (!is_file($file)) return;
        $count = (int)$this->pdo->query('SELECT COUNT(*) FROM posts WHERE status = \'published\'')->fetchColumn();
        $html = (string)file_get_contents($file);
        if ($count > 0) {
            // Yazı eklendiginde noindex'i kaldir (eski karar kalmasin).
            $new = (string)preg_replace('/<meta\b[^>]*\bname=["\']robots["\'][^>]*noindex[^>]*>\s*\n?/i', '', $html, 1, $n);
            if ($n > 0 && $new !== $html) file_put_contents($file, $new);
            return;
        }
        if (stripos($html, 'name="robots"') !== false || stripos($html, "name='robots'") !== false) return;
        $new = preg_replace('~(</head>)~i', '  <meta name="robots" content="noindex, follow">' . "\n" . '$1', $html, 1);
        if ($new !== null && $new !== $html) file_put_contents($file, $new);
    }

    private function injectHeroPreloads(string $releasePath): int
    {
        $added = 0;
        $releasePath = rtrim($releasePath, '/');
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/') || basename($rel) === '404.html') continue;
            $path = $file->getPathname();
            $html = (string)file_get_contents($path);
            if (str_contains($html, 'rel="preload" as="image"')) continue;

            if (!preg_match_all('~<img\b[^>]*>~i', $html, $tags)) continue;
            $pick = null;
            $lazy = false;
            foreach ($tags[0] as $tag) {
                if (stripos($tag, 'logo') !== false) continue;
                if (!preg_match('~src="([^"]+)"~i', $tag, $sm)) continue;
                if (!preg_match('~\.(webp|jpe?g|png)(?:\?|$)~i', $sm[1])) continue;
                $pick = ['src' => $sm[1], 'tag' => $tag];
                $lazy = str_contains($tag, 'loading="lazy"');
                break;
            }
            if ($pick === null) continue;

            // LCP goruntusu lazy ise LCP yapayca gecikelir: o etiketten lazy
            // cikarilir (alt goruntuler lazy kaliyor).
            $new = $html;
            if ($lazy) {
                $new = preg_replace(
                    '~(<img\b[^>]*' . preg_quote($pick['src'], '~') . '[^>]*?)\s+loading="lazy"~i',
                    '$1',
                    $new,
                    1
                ) ?? $new;
            }
            $link = '<link rel="preload" as="image" href="' . $pick['src'] . '"';
            if (preg_match('~srcset="([^"]+)"~i', $pick['tag'], $ss)) $link .= ' imagesrcset="' . $ss[1] . '"';
            if (preg_match('~sizes="([^"]+)"~i', $pick['tag'], $sz)) $link .= ' imagesizes="' . $sz[1] . '"';
            $link .= ' fetchpriority="high">';

            $new = preg_replace('~(</title>)~i', '$1' . "\n" . $link, $new, 1);
            if ($new === null || $new === $html) continue;
            // img etiketine de fetchpriority eklenir (preload ile ayni sinyal)
            $new = preg_replace(
                '~(<img\b(?![^>]*fetchpriority)[^>]*' . preg_quote($pick['src'], '~') . '[^>]*)>~i',
                '$1 fetchpriority="high">',
                $new,
                1
            ) ?? $new;
            file_put_contents($path, $new);
            $added++;
        }
        return $added;
    }

    private function stampAssetVersions(string $releasePath): int
    {
        // Tum tema varliklari (css/js/resim/font) icerigiyle ayni adrese
        // basilir: ?v=<sha256:12>. Boylece yayin sonrasi tarayici eski
        // dosyayi tutmak zorunda kalmaz ve sunucu bu adresleri 1 yil
        // "immutable" olarak cache'leyebilir (bakis: router + .htaccess).
        //
        // boyle yapilmiyorsa varliklar max-age=0 ile gelir: her sayfa
        // yuklenisinde tum css/js/font yeniden dogrulanir.
        $versions = [];
        $refs = [];

        // 1) HTML'de gecen varlik adresleri (src/href + srcset)
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $htmlFiles = [];
        foreach ($it as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'html') $htmlFiles[] = $file->getPathname();
        }
        foreach ($htmlFiles as $path) {
            $html = (string)file_get_contents($path);
            // Kok-goreli adres (/assets/...) da toplanir; $refs anahtari her
            // zaman ltrim'li goreli yoldur (release koku altindaki dosya).
            if (preg_match_all('~(?:href|src)="(/?assets/[^"?]+)~', $html, $m)) {
                foreach ($m[1] as $rel) $refs[ltrim($rel, '/')] = true;
            }
            if (preg_match_all('~srcset="([^"]+)"~', $html, $m2)) {
                foreach ($m2[1] as $set) {
                    foreach (preg_split('~,~', $set) as $part) {
                        $u = trim(preg_split('~\s+~', trim($part))[0] ?? '');
                        if ($u !== '' && str_starts_with(ltrim($u, '/'), 'assets/')) $refs[ltrim(explode('?', $u)[0], '/')] = true;
                    }
                }
            }
        }

        // 2) CSS icinden referanslananlar (fontlar: url('../fonts/x.woff2'))
        foreach (array_keys($refs) as $rel) {
            if (!str_ends_with(strtolower($rel), '.css')) continue;
            $cssPath = $releasePath . '/' . $rel;
            if (!is_file($cssPath)) continue;
            $css = (string)file_get_contents($cssPath);
            if (preg_match_all('~url\((["\']?)([^"\')]+)\1\)~', $css, $m3)) {
                foreach ($m3[2] as $u) {
                    if (str_starts_with($u, 'data:') || str_starts_with($u, 'http')) continue;
                    $clean = explode('?', $u)[0];
                    // "url('/assets/...')" gibi KOKGORELI adresler release
                    // kokune gore cozulmelidir; aksi halde realpath
                    // patlar ve font hic toplanmaz (inter-latin bu yuzden
                    // basilamiydi, manrope "../fonts/" oldugu icin oldu).
                    if (str_starts_with($clean, '/')) {
                        $abs = $releasePath . '/' . ltrim($clean, '/');
                    } else {
                        $abs = realpath(dirname($cssPath) . '/' . $clean);
                    }
                    if ($abs === false || !is_file($abs)) continue;
                    $relFont = ltrim(str_replace($releasePath, '', $abs), '/');
                    $refs[$relFont] = true;
                }
            }
        }

        foreach (array_keys($refs) as $rel) {
            $abs = $releasePath . '/' . $rel;
            if (is_file($abs)) $versions[$rel] = substr((string)hash_file('sha256', $abs), 0, 12);
        }
        if ($versions === []) return 0;

        $changed = 0;
        foreach ($htmlFiles as $path) {
            $html = (string)file_get_contents($path);
            $new = $html;
            foreach ($versions as $rel => $ver) {
                $new = (string)preg_replace(
                    '~(' . preg_quote($rel, '~') . ')(?:\?v=[^"\'\s]*)?~',
                    '$1?v=' . $ver,
                    $new
                );
            }
            if ($new !== $html) {
                file_put_contents($path, $new);
                $changed++;
            }
        }
        // 3) CSS icindeki font adresleri de basilir. Adresler "/assets/..."
        //    ya da "../fonts/..." biciminde olabilir; ortak kismi (klasör
        //    oneki) kisaltip yalnizca dosya adina gore eslesiriz.
        foreach ($versions as $rel => $ver) {
            if (!str_ends_with(strtolower($rel), '.css')) continue;
            $cssPath = $releasePath . '/' . $rel;
            $css = (string)file_get_contents($cssPath);
            $new = $css;
            foreach ($versions as $frel => $fver) {
                if ($frel === $rel) continue;
                $base = basename($frel);
                $new = (string)preg_replace(
                    '~(url\(\s*["\']?[^"\')]*?/?)' . preg_quote($base, '~') . '(?:\?v=[^"\') ]*)?~',
                    '${1}' . $base . '?v=' . $fver,
                    $new
                );
            }
            if ($new !== $css) file_put_contents($cssPath, $new);
        }

        // 4) CSS basildiktan sonra hash'ler YENIDEN hesaplanmalidir: font
        //    adresleri CSS icerigine girdi, yani eski hash artik gercek
        //    icerigi temsil etmiyor. Aksi halde font degisince CSS ayni
        //    adrese kalir ve tarayici bayat CSS'i kullanir.
        $restampCss = [];
        foreach ($versions as $rel => $ver) {
            if (!str_ends_with(strtolower($rel), '.css')) continue;
            $abs = $releasePath . '/' . $rel;
            if (!is_file($abs)) continue;
            $nv = substr((string)hash_file('sha256', $abs), 0, 12);
            if ($nv !== $ver) {
                $versions[$rel] = $nv;
                $restampCss[$rel] = $nv;
            }
        }
        if ($restampCss !== []) {
            foreach ($htmlFiles as $path) {
                $html = (string)file_get_contents($path);
                $new = $html;
                foreach ($restampCss as $rel => $ver) {
                    $new = (string)preg_replace(
                        '~(' . preg_quote($rel, '~') . ')(?:\?v=[^"\'\s]*)?~',
                        '$1?v=' . $ver,
                        $new
                    );
                }
                if ($new !== $html) file_put_contents($path, $new);
            }
        }
        return $changed;
    }

    private function copyAssets(string $themePath, string $releasePath, ?array $manifest = null): void
    {
        $scriptsOff = !is_array($manifest) || empty($manifest['scripts_enabled']);
        // assets/ klasörünü kopyala
        $assetsSrc = $themePath . '/assets';
        if (is_dir($assetsSrc)) {
            if ($scriptsOff) {
                $this->copyDirExcept($assetsSrc, $releasePath . '/assets', ['js']);
            } else {
                $this->copyDir($assetsSrc, $releasePath . '/assets');
            }
        }
        // blocks/ klasörünü kopyala
        $blocksSrc = $themePath . '/blocks';
        if (is_dir($blocksSrc)) {
            $this->copyDir($blocksSrc, $releasePath . '/blocks');
        }
        // partials/ klasörünü blocks/ olarak kopyala (AI tema formatı uyumu)
        $partialsSrc = $themePath . '/partials';
        if (is_dir($partialsSrc)) {
            $blocksDst = $releasePath . '/blocks';
            if (!is_dir($blocksDst)) mkdir($blocksDst, 0755, true);
            foreach (glob($partialsSrc . '/*.html') ?: [] as $file) {
                if (is_file($file) && !is_link($file)) {
                    copy($file, $blocksDst . '/' . basename($file));
                }
            }
        }
        // Tema kökündeki statik dosyalar (favicon.ico, robots.txt vb.)
        $rootFiles = glob($themePath . '/*.{ico,txt,xml,json}', GLOB_BRACE) ?: [];
        foreach ($rootFiles as $file) {
            if (is_file($file) && basename($file) !== 'theme.json') copy($file, $releasePath . '/' . basename($file));
        }
    }

    /**
     * Ustbilgi/altbilgi parcallari (assets/partials/*.html) site verisiyle
     * render edilir: logo, site adi, unvan ayarlanabilir olur.
     * Degisken icermeyen parcalar aynen gecer (zararsiz).
     * @param array<string,mixed> $siteData
     */
    private function renderPartials(string $releasePath, array $siteData): void
    {
        foreach (glob($releasePath . '/assets/partials/*.html') ?: [] as $file) {
            if (!is_file($file)) continue;
            $raw = file_get_contents($file);
            if (!is_string($raw) || !str_contains($raw, '{{')) continue;
            $this->renderer->setData($siteData);
            file_put_contents($file, $this->renderer->renderString($raw), LOCK_EX);
        }
    }

    /**
     * Yayinlanan site alanina gercek HTTP CSP (.htaccess, yalnizca site alani).
     * <IfModule mod_headers.c> guard'li; Apache yoksa (php -S/nginx) etkisiz ama
     * zararsizdir.
     *
     * CSP secimi ThemePolicy::publishedSiteCsp() ile yapilir: scriptli tema
     * TEK hostta da calisir (sandbox). Dogrudan siteCsp() cagirmak
     * script-src 'none' uretip temanin JS'ini Apache'de sessizce olduruyordu.
     */
    private function writeSitePolicy(string $releasePath, bool $scriptsEnabled, string $siteUrl = ''): void
    {
        $policy = ['scripts_enabled' => $scriptsEnabled];
        file_put_contents(
            $releasePath . '/.hayos-policy.json',
            json_encode($policy, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n",
            LOCK_EX
        );
        // $twoHost: site ve panel ayri host/vhost ise sandbox GEREKMEZ ve
        // zarar verir (fontlar + localStorage opaque origin'de calismaz).
        // Uretim modeli budur; ayar varsayilan olarak '1'dir. Tek hostta
        // yayinlayan kurulum 'deploy_two_host=0' vererek sandbox'i casindirir
        // (guvenlik icin dogru, ancak fontlar/localStorage calismaz).
        $twoHost = true;
        try {
            $row = $this->pdo->query("SELECT v FROM settings WHERE k = 'deploy_two_host' LIMIT 1")->fetchColumn();
            if ($row !== false && $row !== null && $row !== '') $twoHost = ((string)$row !== '0');
        } catch (Throwable $e) {
            $twoHost = true;
        }
        $cspValue = \MiniCms\Security\ThemePolicy::publishedSiteCsp($scriptsEnabled, $siteUrl, $twoHost);
        $csp = 'Header always set Content-Security-Policy "' . $cspValue . '"' . "\n"
            . "Header always set X-Content-Type-Options \"nosniff\"\n"
            . "Header always set Referrer-Policy \"same-origin\"\n";

        // ---- Apache icin SEYYAH KURALLARI -----------------------------------
        // Yayin cikti statik dosyalardir; temiz URL'ler (/hakkimizda) ve
        // yonlendirmeler PHP router'inin isidir. Apache'de router yoktur,
        // o yuzden ayni kararlar .htaccess'e yazilir. Aksi halde yayinlanan
        // site duz Apache'de sadece "/" acilir, diger sayfalar 404 olur.
        // VARAY: bu dosya public/site/ icinde tir ve o dizin DOCUMENT_ROOT
        // olmalidir (site ve panel ayri host/vhost).
        $siteRules = "<IfModule mod_rewrite.c>\n"
            . "RewriteEngine On\n\n"
            . "# Path tabanli panel: /admin/... -> /panel/admin/...\n"
            . "RewriteRule ^admin/(.*)$ /panel/admin/$1 [L,QSA]\n\n"
            . "# 1) HTTPS zorunlu\n"
            . "RewriteCond %{HTTPS} !=on\n"
            . "RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]\n\n";

        // 2) Kanonik host: ayarlardaki domain www ile basliyorsa tepe alan
        //    www'e, baslamiyorsa www tepe alana yonlendirilir. Kanonik etiket
        //    ile sunulan host ayni olmak zorunda (aksisi kanonik kirilir).
        $host = strtolower((string)parse_url($siteUrl !== '' ? $siteUrl : 'https://' . 'localhost', PHP_URL_HOST));
        if ($host !== '' && $host !== 'localhost') {
            if (str_starts_with($host, 'www.')) {
                $apex = substr($host, 4);
                $siteRules .= "# 2) Kanonik host: {$apex} -> {$host}\n"
                    . "RewriteCond %{HTTP_HOST} ^{$apex}$ [NC]\n"
                    . "RewriteRule ^ https://{$host}%{REQUEST_URI} [L,R=301]\n\n";
            } else {
                $siteRules .= "# 2) Kanonik host: www.{$host} -> {$host}\n"
                    . "RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]\n"
                    . "RewriteRule ^ https://{$host}%{REQUEST_URI} [L,R=301]\n\n";
            }
        }

        // 2b) Genel dinamik uclar: site docroot'unda router olmadigi icin
        // magaza katalogu, paket indirme ve Fleet agent panel router'ina gider.
        $siteRules .= "# 2b) Genel dinamik uclar panel router'ina gider\n"
            . "RewriteCond %{DOCUMENT_ROOT}/panel/router.php -f\n"
            . "RewriteRule ^store/catalog\\.json$ panel/router.php [L,QSA]\n"
            . "RewriteCond %{DOCUMENT_ROOT}/panel/router.php -f\n"
            . "RewriteRule ^store/download/[A-Za-z0-9][A-Za-z0-9_-]{0,63}$ panel/router.php [L,QSA]\n"
            . "RewriteCond %{DOCUMENT_ROOT}/panel/router.php -f\n"
            . "RewriteRule ^api/(contact|appointment|subscribe|comments|forms)$ panel/router.php [L,QSA]\n"
            . "RewriteCond %{DOCUMENT_ROOT}/panel/router.php -f\n"
            . "RewriteRule ^api/v1/(posts|pages)$ panel/router.php [L,QSA]\n"
            . "RewriteCond %{DOCUMENT_ROOT}/panel/router.php -f\n"
            . "RewriteRule ^api/fleet/agent$ panel/router.php [L,QSA]\n\n";

        $siteRules .= "# 3) Eski adresler (settings.redirects_json)\n"
            . $this->apacheRedirects()
            . "\n# 4) Kuyruk egik kanonik degildir: /hakkimizda/ -> /hakkimizda\n"
            . "RewriteCond %{REQUEST_URI} !^/\$\n"
            . "RewriteCond %{REQUEST_FILENAME} !-d\n"
            . "RewriteRule ^(.+?)/\$ /\$1 [L,R=301]\n\n"
            . "# 5) .html uzantili adres temiz adrese yonlendirilir\n"
            . "#    REDIRECT_STATUS guard'i KRITIK: 6. kural isteği iceriden\n"
            . "#    hakkimizda.html'e cevirir; guard olmadan bu kural yeni URL'yi\n"
            . "#    geri 301'ler ve kusaf oburur (50 yonlendirme).\n"
            . "RewriteCond %{ENV:REDIRECT_STATUS} ^\$\n"
            . "RewriteRule ^index\\.html\$ / [L,R=301]\n"
            . "RewriteCond %{ENV:REDIRECT_STATUS} ^\$\n"
            // Google Search Console dogrulama dosyasi koke konur ve 200 donmelidir.
            . "RewriteCond %{REQUEST_URI} !^/(?:google[0-9a-f]{8,64}|yandex_[0-9a-f]{8,64})\\.html\$ [NC]\n"
            // 404 sayfasi: ErrorDocument'in ic istegi /404.html -> /404 diye
            // 301'e dönmemeli (LiteSpeed REDIRECT_STATUS doldurmuyor; soft 404).
            . "RewriteCond %{REQUEST_URI} !^/404\\.html\$ [NC]\n"
            . "RewriteRule ^(.+)\\.html\$ /\$1 [L,R=301]\n\n"
            . "# 6) Temiz URL: /hakkimizda -> hakkimizda.html\n"
            . "#    !-d YOK: /hizmetlerimiz gibi hem sayfa hem alt klasor adi\n"
            . "#    olan adlarda dizin mod_dir 301'i devraliyordu; sayfa oncelikli.\n"
            . "RewriteCond %{REQUEST_FILENAME} !-f\n"
            . "RewriteCond %{DOCUMENT_ROOT}/\$1.html -f\n"
            . "RewriteRule ^(.+?)\$ \$1.html [L]\n\n"
            . "# 7) Ic pagametni basilan varliklar sabit sayilir: 1 yil immutable.\n"
            . "#    Pamasiz adresler revalidate eder (pametligi egzersiz gibi\n"
            . "#    \"Degistir\" ayni yolu guncelliyor).\n"
            . "RewriteCond %{QUERY_STRING} (?:^|&)v=[a-f0-9]{8,}(?:&|\$)\n"
            . "RewriteRule ^assets/ - [E=HAYOS_STAMPED:1]\n"
            . "</IfModule>\n";
        $siteRules .= "<IfModule mod_headers.c>\n"
            . "# Varsayilan: kisaca onbelge; dogrulama ETag ile.\n"
            . "Header set Cache-Control \"public, max-age=300, stale-while-revalidate=60\"\n"
            . "# HTML sayfalar asla onbellege alinmaz (yayin sonrasi yeni icerik hemen).\n"
            . "# NOT: LiteSpeed 'Header ... expr=' desteklemez (kural sessizce\n"
            . "# yok sayilir ve HTML 5 dk CDN'de kalir); FilesMatch her sunucuda calisir.\n"
            . "<FilesMatch \"\\.html$\">\n"
            . "Header set Cache-Control \"no-cache, must-revalidate\"\n"
            . "</FilesMatch>\n"
            . "# Tema varliklari (gorsel, font, css, js) ?v= ile damgalanir; uzun onbellek.\n"
            . "<FilesMatch \"\\.(css|js|webp|avif|jpe?g|png|gif|svg|woff2?|ico)$\">\n"
            . "Header set Cache-Control \"public, max-age=2592000, stale-while-revalidate=86400\"\n"
            . "</FilesMatch>\n"
            . "# Ic pagametni basilan varliklar sabit: 1 yil immutable (en son kural\n"
            . "# gecerli olur, onceki ikisini ezer).\n"
            . "Header set Cache-Control \"public, max-age=31536000, immutable\" env=HAYOS_STAMPED\n"
            . "</IfModule>\n"
            // 8) 404: bilinmeyen adreslerde host'un varsayilan hata sayfasi yerine
            //    temanin tasarladigi 404.html gosterilir (durum kodu 404 kalir).
            //    (REDIRECT_STATUS dolu oldugu icin 5. kural /404'e 301 atmaz.)
            . "ErrorDocument 404 /404.html\n"
            // 9) Metin tabanli yanitlar sikistirilir; sunucuda mod_deflate yoksa
            //    blok sessizce atlanir (LiteSpeed gibi sunucular kendisi yapar).
            . "<IfModule mod_deflate.c>\n"
            . "AddOutputFilterByType DEFLATE text/html text/css text/plain text/xml text/javascript application/javascript application/json application/ld+json application/xml image/svg+xml\n"
            . "</IfModule>\n"
            . "<IfModule mod_mime.c>\n"
            . "AddType image/webp .webp\n"
            . "AddType font/woff2 .woff2\n"
            . "</IfModule>\n";

        file_put_contents(
            $releasePath . '/.htaccess',
            "# HayOS yayin kurallari (otomatik uretilir; elle duzenlemeyin).\n"
            . "# Yalnizca public/site/ alanini kapsar; admin etkilenmez.\n"
            . "# BU DOSYANIN DOCUMENT_ROOT = public/site/ olmasi gerekir.\n"
            . "# Scriptli tema tek hostta sandbox ile calisir (admin erisimi yok).\n"
            . "# PHP: iletisim formu ucu calisir; hassas klasorler kendi .htaccess ile kapali.\n"
            . "<FilesMatch \"\\.(lock|sql|tgz|log|env)\$\">\nRequire all denied\n</FilesMatch>\n"
            . "<IfModule mod_headers.c>\n" . $csp . "</IfModule>\n\n"
            . $siteRules,
            LOCK_EX
        );
    }

    /**
     * settings(redirects_json) -> mod_rewrite 301 satirlari.
     *
     * ONEMLI: mod_alias "Redirect" KULLANILMAZ. Apache'de .htaccess icinde
     * mod_rewrite kurallari mod_alias'tan once calisir; "Redirect 301" satiri
     * kuyruk egik kuralinin altinda kalir ve hic calismaz (gercek Apache
     * 2.4.67 ile dogrulandi: /elektrostatik-toz-boya/ -> /elektrostatik-toz-boya
     * donuyordu, /hizmetler'e gitmiyordu).
     *
     * Bu yuzden her kaynak tek bir RewriteRule'a cevrilir ve kuyruk egik
     * kuralindan ONCE yazilir.
     */
    private function apacheRedirects(): string
    {
        $list = RedirectService::allRules($this->pdo);
        $list = $this->applyPostsArchiveRedirects($list);
        // Eski article-<slug> adresleri yeni temiz /<slug> adresine 301.
        $out = '';
        try {
            foreach ($this->pdo->query("SELECT slug FROM posts WHERE status = 'published'")->fetchAll(PDO::FETCH_COLUMN) as $ps) {
                $ps = trim((string)$ps);
                if ($ps === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $ps)) continue;
                $from = 'article-' . $ps;
                if ($from === $ps) continue;
                $out .= 'RewriteRule ^' . $from . '(?:/|[.]html)?$ /' . $ps . " [L,R=301,NC]\n";
            }
        } catch (Throwable $e) {
        }
        if ($list === []) return $out;
        $out .= '';
        foreach ($list as $r) {
            if (!is_array($r)) continue;
            $from = trim((string)($r['from'] ?? ''));
            $to = trim((string)($r['to'] ?? ''));
            if ($from === '' || $to === '' || $from === '/') continue;
            if (!preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $from)) continue;
            if (!preg_match('#^(/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}|https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+)$#i', $to)) continue;
            // Eski redirect hedefleri /article-<slug> ise yeni temiz /<slug> olur.
            if (preg_match('#^/article-(.+?)(?:\.html)?$#i', $to, $m)) $to = '/' . $m[1];
            $path = trim($from, '/');
            $path = preg_replace('#\.html$#i', '', $path);
            if ($path === '' || $path === 'index') continue;
            if (!preg_match('#^[A-Za-z0-9/_-]+$#', $path)) continue;
            if (str_contains($to, '$')) continue;
            if ($path === trim($to, '/')) continue;
            $out .= 'RewriteRule ^' . $path . '(?:/|[.]html)?$ ' . $to . " [L,R=301,NC]\n";
        }
        return $out;
    }

    /**
     * Gorunum (tema) sozlesmesi: ziyaretcinin secimi sunucuda tutulabilsin.
     * Scriptli tema tek hostta sandbox (opaque origin) ile sunulur; localStorage
     * ve cookie erisimi SecurityError ile kapali oldugu icin tema JS'i secimi
     * tarayicida TUTAMAZ. Sozlesme su kanali kurar:
     *   1) JS butona tiklayinca /api/theme?t=<deger> adresine gider (cookie yazilir)
     *   2) router sayfa ciktisina tercihi isler (ilk boyamada dogru palet)
     * Tema manifest'inde `appearance` yoksa dosya YAZILMAZ; router sozlesmeyi
     * bulamayinca hicbir seye dokunmaz (diger temalarda sifir maliyet).
     * Semada `values` degeri bos string ise oznitik kaldirilir (mono = temada
     * data-theme kancasinin yoklugu), dolu ise o deger yazilir.
     */
    private function writeAppearance(string $releasePath, array $manifest): void
    {
        $appearance = $manifest['appearance'] ?? null;
        if (!is_array($appearance)) return;
        $cookie = (string)($appearance['cookie'] ?? '');
        $attr = (string)($appearance['attr'] ?? '');
        $values = is_array($appearance['values'] ?? null) ? $appearance['values'] : [];
        if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $cookie)) return;
        if (!preg_match('/^data-[a-z0-9-]{1,32}$/', $attr)) return;
        $clean = [];
        foreach ($values as $key => $value) {
            $value = is_scalar($value) ? (string)$value : '';
            if (!is_string($key) || !preg_match('/^[a-z0-9-]{1,32}$/', (string)$key)) continue;
            // Tirnak/bolme/boşluk yok: deger dogrudan HTML ozelligine yazilir.
            if ($value !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $value)) continue;
            $clean[(string)$key] = $value;
        }
        if ($clean === []) return;
        file_put_contents(
            $releasePath . '/.hayos-theme.json',
            json_encode(['cookie' => $cookie, 'attr' => $attr, 'values' => $clean], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n",
            LOCK_EX
        );
    }
}
