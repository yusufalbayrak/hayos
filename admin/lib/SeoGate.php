<?php
/**
 * SeoGate — yayin aninda sayfa sayfa SEO kalite kapisi.
 *
 * Yayinlanacak release klasorundeki HTML'leri olcer ve her sayfa icin
 * hata/uyari listesi uretir. Katmanlar:
 *   - hata  : H1 sayisi != 1, title yok, canonical yok/kendi URL'si degil,
 *             sitede tekrar eden title, beklenmeyen noindex, bozuk/eksik JSON-LD
 *   - uyari : title 25-65, meta description 70-155, gorunur alt eksigi,
 *             og:* alanlari, sema ile gorunur icerik uyusmazligi
 *
 * Katki modu: `seo_gate_mode` ayari 'strict' ise hata varken yayin iptal
 * edilir (eski release yayinda kalir); 'warn' (varsayilan) yalniz rapor uretir.
 *
 * Rapor storage/seo/gate-latest.json dosyasina yazilir; panel API'si
 * admin/api/seo_gate.php uzerinden okur.
 */
declare(strict_types=1);

require_once __DIR__ . '/VerificationFiles.php';


final class SeoGate
{
    public const VERSION = 1;

    /**
     * Sayfa tipinden bagimsiz "ana varlik" tipleri: en az biri grafikte olmali.
     * Icerik sayfasi grafigi yalniz kendi ana varligini basabilir (or. "surec"
     * sayfasinda HowTo + BreadcrumbList; tarif sayfasinda Recipe). Bu yuzden
     * icerik-agirlikli tipler (HowTo, Recipe, Event, Course, VideoObject) da
     * sayfa duzeyi ana tip sayilir. Yalnizca yardimci dugumler (BreadcrumbList,
     * LocalBusiness, WebSite, Organization, ItemList) tek basina yetmez.
     */
    private const MAIN_TYPES = ['WebPage', 'Article', 'Service', 'CollectionPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ItemPage', 'ProfilePage', 'NewsArticle', 'BlogPosting', 'HowTo', 'Recipe', 'Event', 'Course', 'VideoObject'];

    /**
     * Release dizinini tarar ve rapor dondurur.
     *
     * @param array<string,mixed> $opts noindex_allowed (array<string,bool>), has_org (bool), required_types (list<list<string>>)
     * @return array<string,mixed>
     */
    public static function checkRelease(string $releasePath, string $domain, array $opts = []): array
    {
        $releasePath = rtrim($releasePath, '/');
        $domain = rtrim($domain, '/');
        $noindexAllowed = is_array($opts['noindex_allowed'] ?? null) ? $opts['noindex_allowed'] : [];
        $skipFiles = is_array($opts['skip_files'] ?? null) ? $opts['skip_files'] : [];
        $hasOrg = !empty($opts['has_org']);
        $requiredGroups = $opts['required_types'] ?? null;

        $files = [];
        if (is_dir($releasePath)) {
            $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
            foreach ($rit as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
                $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath))), '/');
                if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
                // 301 kaynagi dosyalar servis edilmez: olculmez.
                if (isset($skipFiles[$rel])) continue;
                if (VerificationFiles::engine(basename($rel)) !== '') continue; // GSC dogrulama dosyasi sayfa degil
                $files[$rel] = $file->getPathname();
            }
        }
        ksort($files);

        $pages = [];
        $titleMap = [];
        foreach ($files as $rel => $path) {
            $html = @file_get_contents($path);
            if (!is_string($html)) continue;
            // Tema partial'lari / parcalar sayfa degil: tam belge olmayani atla.
            if (!preg_match('/<html[\s>]/i', $html)) continue;
            $page = self::checkHtml($rel, $html, $domain, [
                'noindex_allowed' => (bool)($noindexAllowed[$rel] ?? false),
                'has_org' => $hasOrg,
                'required_types' => $requiredGroups,
                'site_name' => (string)($opts['site_name'] ?? ''),
            ]);
            $pages[$rel] = $page;
            if ($rel !== '404.html' && $page['title'] !== '') {
                $titleMap[mb_strtolower($page['title'])][] = $rel;
            }
        }

        // Tekrar eden title: sitede ayni basligi paylasan her sayfa hata alir.
        foreach ($titleMap as $relList) {
            if (count($relList) < 2) continue;
            foreach ($relList as $rel) {
                $pages[$rel]['errors'][] = [
                    'code' => 'dup_title',
                    'message' => 'Ayni title ' . count($relList) . ' sayfada tekrar ediyor: ' . implode(', ', array_slice($relList, 0, 4)),
                ];
            }
        }

        $errorCount = 0;
        $warnCount = 0;
        $out = [];
        foreach ($pages as $rel => $page) {
            $errs = $page['errors'];
            $warns = $page['warnings'];
            $errorCount += count($errs);
            $warnCount += count($warns);
            $out[] = [
                'file' => $rel,
                'url' => $page['url'],
                'ok' => $errs === [],
                'error_count' => count($errs),
                'warning_count' => count($warns),
                'errors' => $errs,
                'warnings' => $warns,
            ];
        }

        return [
            'version' => self::VERSION,
            'generated_at' => date('c'),
            'domain' => $domain,
            'ok' => $errorCount === 0,
            'summary' => [
                'pages' => count($out),
                'errors' => $errorCount,
                'warnings' => $warnCount,
                'failing_pages' => count(array_filter($out, static fn($p) => !$p['ok'])),
            ],
            'pages' => $out,
        ];
    }

    /**
     * Tek bir HTML belgesini denetler. Birim testleri bu cagriyi dogrudan kullanir.
     *
     * @param array<string,mixed> $opts
     * @return array{file:string,url:string,title:string,errors:list<array{code:string,message:string}>,warnings:list<array{code:string,message:string}>}
     */
    public static function checkHtml(string $rel, string $html, string $domain, array $opts = []): array
    {
        $errors = [];
        $warnings = [];
        $err = static function (string $code, string $message) use (&$errors): void {
            $errors[] = ['code' => $code, 'message' => $message];
        };
        $warn = static function (string $code, string $message) use (&$warnings): void {
            $warnings[] = ['code' => $code, 'message' => $message];
        };

        $is404 = ($rel === '404.html');
        $path = $rel === 'index.html' ? '/' : '/' . (string)preg_replace('#\.html$#i', '', $rel);
        $url = rtrim($domain, '/') . $path;
        $title = '';
        if ($is404) {
            // 404 indekslenmez: yalnizca noindex beklentisi denetlenir.
            $hasNoindex = (bool)preg_match('/<meta\b[^>]*\bname=["\']robots["\'][^>]*\bcontent=["\'][^"\']*noindex/i', $html)
                || (bool)preg_match('/<meta\b[^>]*\bcontent=["\'][^"\']*noindex[^"\']*["\'][^>]*\bname=["\']robots["\']/i', $html);
            if (!$hasNoindex) $warn('noindex_missing', '404 page has no noindex meta');
            return ['file' => $rel, 'url' => $url, 'title' => '', 'errors' => $errors, 'warnings' => $warnings];
        }

        $head = preg_match('#<head[^>]*>(.*?)</head>#is', $html, $hm) ? $hm[1] : (string)preg_replace('#<svg[^>]*>.*?</svg>#is', '', $html);
        // noindex sayfalar (sepet, odeme, hesap gibi yardimci sayfalar) arama
        // sonucuna cikmaz: baslik/aciklama uzunlugu burada uyari uretmez.
        $pageNoindex = (bool)preg_match('/<meta\b[^>]*\bname=["\']robots["\'][^>]*\bcontent=["\'][^"\']*noindex/i', $head)
            || (bool)preg_match('/<meta\b[^>]*\bcontent=["\'][^"\']*noindex[^"\']*["\'][^>]*\bname=["\']robots["\']/i', $head);

        // hreflang (varsa): x-default olmali, ayni dil kodu tekrar etmemeli.
        // Engel degil uyari: ceviri varyantlari eksik olsa da yayin durmaz.
        if (preg_match_all('#<link\b[^>]*\bhreflang\s*=\s*["\']([^"\']+)["\'][^>]*>#i', $head, $hlm)) {
            $hlCodes = array_map(static fn(string $c): string => strtolower(trim($c)), $hlm[1]);
            if (count($hlCodes) !== count(array_unique($hlCodes))) $warn('hreflang_dup', 'hreflang: ayni dil kodu iki kez');
            if (!in_array('x-default', $hlCodes, true)) $warn('hreflang_xdefault', 'hreflang: x-default eksik');
        }

        // --- H1: tam olarak 1 ---
        $h1 = preg_match_all('/<h1[\s>]/i', $html);
        if ($h1 !== 1) $err('h1', 'H1 sayisi ' . $h1 . ' (must be exactly 1)');

        // --- Title ---
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $head, $tm)) {
            $title = trim(html_entity_decode(strip_tags((string)$tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if ($title === '') {
            $err('title', 'Title missing or empty');
        } else {
            $len = mb_strlen($title);
            // Marka adini tasiyan kisa baslik (or. "Marka - Home", 15+) uyari uretmez.
            $siteNameOpt = trim((string)($opts['site_name'] ?? ''));
            $branded = $siteNameOpt !== '' && $len >= 15 && mb_stripos($title, $siteNameOpt) !== false;
            if (!$pageNoindex && !$branded && ($len < 25 || $len > 65)) $warn('title_len', 'Title uzunlugu ' . $len . ' (hedef 25-65)');
        }

        // --- Meta description ---
        $desc = '';
        // Icerik degeri tirnakla sinirlanir: kesme isareti (2005'ten) cift
        // tirnakli icerigin icine serbesttir; eslesen tirnak turu geri referansla
        // yakalanir (eskiden [^"']* kesme isaretinde kesip uzunlugu yanlis olcuyordu).
        // Deger ayni etiket icinde kalir ([^>]*?): gevsek (.*?) ters sira
        // kontrolunde onceki meta etiketinden baslayip baska etikete sarkiyordu.
        if (preg_match('/<meta\b[^>]*\bname=["\']description["\'][^>]*\bcontent=(["\'])([^>]*?)\1[^>]*>/is', $head, $dm)) {
            $desc = trim(html_entity_decode((string)$dm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif (preg_match('/<meta\b[^>]*\bcontent=(["\'])([^>]*?)\1[^>]*\bname=["\']description["\'][^>]*>/is', $head, $dm)) {
            $desc = trim(html_entity_decode((string)$dm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if ($desc === '') {
            $warn('description', 'Missing meta description');
        } else {
            $len = mb_strlen($desc);
            if (!$pageNoindex && ($len < 70 || $len > 155)) $warn('desc_len', 'Meta description uzunlugu ' . $len . ' (hedef 70-155)');
        }

        // --- Canonical: var ve kendi URL'si ---
        $canon = '';
        if (preg_match('/<link\b[^>]*\brel=["\'][^"\']*canonical[^"\']*["\'][^>]*\bhref=["\']([^"\']+)["\']/i', $html, $cm)
            || preg_match('/<link\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*\brel=["\'][^"\']*canonical[^"\']*["\']/i', $html, $cm)) {
            $canon = trim((string)$cm[1]);
        }
        if ($canon === '') {
            $err('canonical', 'No canonical tag');
        } elseif (!self::sameUrl($canon, $url)) {
            $err('canonical_self', 'Canonical kendi URL\'si degil: ' . $canon);
        }

        // --- noindex: yalnizca izin verilen sayfalarda ---
        $hasNoindex = (bool)preg_match_all('/<meta\b[^>]*\bname=["\']robots["\'][^>]*>/i', $html, $rm)
            && (bool)preg_match('/<meta\b[^>]*\bname=["\']robots["\'][^>]*\bcontent=["\'][^"\']*noindex/i', $html);
        if ($hasNoindex && empty($opts['noindex_allowed'])) {
            $err('noindex_unexpected', 'Unexpected noindex (this page must be indexable)');
        }

        // --- Gorsel alt ---
        $imgTotal = preg_match_all('/<img\b[^>]*>/i', $html, $imgs);
        if ($imgTotal > 0) {
            $missingAlt = 0;
            foreach ($imgs[0] as $tag) {
                if (!preg_match('/\balt\s*=/i', $tag)) $missingAlt++;
            }
            if ($missingAlt > 0) $warn('img_alt', $missingAlt . '/' . $imgTotal . 'image missing alt');
        }

        // --- og:* temel alanlari ---
        $missingOg = [];
        // Nitelik sirasi onemli degil (property/name once ya da content once);
        // deger bos olmayacak, ayni meta etiketi icinde kalacak.
        $ogPresent = static function (string $prop) use ($head): bool {
            $p = preg_quote($prop, '/');
            foreach ([
                '/<meta\b[^>]*\bproperty=["\']' . $p . '["\'][^>]*\bcontent=(["\'])([^>]*?)\1[^>]*>/is',
                '/<meta\b[^>]*\bcontent=(["\'])([^>]*?)\1[^>]*\bproperty=["\']' . $p . '["\'][^>]*>/is',
            ] as $re) {
                if (preg_match($re, $head, $mm) && trim((string)($mm[2] ?? '')) !== '') return true;
            }
            return false;
        };
        foreach (['og:title', 'og:description', 'og:image', 'og:url'] as $prop) {
            if (!$ogPresent($prop)) {
                $missingOg[] = $prop;
            }
        }
        if ($missingOg !== []) $warn('og', 'Eksik og alanlari: ' . implode(', ', $missingOg));

        // --- JSON-LD ---
        $blocks = [];
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lm)) {
            $blocks = $lm[1];
        }
        $types = [];
        $jsonldValid = true;
        foreach ($blocks as $raw) {
            $raw = trim((string)$raw);
            if ($raw === '') { $jsonldValid = false; $err('jsonld_invalid', 'Bos JSON-LD blogu'); continue; }
            $dec = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($dec)) {
                $jsonldValid = false;
                $err('jsonld_invalid', 'JSON-LD cozulemedi: ' . json_last_error_msg());
                continue;
            }
            $types = array_merge($types, method_exists('SchemaService', 'collectTypes') ? SchemaService::collectTypes($dec) : []);
        }
        $types = array_values(array_unique($types));
        $groups = $opts['required_types'] ?? null;
        if (!is_array($groups)) {
            $groups = [self::MAIN_TYPES];
            if ($rel === 'index.html' && !empty($opts['has_org'])) $groups[] = ['LocalBusiness'];
        }
        if ($blocks === []) {
            $err('jsonld_missing', 'No JSON-LD block (required for the page type)');
        } elseif ($jsonldValid) {
            foreach ($groups as $group) {
                $hit = false;
                foreach ($group as $want) {
                    if (in_array($want, $types, true)) { $hit = true; break; }
                }
                if (!$hit) $err('jsonld_type', 'Required schema type missing: ' . implode('/', $group));
            }
        }

        // --- Sema <-> gorunur icerik uyumu (spam riski) ---
        // Kurulus adresi site geneli bir varliktir (her sayfada ayni @id), onun
        // icin "bu sayfada gorunur mu" aranmaz. Sayfaya ozel iddia olan FAQ
        // sorulari gorunur icerikte gecmelidir. Sorular yalniz Question
        // dugumlerinden okunur: ham JSON'daki her "name" alani degil
        // (LocalBusiness/WebPage adi soru sanilmamali).
        if ($blocks !== [] && $jsonldValid) {
            $visible = self::visibleText($html);
            foreach ($blocks as $raw) {
                $dec = json_decode(trim((string)$raw), true);
                if (!is_array($dec)) continue;
                foreach (self::questionNames($dec) as $qText) {
                    if (!self::containsLoose($visible, $qText)) {
                        $warn('faq_visible', 'FAQ question not in visible content: ' . mb_substr($qText, 0, 60));
                        break;
                    }
                }
            }
        }

        return ['file' => $rel, 'url' => $url, 'title' => $title, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * JSON-LD agacindaki Question dugumlerinin metinlerini toplar.
     * Yalniz @type=Question (tekil veya dizi) dugumlerinin `name` alani alinir.
     * @return list<string>
     */
    public static function questionNames(mixed $data): array
    {
        $out = [];
        $walk = static function (mixed $node) use (&$walk, &$out): void {
            if (!is_array($node)) return;
            $t = $node['@type'] ?? '';
            $isQ = $t === 'Question' || (is_array($t) && in_array('Question', $t, true));
            if ($isQ) {
                $name = trim((string)($node['name'] ?? ''));
                if ($name !== '') $out[] = $name;
            }
            foreach ($node as $k => $v) {
                if ($k === '@type') continue;
                if (is_array($v)) $walk($v);
            }
        };
        $walk($data);
        return array_values(array_unique($out));
    }

    /** Iki URL ayni mi (host + normalize yol; http/https farki onemsiz). */
    public static function sameUrl(string $a, string $b): bool
    {
        $pa = parse_url(trim($a));
        $pb = parse_url(trim($b));
        if (!is_array($pa) || !is_array($pb)) return false;
        $hostA = strtolower((string)($pa['host'] ?? ''));
        $hostB = strtolower((string)($pb['host'] ?? ''));
        if ($hostA === '' || $hostA !== $hostB) return false;
        $pathA = rtrim((string)($pa['path'] ?? '/'), '/');
        $pathB = rtrim((string)($pb['path'] ?? '/'), '/');
        if ($pathA === '') $pathA = '/';
        if ($pathB === '') $pathB = '/';
        return strcasecmp($pathA, $pathB) === 0;
    }

    /** Gorunur metin (script/style/tag atilmis, kucuk harf, bosluk sadelestirilmis). */
    public static function visibleText(string $html): string
    {
        $html = (string)preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#is', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/\s+/u', ' ', $text);
        return mb_strtolower(trim($text));
    }

    /** Gorsel metin icinde iğne var mi (bosluk/noktalama farkina dayanikli). */
    private static function containsLoose(string $haystack, string $needle): bool
    {
        $n = mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $needle)));
        if ($n === '') return true;
        if (mb_strpos($haystack, $n) !== false) return true;
        // Noktalama farkli yazilmis olabilir: yalnizca harf/rakam dizisini ara.
        $norm = static fn(string $s): string => (string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s));
        $h = $norm($haystack);
        $q = trim($norm($n));
        return $q !== '' && mb_strpos($h, $q) !== false;
    }

    /** Raporu storage/seo/gate-latest.json dosyasina yazar; yolu dondurur. */
    public static function saveReport(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/gate-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $path;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/gate-latest.json';
        if (!is_file($path)) return null;
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : null;
    }

    /** Hata ozeti (yayin istisnasi mesaji icin kisa metin). */
    public static function errorSummary(array $report, int $max = 4): string
    {
        $parts = [];
        foreach (($report['pages'] ?? []) as $p) {
            if (empty($p['errors'])) continue;
            $codes = array_values(array_unique(array_column($p['errors'], 'code')));
            $parts[] = $p['file'] . ' (' . implode(', ', $codes) . ')';
            if (count($parts) >= $max) break;
        }
        return implode('; ', $parts);
    }
}
