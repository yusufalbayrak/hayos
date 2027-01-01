<?php
declare(strict_types=1);

/**
 * Yazı arşivi (posts.html) URL'sinin tek kaynağı.
 *
 * Öncelik: settings.posts_page_slug > settings.posts_page_title'dan türetilen
 * slug > varsayılan `notlar`. Çıktı dosyası `<slug>.html`, sayfalama
 * `<slug>-2.html` biçimindedir. Yayıncı, ayar kaydı ve yönlendirme üretimi
 * aynı hesabı buradan okur; kural iki yerde ayrışmaz.
 */
final class PostsArchive
{
    public const DEFAULT_SLUG = 'notlar';

    public static function slug(string $slug, string $title = ''): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            $title = trim($title);
            $slug = $title !== '' ? (string)\MiniCms\Support\Str::slugify($title) : '';
        }
        if ($slug === '' || self::reserved($slug) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return self::DEFAULT_SLUG;
        }
        return $slug;
    }

    public static function file(string $slug, string $title = ''): string
    {
        return self::slug($slug, $title) . '.html';
    }

    public static function reserved(string $slug): bool
    {
        return in_array($slug, ['index', '404', 'kategori', 'article', 'sitemap', 'robots', 'rss'], true)
            || str_starts_with($slug, 'article-');
    }

    /**
     * Eski ve yeni arşiv slug'ı için 301 çiftleri (taban + sayfalı yollar).
     *
     * @return list<array{from:string,to:string}>
     */
    public static function redirectPairs(string $oldSlug, string $newSlug, int $pageCount = 0): array
    {
        $oldSlug = self::slug($oldSlug);
        $newSlug = self::slug($newSlug);
        if ($oldSlug === $newSlug) return [];
        $pairs = [['from' => '/' . $oldSlug, 'to' => '/' . $newSlug]];
        for ($n = 2; $n <= $pageCount; $n++) {
            $pairs[] = ['from' => '/' . $oldSlug . '-' . $n, 'to' => '/' . $newSlug . '-' . $n];
        }
        return $pairs;
    }
}
