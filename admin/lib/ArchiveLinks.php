<?php
/**
 * ArchiveLinks — yazi ve kategori arsivlerine ic baglanti ekler.
 *
 * Arsiv sayfalari (yazi listesi /notlar, /kategori/<slug>) pages tablosunda
 * yer almaz; InternalLinks yalnizca sayfalari gordugu icin bu arsivler
 * "oksuz" (hicbir sayfadan link almayan) kaliyordu. Bu sinif iki dogal
 * baglanti noktasi ekler:
 *  1. Her yazinin altinda "Kategori: <arsiv> · Tum yazilar" blogu
 *     (kategori arsivine ve yazi listesine gelen link),
 *  2. Arsiv sayfalarinda kategori listesi (arsivler birbirine ve yazi
 *     listesine baglanir).
 * Islem idempotenttir: blok zaten varsa sayfaya dokunulmaz.
 */
declare(strict_types=1);

final class ArchiveLinks
{
    public const TAXONOMY_CLASS = 'hayos-taxonomy';
    public const NAV_CLASS = 'hayos-categories';

    /** Yazinin altindaki kategori + yazi arsivi baglantisi. */
    public static function postTaxonomy(array $post, array $siteData): string
    {
        $cat = trim((string)($post['category'] ?? ''));
        $slug = trim((string)($post['category_slug'] ?? ''));
        $parts = [];
        if ($cat !== '' && $slug !== '') {
            $parts[] = 'Kategori: <a href="/kategori/' . rawurlencode($slug) . '" rel="tag">' . htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') . '</a>';
        }
        $postsPath = trim((string)($siteData['site']['posts_path'] ?? ''));
        if ($postsPath !== '' && $postsPath !== '/') {
            $parts[] = '<a href="' . htmlspecialchars($postsPath, ENT_QUOTES, 'UTF-8') . '">Tüm yazılar</a>';
        }
        if ($parts === []) return '';
        return '<div class="' . self::TAXONOMY_CLASS . '" style="margin:0 0 10px;font-size:13px;opacity:.85">' . implode(' · ', $parts) . '</div>';
    }

    /** Arsiv sayfalarindaki kategori gezinmesi (yazi listesine de link verir). */
    public static function categoriesNav(array $siteData, string $currentSlug = ''): string
    {
        $items = [];
        foreach ((array)($siteData['category_pages'] ?? []) as $c) {
            $slug = trim((string)($c['slug'] ?? ''));
            $name = trim((string)($c['name'] ?? ''));
            if ($slug === '' || $name === '') continue;
            $label = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $items[] = $slug === $currentSlug
                ? '<span aria-current="page">' . $label . '</span>'
                : '<a href="/kategori/' . rawurlencode($slug) . '">' . $label . '</a>';
        }
        $postsPath = trim((string)($siteData['site']['posts_path'] ?? ''));
        if ($postsPath !== '' && $postsPath !== '/') {
            $items[] = '<a href="' . htmlspecialchars($postsPath, ENT_QUOTES, 'UTF-8') . '">Tüm yazılar</a>';
        }
        if ($items === []) return '';
        return '<nav class="' . self::NAV_CLASS . '" aria-label="Kategoriler" style="margin:16px 0;font-size:14px">' . implode(' · ', $items) . '</nav>';
    }

    /**
     * Arsiv aciklamasini gorunur paragraflara cevirir (kategori descr ya da
     * posts_page_description). Bos metin -> ''.
     */
    public static function introBlock(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') return '';
        $out = '';
        foreach (preg_split('/\n{2,}/', $text) ?: [$text] as $p) {
            $p = trim((string)preg_replace('/\s+/u', ' ', $p));
            if ($p === '') continue;
            $out .= '<p style="margin:0 0 12px">' . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        if ($out === '') return '';
        return '<div class="hayos-archive-intro" style="max-width:920px;margin:18px 0;font-size:16px;line-height:1.75;color:#333">' . $out . '</div>';
    }

    /** Arsiv aciklamasini listenin ustune koyar (hero'dan sonra; yoksa footer oncesi). */
    public static function insertIntro(string $html, string $text): string
    {
        $block = self::introBlock($text);
        if ($block === '' || str_contains($html, 'class="hayos-archive-intro"')) return $html;
        $count = 0;
        $new = (string)preg_replace('/(<div class="hayos-archive-hero"[^>]*>.*?<\/div>)/is', '$1' . $block, $html, 1, $count);
        if ($count > 0) return $new;
        return self::insert($html, $block, 'hayos-archive-intro');
    }

    /**
     * Blogu sayfaya yerlestirir. $afterArticle true ise ilk <article> acilis
     * etiketinden hemen sonra (yazi govdesi); degilse ilk <footer> oncesine
     * (yoksa </body> oncesine) eklenir.
     */
    public static function insert(string $html, string $block, string $guardClass, bool $afterArticle = false): string
    {
        if ($block === '' || str_contains($html, 'class="' . $guardClass . '"')) return $html;
        if ($afterArticle && preg_match('/<article\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = (int)$m[0][1] + strlen((string)$m[0][0]);
            return substr($html, 0, $pos) . $block . substr($html, $pos);
        }
        if (preg_match('/<footer\b/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = (int)$m[0][1];
            return substr($html, 0, $pos) . $block . substr($html, $pos);
        }
        if (str_contains($html, '</body>')) return str_replace('</body>', $block . '</body>', $html);
        return $html;
    }
}
