<?php
/**
 * IndexPolicy - hangi sayfa arama motoruna kapali (noindex) olmali?
 *
 * Iki kural:
 *  1. Yardimci (utility) sayfalar: sepet, odeme, hesap, istek listesi,
 *     teklif, giris/kayit, arama, 404 kopyalari. Arama sonucunda ise yaramaz
 *     (form/tekrarlayan ince icerik), bu yuzden noindex + sitemap disi.
 *  2. Ince kategori arsivleri: MIN_ARCHIVE_POSTS'tan az yazisi olan arsiv
 *     sayfasi yalniz birkac kart gosterir; ince icerik uretir, noindex.
 *
 * Kural slug/baslik uzerinden calisir (DB semasi gerekmez); yayin, sitemap,
 * SEO kapisi (noindexAllowedFiles) ve SEO denetimi AYNI fonksiyonlari
 * kullanir; boylece kapi "beklenmeyen noindex" diye hata vermez.
 */
declare(strict_types=1);

final class IndexPolicy
{
    /** Arama sonucunda yeri olmayan yardimci sayfa slug'lari (TR + EN). */
    public const UTILITY_SLUGS = [
        'sepet', 'sepetim', 'cart', 'odeme', 'odeme-bilgileri', 'checkout', 'payment', 'tahsilat',
        'hesabim', 'hesap', 'account', 'uyelik', 'giris', 'login', 'kayit', 'register',
        'istek-listesi', 'istek-listem', 'wishlist', 'favoriler', 'favorilerim',
        'teklif-al', 'teklif', 'quote', 'arama', 'search', 'sayfa-bulunamadi',
    ];

    public const MIN_ARCHIVE_POSTS = 2;

    /** Yardimci sayfa slug'i mi (sepet, odeme, 404-hata-sayfasi, blog/arama ...)? */
    public static function isUtilitySlug(string $slug): bool
    {
        $s = self::fold(trim($slug));
        if ($s === '') return false;
        if (preg_match('/(^|\/)404(-|$|\/)|(^|-)404$/', $s)) return true;
        foreach (explode('/', $s) as $seg) {
            if (in_array($seg, self::UTILITY_SLUGS, true)) return true;
        }
        return false;
    }

    /**
     * Sayfa otomatik noindex almali mi? (collectSiteData $pg: slug, title, purpose, no_index)
     * @param array<string,mixed> $pg
     */
    public static function autoNoindexPage(array $pg): bool
    {
        if (!empty($pg['no_index'])) return true;                       // DB'de isaretli
        if ((string)($pg['purpose'] ?? '') === 'checkout') return true; // odeme sayfasi
        if (self::isUtilitySlug((string)($pg['slug'] ?? ''))) return true;
        $title = self::fold((string)($pg['title'] ?? ''));
        if ($title !== '' && preg_match('/(^|\b)404(\b|$)/', $title)) return true;
        return false;
    }

    /** Kategori arsivi ince mi? (yazi sayisi < MIN_ARCHIVE_POSTS) */
    public static function isThinArchive(int $postsCount): bool
    {
        return $postsCount < self::MIN_ARCHIVE_POSTS;
    }

    /** Turkce karakterleri ascii'ye indirger (slug/baslik karsilastirmasi icin). */
    private static function fold(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        return strtr($s, [
            'ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c',
            'â' => 'a', 'î' => 'i', 'û' => 'u', 'İ' => 'i',
        ]);
    }
}
