<?php
// SEO motoru: yayinlanmis statik site uzerinde icerik + ic baglanti grafigi
// denetimi. Sayfa bazli skor, site skoru, sorun kodlari, yetim sayfalar,
// derinlik ve ic link onerileri uretir. Cikti: storage/seo/audit-latest.json.
// Esikler SeoGate ile ayni: baslik 25-65, aciklama 70-155 karakter.
declare(strict_types=1);
require_once __DIR__ . '/VerificationFiles.php';
require_once __DIR__ . '/RedirectService.php';

final class SeoAudit
{
    public const TITLE_MIN = 25;
    public const TITLE_MAX = 65;
    public const DESC_MIN = 70;
    public const DESC_MAX = 155;
    public const THIN_WORDS = 300;
    public const DEEP_DEPTH = 3;
    public const WEAK_INBOUND = 2;

    /** Sorun kodlari -> panel etiketi + skor agirligi (puan dususu). */
    public const ISSUE_LABELS = [
        'title_missing' => ['Missing title', 20],
        'title_length' => ['Title length outside 25-65', 8],
        'desc_missing' => ['Missing meta description', 15],
        'desc_length' => ['Meta description length outside 70-155', 6],
        'h1_missing' => ['Missing H1', 10],
        'h1_multiple' => ['Birden fazla H1', 5],
        'thin_content' => ['Thin content (under 300 words)', 15],
        'orphan' => ['Orphan page (no internal links)', 12],
        'unreachable' => ['Unreachable from the home page', 10],
        'deep' => ['Depth 3+ (far from the home page)', 6],
        'img_alt' => ['Images missing alt text', 6],
        'canonical_missing' => ['Missing canonical', 5],
        'duplicate_title' => ['Title duplicates another page', 8],
        'duplicate_description' => ['Description duplicates another page', 6],
        'noindex' => ['noindex: closed to search engines', 0],
        'hreflang_no_xdefault' => ['hreflang: x-default eksik', 3],
        'hreflang_duplicate' => ['hreflang: duplicate language code', 3],
        'hreflang_no_return' => ['hreflang: no reciprocal link back', 4],
    ];

    private const STOPWORDS = ['ve', 'ile', 'icin', 'için', 'bir', 'bu', 'da', 'de', 'mi', 'mı', 'mu', 'mü', 'en', 'cok', 'çok', 'gibi', 'olan', 'olarak', 'veya', 'ama', 'daha', 'her', 'kadar', 'sonra', 'once', 'önce', 'ise', 'the', 'and', 'for', 'with', 'your', 'you', 'from', 'this', 'that'];

    /**
     * @return array<string,mixed> rapor
     * @throws RuntimeException yayinlanmis site yoksa
     */
    public static function run(string $siteDir, string $baseUrl = ''): array
    {
        $root = realpath($siteDir);
        if ($root === false || !is_dir($root)) throw new RuntimeException('Published site not found (publish first).');
        $siteHost = $baseUrl !== '' ? (string)parse_url($baseUrl, PHP_URL_HOST) : '';

        // 1) Sayfalar (tam belge olan .html dosyalari)
        $redirectSources = RedirectService::releaseRedirectSources($root);
        $pages = [];
        $aliases = []; // url path => rel file
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#(^|/)(assets|blocks|node_modules|\.)#', $rel)) continue;
            if (VerificationFiles::isVerificationPath($rel)) continue;
            if (RedirectService::isRedirectRelPath($rel, $redirectSources)) continue;
            $html = (string)@file_get_contents($file->getPathname());
            if (!preg_match('/<html[\s>]/i', $html)) continue; // tema partial'i
            $url = self::urlPathFor($rel);
            $pages[$rel] = ['file' => $rel, 'path' => $url, 'html' => $html];
            $aliases[$rel] = $rel;
            $aliases['/' . $rel] = $rel;
            $aliases['/' . ltrim($url, '/')] = $rel;
            if (str_ends_with($url, '/')) $aliases[rtrim($url, '/')] = $rel;
        }
        if ($pages === []) throw new RuntimeException('No HTML page found on the site.');
        $home = isset($pages['index.html']) ? 'index.html' : array_key_first($pages);

        // 2) Parse + link grafigi
        $parsed = [];
        $outbound = [];
        $inbound = array_fill_keys(array_keys($pages), 0);
        $broken = [];
        foreach ($pages as $rel => $p) {
            $d = self::parsePage($p['html']);
            $parsed[$rel] = $d;
            $targets = [];
            foreach ($d['links'] as $href) {
                $resolved = self::resolveLink($href, $rel, $aliases, $pages, $siteHost);
                if ($resolved === null) {
                    if (self::looksInternal($href, $siteHost) && !self::looksLikeAsset($href)) {
                        if (count($broken) < 100) $broken[] = ['from' => $p['path'], 'to' => $href];
                    }
                    continue;
                }
                if ($resolved !== $rel) $targets[$resolved] = true;
            }
            $outbound[$rel] = array_keys($targets);
            foreach ($targets as $t => $_) $inbound[$t]++;
        }

        // 3) Derinlik (BFS)
        $depth = array_fill_keys(array_keys($pages), null);
        $depth[$home] = 0;
        $queue = [$home];
        while ($queue) {
            $cur = array_shift($queue);
            foreach (($outbound[$cur] ?? []) as $nxt) {
                if ($depth[$nxt] === null) { $depth[$nxt] = $depth[$cur] + 1; $queue[] = $nxt; }
            }
        }

        // 3.5) hreflang karsiliklilik: A sayfasi B'yi isaret ediyorsa B de A'yi
        // hreflang listesinde gostermeli (aksi halde arama motoru hreflang
        // kumesini yok sayar).
        $hreflangNoReturn = [];
        foreach ($parsed as $rel => $d) {
            $hls = is_array($d['hreflangs'] ?? null) ? $d['hreflangs'] : [];
            if ($hls === [] || !empty($d['noindex'])) continue;
            foreach ($hls as $h) {
                $tRel = self::resolveLink((string)($h['href'] ?? ''), $rel, $aliases, $pages, $siteHost);
                if ($tRel === null || $tRel === $rel) continue;
                $tHls = is_array($parsed[$tRel]['hreflangs'] ?? null) ? $parsed[$tRel]['hreflangs'] : [];
                $back = false;
                foreach ($tHls as $th) {
                    if (self::resolveLink((string)($th['href'] ?? ''), $tRel, $aliases, $pages, $siteHost) === $rel) { $back = true; break; }
                }
                if (!$back) { $hreflangNoReturn[$rel] = true; break; }
            }
        }

        // 4) Duplicate baslik/aciklama
        $titleCount = [];
        $descCount = [];
        foreach ($parsed as $rel => $d) {
            $lt = mb_strtolower(trim($d['title']));
            $ld = mb_strtolower(trim($d['description']));
            // noindex sayfalar arama sonucuna girmez; yinelenen baslik/aciklama
            // sayimina da katilmaz (indexlenen sayfayi haksiz yere "tekrar" yapmasin).
            if (!$d['noindex']) {
                if ($lt !== '') $titleCount[$lt] = ($titleCount[$lt] ?? 0) + 1;
                if ($ld !== '') $descCount[$ld] = ($descCount[$ld] ?? 0) + 1;
            }
        }

        // 5) Sayfa bazli sorunlar + skorlar
        $wordsTotal = 0;
        $scores = [];
        $issuesSummary = [];
        $pageList = [];
        foreach ($parsed as $rel => $d) {
            $urlPath = (string)$pages[$rel]['path'];
            $words = $d['words'];
            $wordsTotal += $words;
            $issues = [];
            $noindex = $d['noindex'];
            $tLen = mb_strlen(trim($d['title']));
            $dLen = mb_strlen(trim($d['description']));
            // noindex sayfa arama sonucuna girmez: baslik/aciklama uzunlugu,
            // ince icerik, alt metni gibi icerik kontrolleri burada gurultu
            // (IndexPolicy yardimci sayfalari ve ince arsivleri boyle isaretler).
            if (!$noindex) {
                if ($tLen === 0) $issues[] = 'title_missing';
                elseif ($tLen < self::TITLE_MIN || $tLen > self::TITLE_MAX) $issues[] = 'title_length';
                if ($dLen === 0) $issues[] = 'desc_missing';
                elseif ($dLen < self::DESC_MIN || $dLen > self::DESC_MAX) $issues[] = 'desc_length';
                if ($words < self::THIN_WORDS) $issues[] = 'thin_content';
                if ($d['images'] > 0 && $d['img_alt_missing'] > 0) $issues[] = 'img_alt';
            }
            if ($d['h1'] === 0) $issues[] = 'h1_missing';
            elseif ($d['h1'] > 1) $issues[] = 'h1_multiple';
            $isError = $rel === '404.html';
            if (!$isError && !$noindex) {
                if ($inbound[$rel] === 0 && $rel !== $home) $issues[] = 'orphan';
                if ($depth[$rel] === null && $rel !== $home) $issues[] = 'unreachable';
                elseif ($depth[$rel] !== null && $depth[$rel] > self::DEEP_DEPTH) $issues[] = 'deep';
            }
            if (!$d['canonical'] && !$isError && !$noindex) $issues[] = 'canonical_missing';
            $lt = mb_strtolower(trim($d['title']));
            $ld = mb_strtolower(trim($d['description']));
            if (!$noindex && $lt !== '' && ($titleCount[$lt] ?? 0) > 1) $issues[] = 'duplicate_title';
            if (!$noindex && $ld !== '' && ($descCount[$ld] ?? 0) > 1) $issues[] = 'duplicate_description';
            if ($noindex) $issues[] = 'noindex';
            // hreflang: varsa x-default olmali, ayni dil kodu tekrar etmemeli.
            $hlList = is_array($d['hreflangs'] ?? null) ? $d['hreflangs'] : [];
            if ($hlList !== [] && !$noindex) {
                $codes = array_map(static fn(array $h): string => (string)($h['lang'] ?? ''), $hlList);
                if (count($codes) !== count(array_unique($codes))) $issues[] = 'hreflang_duplicate';
                if (!in_array('x-default', $codes, true)) $issues[] = 'hreflang_no_xdefault';
            }
            if (isset($hreflangNoReturn[$rel])) $issues[] = 'hreflang_no_return';
            $issues = array_values(array_unique($issues));
            $deduct = 0;
            foreach ($issues as $code) $deduct += (int)(self::ISSUE_LABELS[$code][1] ?? 0);
            $score = max(0, 100 - $deduct);
            // 404 gibi hata sayfalarinin uyarilari ozete girmez (sablonun kisa
            // 404 metni "thin_content" diye sayilmasin); puanlari da yok.
            if (!$isError) {
                foreach ($issues as $code) $issuesSummary[$code] = ($issuesSummary[$code] ?? 0) + 1;
            }
            // noindex sayfalar site puanina girmez (docs: "puan dusurmez").
            if (!$isError && !$noindex) $scores[] = $score;
            $pageList[] = [
                'hreflangs' => count(is_array($d['hreflangs'] ?? null) ? $d['hreflangs'] : []),
                'path' => $urlPath,
                'file' => $rel,
                'title' => $d['title'],
                'description' => $d['description'],
                'h1' => $d['h1'],
                'words' => $words,
                'inbound' => $inbound[$rel],
                'outbound' => count($outbound[$rel] ?? []),
                'depth' => $depth[$rel],
                'score' => $score,
                'issues' => $issues,
                'is_error' => $isError,
                'keywords' => self::keywords($d['title'], $urlPath),
                'text_lc' => $d['text_lc'],
            ];
        }
        usort($pageList, static fn(array $a, array $b): int => ($a['score'] <=> $b['score']) ?: strcmp($a['path'], $b['path']));
        $siteScore = $scores !== [] ? (int)round(array_sum($scores) / count($scores)) : 0;

        // Icerik brifleri: ince ya da dusuk puanli sayfalar icin yazim taslagi
        // (hedef kelimeler, H2 basliklari, SSS sorulari, ic link fikirleri).
        // keyword/text_lc alanlari temizlemeden ONCE calisir.
        $briefs = [];
        try {
            require_once __DIR__ . '/ContentBrief.php';
            $briefs = ContentBrief::generate($pageList);
        } catch (Throwable $e) {
            $briefs = [];
        }

        // 6) Ic link onerileri (yetim / zayif ic baglantili sayfalar icin)
        $suggestions = [];
        $byPath = [];
        foreach ($pageList as $pl) $byPath[$pl['file']] = $pl;
        foreach ($pageList as $target) {
            if ($target['is_error'] || $target['file'] === $home) continue;
            if (!in_array('orphan', $target['issues'], true) && $target['inbound'] >= self::WEAK_INBOUND) continue;
            if ($target['keywords'] === []) continue;
            $candidates = [];
            foreach ($pageList as $src) {
                if ($src['is_error'] || $src['file'] === $target['file'] || $src['file'] === $home) continue;
                if (in_array($target['file'], $outbound[$src['file']] ?? [], true)) continue;
                $matched = [];
                foreach ($target['keywords'] as $kw) {
                    if (mb_strlen($kw) >= 4 && str_contains($src['text_lc'], $kw)) $matched[] = $kw;
                }
                $score = count($matched);
                if ($score >= 2) $candidates[] = ['src' => $src, 'score' => $score, 'matched' => $matched];
            }
            usort($candidates, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
            foreach (array_slice($candidates, 0, 3) as $c) {
                $suggestions[] = [
                    'from' => $c['src']['path'],
                    'from_title' => $c['src']['title'],
                    'to' => $target['path'],
                    'to_title' => $target['title'],
                    'score' => $c['score'],
                    'reason' => 'Ortak anahtar kelime: ' . implode(', ', array_slice($c['matched'], 0, 4)),
                ];
            }
        }
        usort($suggestions, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        $suggestions = array_slice($suggestions, 0, 30);

        // 7) Ozet
        $summary = [
            'pages' => count($pages),
            'score' => $siteScore,
            'grade' => self::grade($siteScore),
            'words_total' => $wordsTotal,
            'orphans' => $issuesSummary['orphan'] ?? 0,
            'thin_pages' => $issuesSummary['thin_content'] ?? 0,
            'missing_meta' => ($issuesSummary['title_missing'] ?? 0) + ($issuesSummary['desc_missing'] ?? 0),
            'broken_internal_links' => count($broken),
            'suggestions' => count($suggestions),
            'briefs' => count($briefs),
            'issues' => $issuesSummary,
        ];
        // Panel icin agir metin alanlarini cikar
        $cleanPages = [];
        foreach ($pageList as $pl) {
            unset($pl['text_lc'], $pl['keywords']);
            $cleanPages[] = $pl;
        }
        return [
            'generated_at' => gmdate('c'),
            'briefs' => array_values($briefs),
            'site' => ['path' => $root, 'base_url' => $baseUrl],
            'summary' => $summary,
            'issue_labels' => array_map(static fn(array $v): string => (string)$v[0], self::ISSUE_LABELS),
            'pages' => $cleanPages,
            'suggestions' => $suggestions,
            'broken_internal' => $broken,
        ];
    }

    /** @return array<string,mixed> */
    private static function parsePage(string $html): array
    {
        $title = '';
        $desc = '';
        $canonical = false;
        $noindex = false;
        $h1 = 0;
        $images = 0;
        $imgAltMissing = 0;
        $links = [];
        $hreflangs = [];
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        if ($loaded) {
            $xp = new DOMXPath($dom);
            $t = $xp->query('//head/title');
            if ($t && $t->length > 0) $title = trim(preg_replace('/\s+/u', ' ', (string)$t->item(0)->textContent));
            if ($title === '') {
                $t2 = $xp->query('//title');
                if ($t2 && $t2->length > 0) $title = trim(preg_replace('/\s+/u', ' ', (string)$t2->item(0)->textContent));
            }
            foreach ($xp->query('//head/meta') as $m) {
                $name = strtolower(trim((string)$m->getAttribute('name')));
                $content = trim((string)$m->getAttribute('content'));
                $http = strtolower(trim((string)$m->getAttribute('http-equiv')));
                if ($name === 'description') $desc = preg_replace('/\s+/u', ' ', $content);
                elseif ($name === 'robots' && stripos($content, 'noindex') !== false) $noindex = true;
                elseif ($http === 'x-robots-tag' && stripos($content, 'noindex') !== false) $noindex = true;
            }
            foreach ($xp->query('//head/link') as $l) {
                $relAttr = strtolower((string)$l->getAttribute('rel'));
                if ($relAttr === 'canonical' && trim((string)$l->getAttribute('href')) !== '') $canonical = true;
                // hreflang: dil kodu -> hedef (cok dilli sayfalarda karsilikli bildirim)
                if ($relAttr === 'alternate' && $l->hasAttribute('hreflang')) {
                    $hl = strtolower(trim((string)$l->getAttribute('hreflang')));
                    if ($hl !== '') $hreflangs[] = ['lang' => $hl, 'href' => trim((string)$l->getAttribute('href'))];
                }
            }
            $h1 = $xp->query('//h1')?->length ?? 0;
            foreach ($xp->query('//a[@href]') as $a) $links[] = trim((string)$a->getAttribute('href'));
            $imgs = $xp->query('//img');
            $images = $imgs ? $imgs->length : 0;
            if ($imgs) {
                foreach ($imgs as $img) {
                    if (trim((string)$img->getAttribute('alt')) === '' && !$img->hasAttribute('aria-hidden')) $imgAltMissing++;
                }
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($title === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) $title = trim(preg_replace('/\s+/u', ' ', strip_tags($m[1])));
        if ($desc === '' && preg_match('#<meta\s+name=["\']description["\']\s+content=["\']([^"\']*)["\']#i', $html, $m)) $desc = trim($m[1]);
        if (!$canonical) $canonical = (bool)preg_match('/<link\b[^>]*rel=["\'][^"\']*canonical/i', $html);

        // Govde metni (script/style/harici)
        $body = '';
        if (preg_match('#<body\b[^>]*>(.*?)</body>#is', $html, $bm)) $body = $bm[1];
        if ($body === '') $body = $html;
        $body = (string)preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $body);
        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/\s+/u', ' ', $text);
        $wordCount = preg_match_all('/[\p{L}\p{N}]+/u', $text) ?: 0;
        return [
            'title' => $title,
            'description' => $desc,
            'canonical' => $canonical,
            'noindex' => $noindex,
            'hreflangs' => $hreflangs,
            'h1' => $h1,
            'images' => $images,
            'img_alt_missing' => $imgAltMissing,
            'links' => $links,
            'words' => $wordCount,
            'text_lc' => mb_strtolower($title . ' ' . $desc . ' ' . $text),
        ];
    }

    public static function urlPathFor(string $rel): string
    {
        $rel = ltrim($rel, '/');
        $noext = preg_replace('/\.html?$/i', '', $rel);
        if ($noext === 'index') return '/';
        if (str_ends_with($noext, '/index')) return '/' . substr($noext, 0, -6);
        return '/' . $noext;
    }

    /** @param array<string,string> $aliases @param array<string,array<string,mixed>> $pages */
    private static function resolveLink(string $href, string $fromRel, array $aliases, array $pages, string $siteHost): ?string
    {
        $href = trim(html_entity_decode($href));
        if ($href === '' || str_starts_with($href, '#')) return null;
        if (preg_match('#^(mailto|tel|javascript|data|sms|whatsapp|mailto|ftp):#i', $href)) return null;
        if (str_starts_with($href, '//')) return null;
        $parts = parse_url($href);
        if ($parts === false) return null;
        if (isset($parts['host'])) {
            if ($siteHost === '' || strtolower($parts['host']) !== strtolower($siteHost)) return null;
        }
        $path = (string)($parts['path'] ?? '');
        if ($path === '') return null;
        if (!str_starts_with($path, '/')) {
            $dir = str_contains($fromRel, '/') ? rtrim(str_replace('\\', '/', dirname($fromRel)), '/') : '';
            $path = '/' . ($dir !== '' && $dir !== '.' ? $dir . '/' : '') . $path;
        }
        $path = self::normalizePath($path);
        $key = rtrim($path, '/');
        if ($path === '/' || $key === '') return $aliases['index.html'] ?? null;
        if (isset($aliases[$path])) return $aliases[$path];
        if (isset($aliases[$key])) return $aliases[$key];
        return null;
    }

    private static function normalizePath(string $path): string
    {
        $segments = [];
        $trailing = str_ends_with($path, '/');
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($segments); continue; }
            $segments[] = $seg;
        }
        $out = '/' . implode('/', $segments);
        if ($trailing && $out !== '/') $out .= '/';
        return $out;
    }

    private static function looksInternal(string $href, string $siteHost): bool
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || preg_match('#^(mailto|tel|javascript|data):#i', $href)) return false;
        if (str_starts_with($href, '//')) return false;
        $host = parse_url($href, PHP_URL_HOST);
        if ($host === null || $host === false || $host === '') return true;
        return $siteHost !== '' && strtolower((string)$host) === strtolower($siteHost);
    }

    private static function looksLikeAsset(string $href): bool
    {
        $p = (string)(parse_url($href, PHP_URL_PATH) ?? '');
        return (bool)preg_match('/\.(jpe?g|png|webp|gif|svg|ico|css|js|map|xml|json|pdf|txt|zip|rar|mp4|webm|mp3|woff2?|ttf|otf)$/i', $p);
    }

    /** @return list<string> */
    public static function keywords(string $title, string $path): array
    {
        $raw = mb_strtolower($title . ' ' . str_replace(['/', '-', '_'], ' ', $path));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $raw) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (mb_strlen($w) < 4 || in_array($w, self::STOPWORDS, true)) continue;
            $out[$w] = true;
        }
        // Sayisal kelimeler ("2026") dizi anahtarinda int'e donusur; cagiran
        // taraf mb_strlen(string) bekledigi icin metne cevir.
        return array_map('strval', array_keys($out));
    }

    /**
     * Yayin kapisi skor esigi: 'seo_score_min' ayari (0 = kapali).
     * @param array<string,mixed> $report SeoAudit::run cikitisi
     * @return array{enabled:bool,min:int,score:int,passed:bool}
     */
    public static function thresholdCheck(array $report, int $min): array
    {
        $min = max(0, min(100, $min));
        $score = (int)($report['summary']['score'] ?? 0);
        return ['enabled' => $min > 0, 'min' => $min, 'score' => $score, 'passed' => $min <= 0 || $score >= $min];
    }

    public static function grade(int $score): string
    {
        if ($score >= 90) return 'A';
        if ($score >= 75) return 'B';
        if ($score >= 60) return 'C';
        return 'D';
    }

    /** @param array<string,mixed> $report */
    public static function save(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $file = $dir . '/audit-latest.json';
        file_put_contents($file, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return $file;
    }

    /** @return array<string,mixed>|null */
    public static function load(string $storageDir): ?array
    {
        $file = rtrim($storageDir, '/') . '/seo/audit-latest.json';
        if (!is_file($file)) return null;
        $j = json_decode((string)@file_get_contents($file), true);
        return is_array($j) ? $j : null;
    }
}
