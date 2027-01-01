<?php
/**
 * SeoTitle — <title> / meta başlık normalizasyonu.
 *
 * SeoAudit ve SeoGate'in ölçtüğü aralık 25-65 karakter (TITLE_MIN/TITLE_MAX).
 * Migrasyon sayfalarında başlık çoğu zaman yalın sayfa adıdır ("İletişim",
 * "Sepet", "SEO Paketleri"); marka eklenmeyince denetim "başlık uzunluğu"
 * uyarısı verir. fit():
 *  1. çok uzun başlığı kelime sınırından keser (marka eki varsa markayı korur),
 *  2. kısa başlığa " - Marka" ekler,
 *  3. hâlâ kısaysa site sloganından (tagline / site açıklaması) kelime ekler.
 * Aralıkta olan başlığa dokunmaz (gereksiz değişiklik yapmaz).
 */
declare(strict_types=1);

final class SeoTitle
{
    public const MIN = 25;
    public const MAX = 65;
    public const SEP = ' - ';

    public static function fit(string $title, string $siteName = '', string $tagline = ''): string
    {
        $title = self::clean($title);
        $brand = self::clean($siteName);
        $tag = self::clean($tagline);
        if ($title === '') $title = $brand;
        if ($title === '') return '';

        $hasBrand = $brand !== '' && mb_stripos($title, $brand) !== false;

        // 1) Uzun başlık: marka eki varsa başlık kısmını kırpıp markayı koru
        if (mb_strlen($title) > self::MAX) {
            $done = false;
            if ($hasBrand) {
                $pos = mb_strripos($title, $brand);
                $head = rtrim((string)preg_replace('/[\s\-–—|:,·]+$/u', '', mb_substr($title, 0, $pos)));
                $budget = self::MAX - mb_strlen($brand) - mb_strlen(self::SEP);
                if ($head !== '' && $budget >= self::MIN) {
                    $title = self::truncate($head, $budget) . self::SEP . $brand;
                    $done = true;
                }
            }
            if (!$done) $title = self::truncate($title, self::MAX);
        }

        // 2) Kısa başlık: marka ekle (sığıyorsa)
        if (mb_strlen($title) < self::MIN && !$hasBrand && $brand !== '') {
            $cand = $title . self::SEP . $brand;
            if (mb_strlen($cand) <= self::MAX) {
                $title = $cand;
                $hasBrand = true;
            }
        }

        // 3) Hâlâ kısa: slogan ekle (ör. "İletişim - Grafin Medya" 23 kalıyorsa)
        if (mb_strlen($title) < self::MIN && $tag !== '') {
            $room = self::MAX - mb_strlen($title) - mb_strlen(' – ');
            if ($room >= 6) {
                $part = self::truncate($tag, $room);
                if ($part !== '') $title .= ' – ' . $part;
            }
        }
        return $title;
    }

    /** Boşlukları sadeleştir, uçlardaki ayırıcıları at. */
    private static function clean(string $s): string
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', $s));
        return trim((string)preg_replace('/[\s\-–—|:,·]+$/u', '', $s));
    }

    /** Kelime sınırından kırp; noktalama artığı bırakma. */
    private static function truncate(string $s, int $max): string
    {
        if ($max <= 0) return '';
        if (mb_strlen($s) <= $max) return rtrim($s);
        $cut = mb_substr($s, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp >= (int)($max * 0.5)) $cut = mb_substr($cut, 0, $sp);
        return rtrim((string)preg_replace('/[\s\-–—|:,;·]+$/u', '', $cut));
    }
}
