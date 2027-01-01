<?php
/**
 * FontPipeline - @font-face analizi ve kritik font secimi.
 *
 * Katman 3 (font hatti): tema CSS'inden @font-face yuzlerini okur, hangi
 * aile/agirliklarin gercekten kullanildigi ile karsilastirir (kullanilmayan
 * yuzleri raporlar) ve sayfaya preload edilecek TEK kritik font dosyasini
 * secer (govde/ana aile; birden fazla dosya varsa Turkce kapsayan latin-ext).
 *
 * Gercek subset islemi (woff2 kirpma) scripts/font-subset.py ile yapilir;
 * bu sinif PHP tarafinda tespit + preload + rapor saglar.
 */
declare(strict_types=1);

final class FontPipeline
{
    /**
     * @return list<array{family:string,weight_min:int,weight_max:int,style:string,display:bool,srcs:list<array{url:string,data:bool}>}>
     */
    public static function parseFaces(string $css): array
    {
        $faces = [];
        if (!preg_match_all('/@font-face\s*\{([^}]*)\}/i', $css, $m)) return [];
        foreach ($m[1] as $block) {
            $family = '';
            if (preg_match('/font-family\s*:\s*([^;]+)/i', $block, $fm)) {
                $first = trim((string)preg_split('/,/', $fm[1])[0]);
                $family = trim($first, " \t\n\r\"'");
            }
            if ($family === '') continue;
            $min = 400;
            $max = 400;
            if (preg_match('/font-weight\s*:\s*([^;]+)/i', $block, $wm)) {
                $raw = strtolower(trim($wm[1]));
                if (str_contains($raw, 'bold')) {
                    $min = $max = 700;
                } elseif (str_contains($raw, 'normal')) {
                    $min = $max = 400;
                } elseif (preg_match_all('/\d+/', $raw, $nums) && $nums[0] !== []) {
                    $min = (int)min($nums[0]);
                    $max = (int)max($nums[0]);
                }
            }
            $style = 'normal';
            if (preg_match('/font-style\s*:\s*([^;]+)/i', $block, $sm)) {
                $style = strtolower(trim($sm[1])) ?: 'normal';
            }
            $display = (bool)preg_match('/font-display\s*:\s*[a-z]/i', $block);
            $srcs = [];
            if (preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $block, $um)) {
                foreach ($um[1] as $u) {
                    $u = trim($u);
                    if ($u === '') continue;
                    $srcs[] = ['url' => $u, 'data' => str_starts_with(strtolower($u), 'data:')];
                }
            }
            $faces[] = [
                'family' => $family,
                'weight_min' => $min,
                'weight_max' => $max,
                'style' => $style,
                'display' => $display,
                'srcs' => $srcs,
            ];
        }
        return $faces;
    }

        /**
     * CSS icindeki --ozel-degisken degerlerini toplar (font-family cozumu icin).
     * @return array<string,string>
     */
    private static function customProps(string $css): array
    {
        $out = [];
        if (preg_match_all('/(--[a-z0-9_-]+)\s*:\s*([^;}]+)/i', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $val = trim((string)preg_replace('/\s*!important\s*$/i', '', trim($hit[2])));
                if ($val !== '') $out[strtolower($hit[1])] = $val;
            }
        }
        return $out;
    }

    /**
     * Bir CSS degerindeki var(--ad[, yedek]) cagrilarini tanimli degerle
     * degistirir (ic ice tanimlar icin birkac gecis).
     * @param array<string,string> $vars
     */
    private static function resolveVars(string $value, array $vars): string
    {
        if ($vars === [] || stripos($value, 'var(') === false) return $value;
        for ($pass = 0; $pass < 5; $pass++) {
            $changed = false;
            $value = (string)preg_replace_callback('/var\(\s*(--[a-z0-9_-]+)\s*(?:,\s*([^()]*))?\)/i', static function (array $m) use ($vars, &$changed): string {
                $key = strtolower($m[1]);
                if (isset($vars[$key])) { $changed = true; return $vars[$key]; }
                if (isset($m[2]) && trim($m[2]) !== '') { $changed = true; return trim($m[2]); }
                return $m[0];
            }, $value);
            if (!$changed) break;
        }
        return $value;
    }

    /**
     * Aileye gore gercekte kullanilan font agirliklari (`font-family` ve
     * `font:` kisayolu beyanlarindan). Agirlik belirtilmemis beyan 400 sayilir.
     * Gecersiz kisayollar (boyut tasimayan `font:normal normal / "Poppins"`
     * gibi; tarayici da yok sayar) atlanir.
     * @return array<string,array<int,bool>> aileKucukHarf => [agirlik => true]
     */
    public static function familyWeights(string $css): array
    {
        $out = [];
        $stripped = (string)preg_replace('/@font-face\s*\{[^}]*\}/i', ' ', $css);
        if (!preg_match_all('/([^{}]+)\{([^{}]*)\}/', $stripped, $m, PREG_SET_ORDER)) return $out;
        // Ayni secici icin ayri kurallarda yazilmis font-family / font-weight
        // beyanlarini birlestir: `.fas{font-family:"Font Awesome 6 Free"}` ve
        // `.fas{font-weight:900}` ayri bloklarda olabilir.
        $bySel = [];
        foreach ($m as $hit) {
            $sel = strtolower(trim((string)preg_replace('/\s+/', ' ', $hit[1])));
            $bySel[$sel][] = $hit[2];
        }
        foreach ($bySel as $blocks) {
            $selWeights = [];
            $selFamilies = [];
            foreach ($blocks as $block) {
                foreach (self::blockWeights($block) as $w) $selWeights[$w] = true;
                foreach (self::blockFamilies($block) as $f) $selFamilies[$f] = true;
            }
            if ($selFamilies === []) continue;
            $weights = $selWeights !== [] ? array_keys($selWeights) : [400];
            foreach (array_keys($selFamilies) as $f) {
                foreach ($weights as $w) $out[$f][(int)$w] = true;
            }
        }
        return $out;
    }

    /** Bir kural blogundaki font-weight degerleri. @return list<int> */
    private static function blockWeights(string $block): array
    {
        $weights = [];
        if (preg_match_all('/font-weight\s*:\s*([^;}]+)/i', $block, $wm)) {
            foreach ($wm[1] as $decl) {
                $raw = strtolower(trim($decl));
                if (str_contains($raw, 'bold')) { $weights[700] = true; continue; }
                if (str_contains($raw, 'normal')) { $weights[400] = true; continue; }
                if (preg_match_all('/\d+/', $raw, $nums)) {
                    foreach ($nums[0] as $n) $weights[(int)$n] = true;
                }
            }
        }
        // font: kisayolu (gecerli olani boyut tasir: "600 18px/22px Poppins")
        if (preg_match_all('/(?<![\w-])font\s*:\s*([^;}]+)/i', $block, $sm)) {
            foreach ($sm[1] as $decl) {
                if (!preg_match('/^(.*?)\d*\.?\d+(?:px|em|rem|%|pt|vw|vh|ex|ch|cm|mm)(?:\s*\/\s*[^\s]+)?\s+(.+)$/is', trim($decl), $mm)) continue;
                if (preg_match('/\b(\d{3})\b/', $mm[1], $w2)) $weights[(int)$w2[1]] = true;
                elseif (preg_match('/\bbold\b/i', $mm[1])) $weights[700] = true;
                else $weights[400] = true;
            }
        }
        return array_keys($weights);
    }

    /** Bir kural blogunda gecen font aileleri (font-family + font: kisayolu). @return list<string> */
    private static function blockFamilies(string $block): array
    {
        $fams = [];
        if (preg_match_all('/font-family\s*:\s*([^;}]+)/i', $block, $fm)) {
            foreach ($fm[1] as $decl) {
                $fam = self::declFamily($decl);
                if ($fam !== '') $fams[$fam] = true;
            }
        }
        if (preg_match_all('/(?<![\w-])font\s*:\s*([^;}]+)/i', $block, $sm)) {
            foreach ($sm[1] as $decl) {
                if (!preg_match('/^(.*?)\d*\.?\d+(?:px|em|rem|%|pt|vw|vh|ex|ch|cm|mm)(?:\s*\/\s*[^\s]+)?\s+(.+)$/is', trim($decl), $mm)) continue;
                $fam = self::declFamily($mm[2]);
                if ($fam !== '') $fams[$fam] = true;
            }
        }
        return array_keys($fams);
    }

    /** font-family degerinin (ya da kisayol kuyrugunun) ilk ailesi, kucuk harf. */
    private static function declFamily(string $decl): string
    {
        $first = trim((string)preg_split('/,/', $decl)[0]);
        $first = trim((string)preg_replace('/\s*!important\s*$/i', '', $first));
        $first = strtolower(trim($first, " \t\n\r\"'"));
        if ($first === '' || str_contains($first, 'var(')) return '';
        if (in_array($first, ['inherit', 'initial', 'unset', 'sans-serif', 'serif', 'monospace', 'system-ui'], true)) return '';
        return $first;
    }

    /**
     * @font-face bloklari haric font-family / font-weight kullanimlari.
     * Tarayici varsayilani 400 her zaman "kullanilan" sayilir (yanlis pozitif
     * onlemi: CSS font-weight yazmasa da 400 yuzu yuklenir).
     *
     * @return array{families:list<string>,weights:list<int>,root_family:string}
     */
    public static function usage(string $css): array
    {
        $stripped = (string)preg_replace('/@font-face\s*\{[^}]*\}/i', '', $css);
        // CSS degiskenleri (--f-body: 'Poppins') font-family: var(--f-body)
        // gibi kullanimlarda cozulur; aksi halde aile adi "var(--f-body)"
        // sanilir ve tum @font-face yuzleri yanlislikla "kullanilmiyor" olur.
        $vars = self::customProps($stripped);
        $families = [];
        $weights = [400 => true];
        $rootFamily = '';
        if (preg_match_all('/font-family\s*:\s*([^;}]+)/i', $stripped, $m)) {
            foreach ($m[1] as $decl) {
                $decl = self::resolveVars($decl, $vars);
                foreach (explode(',', $decl) as $part) {
                    $name = trim(trim($part), " \t\n\r\"'");
                    // 'Defaults'!important / icomoon-the7-font !important gibi
                    // yazimlar aile adini bozuyordu (kullanilan ikon fontu
                    // "kullanilmiyor" sanilip budaniyordu).
                    $name = trim((string)preg_replace('/\s*!important\s*$/i', '', $name));
                    $name = trim($name, " \t\n\r\"'");
                    if ($name === '' || in_array(strtolower($name), ['inherit', 'initial', 'unset', 'sans-serif', 'serif', 'monospace', 'system-ui'], true)) continue;
                    $families[strtolower($name)] = true;
                }
            }
        }
        if (preg_match_all('/font-weight\s*:\s*([^;}]+)/i', $stripped, $w)) {
            foreach ($w[1] as $decl) {
                $raw = strtolower(trim($decl));
                if (str_contains($raw, 'bold')) {
                    $weights[700] = true;
                } elseif (str_contains($raw, 'normal')) {
                    $weights[400] = true;
                } elseif (preg_match_all('/\d+/', $raw, $nums)) {
                    foreach ($nums[0] as $n) $weights[(int)$n] = true;
                }
            }
        }
        // Govde/ana koken ailesi (preload edilecek kritik font icin).
        // Oneki ayirici karakteri tuketmeyen sinir: minify edilmis CSS'te
        // "...}body{...}" ardisik gelir; eski desen kapanis parantezini onceki
        // eslesmede harcadigi icin body blogunu kaciriyordu (kok aile bos ->
        // preload ikon fontuna duser).
        if (preg_match_all('/(?<![\w.#-])(?:html|body|:root)[^{}]*\{([^}]*)\}/i', $stripped, $rb)) {
            foreach ($rb[1] as $block) {
                if (preg_match('/font-family\s*:\s*([^;}]+)/i', $block, $fm)) {
                    $first = trim((string)preg_split('/,/', self::resolveVars($fm[1], $vars))[0]);
                    $first = trim((string)preg_replace('/\s*!important\s*$/i', '', $first));
                    $first = trim($first, " \t\n\r\"'");
                    if ($first !== '' && !in_array(strtolower($first), ['sans-serif', 'serif', 'monospace', 'system-ui'], true)) {
                        $rootFamily = strtolower($first);
                        break;
                    }
                }
            }
        }
        $famList = array_keys($families);
        sort($famList);
        $wList = array_keys($weights);
        sort($wList);
        return ['families' => $famList, 'weights' => $wList, 'root_family' => $rootFamily];
    }

    /**
     * Kullanilmayan @font-face yuzleri: ailesi hic gecmiyorsa ya da yuzun
     * agirlik araligi kullanilan agirliklarla kesisimi yoksa.
     *
     * @return array{faces:list<array>,unused:list<array>}
     */
    public static function analyze(string $css): array
    {
        $faces = self::parseFaces($css);
        $usage = self::usage($css);
        $famSet = array_flip($usage['families']);
        $unused = [];
        foreach ($faces as $f) {
            $fam = strtolower($f['family']);
            $used = isset($famSet[$fam]);
            if ($used && $usage['weights'] !== []) {
                $hit = false;
                foreach ($usage['weights'] as $w) {
                    if ($w >= $f['weight_min'] && $w <= $f['weight_max']) {
                        $hit = true;
                        break;
                    }
                }
                if (!$hit) $used = false;
            }
            if (!$used) $unused[] = $f;
        }
        return ['faces' => $faces, 'unused' => $unused];
    }

    /**
     * Preload edilecek kritik font dosyasini secer.
     *
     * @param list<array> $faces parseFaces cikti (srcs icinde data olmayanlar icin resolveUrl cagrilir)
     * @param array{families:list<string>,weights:list<int>,root_family:string} $usage
     * @param callable(string):string $resolveUrl CSS'teki url -> yayindaki goreli dosya yolu ('' = uzak/data/yok)
     * @return string release-goreli dosya yolu ya da '' (data-uri/uzak font varsa)
     */
    public static function criticalFile(array $faces, array $usage, callable $resolveUrl): string
    {
        if ($faces === []) return '';
        $famOrder = [];
        if ($usage['root_family'] !== '') $famOrder[] = $usage['root_family'];
        foreach ($usage['families'] as $fam) $famOrder[] = strtolower($fam);
        $famOrder = array_values(array_unique($famOrder));

        $pick = static function (array $candidates) use ($resolveUrl): string {
            $files = [];
            foreach ($candidates as $f) {
                foreach ($f['srcs'] as $src) {
                    if (!empty($src['data'])) continue;
                    // src 'rel' tasiyorsa (publisher CSS dizinine gore cozmus) onu kullan.
                    $rel = array_key_exists('rel', $src) ? (string)$src['rel'] : $resolveUrl($src['url']);
                    if ($rel !== '') $files[] = $rel;
                }
            }
            if ($files === []) return '';
            // Turkce kapsayan latin-ext dosyasi varsa onu tercih et (tek preload).
            foreach ($files as $rel) {
                $base = strtolower(basename($rel));
                if (str_contains($base, 'ext')) return $rel;
            }
            return $files[0];
        };

        // 1) Kok aile (body/html), 2) kullanilan herhangi bir aile, 3) ilk yuz.
        foreach ($famOrder as $fam) {
            $cands = array_values(array_filter($faces, static fn(array $f): bool => strtolower($f['family']) === $fam));
            $rel = $pick($cands);
            if ($rel !== '') return $rel;
        }
        return $pick($faces);
    }

    /** Varsayilan Turkce (latin-ext) karakter kumesi: ASCII + Turkce harfler + yaygin noktalama. */
    public static function defaultCharset(): string
    {
        $ascii = '';
        for ($c = 32; $c <= 126; $c++) $ascii .= chr($c);
        return $ascii . 'ÇĞİÖŞÜçğıöşüÂâÎîÛû';
    }

    /** Metinden benzersiz karakter kumesi uretir (bosluk korunur). */
    public static function charset(string $text): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $uniq = array_unique($chars);
        sort($uniq);
        return implode('', $uniq);
    }

    /**
     * CSS font-family eslemesi: eski aileyi yeni aileyle degistirir (or.
     * Poppins -> Plus Jakarta Sans). @font-face bloklarina dokunmaz; kullanilmayan
     * eski yuzler optimizeFontFaces tarafindan zaten silinir.
     * @param array<string,string> $map eski => yeni
     */
    public static function applyFamilyMap(string $css, array $map): string
    {
        if ($map === [] || $css === '') return $css;
        $norm = [];
        foreach ($map as $old => $new) {
            $o = strtolower(trim((string)$old));
            $n = trim((string)$new);
            if ($o !== '' && $n !== '') $norm[$o] = $n;
        }
        if ($norm === []) return $css;
        $parts = preg_split('/(@font-face\s*\{[^}]*\})/i', $css, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$css];
        foreach ($parts as $i => $part) {
            if (str_starts_with(ltrim(strtolower($part)), '@font-face')) continue;
            $parts[$i] = preg_replace_callback('/((?:font-family|--[a-z0-9-]*font-family|font))\s*:\s*([^;}]+)/i', static function (array $m) use ($norm): string {
                $val = preg_replace_callback('/(["\']?)([A-Za-z0-9 _.-]+)\1/', static function (array $fm) use ($norm): string {
                    $key = strtolower(trim($fm[2]));
                    if (!isset($norm[$key])) return $fm[0];
                    $new = $norm[$key];
                    return str_contains($new, ' ') ? "'" . $new . "'" : $new;
                }, $m[2]);
                return $m[1] . ':' . $val;
            }, $part) ?? $part;
        }
        return implode('', $parts);
    }
}
