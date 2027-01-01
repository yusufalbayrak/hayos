<?php
declare(strict_types=1);

namespace MiniCms\Support;

final class Str
{
    public static function slugify(string $t): string
    {
        $t = mb_strtolower($t, 'UTF-8');
        $t = strtr($t, ['ğ' => 'g', 'ü' => 'u', 'ş' => 's', 'ı' => 'i', 'ö' => 'o', 'ç' => 'c']);
        $t = (string)preg_replace('/[^a-z0-9\s-]/u', '', $t);
        $t = (string)preg_replace('/[\s_]+/u', '-', trim($t));
        return (string)preg_replace('/-+/u', '-', $t);
    }

    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    public static function words(string $s): int
    {
        $s = trim($s);
        if ($s === '') return 0;
        return count(preg_split('/\s+/u', $s) ?: []);
    }

    public static function readingMin(string $body, string $ozet = ''): int
    {
        return max(1, (int)round(self::words(trim(strip_tags($body)) . ' ' . $ozet) / 200));
    }
}
