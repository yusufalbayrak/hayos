<?php
/**
 * CssPipeline — yayin CSS hatti (Katman 3).
 *
 *  - minify(): yorumlari ve gereksiz bosluklari atar. String, url(), calc()
 *    ve secici bosluklarina (ornek: `a :hover` ile `a:hover` farki) dokunmaz.
 *  - pruneUnusedFontFaces(): tum yayin metninde (CSS + HTML) aile adi hic
 *    gecmeyen @font-face bloklarini siler.
 *  - dataUriFonts(): yayin CSS'inde gomulu (data:...) font var mi sayar.
 *    data-URI font yalniz sandbox onizlemede serbesttir; yayinda istenmez
 *    (PerfGate bunu uyari olarak da gosterir).
 *  - extractDataUriFonts(): @font-face icindeki gomulu (base64) fontu release
 *    icinde gercek dosyaya (assets/fonts/font-<hash>.<ext>) cikarir, CSS'teki
 *    url(data:...) yerine CSS dosyasina gore goreli yolu koyar ve font-display
 *    yoksa swap ekler. Boylece gomulu font tasiyan temalar buyuk CSS + data-URI
 *    cezasindan kurtulur (tarayici font dosyasini ayri onbellekler).
 *
 * Varlik surumu ?v= damgasiyla zaten stampAssetVersions tarafindan verilir;
 * CSS kuculunce damga otomatik degisir.
 */
declare(strict_types=1);

require_once __DIR__ . '/CssUsage.php';

final class CssPipeline
{
    /** Guvenli CSS kucultme: string/url/calc bozulmaz. */
    public static function minify(string $css): string
    {
        $out = '';
        $len = strlen($css);
        $i = 0;
        $pendingSpace = false;
        while ($i < $len) {
            $ch = $css[$i];
            // /* yorum */ (string icinde degilken)
            if ($ch === '/' && $i + 1 < $len && $css[$i + 1] === '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = $end === false ? $len : $end + 2;
                continue;
            }
            // "..." ya da '...' string: oldugu gibi kopyala
            if ($ch === '"' || $ch === "'") {
                if ($pendingSpace) {
                    self::appendSpace($out);
                    $pendingSpace = false;
                }
                $q = $ch;
                $j = $i + 1;
                while ($j < $len) {
                    if ($css[$j] === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($css[$j] === $q) {
                        $j++;
                        break;
                    }
                    $j++;
                }
                $out .= substr($css, $i, $j - $i);
                $i = $j;
                continue;
            }
            if (ctype_space($ch)) {
                $pendingSpace = true;
                $i++;
                continue;
            }
            if ($pendingSpace) {
                $prev = $out === '' ? '' : $out[strlen($out) - 1];
                // Sonrasinda bosluk gereksiz olan karakterler ve oncesinde
                // bosluk gereksiz olan karakterler. ':' sonrasi (`prop: value`)
                // ve ')' oncesi guvenli; `a :hover` boslugu korunur cunku
                // ':' oncesi boslugu bu kural atmaz.
                $noSpaceAfter = ['{', '}', ';', ',', '(', ':'];
                $noSpaceBefore = ['{', '}', ';', ',', ')'];
                if (!in_array($prev, $noSpaceAfter, true) && !in_array($ch, $noSpaceBefore, true)) {
                    $out .= ' ';
                }
                $pendingSpace = false;
            }
            // Son noktalı virgul: ...;}
            if ($ch === '}' && $out !== '' && $out[strlen($out) - 1] === ';') {
                $out = substr($out, 0, -1);
            }
            $out .= $ch;
            $i++;
        }
        return trim($out);
    }

    private static function appendSpace(string &$out): void
    {
        if ($out === '') return;
        $prev = $out[strlen($out) - 1];
        if (in_array($prev, ['{', '}', ';', ',', '(', ':'], true)) return;
        $out .= ' ';
    }

    /**
     * Yayin metninde (HTML + CSS) aile adi hic gecmeyen @font-face bloklarini
     * siler. Karsilastirma kelime sinirli, buyuk/kucuk harf duyarsiz.
     * $corpusReady = true ise cagiran, @font-face bloklarini corpus'tan zaten
     * cikarmistir (buyuk corpus'un ikinci bir kopyasini uretmemek icin).
     * @return array{css:string,removed:int}
     */
    public static function pruneUnusedFontFaces(string $css, string $corpus, bool $corpusReady = false): array
    {
        if (!preg_match_all('/@font-face\s*\{[^}]*\}/i', $css, $m)) {
            return ['css' => $css, 'removed' => 0];
        }
        // Kullanim metni: tanim bloklarini cikar ki bir yuz kendini "kullaniliyor"
        // gostermesin.
        $usage = $corpusReady ? $corpus : (string)preg_replace('/@font-face\s*\{[^}]*\}/i', ' ', $corpus);
        $out = $css;
        $removed = 0;
        foreach ($m[0] as $block) {
            if (!preg_match('/font-family\s*:\s*([^;]+)/i', $block, $fm)) continue;
            $family = trim(trim((string)preg_split('/,/', $fm[1])[0]), " \t\n\r\"'");
            if ($family === '') continue;
            $needle = '/(?<![a-z0-9_-])' . preg_quote($family, '/') . '(?![a-z0-9_-])/i';
            if (preg_match($needle, $usage)) continue;
            $out = str_replace($block, '', $out);
            $removed++;
        }
        if ($removed > 0) {
            $out = trim((string)preg_replace('/\n{3,}/', "\n\n", $out));
        }
        return ['css' => $out, 'removed' => $removed];
    }

    /**
     * Yayindaki belgelerde karsiligi olmayan kural/secicileri budar.
     *
     * Secici eslestirmesi CssUsage (DOM + XPath) uzerinden yapilir; cevrilemeyen
     * seciciler ve JS'te gecen sinif adlari korunur. @media/@supports icine
     * inilir, bosalan at-rule blogu tamamen duser. @font-face, @keyframes gibi
     * bloklara dokunulmaz (font budama ayri adim: pruneUnusedFontFaces).
     *
     * @return array{css:string,removed:int,kept:int,removed_bytes:int,kept_selectors:int}
     */
    public static function pruneUnused(string $css, CssUsage $usage): array
    {
        $stat = ['removed' => 0, 'kept' => 0, 'kept_selectors' => 0, 'removed_keyframes' => 0];
        $out = self::pruneRange($css, $usage, $stat, 0);
        $out = self::pruneKeyframes($out, $usage, $stat);
        return [
            'css' => $out,
            'removed' => $stat['removed'],
            'kept' => $stat['kept'],
            'removed_bytes' => strlen($css) - strlen($out),
            'kept_selectors' => $stat['kept_selectors'],
            'removed_keyframes' => $stat['removed_keyframes'],
        ];
    }

    /**
     * @font-face bloklarini release'e gore optimize eder:
     *  - unicode-range elemesi: bloktaki araliklar sayfalarda GECEN karakter
     *    kumeleriyle kesisimiyorsa (ornek: Kiril/Yunan/Hint alt kumeleri) blok duser,
     *  - aile/agirlik elemesi: $usage (FontPipeline::usage) verildiyse aile hic
     *    kullanilmiyorsa ya da agirlik araligi kullanilan agirliklarla kesisimiyorsa duser,
     *  - font-display yoksa swap eklenir,
     *  - woff2 kaynagi varsa eot/svg/ttf/woff kaynaklari atilir (modern tarayici
     *    woff2'yi kullanir; eski formatlar font dosyasi sayimini sismiriyor).
     * @param string $htmlText sayfalarin HTML metni (karakter kumesi icin)
     * @param array{families?:list<string>,weights?:list<int>} $usage
     * @return array{css:string,faces:int,removed_unicode:int,removed_unused:int,display_added:int,sources_trimmed:int}
     */
    public static function optimizeFontFaces(string $css, array $codes, array $usage = []): array
    {
        $stats = ['faces' => 0, 'removed_unicode' => 0, 'removed_unused' => 0, 'display_added' => 0, 'sources_trimmed' => 0];
        if (stripos($css, '@font-face') === false) return ['css' => $css] + $stats;

        $famSet = [];
        foreach ((array)($usage['families'] ?? []) as $f) {
            $k = strtolower(trim((string)preg_replace('/\s*!important\s*$/i', '', trim((string)$f))));
            if ($k !== '') $famSet[$k] = true;
        }
        $weights = array_values(array_filter(array_map('intval', (array)($usage['weights'] ?? [])), static fn(int $w): bool => $w > 0));
        // Aile bazli agirlik haritasi (FontPipeline::familyWeights): varsa global
        // agirlik kumesi yerine bu ailenin gercekten kullandigi agirliklar
        // esas alinir. Ornek: `Font Awesome 6 Free` ailesi yalnizca .fas
        // kuraliyla weight:900 kullanir; global 400 yuzunden regular (400)
        // dosyasi bosa yukleniyordu.
        $famWeights = (array)($usage['family_weights'] ?? []);

        $out = (string)preg_replace_callback('/@font-face\s*\{[^}]*\}/i', static function (array $m) use (&$stats, $codes, $famSet, $weights, $famWeights): string {
            $block = $m[0];
            $stats['faces']++;
            $family = '';
            if (preg_match('/font-family\s*:\s*([^;}]+)/i', $block, $fm)) {
                $first = trim((string)preg_split('/,/', $fm[1])[0]);
                $family = strtolower(trim($first, " \t\n\r\"'"));
            }
            $wmin = 400;
            $wmax = 400;
            if (preg_match('/font-weight\s*:\s*([^;}]+)/i', $block, $wm)) {
                $raw = strtolower(trim($wm[1]));
                if (str_contains($raw, 'bold')) $wmin = $wmax = 700;
                elseif (str_contains($raw, 'normal')) $wmin = $wmax = 400;
                elseif (preg_match_all('/\d+/', $raw, $nums) && $nums[0] !== []) {
                    $wmin = (int)min($nums[0]);
                    $wmax = (int)max($nums[0]);
                }
            }
            // 1) unicode-range elemesi
            if (preg_match('/unicode-range\s*:\s*([^;}]+)/i', $block, $ur)) {
                if (!self::rangeHits($ur[1], $codes)) {
                    $stats['removed_unicode']++;
                    return '';
                }
            }
            // 2) aile/agirlik elemesi (yalniz usage verildiyse)
            if ($famSet !== [] && $family !== '') {
                if (!isset($famSet[$family])) {
                    $stats['removed_unused']++;
                    return '';
                }
                $allow = $weights;
                if (isset($famWeights[$family]) && is_array($famWeights[$family]) && $famWeights[$family] !== []) {
                    $allow = array_map('intval', array_keys($famWeights[$family]));
                }
                if ($allow !== []) {
                    $hit = false;
                    foreach ($allow as $w) {
                        if ($w >= $wmin && $w <= $wmax) { $hit = true; break; }
                    }
                    if (!$hit) {
                        $stats['removed_unused']++;
                        return '';
                    }
                }
            }
            // 3) font-display
            if (!preg_match('/font-display\s*:/i', $block)) {
                $block = (string)preg_replace('/\}\s*$/', ';font-display:swap}', $block, 1);
                $stats['display_added']++;
            }
            // 4) eski format kaynaklarini at (woff2 varsa)
            $slim = self::slimFontSrc($block);
            if ($slim !== $block) {
                $block = $slim;
                $stats['sources_trimmed']++;
            }
            return $block;
        }, $css);

        return ['css' => $out] + $stats;
    }

    /** @font-face blogunda en iyi tek formati birakir: woff2 > woff > ttf > otf (eski eot/svg atilir). */
    private static function slimFontSrc(string $block): string
    {
        if (stripos($block, 'src:') === false) return $block;
        if (!preg_match_all('/src\s*:\s*([^;}]+)/i', $block, $sm)) return $block;
        $items = [];
        foreach ($sm[1] as $decl) {
            foreach (self::srcItems($decl) as $item) $items[] = $item;
        }
        if (count($items) < 2) return $block;
        $by = [];
        foreach ($items as $it) {
            if (preg_match('/\.(woff2|woff|ttf|otf)(?:[?#]|$)/i', $it['url'], $em)) {
                $by[strtolower($em[1])][] = $it['raw'];
            } elseif (preg_match('/^data:/i', $it['url'])) {
                $by['data'][] = $it['raw'];
            } else {
                $by['legacy'][] = $it['raw'];   // .eot / .svg
            }
        }
        $chosen = $by['woff2'] ?? ($by['woff'] ?? ($by['ttf'] ?? ($by['otf'] ?? ($by['data'] ?? []))));
        if ($chosen === [] || count($chosen) === count($items)) return $block;
        $noSrc = (string)preg_replace('/src\s*:\s*[^;}]*;?/i', '', $block);
        return (string)preg_replace('/\}\s*$/', ';src:' . implode(',', $chosen) . '}', $noSrc, 1);
    }

    /** src degerindeki url(...) ogesini format() ipucuyla birlikte ayirir. */
    private static function srcItems(string $decl): array
    {
        $out = [];
        if (!preg_match_all('/url\(\s*(["\']?)([^"\')]+)\1\s*\)(\s*format\(\s*["\']?[^"\')]+["\']?\s*\))?/i', $decl, $m, PREG_SET_ORDER)) return $out;
        foreach ($m as $hit) {
            $out[] = ['url' => trim((string)$hit[2]), 'raw' => trim((string)$hit[0])];
        }
        return $out;
    }

    /**
     * Sayfa metninde gecen HARF/RAKAM karakter kodlari (ASCII + ASCII disi).
     * Noktalama, ok, emoji gibi semboller dahil EDILMEZ: aksi halde Google
     * Fonts'un "sembol" alt kumeleri (ornek: U+2190-21FF araligi yalniz bir
     * ok karakteri icerdigi icin) ve ZWJ/variation-selector gibi gorunmez
     * karakterler yuzunden Kiril/Hint alt kumeleri canli kalir.
     * @return array<int,bool>
     */
    public static function textCodepoints(string $text): array
    {
        $set = [];
        for ($cp = 32; $cp < 127; $cp++) $set[$cp] = true;
        // Tek tek karakter degil, ASCII disi KOSULAR halinde esles (40 MB metinde
        // bile hizli ve az bellek).
        if ($text !== '' && preg_match_all('/[^\x00-\x7F]+/u', $text, $m)) {
            foreach ($m[0] as $run) {
                foreach (preg_split('//u', $run, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                    if (!preg_match('/[\p{L}\p{N}]/u', $ch)) continue;
                    $cp = mb_ord($ch, 'UTF-8');
                    if ($cp > 0) $set[$cp] = true;
                }
            }
        }
        return $set;
    }

    /**
     * unicode-range listesi (U+XXXX, U+XXXX-YYYY, U+XX??) metindeki kod
     * kumelerinden biriyle kesisiyor mu?
     * @param array<int,bool> $codes
     */
    private static function rangeHits(string $list, array $codes): bool
    {
        $ranges = [];
        foreach (explode(',', $list) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            if (!preg_match('/^U\+([0-9A-Fa-f?]+)(?:-([0-9A-Fa-f]+))?$/i', $part, $m)) continue;
            if (str_contains($m[1], '?')) {
                $a = hexdec(str_replace('?', '0', $m[1]));
                $b = hexdec(str_replace('?', 'F', $m[1]));
            } else {
                $a = hexdec($m[1]);
                $b = isset($m[2]) && $m[2] !== '' ? hexdec($m[2]) : $a;
            }
            $ranges[] = [$a, $b];
        }
        if ($ranges === []) return true; // cozulemeyen range: dokunma
        foreach ($codes as $cp => $_) {
            foreach ($ranges as [$a, $b]) {
                if ($cp >= $a && $cp <= $b) return true;
            }
        }
        return false;
    }

    /**
     * Kullanilmayan CSS ozel degisken (--x) tanimlarini siler: tanimli olup
     * hicbir yerde `var(--x)` ile cagrilmayan degiskenler (tema presetleri
     * yuzlerce kullanilmayan degisken tasiyabilir). Kullanim metni HTML + JS +
     * CSS'in kendisi (tanimlar cikarilmis) olmalidir.
     * @return array{css:string,removed:int}
     */
    public static function pruneUnusedVars(string $css, string $usageText): array
    {
        if (!str_contains($css, '--')) return ['css' => $css, 'removed' => 0];
        if (!preg_match_all('/(--[A-Za-z0-9_-]+)\s*:/', $css, $m)) return ['css' => $css, 'removed' => 0];
        $defs = array_values(array_unique($m[1]));
        $body = (string)preg_replace('/(--[A-Za-z0-9_-]+)\s*:/', ':', $css);
        $used = [];
        if (preg_match_all('/var\(\s*(--[A-Za-z0-9_-]+)/', $body . "\n" . $usageText, $u)) {
            $used = array_flip($u[1]);
        }
        $unused = [];
        foreach ($defs as $d) if (!isset($used[$d])) $unused[$d] = true;
        if ($unused === []) return ['css' => $css, 'removed' => 0];
        $removed = 0;
        $out = (string)preg_replace_callback('/(--[A-Za-z0-9_-]+)\s*:[^;}]*;?/', static function (array $mm) use ($unused, &$removed): string {
            if (isset($unused[$mm[1]])) { $removed++; return ''; }
            return $mm[0];
        }, $css);
        return ['css' => $out, 'removed' => $removed];
    }

    /**
     * Kullanilmayan @keyframes bloklarini siler. Kullanim: kalan CSS metninde
     * ad gecmesi (animation / animation-name) ya da JS'te ad gecmesi.
     * Vendor'lu kopyalar (-webkit-keyframes spin) ayni adi paylasir.
     */
    private static function pruneKeyframes(string $css, CssUsage $usage, array &$stat): string
    {
        if (stripos($css, '@keyframes') === false && stripos($css, 'keyframes') === false) return $css;
        $blocks = [];
        $scan = 0;
        while (($pos = stripos($css, 'keyframes', $scan)) !== false) {
            // Ad: '@keyframes name' ya da '@-webkit-keyframes name'
            if (!preg_match('/^keyframes\s+([A-Za-z0-9_-]+)\s*\{/i', substr($css, $pos), $m)) { $scan = $pos + 9; continue; }
            $name = $m[1];
            $start = strrpos(substr($css, 0, $pos), '@');
            $braceStart = $pos + strlen($m[0]) - 1;
            // eslesen kapanis parantezi
            $k = $braceStart + 1;
            $depth = 1;
            $q = '';
            $n = strlen($css);
            while ($k < $n && $depth > 0) {
                $ch = $css[$k];
                if ($q !== '') { if ($ch === '\\') { $k += 2; continue; } if ($ch === $q) $q = ''; }
                else {
                    if ($ch === '"' || $ch === "'") $q = $ch;
                    elseif ($ch === '{') $depth++;
                    elseif ($ch === '}') $depth--;
                }
                $k++;
            }
            if ($depth !== 0 || $start === false) { $scan = $pos + 9; continue; }
            $blocks[] = ['name' => $name, 'start' => $start, 'end' => $k, 'text' => substr($css, $start, $k - $start)];
            $scan = $k;
        }
        if ($blocks === []) return $css;
        $without = $css;
        foreach ($blocks as $b) $without = str_replace($b['text'], '', $without);
        $out = $css;
        foreach ($blocks as $b) {
            if ($usage->isDynamic($b['name'])) continue;
            if (preg_match('/(?<![A-Za-z0-9_-])' . preg_quote($b['name'], '/') . '(?![A-Za-z0-9_-])/', $without)) continue;
            $out = str_replace($b['text'], '', $out);
            $stat['removed_keyframes']++;
        }
        return $out;
    }

    /**
     * @param array{removed:int,kept:int,kept_selectors:int} $stat
     */
    private static function pruneRange(string $css, CssUsage $usage, array &$stat, int $depth): string
    {
        if ($depth > 8) return $css;
        $out = '';
        $i = 0;
        $n = strlen($css);
        while ($i < $n) {
            // Sirali duran ;'li at-rule (@charset, @import) veya bos alan: oldugu gibi gecir.
            $j = $i;
            $q = '';
            $term = '';
            while ($j < $n) {
                $ch = $css[$j];
                if ($q !== '') {
                    if ($ch === '\\') { $j += 2; continue; }
                    if ($ch === $q) $q = '';
                } else {
                    if ($ch === '"' || $ch === "'") $q = $ch;
                    elseif ($ch === '{' || $ch === ';') { $term = $ch; break; }
                }
                $j++;
            }
            if ($j >= $n) { $out .= substr($css, $i); break; }
            $preludeRaw = substr($css, $i, $j - $i);
            $prelude = trim($preludeRaw);
            if ($term === ';') {
                $out .= $preludeRaw . ';';
                $i = $j + 1;
                continue;
            }
            // Eslesen '}' bul (string ve kacislari atla).
            $k = $j + 1;
            $brace = 1;
            $q = '';
            while ($k < $n && $brace > 0) {
                $ch = $css[$k];
                if ($q !== '') {
                    if ($ch === '\\') { $k += 2; continue; }
                    if ($ch === $q) $q = '';
                } else {
                    if ($ch === '"' || $ch === "'") $q = $ch;
                    elseif ($ch === '{') $brace++;
                    elseif ($ch === '}') $brace--;
                }
                $k++;
            }
            if ($brace !== 0) { $out .= substr($css, $i); break; }
            $inner = substr($css, $j + 1, $k - $j - 2);
            $full = $k - $i;

            if ($prelude !== '' && $prelude[0] === '@') {
                $name = strtolower((string)preg_split('/[\s(]/', (string)substr($prelude, 1))[0]);
                if (in_array($name, ['media', 'supports', 'layer', 'container', 'document', '-moz-document'], true)) {
                    $newInner = self::pruneRange($inner, $usage, $stat, $depth + 1);
                    if (trim($newInner) === '') {
                        $stat['removed']++;
                        $i = $k;
                        continue;
                    }
                    $out .= $preludeRaw . '{' . $newInner . '}';
                    $i = $k;
                    continue;
                }
                $out .= $preludeRaw . '{' . $inner . '}';
                $i = $k;
                continue;
            }

            // Bicim kurali: secici listesini ele.
            $keep = [];
            $dropped = false;
            foreach (self::splitSelectorList($prelude) as $sel) {
                $m = $usage->matches($sel);
                if ($m === false) { $dropped = true; continue; }
                $keep[] = $sel;
            }
            if ($keep === []) {
                $stat['removed']++;
                $i = $k;
                continue;
            }
            if ($dropped) {
                // Bazi seciciler dustu: preludeyi korunanlarla yeniden yaz.
                $lead = preg_match('/^\s*/', $preludeRaw, $lm) ? $lm[0] : '';
                $out .= $lead . implode(',', $keep) . '{' . $inner . '}';
                $stat['kept_selectors'] += count($keep);
            } else {
                $out .= $preludeRaw . '{' . $inner . '}';
                $stat['kept_selectors'] += count($keep);
            }
            $stat['kept']++;
            $i = $k;
        }
        return $out;
    }

    /** Üst seviye virgüle göre secici listesi (parantez/koseli parantez/string korunur). */
    public static function splitSelectorList(string $prelude): array
    {
        $parts = [];
        $cur = '';
        $depth = 0;
        $q = '';
        $n = strlen($prelude);
        for ($i = 0; $i < $n; $i++) {
            $ch = $prelude[$i];
            if ($q !== '') {
                $cur .= $ch;
                if ($ch === '\\' && $i + 1 < $n) { $cur .= $prelude[++$i]; continue; }
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; $cur .= $ch; continue; }
            if ($ch === '(' || $ch === '[') $depth++;
            elseif ($ch === ')' || $ch === ']') $depth--;
            if ($ch === ',' && $depth === 0) {
                if (trim($cur) !== '') $parts[] = trim($cur);
                $cur = '';
                continue;
            }
            $cur .= $ch;
        }
        if (trim($cur) !== '') $parts[] = trim($cur);
        return $parts;
    }

    /**
     * @font-face icindeki gomulu (data:...,base64) fontlari release icinde
     * gercek dosyaya cikarir.
     *
     *  - Dosya: <releasePath>/assets/fonts/font-<sha1-12>.<woff2|woff|ttf|otf>
     *    (ayni icerik tek dosyaya duser, tekrar yayinda uzerine yazilmaz).
     *  - CSS'te url(data:...) yerine CSS dosyasinin konumuna gore goreli yol
     *    yazilir (assets/css/site.css -> ../fonts/..., assets/css/a/b.css -> ../../fonts/...).
     *  - Blokta font-display yoksa swap eklenir.
     *  - Yalniz base64 + font MIME (font/*, application/font*, application/octet-stream,
     *    application/x-font-*) kabul edilir; bozuk/askiri buyuk deger atlanir.
     *  - Idempotenttir: cikarilmis CSS'te data-URI kalmaz, ikinci cagri no-op.
     *
     * @param string $cssRelPath CSS dosyasinin release kokune gore yolu (orn. assets/css/site.css)
     * @param string $releasePath Release kok dizini (font dosyalari buraya yazilir)
     * @return array{css:string,files:list<array{file:string,bytes:int,mime:string,source:string}>,replaced:int,skipped:int}
     */
    public static function extractDataUriFonts(string $css, string $cssRelPath, string $releasePath): array
    {
        $files = [];
        $replaced = 0;
        $skipped = 0;
        if (stripos($css, '@font-face') === false || stripos($css, 'data:') === false) {
            return ['css' => $css, 'files' => [], 'replaced' => 0, 'skipped' => 0];
        }
        $releasePath = rtrim($releasePath, '/');
        $fontsRel = 'assets/fonts';
        $pattern = '/url\(\s*(["\']?)data:([^,)]+?);base64,([A-Za-z0-9+\/=]+)\1\s*\)/i';
        $out = (string)preg_replace_callback('/@font-face\s*\{[^}]*\}/i', static function (array $m) use (&$files, &$replaced, &$skipped, $cssRelPath, $releasePath, $fontsRel, $pattern): string {
            $block = $m[0];
            $blockReplaced = 0;
            $block = (string)preg_replace_callback($pattern, static function (array $m) use (&$files, &$replaced, &$skipped, &$blockReplaced, $cssRelPath, $releasePath, $fontsRel): string {
                $meta = strtolower(trim($m[2]));
                $mime = trim((string)preg_split('/;/', $meta)[0]);
                $isFont = str_starts_with($mime, 'font/')
                    || preg_match('~^application/(?:font[-a-z0-9.+]*|x-font[-a-z0-9.+-]*|octet-stream|vnd\.ms-fontobject)$~', $mime) === 1;
                if (!$isFont) {
                    $skipped++;
                    return $m[0];
                }
                $bin = base64_decode(preg_replace('/\s+/', '', $m[3]), true);
                if (!is_string($bin) || strlen($bin) < 4 || strlen($bin) > 3 * 1024 * 1024) {
                    $skipped++;
                    return $m[0];
                }
                $ext = self::sniffFontExt($bin, $mime);
                if ($ext === '') {
                    $skipped++;
                    return $m[0];
                }
                $file = $fontsRel . '/font-' . substr(sha1($bin), 0, 12) . '.' . $ext;
                $abs = $releasePath . '/' . $file;
                if (!is_file($abs) || filesize($abs) !== strlen($bin)) {
                    $dir = dirname($abs);
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);
                    if (@file_put_contents($abs, $bin, LOCK_EX) === false) {
                        $skipped++;
                        return $m[0];
                    }
                }
                $files[$file] = ['file' => $file, 'bytes' => strlen($bin), 'mime' => $mime, 'source' => $cssRelPath];
                $replaced++;
                $blockReplaced++;
                $rel = self::relativeUrl($cssRelPath, $file);
                return 'url("' . $rel . '")';
            }, $block);
            if ($blockReplaced > 0 && !preg_match('/font-display\s*:/i', $block)) {
                $inner = rtrim(substr($block, 0, -1));
                if ($inner !== '' && !str_ends_with($inner, ';')) $inner .= ';';
                $block = $inner . 'font-display:swap}';
            }
            return $block;
        }, $css);
        return ['css' => $out, 'files' => array_values($files), 'replaced' => $replaced, 'skipped' => $skipped];
    }

    /** Font ikili iceriginden uzanti cikarir (MIME ipucu + sihirli baytlar). */
    private static function sniffFontExt(string $bin, string $mime): string
    {
        $magic = substr($bin, 0, 4);
        if ($magic === 'wOF2') return 'woff2';
        if ($magic === 'wOFF') return 'woff';
        if ($magic === 'OTTO') return 'otf';
        if ($magic === "\x00\x01\x00\x00" || $magic === 'true') return 'ttf';
        // Sihirli bayt yoksa yalniz acik MIME'a guven (font/woff2 gibi).
        if (preg_match('~woff2$~', $mime)) return 'woff2';
        if (preg_match('~(?:woff$|font-woff)~', $mime)) return 'woff';
        if (preg_match('~(?:ttf$|truetype|sfnt)~', $mime)) return 'ttf';
        if (preg_match('~otf$~', $mime)) return 'otf';
        return '';
    }

    /** $fromRelFile dosyasindan $toRelPath hedefine goreli URL (../fonts/x.woff2). */
    private static function relativeUrl(string $fromRelFile, string $toRelPath): string
    {
        $from = array_slice(explode('/', trim($fromRelFile, '/')), 0, -1);
        $to = explode('/', trim($toRelPath, '/'));
        $i = 0;
        $max = min(count($from), count($to) - 1);
        while ($i < $max && $from[$i] === $to[$i]) $i++;
        $up = count($from) - $i;
        return str_repeat('../', $up) . implode('/', array_slice($to, $i));
    }

    /** CSS icindeki gomulu data-URI fontlari sayar. @return array{count:int,bytes:int} */
    public static function dataUriFonts(string $css): array
    {
        $count = 0;
        $bytes = 0;
        if (preg_match_all('/url\(\s*["\']?data:(?:font|application\/font|application\/octet-stream)[^)]*\)/i', $css, $m)) {
            foreach ($m[0] as $u) {
                $count++;
                $bytes += strlen($u);
            }
        }
        return ['count' => $count, 'bytes' => $bytes];
    }

    /**
     * Tema CSS birlestirmelerinde tekrar eden kurallari (ayni selector + ayni
     * govde) ve ayni @font-face / @media bloklarini temizler. @media vb. sarmalayicilarda
     * icerik baglamdan bagimsiz tekillestirilir; kaskad bozulmaz.
     */
    public static function dedupe(string $css): string
    {
        $len = strlen($css);
        if ($len < 2) return $css;
        $out = '';
        $seen = [];
        $i = 0;
        while ($i < $len) {
            while ($i < $len && ctype_space($css[$i])) $i++;
            if ($i >= $len) break;
            $start = $i;
            $inStr = null;
            $bracePos = null;
            while ($i < $len) {
                $ch = $css[$i];
                if ($inStr !== null) {
                    if ($ch === '\\') { $i += 2; continue; }
                    if ($ch === $inStr) $inStr = null;
                    $i++;
                    continue;
                }
                if ($ch === '"' || $ch === "'") { $inStr = $ch; $i++; continue; }
                if ($ch === '{') { $bracePos = $i; break; }
                if ($ch === ';') {
                    $out .= substr($css, $start, $i - $start + 1);
                    $i++;
                    continue 2;
                }
                $i++;
            }
            if ($bracePos === null) {
                $out .= substr($css, $start);
                break;
            }
            $prelude = trim(substr($css, $start, $bracePos - $start));
            $j = $bracePos + 1;
            $depth = 1;
            $inStr = null;
            while ($j < $len && $depth > 0) {
                $ch = $css[$j];
                if ($inStr !== null) {
                    if ($ch === '\\') { $j += 2; continue; }
                    if ($ch === $inStr) $inStr = null;
                    $j++;
                    continue;
                }
                if ($ch === '"' || $ch === "'") $inStr = $ch;
                elseif ($ch === '{') $depth++;
                elseif ($ch === '}') { $depth--; if ($depth === 0) break; }
                $j++;
            }
            $body = substr($css, $bracePos + 1, $j - $bracePos - 1);
            $i = $j + 1;
            $isAt = str_starts_with($prelude, '@');
            $isWrapper = $isAt && preg_match('/^@(media|supports|document|layer|container)\b/i', $prelude) === 1;
            if ($isWrapper) {
                $inner = self::dedupe($body);
                if (trim($inner) === '') continue;
                $rule = $prelude . '{' . $inner . '}';
                $key = 'W:' . $rule;
            } elseif ($isAt) {
                $rule = $prelude . '{' . $body . '}';
                $key = 'A:' . $rule;
            } else {
                $rule = $prelude . '{' . $body . '}';
                $key = 'R:' . $rule;
            }
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out .= $rule;
        }
        return $out;
    }

    /** Raporu storage/seo/css-latest.json'e yazar. */
    public static function saveReport(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/css-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $path;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/css-latest.json';
        if (!is_file($path)) return null;
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : null;
    }
}
