<?php
/**
 * InternalLinks — yetim (orphan) sayfalari ic baglantiyla kapatan yayin adimi.
 *
 * Yayin oncesi sayfa govdeleri taranir; HICBIR sayfadan link almayan sayfalar
 * icin anahtar kelime ortusune gore en uygun kaynak sayfalar secilir ve
 * kaynak sayfanin govdesinin sonuna "Ilgili sayfalar" blogu eklenir. Boylece
 * SEO denetimindeki `orphan` (ic baglanti yok) ve cogu zaman `unreachable`
 * (ana sayfadan ulasilamiyor) sorunlari bir sonraki denetimde kapanir.
 *
 * Kurallar:
 *  - ev sayfasi (path "/"), 404, noindex ve bos govdeli sayfalar aday degil;
 *  - hedefin basligindan/path'inden cikan anlamli kelimelerden en az
 *    MIN_MATCH tanesi kaynak sayfanin metninde geciyorsa o kaynak aday olur;
 *  - kaynak hedefe zaten link veriyorsa aday olmaz (mukerrer link olmaz);
 *  - kaynak kendisi de yetimse son tercih: once ic baglanti alan sayfalar
 *    kullanilir (yetim zinciri olusmasin);
 *  - hedefe en fazla MAX_SOURCES_PER_TARGET kaynak, kaynaga en fazla
 *    MAX_LINKS_PER_SOURCE link eklenir;
 *  - govdesinde zaten `class="hayos-related"` olan sayfaya tekrar eklenmez.
 */
declare(strict_types=1);

require_once __DIR__ . '/SeoAudit.php';

final class InternalLinks
{
    public const MIN_MATCH = 2;
    public const MAX_SOURCES_PER_TARGET = 3;
    public const MAX_LINKS_PER_SOURCE = 4;
    public const BLOCK_CLASS = 'hayos-related';

    /**
     * @param array<int,array<string,mixed>> $pages collectSiteData() sayfalari ($pages[i]['body'] guncellenir)
     * @param string $domain or. https://ornek.com
     * @param bool $turkishSite basliklar TR mi EN mi
     * @return array{orphans:int,linked_orphans:int,injected_pages:int,links:int,remaining_orphans:int}
     */
    public static function inject(array &$pages, string $domain, bool $turkishSite = true, int $homeId = 0): array
    {
        $empty = ['orphans' => 0, 'linked_orphans' => 0, 'injected_pages' => 0, 'links' => 0, 'remaining_orphans' => 0];
        $domain = rtrim($domain, '/');
        if ($domain === '') $domain = 'http://localhost';

        // 1) Aday sayfalar + metin; tum sayfalarin (ev dahil) giden linkleri ayri
        // toplanir: ev sayfasindan verilen linkler de gelen link sayilir.
        $outByPath = [];
        $info = [];
        $homeIdx = null;
        foreach ($pages as $i => $pg) {
            $url = trim((string)($pg['url'] ?? ''));
            $body = (string)($pg['body'] ?? '');
            if ($url === '' || $body === '') continue;
            $path = self::pathOf($url);
            if ($path === '') continue;
            $outByPath[$path] = self::outboundPaths($body);
            if (!empty($pg['noindex']) || !empty($pg['no_index'])) continue;
            // Ev sayfasi (path "/" ya da static_page_home id'si): hedef olmaz,
            // yalniz ortak kelime bulunamayan yetimler icin yedek kaynak.
            if ($path === '/' || ($homeId > 0 && (int)($pg['id'] ?? 0) === $homeId)) { $homeIdx = $i; continue; }
            // 404/404.html ya da 404-hata-sayfasi gibi hata sayfalari hedef olmaz
            if (preg_match('#(^|[/\\-])404($|[/\\-])#', $path)) continue;
            $title = trim((string)($pg['title'] ?? ''));
            if ($title === '') continue;
            $info[$i] = [
                'path' => $path,
                'url' => $url,
                'title' => $title,
                'keywords' => SeoAudit::keywords($title, $path),
                'text' => mb_strtolower(self::text($body)),
                'body' => $body,
                'has_block' => str_contains($body, 'class="' . self::BLOCK_CLASS . '"'),
            ];
        }
        if ($info === []) return $empty;

        // 2) Gelen link sayisi (kaynak sayfa basina tek sayim; ev dahil)
        $byPath = [];
        foreach ($info as $i => $a) $byPath[$a['path']] = $i;
        $inbound = array_fill_keys(array_keys($info), 0);
        foreach ($outByPath as $srcPath => $outs) {
            foreach (array_unique($outs) as $p) {
                if (isset($byPath[$p]) && $info[$byPath[$p]]['path'] !== $srcPath) $inbound[$byPath[$p]]++;
            }
        }
        $orphans = [];
        foreach ($inbound as $i => $n) {
            if ($n === 0) $orphans[] = $i;
        }
        if ($orphans === []) return $empty;

        // 3) Hedef -> kaynak adaylari (anahtar kelime ortusme puani)
        $queue = [];      // srcIdx => [['target'=>idx,'score'=>n], ...]
        $linked = [];     // targetIdx => true
        foreach ($orphans as $t) {
            $kw = $info[$t]['keywords'];
            if ($kw === []) continue;
            $cands = [];
            foreach ($info as $s => $src) {
                if ($s === $t) continue;
                if (in_array($info[$t]['path'], $outByPath[$src['path']] ?? [], true)) continue;
                $matched = [];
                foreach ($kw as $k) {
                    if (mb_strlen($k) >= 4 && str_contains($src['text'], $k)) $matched[] = $k;
                }
                if ($matched === []) continue;
                $cands[] = ['src' => $s, 'score' => count($matched), 'prefer' => $inbound[$s] > 0 ? 1 : 0];
            }
            usort($cands, static fn(array $a, array $b): int => [$b['prefer'], $b['score']] <=> [$a['prefer'], $a['score']]);
            // En az MIN_MATCH ortak kelime veren "guclu" kaynaklar varsa onlar
            // kullanilir; hic yoksa (ornek: tek kelimelik baslik) en iyi tek
            // kaynakla zayif baglanti kurulur, boylece sayfa yetim kalmaz.
            $strong = array_values(array_filter($cands, static fn(array $c): bool => $c['score'] >= self::MIN_MATCH));
            $pool = $strong !== [] ? $strong : $cands;
            $limit = $strong !== [] ? self::MAX_SOURCES_PER_TARGET : 1;
            if ($pool === []) {
                // Hic ortak kelime yok (ornek: "Hesabim" gibi tek kelimelik
                // baslik): sayfa yetim kalmasin, ev sayfasindan bagla.
                if ($homeIdx !== null && (string)($pages[$homeIdx]['body'] ?? '') !== '') {
                    $queue[$homeIdx][] = ['target' => $t, 'score' => 1];
                    $linked[$t] = true;
                }
                continue;
            }
            $taken = 0;
            foreach ($pool as $c) {
                $srcIdx = (int)$c['src'];
                $srcBody = (string)($info[$srcIdx]['body'] ?? '');
                if (str_contains($srcBody, 'href="' . $info[$t]['path'] . '"')) continue;   // bu turda kondu
                $queue[$srcIdx][] = ['target' => $t, 'score' => $c['score']];
                $linked[$t] = true;
                if (++$taken >= $limit) break;
            }
        }

        // 4) Kaynak govdelerine blogu ekle
        $report = $empty;
        $report['orphans'] = count($orphans);
        $report['linked_orphans'] = count($linked);
        $report['remaining_orphans'] = count($orphans) - count($linked);
        foreach ($queue as $srcIdx => $rows) {
            // idempotent: govdesinde zaten blok olan sayfaya tekrar eklenmez
            if (str_contains((string)($pages[$srcIdx]['body'] ?? ''), 'class="' . self::BLOCK_CLASS . '"')) continue;
            usort($rows, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
            $rows = array_slice($rows, 0, self::MAX_LINKS_PER_SOURCE);
            if ($rows === []) continue;
            $links = [];
            foreach ($rows as $r) {
                $t = (int)$r['target'];
                // Kok-goreli path: dev yayininda (127.0.0.1) domain kacmasin.
                $links[] = ['url' => $info[$t]['path'], 'title' => $info[$t]['title']];
            }
            $block = self::blockHtml($links, $turkishSite);
            $pages[$srcIdx]['body'] = self::appendToBody((string)$pages[$srcIdx]['body'], $block);
            $report['injected_pages']++;
            $report['links'] += count($links);
        }
        return $report;
    }

    /** Sayfa URL'sinden normalize path ("/e-ticaret-ajansi"). */
    private static function pathOf(string $url): string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $path = '/' . trim((string)preg_replace('/\.html$/', '', $path), '/');
        return $path;
    }

    /** Govdedeki ic linklerin normalize path listesi. */
    private static function outboundPaths(string $html): array
    {
        $out = [];
        if (!preg_match_all('/href\s*=\s*["\']([^"\']+)["\']/i', $html, $m)) return $out;
        foreach ($m[1] as $href) {
            $h = trim(html_entity_decode((string)$href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($h === '' || $h[0] === '#' || preg_match('#^(mailto:|tel:|javascript:|data:)#i', $h)) continue;
            if (preg_match('#^https?://#i', $h)) $h = (string)parse_url($h, PHP_URL_PATH);
            $h = (string)preg_replace('/[?#].*$/', '', $h);
            $p = '/' . trim((string)preg_replace('/\.html$/', '', $h), '/');
            if ($p !== '/') $out[] = $p;
        }
        return array_values(array_unique($out));
    }

    /** Govde HTML'inden duz metin (etiketler bosluga, script/style/svg atilir). */
    private static function text(string $html): string
    {
        $html = (string)preg_replace('/<(script|style|noscript|svg|template)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /** Ilgili sayfalar blogu (satir ici stil: tema CSS'i gerektirmez). */
    private static function blockHtml(array $links, bool $tr): string
    {
        $label = $tr ? 'İlgili sayfalar' : 'Related pages';
        $items = '';
        foreach ($links as $l) {
            $items .= '<li style="margin:.3rem 0"><a href="' . htmlspecialchars($l['url'], ENT_QUOTES) . '">'
                . htmlspecialchars($l['title'], ENT_QUOTES | ENT_HTML5) . '</a></li>';
        }
        return '<nav class="' . self::BLOCK_CLASS . '" aria-label="' . $label . '"'
            . ' style="margin:2.5rem auto;max-width:72rem;padding:1rem 1.25rem;border-top:1px solid rgba(0,0,0,.12)">'
            . '<h2 style="font-size:1.05rem;margin:0 0 .6rem;font-weight:600">' . $label . '</h2>'
            . '<ul style="margin:0;padding-left:1.1rem;line-height:1.7">' . $items . '</ul></nav>';
    }

    /** Blogu govde sonuna (tam belge ise </body> onune) ekler. */
    private static function appendToBody(string $body, string $block): string
    {
        if (preg_match('/<\/body>/i', $body)) {
            return (string)preg_replace('/<\/body>/i', $block . '</body>', $body, 1);
        }
        return rtrim($body) . "\n" . $block;
    }

    /** Raporu storage/seo/internal-links-latest.json dosyasina yazar. */
    public static function saveReport(array $report, string $storageDir): void
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) return;
        @file_put_contents($dir . '/internal-links-latest.json', json_encode(['generated_at' => gmdate('c')] + $report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
