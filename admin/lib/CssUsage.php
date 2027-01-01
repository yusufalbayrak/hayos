<?php
/**
 * CssUsage - yayindaki HTML belgelerine karsi CSS secici eslestirmesi.
 *
 * Amac: CssPipeline::pruneUnused() icin "bu kural yayinda bir yerde karsilik
 * buluyor mu?" sorusunu DOM uzerinde cevaplamak. Token (sinif adi geciyor mu)
 * filtresi tek basina yetmez: `.single-portfolio .entry-title` gibi kurallar
 * `entry-title` sayfada var diye tutulur, oysa o kombinasyon hicbir elemanda
 * yoktur. Burada secici XPath'e cevrilip gercekten eslesen dugum aranir.
 *
 * Davranis sozlesmesi:
 *  - Cevrilemeyen secici (kacisli ad, :is/:where/:has, :nth-of-type, ...)
 *    icin matches() null doner -> cagiran taraf kurali TUTAR.
 *  - JS metninde gecen sinif adlari (runtime'da eklenen class'lar) tutulur.
 *  - @media/@supports icine girilir; ic kurallarin hepsi duserse blok da duser.
 *  - @font-face, @keyframes gibi bloklar oldugu gibi korunur.
 */
declare(strict_types=1);

final class CssUsage
{
    /** Dinamik pseudo-siniflar: elementte bulunmalari beklenmez, predicate uretilmez. */
    private const DYNAMIC_PSEUDO = [
        'hover', 'focus', 'active', 'visited', 'link', 'any-link', 'checked', 'disabled',
        'enabled', 'target', 'focus-within', 'focus-visible', 'placeholder-shown', 'valid',
        'invalid', 'required', 'optional', 'read-only', 'read-write', 'indeterminate',
        'default', 'autofill', 'open', 'user-invalid', 'user-valid', 'in-range', 'out-of-range',
    ];

    /** Pseudo-element adlari (tek veya cift iki nokta ile): predicate uretmez. */
    private const PSEUDO_ELEMENT = [
        'before', 'after', 'first-line', 'first-letter', 'placeholder', 'selection', 'marker',
        'backdrop', 'file-selector-button', 'cue', 'part',
    ];

    /** @var array<int,array{xp:DOMXPath,classes:array<string,int>,ids:array<string,int>}> */
    private array $docs = [];

    /** @var array<string,bool> JS/script metinlerinde gecen kelimeler */
    private array $jsTokens = [];

    /** @var array<string,bool> secici -> sonuc onbellegi */
    private array $cache = [];

    /** @var array<string,array|null> secici -> ayristirilmis hali */
    private array $parsed = [];

    /** @var array<int,int> istatistik: harness testleri icin */
    private int $xpathQueries = 0;

    /**
     * @param array<int,string> $htmlDocs yayindaki HTML belgeleri
     * @param string $jsCorpus yayindaki JS dosyalarinin birlesik metni
     */
    public function __construct(array $htmlDocs, string $jsCorpus = '')
    {
        foreach ($htmlDocs as $html) {
            $this->addDocument((string)$html);
        }
        $this->addJsCorpus($jsCorpus);
    }

    /** @return array<int,string> HTML icindeki <script> govdeleri */
    public static function scriptTextOf(string $html): string
    {
        if (stripos($html, '<script') === false) return '';
        if (!preg_match_all('#<script\b[^>]*>(.*?)</script>#is', $html, $m)) return '';
        return implode("\n", $m[1]);
    }

    /** @return array<int,string> metindeki kelimeler */
    public static function wordsOf(string $text): array
    {
        if ($text === '') return [];
        if (!preg_match_all('/[A-Za-z_][A-Za-z0-9_-]{1,60}/', $text, $m)) return [];
        return array_values(array_unique($m[0]));
    }

    /**
     * JS metninden yalnizca "sinif gibi" gorunen adlari cikarir: classList /
     * className / addClass cagrilari ve '.sinif' / '#id' secici dizeleri.
     * Tum kelimeleri almak (minified tema JS'inde her degisken) yuzlerce
     * alakasiz WP sinifini canli tutuyor ve budamayi bosa cikariyor.
     * @return array<int,string>
     */
    public static function jsClassTokens(string $js): array
    {
        if ($js === '') return [];
        $toks = [];
        $pat = '/(?:classList\s*\.\s*(?:add|remove|toggle)|\.className\s*=\s*|setAttribute\s*\(\s*[\'"]class[\'"]\s*,|addClass\s*\(|removeClass\s*\(|toggleClass\s*\()\s*[=(]?\s*[\'"]([^\'"\\\\]{1,200})[\'"]/i';
        if (preg_match_all($pat, $js, $m)) {
            foreach ($m[1] as $v) {
                foreach (preg_split('/\s+/', trim($v)) ?: [] as $w) {
                    if ($w !== '' && preg_match('/^[A-Za-z_-][A-Za-z0-9_-]*$/', $w)) $toks[$w] = true;
                }
            }
        }
        // '.sinif' / '#id' secici dizeleri (querySelector, closest, toggleClass).
        if (preg_match_all('/[\'"]([.#][A-Za-z][A-Za-z0-9_-]{1,60})[\'"]/', $js, $m2)) {
            foreach ($m2[1] as $sel) $toks[substr($sel, 1)] = true;
        }
        return array_keys($toks);
    }

    /** Belge ekle (yayincilikta her HTML icin bir kez cagrilir). */
    public function addDocument(string $html): void
    {
        if (trim($html) === '') return;
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok) return;
        $classes = [];
        $ids = [];
        foreach ($doc->getElementsByTagName('*') as $el) {
            $cls = $el->getAttribute('class');
            if ($cls !== '') {
                foreach (preg_split('/\s+/', trim($cls)) ?: [] as $c) {
                    if ($c !== '') $classes[$c] = ($classes[$c] ?? 0) + 1;
                }
            }
            $id = $el->getAttribute('id');
            if ($id !== '') $ids[trim($id)] = 1;
        }
        $this->docs[] = ['xp' => new DOMXPath($doc), 'classes' => $classes, 'ids' => $ids];
        // Sayfa icindeki inline script de runtime sinifi uretebilir.
        $this->addJsCorpus(self::scriptTextOf($html));
    }

    /** JS metnindeki sinif adlarini (classList/className/secici dizeleri) dinamik sinif kaynagi olarak ekle. */
    public function addJsCorpus(string $js): void
    {
        foreach (self::jsClassTokens($js) as $w) $this->jsTokens[$w] = true;
    }

    public function documentCount(): int
    {
        return count($this->docs);
    }

    public function xpathQueryCount(): int
    {
        return $this->xpathQueries;
    }

    /** JS/script metninde geciyor mu (runtime sinifi / animasyon adi)? */
    public function isDynamic(string $token): bool
    {
        return isset($this->jsTokens[$token]);
    }

    /**
     * Tek secici (virgulsuz) icin: true = eslesiyor, false = hicbir yerde yok,
     * null = karar verilemedi (cagiran kurali tutar).
     *
     * JS'te gecen sinif/id (runtime'da eklenen 'active', 'open' ...) kurali
     * korumak icin yeterli DEGILDIR: `.vc_btn3.active` gibi sayfada hic
     * bulunmayan bir sinifin yanina 'active' eklenmis olmasi kurali canli
     * tutuyordu. Dogrusu: JS sinyalini ancak secicinin geri kalani DOM'da
     * eslesiyorsa kabul et (gevsek eslestirme).
     */
    public function matches(string $selector): ?bool
    {
        $selector = trim($selector);
        if ($selector === '') return null;
        if (array_key_exists($selector, $this->cache)) return $this->cache[$selector];

        $parsed = $this->parsed($selector);
        if ($parsed === null) {
            return $this->cache[$selector] = null; // cevrilemedi -> tut
        }
        if ($this->matchCompiled($parsed)) {
            return $this->cache[$selector] = true;
        }
        // DOM'da birebir yok: JS'te gecen sinif/id varsa gevsek halini dene.
        $dynamicTokens = [];
        foreach ($parsed['tokens'] as $tok) {
            if (isset($this->jsTokens[$tok])) $dynamicTokens[] = $tok;
        }
        if ($dynamicTokens === []) return $this->cache[$selector] = false;

        $relaxed = $this->parsed($selector, true);
        if ($relaxed === null) return $this->cache[$selector] = true; // gevsek hal cevrilemedi -> tut
        if (!empty($relaxed['wildcard'])) return $this->cache[$selector] = true;
        return $this->cache[$selector] = $this->matchCompiled($relaxed);
    }

    /** Derlenmis seciciyi belgelerde arar (sinif/id on elemesi + XPath). */
    private function matchCompiled(array $parsed): bool
    {
        $needClasses = $parsed['classes'];
        $needIds = $parsed['ids'];
        $xpath = $parsed['xpath'];
        foreach ($this->docs as $doc) {
            // Ucuz on eleme: secicideki TUM sinif/id belgede olmali.
            $skip = false;
            foreach ($needClasses as $c) {
                if (!isset($doc['classes'][$c])) { $skip = true; break; }
            }
            if (!$skip) {
                foreach ($needIds as $id) {
                    if (!isset($doc['ids'][$id])) { $skip = true; break; }
                }
            }
            if ($skip) continue;
            $this->xpathQueries++;
            $res = @$doc['xp']->query($xpath);
            if ($res !== false && $res->length > 0) return true;
        }
        return false;
    }

    // ---------------------------------------------------------------- ayristirma

    /**
     * @return array{tokens:array<int,string>,classes:array<int,string>,ids:array<int,string>,xpath:string,wildcard:bool}|null
     */
    private function parsed(string $selector, bool $relaxed = false): ?array
    {
        $key = $relaxed ? "R\0" . $selector : $selector;
        if (array_key_exists($key, $this->parsed)) return $this->parsed[$key];
        $r = self::compile($selector, $relaxed ? $this->jsTokens : []);
        $this->parsed[$key] = $r;
        return $r;
    }

    /**
     * Seciciyi XPath'e cevirir. Basarisizsa null (kural tutulur).
     * $skip verilirse o sinif/id'ler predicate uretmez (JS'te gecen dinamik
     * siniflar icin gevsek eslestirme).
     * @param array<string,bool> $skip
     * @return array{tokens:array<int,string>,classes:array<int,string>,ids:array<int,string>,xpath:string,wildcard:bool}|null
     */
    public static function compile(string $selector, array $skip = []): ?array
    {
        $selector = trim($selector);
        if ($selector === '') return null;
        if (str_contains($selector, '\\')) return null;   // kacisli ad: guvenli tarafta kal
        if (preg_match('/\|\s*\*/', $selector)) return null; // namespace secicileri

        $tokens = self::tokenize($selector);
        if ($tokens === null) return null;

        $classes = [];
        $ids = [];
        $xpath = '';
        $wildcard = true;
        foreach ($tokens as $idx => $tok) {
            $comp = self::compileCompound($tok['comp'], $skip);
            if ($comp === null) return null;
            foreach ($comp['classes'] as $c) $classes[$c] = true;
            foreach ($comp['ids'] as $id) $ids[$id] = true;

            $tag = $comp['tag'];
            $pred = $comp['preds'] === [] ? '' : '[' . implode(' and ', $comp['preds']) . ']';
            $step = ($tag === '*' ? '*' : $tag) . $pred;
            if ($tag !== '*' || $pred !== '') $wildcard = false;
            if ($idx === 0) {
                $xpath = '//' . $step;
                continue;
            }
            switch ($tok['comb']) {
                case ' ':
                    $xpath .= '//' . $step;
                    break;
                case '>':
                    $xpath .= '/' . $step;
                    break;
                case '+':
                    $xpath .= '/following-sibling::*[1]/self::' . $step;
                    break;
                case '~':
                    $xpath .= '/following-sibling::' . $step;
                    break;
                default:
                    return null;
            }
        }
        if ($xpath === '') return null;
        $used = array_merge(array_keys($classes), array_keys($ids));
        return [
            'tokens' => array_values(array_unique($used)),
            'classes' => array_keys($classes),
            'ids' => array_keys($ids),
            'xpath' => $xpath,
            'wildcard' => $wildcard && count($tokens) === 1,
        ];
    }

    /**
     * Seciciyi bilesik parcalara + komsuluk isaretlerine ayirir.
     * @return array<int,array{comb:string,comp:string}>|null
     */
    private static function tokenize(string $sel): ?array
    {
        $out = [];
        $buf = '';
        $depth = 0;
        $q = '';
        $pending = '';
        $n = strlen($sel);
        for ($i = 0; $i < $n; $i++) {
            $ch = $sel[$i];
            if ($q !== '') {
                $buf .= $ch;
                if ($ch === $q) $q = '';
                continue;
            }
            if ($ch === '"' || $ch === "'") { $q = $ch; $buf .= $ch; continue; }
            if ($ch === '(' || $ch === '[') { $depth++; $buf .= $ch; continue; }
            if ($ch === ')' || $ch === ']') { $depth--; if ($depth < 0) return null; $buf .= $ch; continue; }
            if ($depth === 0 && ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r" || $ch === '>' || $ch === '+' || $ch === '~')) {
                if (trim($buf) !== '') {
                    $out[] = ['comb' => $out === [] ? '' : ($pending !== '' ? $pending : ' '), 'comp' => trim($buf)];
                    $buf = '';
                    $pending = '';
                }
                if ($ch !== ' ' && $ch !== "\t" && $ch !== "\n" && $ch !== "\r") {
                    $pending = $ch;
                } elseif ($out !== [] && $pending === '') {
                    $pending = ' ';
                }
                continue;
            }
            $buf .= $ch;
        }
        if ($depth !== 0 || $q !== '') return null;
        if (trim($buf) !== '') {
            $out[] = ['comb' => $out === [] ? '' : ($pending !== '' ? $pending : ' '), 'comp' => trim($buf)];
        }
        return $out === [] ? null : $out;
    }

    /**
     * Bilesik secici (or. `div.card:hover[data-x="1"]`) -> etiket + XPath predicate'leri.
     * @return array{tag:string,preds:array<int,string>,classes:array<int,string>,ids:array<int,string>}|null
     */
    private static function compileCompound(string $comp, array $skip = []): ?array
    {
        $tag = '*';
        $preds = [];
        $classes = [];
        $ids = [];
        $i = 0;
        $n = strlen($comp);
        if (preg_match('/^(\*|[A-Za-z][A-Za-z0-9-]*)/', $comp, $m)) {
            // DOMDocument::loadHTML bu yukleyicide etiket adlarini kucuk harfle tutar.
            $tag = $m[1] === '*' ? '*' : strtolower($m[1]);
            $i = strlen($m[0]);
        }
        while ($i < $n) {
            $ch = $comp[$i];
            if ($ch === '.') {
                if (!preg_match('/^\.([A-Za-z0-9_-]+)/', substr($comp, $i), $m)) return null;
                $cls = $m[1];
                $i += strlen($m[0]);
                if (isset($skip[$cls])) continue;   // gevsek eslestirme: dinamik sinif atlanir
                $classes[] = $cls;
                $preds[] = "contains(concat(' ',normalize-space(@class),' '),' " . $cls . " ')";
            } elseif ($ch === '#') {
                if (!preg_match('/^#([A-Za-z0-9_-]+)/', substr($comp, $i), $m)) return null;
                $i += strlen($m[0]);
                if (isset($skip[$m[1]])) continue;
                $ids[] = $m[1];
                $preds[] = "@id='" . $m[1] . "'";
            } elseif ($ch === '[') {
                $pred = self::compileAttr(substr($comp, $i), $len);
                if ($pred === null) return null;
                $preds[] = $pred;
                $i += $len;
            } elseif ($ch === ':') {
                $pred = self::compilePseudo(substr($comp, $i), $len);
                if ($pred === false) return null;      // cevrilemedi
                if ($pred !== '') $preds[] = $pred;     // '' = elementte aranmaz (dinamik/pseudo-element)
                $i += $len;
            } else {
                return null; // bilinmeyen karakter (or. `|`, `,`)
            }
        }
        return ['tag' => $tag, 'preds' => $preds, 'classes' => $classes, 'ids' => $ids];
    }

    /** [attr=val] -> predicate. $len = tuketilen karakter sayisi. */
    private static function compileAttr(string $s, ?int &$len = null): ?string
    {
        $len = 0;
        if (!preg_match('/^\[\s*([A-Za-z0-9_:-]+)\s*(?:([~^$*|]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\]]*?)))?\s*([isIS])?\s*\]/', $s, $m)) {
            return null;
        }
        $len = strlen($m[0]);
        $attr = $m[1];
        $op = $m[2] ?? '';
        $val = $m[3] ?? '';
        if ($val === '' && isset($m[4]) && $m[4] !== '') $val = $m[4];
        if ($val === '' && isset($m[5]) && $m[5] !== '') $val = trim($m[5]);
        $ci = isset($m[6]) && ($m[6] === 'i' || $m[6] === 'I');
        $a = '@' . $attr;
        $v = $val;
        if ($ci) {
            $up = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $lo = 'abcdefghijklmnopqrstuvwxyz';
            $aExpr = "translate(@$attr,'$up','$lo')";
            $vExpr = "translate('" . str_replace("'", '', strtolower($v)) . "','$up','$lo')";
        } else {
            $aExpr = $a;
            $vExpr = "'" . str_replace("'", '', $v) . "'";
        }
        if ($op === '') return $a;
        if ($op === '=') return $aExpr . '=' . $vExpr;
        if ($op === '~=') return "contains(concat(' ',normalize-space($aExpr),' '),' " . $v . " ')";
        if ($op === '^=') return 'starts-with(' . $aExpr . ',' . $vExpr . ')';
        if ($op === '*=') return 'contains(' . $aExpr . ',' . $vExpr . ')';
        if ($op === '$=') return 'substring(' . $aExpr . ',string-length(' . $aExpr . ')-' . (strlen($v) - 1) . ')=' . $vExpr;
        if ($op === '|=') return '(' . $aExpr . '=' . $vExpr . ' or starts-with(' . $aExpr . ',concat(' . $vExpr . ",'-')))";
        return null;
    }

    /**
     * :pseudo(...) -> predicate ('' = predicate yok, false = cevrilemedi).
     * @return string|false
     */
    private static function compilePseudo(string $s, ?int &$len = null)
    {
        $len = 0;
        if (!preg_match('/^(::?)([A-Za-z-]+)/', $s, $m)) return false;
        $double = $m[1] === '::';
        $name = strtolower($m[2]);
        $consumed = strlen($m[0]);
        $arg = '';
        if (isset($s[$consumed]) && $s[$consumed] === '(') {
            $depth = 0;
            $q = '';
            for ($i = $consumed, $n = strlen($s); $i < $n; $i++) {
                $ch = $s[$i];
                if ($q !== '') { if ($ch === $q) $q = ''; continue; }
                if ($ch === '"' || $ch === "'") { $q = $ch; continue; }
                if ($ch === '(') $depth++;
                elseif ($ch === ')') { $depth--; if ($depth === 0) { $consumed = $i + 1; break; } }
            }
            $arg = trim(substr($s, strlen($m[0]) + 1, max(0, $consumed - strlen($m[0]) - 2)));
        }
        $len = $consumed;

        if ($double) {
            // ::before, ::-webkit-scrollbar-thumb, ::selection ... hepsi predicate uretmez.
            return '';
        }
        if (in_array($name, self::PSEUDO_ELEMENT, true) || str_starts_with($name, '-webkit-') || str_starts_with($name, '-moz-') || str_starts_with($name, '-ms-')) {
            return '';
        }
        if (in_array($name, self::DYNAMIC_PSEUDO, true)) return '';
        switch ($name) {
            case 'first-child':
                return 'not(preceding-sibling::*)';
            case 'last-child':
                return 'not(following-sibling::*)';
            case 'only-child':
                return 'not(preceding-sibling::*) and not(following-sibling::*)';
            case 'root':
                return 'not(parent::*)';
            case 'empty':
                return 'not(node())';
            case 'nth-child':
                return self::nthPredicate($arg);
            case 'not':
                if ($arg === '' || str_contains($arg, ',')) return false;
                $inner = self::compileCompound($arg);
                if ($inner === null || $inner['tag'] !== '*') return false;
                if ($inner['preds'] === []) return false;
                return 'not(' . implode(' and ', $inner['preds']) . ')';
            default:
                return false; // :nth-of-type, :is, :where, :has, :lang, ... -> kurali tut
        }
    }

    /** :nth-child(2) / (odd) / (even) -> predicate; a'li formuller cevrilemez. */
    private static function nthPredicate(string $arg): string|false
    {
        $a = strtolower(trim($arg));
        if ($a === '') return false;
        if ($a === 'odd') return '(count(preceding-sibling::*) mod 2)=0';
        if ($a === 'even') return '(count(preceding-sibling::*) mod 2)=1';
        if (preg_match('/^(\d+)$/', $a, $m)) {
            $k = (int)$m[1];
            if ($k < 1) return false;
            return 'count(preceding-sibling::*)=' . ($k - 1);
        }
        return false;
    }
}
