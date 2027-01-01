<?php
/**
 * SitemapService - sitemap girdileri icin gorsel (image sitemap) yardimcilari.
 *
 * Google Image sitemap eki: <url> icinde <image:image><image:loc>...
 * Gorseller iki kaynaktan gelir:
 *   1) One cikan gorsel: cover_image (ve farkliysa og_image)
 *   2) Galeri gorselleri: govdedeki <img> etiketlerinden yalnizca galeri
 *      konvansiyonuna uyanlar (src yolunda /galeri/ veya /gallery/ gecen ya da
 *      galeri/gallery class'li kapsayici icindeki gorseller). Boylece tema
 *      logosu/ikonlari sitemap'e dolmaz (belge sablonlu sayfalarda govde tum
 *      sayfa iskeletini tasiyabildigi icin bu ayrim sart).
 *
 * Kurallar: mutlak https URL uretilir; data:/.. /http kabul edilmez; SVG ve
 * ikon uzantilari atlanir; URL basina gordugu tekillestirilir ve 100 gorselle
 * sinirlanir.
 */
declare(strict_types=1);

class SitemapService
{
    public const MAX_IMAGES_PER_URL = 100;

    /** Yerel yol veya https URL'yi mutlak gorsel adresine cevirir; gecersizse ''. */
    public static function imageUrl(string $src, string $domain): string
    {
        $src = trim(str_replace('\\', '/', $src));
        if ($src === '' || str_starts_with(strtolower($src), 'data:')) return '';
        if (str_contains($src, '..')) return '';
        $src = (string)preg_replace('/[?#].*$/', '', $src);
        $domain = rtrim($domain, '/');
        if (preg_match('#^https?://#i', $src)) {
            if (!preg_match('#^https://#i', $src)) return '';
            return $src;
        }
        if (str_starts_with($src, '//')) return '';
        if ($domain === '') return '';
        return $domain . '/' . ltrim($src, '/');
    }

    /** Gorsel uzantisi image sitemap'e uygun mu (ikon/svg haric). */
    public static function isImagePath(string $url): bool
    {
        return (bool)preg_match('/\.(?:jpe?g|png|webp|gif|avif)$/i', (string)preg_replace('/[?#].*$/', '', $url));
    }

    /**
     * Govdedeki galeri gorsellerini cikarir.
     * @return list<array{loc:string,title:string,caption:string}>
     */
    public static function imagesFromHtml(string $html, string $domain, string $fallbackTitle = ''): array
    {
        if ($html === '' || stripos($html, '<img') === false) return [];
        $out = [];
        $seen = [];
        $add = static function (string $src, string $alt) use (&$out, &$seen, $domain, $fallbackTitle): void {
            $loc = self::imageUrl($src, $domain);
            if ($loc === '' || !self::isImagePath($loc)) return;
            if (isset($seen[$loc])) return;
            $seen[$loc] = true;
            $alt = trim(html_entity_decode($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $out[] = [
                'loc' => $loc,
                'title' => $alt !== '' ? $alt : $fallbackTitle,
                'caption' => $alt,
            ];
        };

        // 1) Galeri konvansiyonlu src (yolunda /galeri/ veya /gallery/).
        if (preg_match_all('#<img\b[^>]*>#i', $html, $imgs)) {
            foreach ($imgs[0] as $tag) {
                $src = self::attr($tag, 'src');
                if ($src === '') continue;
                $path = (string)preg_replace('/[?#].*$/', '', $src);
                if (preg_match('#/(galeri|gallery)/#i', '/' . ltrim($path, '/'))) {
                    $add($src, self::attr($tag, 'alt'));
                }
            }
        }

        // 2) Galeri/gallery class'li kapsayici icindeki gorseller.
        if (preg_match_all('#<(?:div|section|ul|figure)\b[^>]*class=["\'][^"\']*(?:galeri|gallery)[^"\']*["\'][^>]*>(.*?)</(?:div|section|ul|figure)>#is', $html, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match_all('#<img\b[^>]*>#i', $block, $imgs)) continue;
                foreach ($imgs[0] as $tag) {
                    $src = self::attr($tag, 'src');
                    if ($src !== '') $add($src, self::attr($tag, 'alt'));
                }
            }
        }
        return $out;
    }

    /**
     * Bir sayfa/yazi satirinin sitemap gorselleri: kapak (ve farkliysa og)
     * once, ardindan govdedeki galeri gorselleri; tekil, MAX_IMAGES_PER_URL
     * ile sinirli.
     *
     * @param array<string,mixed> $row pages/posts satiri (cover_image, cover_alt, og_image, body, title)
     * @return list<array{loc:string,title:string,caption:string}>
     */
    public static function imagesForItem(array $row, string $domain): array
    {
        $title = trim((string)($row['title'] ?? ''));
        $out = [];
        $seen = [];
        $add = static function (string $src, string $titleText, string $caption) use (&$out, &$seen, $domain): void {
            $loc = self::imageUrl($src, $domain);
            if ($loc === '' || !self::isImagePath($loc) || isset($seen[$loc])) return;
            $seen[$loc] = true;
            $out[] = ['loc' => $loc, 'title' => $titleText, 'caption' => $caption];
        };

        $cover = trim((string)($row['cover_image'] ?? ''));
        $coverAlt = trim((string)($row['cover_alt'] ?? ''));
        if ($cover !== '') $add($cover, $coverAlt !== '' ? $coverAlt : $title, $coverAlt);
        $og = trim((string)($row['og_image'] ?? ''));
        if ($og !== '') $add($og, $title, $coverAlt);

        $body = (string)($row['body_html'] ?? $row['body'] ?? '');
        foreach (self::imagesFromHtml($body, $domain, $title) as $img) {
            if (isset($seen[$img['loc']])) continue;
            $seen[$img['loc']] = true;
            $out[] = $img;
            if (count($out) >= self::MAX_IMAGES_PER_URL) break;
        }
        return array_slice($out, 0, self::MAX_IMAGES_PER_URL);
    }

    /**
     * Sitemap <url> govdesi icin image:image bloklari (XML guvenli).
     * @param list<array{loc:string,title:string,caption:string}> $images
     */
    public static function imageXml(array $images): string
    {
        $xml = '';
        foreach ($images as $img) {
            $loc = trim((string)($img['loc'] ?? ''));
            if ($loc === '') continue;
            $xml .= '<image:image><image:loc>' . self::esc($loc) . '</image:loc>';
            $title = trim((string)($img['title'] ?? ''));
            if ($title !== '') $xml .= '<image:title>' . self::esc($title) . '</image:title>';
            $caption = trim((string)($img['caption'] ?? ''));
            if ($caption !== '') $xml .= '<image:caption>' . self::esc($caption) . '</image:caption>';
            $xml .= '</image:image>';
        }
        return $xml;
    }

    private static function attr(string $tag, string $name): string
    {
        if (preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*"([^"]*)"/i', $tag, $m)) return trim($m[1]);
        if (preg_match("/\\b" . preg_quote($name, '/') . "\\s*=\\s*'([^']*)'/i", $tag, $m)) return trim($m[1]);
        return '';
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
