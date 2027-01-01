<?php
/**
 * IconSpritePipeline - ikon fontlarini SVG sprite'a cevirir (yayin hatti).
 *
 * Ikon fontu nedir: cmap kod noktalarinin cogu Private Use Area'da (U+E000-
 * U+F8FF) olan font (fontTools inspect: puaRatio >= 0.6). Poppins/Roboto gibi
 * metin fontlari ~0 oldugu icin karismaz.
 *
 * Cevrim:
 *  1. CSS'te `content:"\XXXX"` (tek kacisli) kuralini bul; harfin hangi ikon
 *     ailesine ait oldugunu coz: ayni blokta font-family varsa o; yoksa
 *     secicinin sinif adi, DOM'daki `class="..."` degerlerinden cikarilan
 *     sinif->aile haritasiyla eslesir (Font Awesome `.fas` stili bu yuzden).
 *  2. Glif outline'i `scripts/icon-font-to-sprite.py` (fontTools) ile SVG
 *     path olarak cikar, `assets/icons/sprite.svg`e SVG "stack" olarak yaz
 *     (<view id> + kaydirilmis <g>; maskede fragment ancak boyle cizilir).
 *  3. Kurali mask'li ikona cevir: content:"" + 1em kutu + currentColor +
 *     mask url(sprite.svg#id) center/contain no-repeat.
 *  4. Ailenin TUM content kurallari cevrildiyse @font-face bloklarini kaldir,
 *     font dosyasini (baska yerden referans yoksa) sil, HTML'deki font
 *     preload linkini cikar.
 *
 * fontTools/brotli yoksa ya da betik bulunamazsa hicbir seye dokunmaz
 * (skipped). Hatali kural aileyi "yarim" yapar; o ailenin fontu korunur.
 */
final class IconSpritePipeline
{
    private const PUA_RATIO_MIN = 0.6;
    private static ?string $python = null;

    /**
     * @param string $releasePath release kok dizini
     * @param array<string,string> $cssTexts  rel => CSS (yeniden yazilir)
     * @param array<string,string> $htmlDocs  rel => HTML (preload temizligi; guncellenir)
     * @param array<string,string> $htmlPaths rel => mutlak yol
     * @return array{families:int,glyphs:int,rules:int,faces_removed:int,files_deleted:int,sprite_bytes:int,skipped:string}
     */
    public static function convert(string $releasePath, array &$cssTexts, array &$htmlDocs, array $htmlPaths): array
    {
        $releasePath = rtrim($releasePath, '/');
        $stats = ['families' => 0, 'glyphs' => 0, 'rules' => 0, 'faces_removed' => 0, 'files_deleted' => 0, 'sprite_bytes' => 0, 'skipped' => ''];
        $script = dirname(__DIR__, 2) . '/scripts/icon-font-to-sprite.py';
        if (!is_file($script)) {
            $stats['skipped'] = 'icon-font-to-sprite.py missing';
            return $stats;
        }
        $python = self::pythonBinary();
        if ($python === '') {
            $stats['skipped'] = 'python3 + fontTools/brotli missing';
            return $stats;
        }

        // 1) @font-face aileleri -> dosyalar (aile basina ilk dosya kullanilir)
        $faces = self::collectFaces($cssTexts, $releasePath);
        if ($faces === []) {
            $stats['skipped'] = 'no font face';
            return $stats;
        }
        $inspectArgs = [];
        foreach ($faces as $fam => $info) {
            $file = $info['files'][0];
            $inspectArgs[] = self::slug($fam) . '=' . $releasePath . '/' . $file;
        }
        $inspect = self::runJson($python, $script, array_merge(['inspect'], $inspectArgs));
        if ($inspect === null) {
            $stats['skipped'] = 'python inspect hatasi';
            return $stats;
        }

        // 2) ikon aileleri (PUA orani) ve cmap'leri
        $iconFams = [];   // famSlug => ['family'=>fam, 'file'=>rel, 'cmap'=>[cp=>true], 'key'=>slug]
        foreach ($faces as $fam => $info) {
            $slug = self::slug($fam);
            $meta = $inspect[$slug] ?? null;
            if (!is_array($meta) || isset($meta['error'])) continue;
            if ((float)($meta['puaRatio'] ?? 0) < self::PUA_RATIO_MIN) continue;
            $cmap = [];
            foreach ((array)($meta['cmap'] ?? []) as $cp) $cmap[(int)$cp] = true;
            $iconFams[$fam] = ['file' => $info['files'][0], 'cmap' => $cmap, 'key' => $slug];
        }
        if ($iconFams === []) {
            $stats['skipped'] = 'no icon font';
            return $stats;
        }

        // 3) secici isaretleri (aile -> prefix/contains/class) + DOM sinif haritasi
        $markers = self::familyMarkers($cssTexts, $iconFams);
        $tokenFam = self::domClassFamilies($htmlDocs, $markers);
        $fontFamilyRule = self::familyRuleMap($cssTexts, $iconFams);

        // 4) tarama: hangi aile tamamen cevrilebilir?
        $converted = [];    // fam => cp => true
        $blocked = [];      // fam => true (cevrilemeyen kural var)
        $blockedInfo = [];  // fam => [secici,...] (ilk 4, tani icin)
        foreach ($cssTexts as $cssRel => $css) {
            if (strpos($css, 'content') === false) continue;
            preg_match_all('/([^{}@]+)\{([^{}]*)\}/', $css, $mm, PREG_SET_ORDER);
            foreach ($mm as $hit) {
                $res = self::resolveContentRule($hit[1], $hit[2], $iconFams, $tokenFam, $fontFamilyRule);
                if ($res === null) continue;
                if ($res['blocked']) {
                    $blocked[$res['family']] = true;
                    if (count($blockedInfo[$res['family']] ?? []) < 4) $blockedInfo[$res['family']][] = trim(substr(preg_replace('/\s+/', ' ', $hit[1]), 0, 70));
                    continue;
                }
                foreach ($res['cps'] as $cp) $converted[$res['family']][$cp] = true;
            }
        }
        if ($blockedInfo !== []) $stats['blocked'] = $blockedInfo;
        $final = [];
        foreach ($converted as $fam => $cps) {
            if (isset($blocked[$fam])) continue;
            $final[$fam] = $cps;
        }
        if ($final === []) {
            $stats['skipped'] = 'no translatable icon rule';
            return $stats;
        }

        // 5) sprite (yalniz cevrilecek glifler)
        $jobFonts = [];
        foreach ($final as $fam => $cps) {
            $jobFonts[$iconFams[$fam]['key']] = [
                'file' => $releasePath . '/' . $iconFams[$fam]['file'],
                'codepoints' => array_map(static fn(int $cp): string => dechex($cp), array_keys($cps)),
            ];
        }
        $spriteRel = 'assets/icons/sprite.svg';
        $jobPath = $releasePath . '/assets/icons/.sprite-job.json';
        @mkdir(dirname($jobPath), 0777, true);
        file_put_contents($jobPath, json_encode(['out' => $releasePath . '/' . $spriteRel, 'fonts' => $jobFonts], JSON_UNESCAPED_SLASHES));
        $sprited = self::runJson($python, $script, ['sprite', $jobPath]);
        @unlink($jobPath);
        if ($sprited === null || !is_file($releasePath . '/' . $spriteRel)) {
            $stats['skipped'] = 'python sprite hatasi';
            return $stats;
        }
        $stats['sprite_bytes'] = (int)filesize($releasePath . '/' . $spriteRel);

        // 6) CSS yeniden yazimi
        foreach ($cssTexts as $cssRel => $css) {
            if (strpos($css, 'content') === false) continue;
            $spriteUrl = self::relativeUrl($cssRel, $spriteRel);
            $changed = false;
            $newCss = preg_replace_callback('/([^{}@]+)\{([^{}]*)\}/', static function (array $hit) use (&$changed, &$stats, $iconFams, $tokenFam, $fontFamilyRule, $final, $sprited, $spriteUrl): string {
                $res = self::resolveContentRule($hit[1], $hit[2], $iconFams, $tokenFam, $fontFamilyRule);
                if ($res === null || $res['blocked'] || !isset($final[$res['family']])) return $hit[0];
                $fam = $res['family'];
                $key = $iconFams[$fam]['key'];
                $syms = $sprited[$key]['symbols'] ?? [];
                $block = $hit[2];
                $newBlock = preg_replace_callback('/content\s*:\s*"([^"]*)"/i', static function (array $d) use ($res, $syms, $spriteUrl, &$stats): string {
                    $cpHex = strtolower(ltrim(trim($d[1]), '\\'));
                    $sym = $syms[$cpHex] ?? null;
                    if ($sym === null) return $d[0];
                    $stats['rules']++;
                    $url = $spriteUrl . '#' . $sym['id'];
                    return 'content:"";display:inline-block;width:1em;height:1em;background-color:currentColor'
                        . ';-webkit-mask:url(' . $url . ') center/contain no-repeat'
                        . ';mask:url(' . $url . ') center/contain no-repeat';
                }, $block);
                if ($newBlock === null || $newBlock === $block) return $hit[0];
                $changed = true;
                return $hit[1] . '{' . $newBlock . '}';
            }, $css);
            if ($changed && $newCss !== null) $cssTexts[$cssRel] = $newCss;
        }

        // 7) @font-face kaldir + dosya sil + preload temizle
        $removedFiles = [];
        foreach ($final as $fam => $cps) {
            $stats['families']++;
            $stats['glyphs'] += count($cps);
            foreach ($cssTexts as $cssRel => $css) {
                $cssTexts[$cssRel] = (string)preg_replace_callback('/@font-face\s*\{([^}]*)\}/i', static function (array $m) use ($fam, &$stats): string {
                    if (!preg_match('/font-family\s*:\s*([^;}]+)/i', $m[1], $fm)) return $m[0];
                    $f = strtolower(trim(trim(explode(',', $fm[1])[0]), " \t\n\r\"'"));
                    if ($f !== $fam) return $m[0];
                    $stats['faces_removed']++;
                    return '';
                }, $cssTexts[$cssRel]);
            }
            $removedFiles[] = $iconFams[$fam]['file'];
        }
        // dosya silme: CSS'te baska referans kalmadiysa
        $allCss = implode("\n", $cssTexts);
        foreach ($removedFiles as $rel) {
            if (str_contains($allCss, basename($rel))) continue;
            if (is_file($releasePath . '/' . $rel) && @unlink($releasePath . '/' . $rel)) $stats['files_deleted']++;
        }
        // HTML: silinen fontlara preload linki kalmasin (404 / konsol uyarisi)
        $deletedNames = array_map('basename', $removedFiles);
        foreach ($htmlDocs as $hRel => $html) {
            $newHtml = $html;
            foreach ($deletedNames as $base) {
                $newHtml = (string)preg_replace('#[ \t]*<link\b[^>]*\bhref\s*=\s*["\'][^"\']*' . preg_quote($base, '#') . '[^"\']*["\'][^>]*>\s*#i', '', $newHtml);
            }
            if ($newHtml !== $html) {
                $htmlDocs[$hRel] = $newHtml;
                if (isset($htmlPaths[$hRel])) file_put_contents($htmlPaths[$hRel], $newHtml);
            }
        }
        return $stats;
    }

    /**
     * Kurali cozer: content:"\XXXX" (tek kacis) mi, ailesi hangi ikon fontu?
     * @return array{family:string,cps:list<int>,blocked:bool}|null  null = ikon kurali degil
     */
    private static function resolveContentRule(string $prelude, string $block, array $iconFams, array $tokenFam, array $fontFamilyRule): ?array
    {
        if (!preg_match_all('/content\s*:\s*"([^"]*)"/i', $block, $cm)) return null;
        $cps = [];
        $partial = false;
        foreach ($cm[1] as $raw) {
            if (preg_match('/^\\\\([0-9a-fA-F]{2,6})$/', trim($raw), $em)) {
                $cps[] = hexdec($em[1]);
            } else {
                $partial = true;   // metin + ikon karisik content: cevrilmez
            }
        }
        if ($cps === []) return null;

        // aile: ayni bloktaki font-family > secicideki sinif -> DOM haritasi
        $family = '';
        if (preg_match('/font-family\s*:\s*([^;}]+)/i', $block, $fm)) {
            $f = strtolower(trim((string)preg_replace('/\s*!important\s*$/i', '', trim(explode(',', $fm[1])[0])), " \t\n\r\"'"));
            if (isset($iconFams[$f])) $family = $f;
        }
        if ($family === '') {
            $hitFams = [];
            if (preg_match_all('/\.([A-Za-z0-9_-]+)/', $prelude, $toks)) {
                foreach ($toks[1] as $tok) {
                    $t = strtolower($tok);
                    if (isset($tokenFam[$t]) && isset($iconFams[$tokenFam[$t]])) $hitFams[$tokenFam[$t]] = true;
                }
            }
            if (count($hitFams) === 1) $family = array_key_first($hitFams);
            elseif ($hitFams === [] && isset($fontFamilyRule[strtolower(trim($prelude))])) {
                $family = $fontFamilyRule[strtolower(trim($prelude))];
            }
        }
        if ($family === '') {
            // aile cozulemedi: iceride tanidik ikon glifi varsa aile "yarim" sayilir
            foreach ($iconFams as $fam => $info) {
                foreach ($cps as $cp) if (isset($info['cmap'][$cp])) return ['family' => $fam, 'cps' => $cps, 'blocked' => true];
            }
            return null;
        }
        $blocked = $partial;
        foreach ($cps as $cp) {
            if (!isset($iconFams[$family]['cmap'][$cp])) $blocked = true;
        }
        return ['family' => $family, 'cps' => $cps, 'blocked' => $blocked];
    }

    /** @return array<string,array{files:list<string>}> aileKucukHarf => ['files'=>[rel,...]] */
    private static function collectFaces(array $cssTexts, string $releasePath): array
    {
        $faces = [];
        foreach ($cssTexts as $cssRel => $css) {
            if (stripos($css, '@font-face') === false) continue;
            if (!preg_match_all('/@font-face\s*\{([^}]*)\}/i', $css, $m, PREG_SET_ORDER)) continue;
            foreach ($m as $hit) {
                if (!preg_match('/font-family\s*:\s*([^;}]+)/i', $hit[1], $fm)) continue;
                $fam = strtolower(trim((string)preg_replace('/\s*!important\s*$/i', '', trim(explode(',', $fm[1])[0])), " \t\n\r\"'"));
                if ($fam === '') continue;
                if (!preg_match_all('/url\(\s*["\']?([^"\')]+)/i', $hit[1], $um)) continue;
                $files = $faces[$fam]['files'] ?? [];
                foreach ($um[1] as $url) {
                    $abs = self::resolveUrl($url, $cssRel, $releasePath);
                    if ($abs === '' || !is_file($abs)) continue;
                    $rel = ltrim(substr($abs, strlen($releasePath)), '/');
                    if (!in_array($rel, $files, true)) $files[] = $rel;
                }
                if ($files !== []) $faces[$fam] = ['files' => $files];
            }
        }
        return $faces;
    }

    /** CSS'te font-family: <ikon ailesi> diyen kurallardan secici isaretleri. */
    private static function familyMarkers(array $cssTexts, array $iconFams): array
    {
        $markers = [];
        foreach ($cssTexts as $css) {
            if (!preg_match_all('/([^{}@]+)\{([^{}]*)\}/', $css, $mm, PREG_SET_ORDER)) continue;
            foreach ($mm as $hit) {
                if (!preg_match('/font-family\s*:\s*([^;}]+)/i', $hit[2], $fm)) continue;
                $fam = strtolower(trim((string)preg_replace('/\s*!important\s*$/i', '', trim(explode(',', $fm[1])[0])), " \t\n\r\"'"));
                if (!isset($iconFams[$fam])) continue;
                foreach (explode(',', $hit[1]) as $sel) {
                    $s = strtolower(trim(str_replace(['"', "'"], '', $sel)));
                    if (preg_match('/\[class\^=([A-Za-z0-9_-]+)/', $s, $p)) $markers[$fam][] = ['prefix', $p[1]];
                    elseif (preg_match('/\[class\*=([A-Za-z0-9_-]+)/', $s, $p)) $markers[$fam][] = ['contains', $p[1]];
                    elseif (preg_match('/^\.([A-Za-z0-9_-]+)$/', $s, $p)) $markers[$fam][] = ['class', $p[1]];
                }
                $uniq = [];
                foreach ($markers[$fam] ?? [] as $mk) $uniq[$mk[0] . ':' . $mk[1]] = $mk;
                $markers[$fam] = array_values($uniq);
            }
        }
        return $markers;
    }

    /** DOM'daki class listelerinden sinif -> ikon ailesi (tek aileli olanlar). */
    private static function domClassFamilies(array $htmlDocs, array $markers): array
    {
        $tokenFam = [];
        $amb = [];
        foreach ($htmlDocs as $html) {
            if (!preg_match_all('/class\s*=\s*"([^"]*)"/i', $html, $m)) continue;
            foreach ($m[1] as $attr) {
                $toks = preg_split('/\s+/', strtolower(trim($attr))) ?: [];
                $fams = [];
                foreach ($toks as $tok) {
                    if ($tok === '') continue;
                    foreach ($markers as $fam => $ms) {
                        foreach ($ms as [$kind, $val]) {
                            if ($kind === 'prefix' && str_starts_with($tok, $val)) { $fams[$fam] = true; break 2; }
                            if ($kind === 'contains' && str_contains($tok, $val)) { $fams[$fam] = true; break 2; }
                            if ($kind === 'class' && $tok === $val) { $fams[$fam] = true; break 2; }
                        }
                    }
                }
                if (count($fams) !== 1) continue;   // 0 ya da coklu aile: guvenilmez
                $only = array_key_first($fams);
                foreach ($toks as $tok) {
                    if ($tok === '' || isset($markers[$only])) { /* devam */ }
                    if (isset($tokenFam[$tok]) && $tokenFam[$tok] !== $only) { $amb[$tok] = true; continue; }
                    if (!isset($amb[$tok])) $tokenFam[$tok] = $only;
                }
            }
        }
        foreach (array_keys($amb) as $tok) unset($tokenFam[$tok]);
        return $tokenFam;
    }

    /** Birebir secici -> aile (font-family kurali) eslemesi. */
    private static function familyRuleMap(array $cssTexts, array $iconFams): array
    {
        $map = [];
        foreach ($cssTexts as $css) {
            if (!preg_match_all('/([^{}@]+)\{([^{}]*)\}/', $css, $mm, PREG_SET_ORDER)) continue;
            foreach ($mm as $hit) {
                if (!preg_match('/font-family\s*:\s*([^;}]+)/i', $hit[2], $fm)) continue;
                $fam = strtolower(trim((string)preg_replace('/\s*!important\s*$/i', '', trim(explode(',', $fm[1])[0])), " \t\n\r\"'"));
                if (isset($iconFams[$fam])) $map[strtolower(trim($hit[1]))] = $fam;
            }
        }
        return $map;
    }

    private static function resolveUrl(string $url, string $cssRel, string $releasePath): string
    {
        $path = trim((string)preg_replace('/[?#].*$/', '', trim($url)));
        if ($path === '' || stripos($path, 'data:') === 0) return '';
        $path = rawurldecode($path);
        $cand = str_starts_with($path, '/') ? ltrim($path, '/') : self::normalizeRel(dirname($cssRel) . '/' . $path);
        if ($cand === '' || str_contains($cand, '..')) return '';
        return $releasePath . '/' . $cand;
    }

    private static function normalizeRel(string $path): string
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

    /** cssRel'den hedefe goreli URL (or. assets/css/site.css -> ../icons/sprite.svg). */
    private static function relativeUrl(string $fromRel, string $toRel): string
    {
        $from = explode('/', trim(dirname($fromRel), '.') ?: '');
        $to = explode('/', $toRel);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }
        return str_repeat('../', count($from)) . implode('/', $to);
    }

    private static function slug(string $family): string
    {
        return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($family)), '-');
    }

    private static function pythonBinary(): string
    {
        if (self::$python !== null) return self::$python;
        foreach (['/usr/bin/python3', '/usr/local/bin/python3', '/opt/homebrew/bin/python3', 'python3'] as $bin) {
            $out = shell_exec(escapeshellarg($bin) . ' -c "import fontTools, brotli; print(1)" 2>/dev/null');
            if (trim((string)$out) === '1') {
                self::$python = $bin;
                return $bin;
            }
        }
        self::$python = '';
        return '';
    }

    /** python betigini calistirir ve stdout JSON'unu dondurur (hata -> null). */
    private static function runJson(string $python, string $script, array $args): ?array
    {
        $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script);
        foreach ($args as $a) $cmd .= ' ' . escapeshellarg($a);
        $out = shell_exec($cmd . ' 2>/dev/null');
        if (!is_string($out) || trim($out) === '') return null;
        $data = json_decode($out, true);
        return is_array($data) ? $data : null;
    }
}
