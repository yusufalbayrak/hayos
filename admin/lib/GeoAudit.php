<?php
// GEO denetimi: yayinlanmis sayfalarin AI arama motorlarinda alintilanabilirlik
// hazirligini olcer (cevap-once yapi, FAQ/SSS, yapisal veri, sayisal kanit,
// listeler, dis kaynak, guncellik, okunabilirlik) + llms.txt ve AI bot
// politikasi kontrolu. Cikti: storage/seo/geo-audit-latest.json.
declare(strict_types=1);

require_once __DIR__ . '/RobotsPolicy.php';
require_once __DIR__ . '/GeoAssets.php';
require_once __DIR__ . '/VerificationFiles.php';
require_once __DIR__ . '/RedirectService.php';

final class GeoAudit
{
    public const THIN_WORDS = 200;
    public const MAX_PARAGRAPH_WORDS = 120;
    public const MAX_SENTENCE_WORDS = 28;

    /** Sorun kodu => [panel etiketi, puan dususu]. Site seviyesi kodlar '-s' degil, ayri listede. */
    public const ISSUE_LABELS = [
        'no_faq' => ['No FAQ structure (FAQPage schema or question headings)', 15],
        'no_answer_first' => ['No answer-first paragraph (short direct answer)', 12],
        'no_structured_data' => ['No structured data (JSON-LD)', 10],
        'no_entity' => ['No organisation/person entity schema (Organization, LocalBusiness, Person)', 8],
        'no_data' => ['No numeric/historical evidence (number, year, ratio)', 10],
        'no_lists' => ['No list or table', 6],
        'no_citations' => ['No citation of external sources', 8],
        'no_freshness' => ['No update date (dateModified / time)', 6],
        'long_paragraphs' => ['Paragraph too long (120+ words)', 6],
        'desc_missing' => ['Missing meta description', 8],
        'thin_content' => ['Thin content (under 200 words)', 12],
    ];
    public const SITE_ISSUE_LABELS = [
        'llms_missing' => ['llms.txt not published', 10],
        'ai_policy_missing' => ['no explicit AI bot policy in robots.txt', 8],
    ];

    /** Icerik brifindeki kontrol listesi: sorun kodu => editorun yapacagi is. */
    public const ISSUE_FIXES = [
        'no_faq' => 'Sayfanin SSS alanina 3-4 soru ekleyin; cevaplar 40-60 kelime, ilk cumle net yanit olsun (FAQPage semasi otomatik basilir).',
        'no_answer_first' => 'Giris paragrafini 8-75 kelime arasinda, sorunun dogrudan yanitini verecek sekilde yeniden yazin.',
        'no_data' => 'Add at least one numeric data point, ratio, duration or date to the text (a sourced size/price figure is ideal).',
        'no_citations' => 'Link to a trustworthy external source (official body, standard, research).',
        'no_lists' => 'Adimlari ya da maddeleri liste veya tablo halinde ayirin.',
        'no_freshness' => 'Sayfayi guncelleyin; motor Article/WebPage semasina dateModified ekler.',
        'long_paragraphs' => '120 kelimeyi gecen paragraflari ara basliklarla bolun.',
        'thin_content' => 'Expand the page to at least 400 words: add a short answer, detailed explanation, examples and an FAQ.',
        'desc_missing' => 'Complete the page description with a clear 150-160 character answer.',
        'no_entity' => 'Kurum/kisi semasinin sayfada bulundugundan emin olun (sema ayarlarini yayinlayin).',
        'no_structured_data' => 'Sayfayi yeniden yayinlayin; motor JSON-LD semasini bassin.',
    ];

    /**
     * @return array<string,mixed>
     * @throws RuntimeException yayin yoksa
     */
    public static function run(string $siteDir): array
    {
        $root = realpath($siteDir);
        if ($root === false || !is_dir($root)) throw new RuntimeException('Published site not found (publish first).');
        require_once __DIR__ . '/ContentBrief.php';

        // Site seviyesi: robots.txt AI politikasi + llms.txt
        $robots = is_file($root . '/robots.txt') ? (string)@file_get_contents($root . '/robots.txt') : '';
        $aiBots = [];
        foreach (RobotsPolicy::BOTS as $agent) {
            if ($robots !== '' && preg_match('/^\s*User-agent:\s*' . preg_quote($agent, '/') . '\s*$/im', $robots)) $aiBots[] = $agent;
        }
        $llmsFile = $root . '/llms.txt';
        $llms = ['exists' => is_file($llmsFile) && filesize($llmsFile) > 0, 'bytes' => is_file($llmsFile) ? (int)filesize($llmsFile) : 0];

        $pages = [];
        $redirectSources = RedirectService::releaseRedirectSources($root);
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#(^|/)(assets|blocks|\.)#', $rel) || $rel === '404.html') continue;
            if (VerificationFiles::isVerificationPath($rel)) continue;
            if (RedirectService::isRedirectRelPath($rel, $redirectSources)) continue;
            $html = (string)@file_get_contents($file->getPathname());
            if (!preg_match('/<html[\s>]/i', $html)) continue;
            $info = self::analyzePage($html, $rel);
            if ($info['noindex']) continue;
            $pages[] = $info;
        }
        if ($pages === []) throw new RuntimeException('No HTML pages to analyse on the site.');

        $scores = [];
        $issueCounts = [];
        $pageList = [];
        foreach ($pages as $p) {
            $deduct = 0;
            foreach ($p['issues'] as $code) {
                $deduct += (int)(self::ISSUE_LABELS[$code][1] ?? 0);
                $issueCounts[$code] = ($issueCounts[$code] ?? 0) + 1;
            }
            $score = max(0, 100 - $deduct);
            $scores[] = $score;
            $pageList[] = [
                'path' => $p['path'],
                'file' => $p['file'],
                'title' => $p['title'],
                'score' => $score,
                'words' => $p['words'],
                'structured_types' => $p['structured_types'],
                'faq' => $p['has_faq'],
                'citations' => $p['citations'],
                'issues' => $p['issues'],
                'listing' => (bool)($p['listing'] ?? false),
            ];
        }
        usort($pageList, static fn(array $a, array $b): int => ($a['score'] <=> $b['score']) ?: strcmp($a['path'], $b['path']));

        $contentPageCount = 0;
        $listingPageCount = 0;
        foreach ($pageList as $pl) {
            if (!empty($pl['listing']) || ContentBrief::isNonContentPath((string)($pl['path'] ?? ''))) $listingPageCount++;
            else $contentPageCount++;
        }

        // SSS taslaklari: FAQ yapisi olmayan sayfalar icin sablon esasli soru
        // onerileri (GEO onerisinden icerik taslagi; panelde listelenir).
        $faqDrafts = [];
        require_once __DIR__ . '/ContentBrief.php';
        foreach ($pageList as $pl) {
            if (!in_array('no_faq', (array)($pl['issues'] ?? []), true)) continue;
            if (!empty($pl['listing'])) continue;
            if (ContentBrief::isNonContentPath((string)($pl['path'] ?? ''))) continue;
            $title = trim((string)($pl['title'] ?? ''));
            $subject = $title;
            if (preg_match('/^(.+?)\s[-–—|]\s.+$/u', $title, $tm)) $subject = trim($tm[1]);
            if (mb_strlen($subject) < 3) continue;
            $faqDrafts[] = [
                'path' => (string)$pl['path'],
                'subject' => $subject,
                'questions' => [
                    $subject . ' nedir?',
                    $subject . 'how is it done?',
                    $subject . 'who is it suitable for?',
                    $subject . 'how long does it take?',
                ],
            ];
            if (count($faqDrafts) >= 20) break;
        }
        // Icerik brifleri: dusuk GEO puanli sayfalar icin editor taslagi
        // (sorun -> yapilacak is listesi, H2 onerileri, SSS sorulari).
        $contentBriefs = [];
        foreach ($pageList as $pl) {
            $issues = (array)($pl['issues'] ?? []);
            if ((int)($pl['score'] ?? 100) >= 80 && !in_array('no_faq', $issues, true)) continue;
            if (in_array('noindex', $issues, true)) continue;
            if (!empty($pl['listing'])) continue;
            $path = (string)($pl['path'] ?? '');
            if (ContentBrief::isNonContentPath($path)) continue;
            $title = trim((string)($pl['title'] ?? ''));
            $subject = $title;
            if (preg_match('/^(.+?)\s[-–—|]\s.+$/u', $title, $tm)) $subject = trim($tm[1]);
            if (mb_strlen($subject) < 3) continue;
            $checklist = [];
            foreach ($issues as $code) {
                if (isset(self::ISSUE_FIXES[$code])) $checklist[] = self::ISSUE_FIXES[$code];
            }
            if ($checklist === []) continue;
            $words = (int)($pl['words'] ?? 0);
            $thin = in_array('thin_content', $issues, true);
            $target = $thin ? max(ContentBrief::TARGET_WORDS, (int)ceil($words * 1.5)) : max(ContentBrief::TARGET_WORDS, $words);
            $contentBriefs[] = [
                'key' => 'geo-page-' . ltrim($path, '/'),
                'path' => $path,
                'title' => $title,
                'subject' => $subject,
                'score' => (int)($pl['score'] ?? 0),
                'words' => $words,
                'target_words' => $target,
                'deficit' => max(0, $target - $words),
                'issues' => $issues,
                'home' => $path === '/',
                'checklist' => $checklist,
                'headings' => [
                    'Short answer',
                    $subject . ' nedir?',
                    $subject . 'how is it implemented?',
                    $subject . 'advantages and things to watch out for',
                    'Frequently asked questions',
                ],
                'faq' => [
                    $subject . ' nedir?',
                    $subject . 'how is it done?',
                    $subject . 'who is it suitable for?',
                    $subject . 'how long does it take?',
                ],
            ];
            if (count($contentBriefs) >= 40) break;
        }
        $avg = (int)round(array_sum($scores) / count($scores));
        $siteDeduct = 0;
        $siteIssues = [];
        if (!$llms['exists']) { $siteIssues[] = 'llms_missing'; $siteDeduct += self::SITE_ISSUE_LABELS['llms_missing'][1]; }
        if ($aiBots === []) { $siteIssues[] = 'ai_policy_missing'; $siteDeduct += self::SITE_ISSUE_LABELS['ai_policy_missing'][1]; }
        $siteScore = max(0, min(100, $avg - $siteDeduct));

        $recs = [];
        foreach ($issueCounts as $code => $n) {
            if (!isset(self::ISSUE_LABELS[$code])) continue;
            $recs[] = ['code' => $code, 'label' => self::ISSUE_LABELS[$code][0], 'count' => $n, 'weight' => self::ISSUE_LABELS[$code][1]];
        }
        foreach ($siteIssues as $code) $recs[] = ['code' => $code, 'label' => self::SITE_ISSUE_LABELS[$code][0], 'count' => 1, 'weight' => self::SITE_ISSUE_LABELS[$code][1]];
        usort($recs, static fn(array $a, array $b): int => ($b['count'] * $b['weight']) <=> ($a['count'] * $a['weight']));

        return [
            'version' => 1,
            'generated_at' => gmdate('c'),
            'site' => ['path' => $root],
            'summary' => [
                'pages' => count($pageList),
                'score' => $siteScore,
                'grade' => self::grade($siteScore),
                'avg_page' => $avg,
                'llms' => $llms,
                'ai_policy' => ['explicit' => $aiBots !== [], 'bots' => $aiBots],
                'issues' => $issueCounts,
                'site_issues' => $siteIssues,
                'recommendations' => array_slice($recs, 0, 8),
                'faq_drafts' => count($faqDrafts),
                'content_briefs' => count($contentBriefs),
                'content_pages' => $contentPageCount,
                'listing_pages' => $listingPageCount,
            ],
            'issue_labels' => array_map(static fn(array $v): string => (string)$v[0], self::ISSUE_LABELS)
                + array_map(static fn(array $v): string => (string)$v[0], self::SITE_ISSUE_LABELS),
            'pages' => $pageList,
            'faq_drafts' => $faqDrafts,
            'content_briefs' => $contentBriefs,
        ];
    }

    /** @return array<string,mixed> */
    private static function analyzePage(string $html, string $rel): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $title = '';
        $desc = '';
        $noindex = false;
        $types = [];
        $questionHeadings = 0;
        $firstParagraph = '';
        $lists = 0;
        $citations = 0;
        $hasFreshness = false;
        $maxParagraphWords = 0;
        $host = '';
        $isListing = false;
        if ($loaded) {
            $xp = new DOMXPath($dom);
            $bodyNode = $xp->query('//body')->item(0);
            if ($bodyNode instanceof DOMElement) {
                $bc = ' ' . strtolower((string)$bodyNode->getAttribute('class')) . ' ';
                if (preg_match('/\b(archive|category|tag|product_cat|shop|blog)\b/', $bc)) $isListing = true;
            }
            $t = $xp->query('//head/title');
            if ($t && $t->length > 0) $title = trim((string)preg_replace('/\s+/u', ' ', (string)$t->item(0)->textContent));
            foreach ($xp->query('//head/meta') as $m) {
                $nm = strtolower(trim((string)$m->getAttribute('name')));
                if ($nm === 'description') $desc = trim((string)preg_replace('/\s+/u', ' ', (string)$m->getAttribute('content')));
                if ($nm === 'robots' && stripos((string)$m->getAttribute('content'), 'noindex') !== false) $noindex = true;
            }
            foreach ($xp->query('//script[@type="application/ld+json"]') as $sc) {
                $j = json_decode((string)$sc->textContent, true);
                self::collectTypes($j, $types, $hasFreshness);
            }
            $canonical = $xp->query('//link[@rel="canonical"]/@href')->item(0);
            if ($canonical) $host = strtolower((string)parse_url((string)$canonical->nodeValue, PHP_URL_HOST));
            foreach ($xp->query('//h1|//h2|//h3|//h4') as $h) {
                if (str_ends_with(trim((string)$h->textContent), '?')) $questionHeadings++;
            }
            foreach ($xp->query('//body//p') as $i => $pnode) {
                $txt = trim((string)preg_replace('/\s+/u', ' ', (string)$pnode->textContent));
                if ($txt === '') continue;
                $w = self::wordCount($txt);
                if ($firstParagraph === '' && $w >= 6) $firstParagraph = $txt;
                if ($w > $maxParagraphWords) $maxParagraphWords = $w;
            }
            $lists = $xp->query('//body//ul|//body//ol|//body//table')?->length ?? 0;
            foreach ($xp->query('//body//a[@href]') as $a) {
                $href = trim((string)$a->getAttribute('href'));
                if ($href === '' || str_starts_with($href, '#') || preg_match('#^(mailto|tel|javascript):#i', $href)) continue;
                $h = parse_url($href, PHP_URL_HOST);
                if ($h && $host !== '' && strtolower((string)$h) !== $host) $citations++;
                elseif ($h && $host === '' ) $citations++;
            }
            if ($xp->query('//time[@datetime]')?->length > 0) $hasFreshness = true;
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($title === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) $title = trim((string)preg_replace('/\s+/u', ' ', strip_tags($m[1])));

        $body = preg_match('#<body\b[^>]*>(.*?)</body>#is', $html, $bm) ? $bm[1] : $html;
        $text = (string)preg_replace('#<(script|style|noscript|svg|nav|header|footer|aside)\b[^>]*>.*?</\1>#is', ' ', $body);
        $text = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $words = self::wordCount($text);

        $hasFaq = false;
        foreach ($types as $ty) if (in_array($ty, ['FAQPage', 'QAPage', 'Question'], true)) $hasFaq = true;
        if ($questionHeadings >= 2) $hasFaq = true;
        $hasEntity = false;
        foreach ($types as $ty) if (in_array($ty, ['Organization', 'LocalBusiness', 'Person', 'Corporation', 'Store', 'MedicalBusiness', 'ProfessionalService'], true)) $hasEntity = true;
        $hasData = (bool)preg_match('/\b\d+(?:[.,]\d+)?\s?(?:%|yıl|yılı|tl|₺|km|gün|saat|kişi|adet|m2|m²)\b|\b(?:19|20)\d{2}\b|\b\d{2}[.\/]\d{2}[.\/]\d{4}\b/iu', $text);
        $firstWords = self::wordCount($firstParagraph);
        $answerFirst = $firstWords >= 8 && $firstWords <= 75;
        // Ortalama cumle uzunlugu
        $sentences = preg_split('/[.!?]+/u', $text) ?: [];
        $sentWords = 0;
        $sentN = 0;
        foreach ($sentences as $s) { $wc = self::wordCount($s); if ($wc > 0) { $sentWords += $wc; $sentN++; } }
        $avgSent = $sentN > 0 ? $sentWords / $sentN : 0;

        $issues = [];
        if (!$hasFaq) $issues[] = 'no_faq';
        if (!$answerFirst || $avgSent > self::MAX_SENTENCE_WORDS) $issues[] = 'no_answer_first';
        if ($types === []) $issues[] = 'no_structured_data';
        if (!$hasEntity) $issues[] = 'no_entity';
        if (!$hasData) $issues[] = 'no_data';
        if ($lists === 0) $issues[] = 'no_lists';
        if ($citations === 0) $issues[] = 'no_citations';
        if (!$hasFreshness) $issues[] = 'no_freshness';
        if ($maxParagraphWords > self::MAX_PARAGRAPH_WORDS) $issues[] = 'long_paragraphs';
        if ($desc === '') $issues[] = 'desc_missing';
        if ($words < self::THIN_WORDS) $issues[] = 'thin_content';

        return [
            'file' => $rel,
            'path' => GeoAssets::urlPath($rel),
            'title' => $title,
            'noindex' => $noindex,
            'words' => $words,
            'structured_types' => array_values(array_unique($types)),
            'has_faq' => $hasFaq,
            'citations' => $citations,
            'issues' => array_values(array_unique($issues)),
            'listing' => $isListing,
        ];
    }

    /** @param mixed $node @param array<int,string> $types */
    private static function collectTypes($node, array &$types, bool &$hasFreshness): void
    {
        if (!is_array($node)) return;
        if (isset($node['@type'])) {
            foreach ((array)$node['@type'] as $ty) if (is_string($ty) && $ty !== '') $types[] = $ty;
        }
        if (isset($node['dateModified']) && trim((string)$node['dateModified']) !== '') $hasFreshness = true;
        if (isset($node['datePublished']) && trim((string)$node['datePublished']) !== '') $hasFreshness = true;
        foreach ($node as $v) {
            if (is_array($v)) {
                if (array_is_list($v)) { foreach ($v as $item) self::collectTypes($item, $types, $hasFreshness); }
                else self::collectTypes($v, $types, $hasFreshness);
            }
        }
    }

    private static function wordCount(string $s): int
    {
        return preg_match_all('/[\p{L}\p{N}]+/u', $s) ?: 0;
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
        $file = $dir . '/geo-audit-latest.json';
        file_put_contents($file, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return $file;
    }

    /** @return array<string,mixed>|null */
    public static function load(string $storageDir): ?array
    {
        $file = rtrim($storageDir, '/') . '/seo/geo-audit-latest.json';
        if (!is_file($file)) return null;
        $j = json_decode((string)@file_get_contents($file), true);
        return is_array($j) ? $j : null;
    }
}
