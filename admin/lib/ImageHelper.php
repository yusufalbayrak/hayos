<?php
/**
 * ImageHelper - responsive gorsel (srcset) ve <img> etiket yardimcilari.
 *
 * Medya hatti 600/900/1200 WebP varyantlari uretir (MediaService) ve tema
 * gorselleri zaten `x-1200.webp` + `x-600.webp` / `x-900.webp` adlandirmasiyla
 * gelebilir. Bu sinif iki bicimi de ayni mantikla cozer:
 *   - stemPath('assets/img/x-1200.webp')  -> 'assets/img/x'
 *   - variantPath('uploads/foto-abc.webp', 600) -> 'uploads/foto-abc-600.webp'
 *   - srcset(...) var olan varyantlardan w-descriptor'lu liste kurar.
 *   - addAttr(...) template'in yazmadigi width/height/srcset/loading
 *     ozniteliklerini guvenli bicimde ekler (CLS 0 + lazy).
 */
declare(strict_types=1);

class ImageHelper
{
    /** @var list<int> */
    public const WIDTHS = [600, 900, 1200];

    /** Yolun uzantisini ve varsa sondaki -<sayi> genislik ekini atar. */
    public static function stemPath(string $path): string
    {
        $path = (string)preg_replace('/[?#].*$/', '', trim($path));
        $stem = (string)preg_replace('/\.[A-Za-z0-9]+$/', '', $path);
        return (string)preg_replace('/-\d+$/', '', $stem);
    }

    /** Verilen genislik icin WebP varyant yolunu uretir. */
    public static function variantPath(string $path, int $width): string
    {
        return self::stemPath($path) . '-' . $width . '.webp';
    }

    /**
     * Var olan varyantlardan srcset kurar.
     *
     * @param callable(string):?int $resolve aday yol -> dosya varsa genislik(px), yoksa null
     * @param list<int> $widths
     * @return string '' (tek aday) ya da "yol 600w, yol 900w, ..."
     */
    public static function srcset(string $mainPath, int $mainWidth, callable $resolve, array $widths = self::WIDTHS): string
    {
        $mainPath = trim($mainPath);
        if ($mainPath === '') return '';
        $cands = [];
        // Ana ad "-1" gibi sayiyla bitebilir (or. 'basaksehir-toz-boyaci-1.webp'):
        // varyantlari o zaman '...-boyaci-1-480.webp' olur. Iki aday bicimini
        // de dene; hangisi cozulurse o kullanilir (resolve null dondurur).
        $noQ = (string)preg_replace('/[?#].*$/', '', trim($mainPath));
        $ext = (string)pathinfo($noQ, PATHINFO_EXTENSION);
        $fullStem = (string)preg_replace('/\.[A-Za-z0-9]+$/', '', $noQ);
        $fullStemHasNum = $ext !== '' && preg_match('/-\d+$/', $fullStem) === 1;
        foreach ($widths as $w) {
            // Once TAM kokun varyanti denenir ("foto-1" -> "foto-1-480.webp").
            // Eski sira once kisaltilmis koku denedigi icin "foto-1.webp"nin
            // srcset'i baska bir gorselin varyantina ("foto-480.webp") baglaniyordu.
            $variants = [];
            if ($fullStemHasNum) $variants[] = $fullStem . '-' . $w . '.webp';
            $variants[] = self::variantPath($mainPath, $w);
            foreach ($variants as $vp) {
                if ($vp === $mainPath) continue;
                $vw = $resolve($vp);
                if ($vw === null) continue;
                $effW = $vw > 0 ? $vw : $w;
                $cands[$effW] = $vp . ' ' . $effW . 'w';
                break;
            }
        }
        if ($mainWidth > 0 && !isset($cands[$mainWidth])) {
            $cands[$mainWidth] = $mainPath . ' ' . $mainWidth . 'w';
        }
        if (count($cands) < 2) return '';
        ksort($cands);
        return implode(', ', $cands);
    }

    /**
     * Ayni klasordeki dosya adlarindan ana gorselin varyant genisliklerini
     * bulur: 'foto-1200.webp' + ['foto-480.webp','foto-720.webp'] -> [480, 720].
     * Tema gorselleri farkli genislik adlandirmasi kullanabilir (480/720 gibi);
     * bu sayede srcset yalniz sabit 600/900/1200 ile sinirli kalmaz.
     *
     * @param list<string> $fileNames klasordeki dosya adlari
     * @return list<int> artan genislikler
     */
    public static function widthsFromNames(string $mainPath, array $fileNames): array
    {
        $base = basename((string)preg_replace('/[?#].*$/', '', trim($mainPath)));
        $fullStem = (string)preg_replace('/\.[A-Za-z0-9]+$/', '', $base);
        // Iki kok adayini da dene: tam kok ("foto-1" -> "foto-1-480.webp") ve
        // rakam son eki atilmis kok ("foto-800" -> "foto-480.webp"). Boylece
        // adi "-1" gibi sayiyla biten ana gorseller ile varyantin kendisi
        // src olarak verilmis gorseller ayni kuralla eslesir.
        $stems = [$fullStem];
        // Yalniz sondaki sayi gercek bir genislik gibi gorunuyorsa (>=100) kok
        // sayilir: 'hakkimizda-sub-800' -> 'hakkimizda-sub'; 'foto-1' ise
        // ana adin parcasi olabilir, kok atilmaz.
        if (preg_match('/-(\d+)$/', $fullStem, $sm) && (int)$sm[1] >= 100 && (int)$sm[1] <= 4000) {
            $stripped = substr($fullStem, 0, -strlen($sm[0]));
            if ($stripped !== '') $stems[] = $stripped;
        }
        $out = [];
        foreach ($stems as $stem) {
            if ($stem === '') continue;
            foreach ($fileNames as $n) {
                $n = basename((string)$n);
                if (!preg_match('/^' . preg_quote($stem, '/') . '-(\d+)\.(?:webp|jpe?g|png)$/i', $n, $m)) continue;
                $w = (int)$m[1];
                if ($w >= 100 && $w <= 4000) $out[$w] = true;
            }
        }
        $keys = array_keys($out);
        sort($keys);
        return $keys;
    }

    /** Etikette oznitelik degerini okur (bos = yok). */
    public static function attr(string $tag, string $name): string
    {
        if (preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*"([^"]*)"/i', $tag, $m)) return trim($m[1]);
        if (preg_match("/\\b" . preg_quote($name, '/') . "\\s*=\\s*'([^']*)'/i", $tag, $m)) return trim($m[1]);
        return '';
    }

    /**
     * Goreli yolu taban dizine gore sadelestirir ('../' cozulur, release disina
     * cikan yollar bos doner). Ornek: ('kategori/', '../assets/x.webp') -> 'assets/x.webp'.
     */
    public static function normalizeRelative(string $baseDir, string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $baseDir = trim(str_replace('\\', '/', $baseDir), '/');
        $combined = ($baseDir === '' ? '' : $baseDir . '/') . ltrim($path, '/');
        $parts = [];
        foreach (explode('/', $combined) as $seg) {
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

    /** Etikette oznitelik var mi? */
    public static function hasAttr(string $tag, string $name): bool
    {
        return (bool)preg_match('/\b' . preg_quote($name, '/') . '\s*=/i', $tag);
    }

    /**
     * Etikete verilmeyen oznitelikleri ekler; var olanlara dokunmaz.
     * @param array<string,string> $attrs
     */
    public static function addAttr(string $tag, array $attrs): string
    {
        $add = '';
        foreach ($attrs as $name => $value) {
            // Bos deger artik eklenir: alt="" (dekoratif gorsel) gecerli bir
            // HTML sozdizimidir; cagiran istemedigi alani diziye hic koymaz.
            if (self::hasAttr($tag, $name)) continue;
            $add .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }
        if ($add === '') return $tag;
        if (preg_match('/\s*\/>\s*$/', $tag)) {
            return (string)preg_replace('/\s*\/>\s*$/', $add . ' />', $tag, 1);
        }
        return (string)preg_replace('/\s*>\s*$/', $add . '>', $tag, 1);
    }

    /**
     * Etikete eklenecek alt/aria-hidden oznitelikleri:
     *  - alt yok + sus/arsa gorseli  -> alt="" + aria-hidden="true"
     *  - alt yok + icerik gorseli     -> alt (title/dosya adi/sayfa basligi)
     *  - alt="" + aria-hidden yok     -> aria-hidden="true"
     * @return array<string,string>
     */
    public static function altAttrs(string $tag, string $src, string $pageHint = ''): array
    {
        if (!self::hasAttr($tag, 'alt')) {
            if (self::looksDecorative($tag, $src)) {
                $a = ['alt' => ''];
                if (!self::hasAttr($tag, 'aria-hidden')) $a['aria-hidden'] = 'true';
                return $a;
            }
            $alt = self::suggestAlt($tag, $src, $pageHint);
            return $alt !== '' ? ['alt' => $alt] : [];
        }
        if (trim(self::attr($tag, 'alt')) === '' && !self::hasAttr($tag, 'aria-hidden')) {
            return ['aria-hidden' => 'true'];
        }
        return [];
    }

    /**
     * Gorsel sus/arsa parcasi mi (slider katmani, desen, ok, arka plan)?
     * Boyle resimlere anlamli alt metin uydurmak yerine alt="" + aria-hidden
     * verilir; arama motoru ve ekran okuyucu bunlari atlar.
     */
    public static function looksDecorative(string $tag, string $src): bool
    {
        if (strtolower(self::attr($tag, 'aria-hidden')) === 'true') return true;
        $base = strtolower(pathinfo((string)preg_replace('/[?#].*$/', '', $src), PATHINFO_FILENAME));
        if ($base !== '' && preg_match('/(^|[-_])(poly|polygon|shape|blob|wave|pattern|bg|background|arrow|divider|overlay|texture|decor|sparkle|dots?)([-_]|$)/', $base)) {
            return true;
        }
        $cls = strtolower(self::attr($tag, 'class'));
        if ($cls !== '' && preg_match('/(^|\s)(rs-layer|rs-lazyload|tp-rs-img|swiper-slide|slide-bg|slick|owl-|carousel|backdrop|bg-|background|pattern|overlay)/', $cls)) {
            return true;
        }
        return false;
    }

    /**
     * Alt metni eksik icerik gorseli icin oneri: once title ozniteligi, sonra
     * dosya adindan anlamli kelimeler ("website-design.jpg" -> "Website design"),
     * o da yoksa sayfa basligi (h1/title) kullanilir.
     */
    public static function suggestAlt(string $tag, string $src, string $pageHint = ''): string
    {
        $title = self::attr($tag, 'title');
        if ($title !== '') return self::cleanAlt($title);

        $base = (string)pathinfo((string)preg_replace('/[?#].*$/', '', $src), PATHINFO_FILENAME);
        $base = (string)preg_replace('/[-_](?:\d{2,4}x\d{2,4}|\d{2,4}w|scaled|copy)$/i', '', $base);
        $base = trim((string)preg_replace('/\s+/u', ' ', str_replace(['-', '_'], ' ', $base)));
        $generic = ['img', 'image', 'photo', 'foto', 'resim', 'pic', 'dsc', 'screenshot', 'unknown', 'default', 'file', 'gorsel'];
        $words = [];
        foreach (explode(' ', $base) as $w) {
            $w = trim($w);
            if (mb_strlen($w) < 2 || preg_match('/^\d+$/', $w) || in_array(mb_strtolower($w), $generic, true)) continue;
            $words[] = $w;
        }
        $guess = trim(implode(' ', $words));
        if (mb_strlen($guess) >= 8) return self::cleanAlt(mb_strtoupper(mb_substr($guess, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($guess, 1, null, 'UTF-8'));

        return self::cleanAlt($pageHint);
    }

    /** Alt metni tek satira indirir, tirnak/aciklama kacar, 120 karakterde keser. */
    public static function cleanAlt(string $s): string
    {
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = trim((string)preg_replace('/\s+/u', ' ', $s));
        if (mb_strlen($s) > 120) {
            $cut = mb_substr($s, 0, 120, 'UTF-8');
            $sp = mb_strrpos($cut, ' ', 0, 'UTF-8');
            $s = $sp !== false && $sp > 60 ? mb_substr($cut, 0, $sp, 'UTF-8') : $cut;
            $s = rtrim($s, " ,.;:-");
        }
        return $s;
    }
}
