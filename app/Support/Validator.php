<?php
declare(strict_types=1);

namespace MiniCms\Support;

final class Validator
{
    public static function email(string $v): bool
    {
        $v = trim($v);
        if (strlen($v) > 200 || $v === '') return false;
        return (bool)filter_var($v, FILTER_VALIDATE_EMAIL);
    }

    public static function slug(string $v): bool
    {
        return (bool)preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $v);
    }

    public static function username(string $v): bool
    {
        return (bool)preg_match('/^[a-z0-9_]{3,32}$/', $v);
    }

    /**
     * Giris alaninda kabul edilen deger: kullanici adi VEYA e-posta.
     * Form tek alanda ikisini de aldiği icin dogrulama da ikisini kabul eder.
     */
    public static function loginId(string $v): bool
    {
        $v = trim($v);
        if ($v === '' || strlen($v) > 200) return false;
        return self::username($v) || (bool)filter_var($v, FILTER_VALIDATE_EMAIL);
    }

    public static function text(string $v, int $max, int $min = 0): bool
    {
        $n = mb_strlen(trim($v));
        return $n >= $min && $n <= $max;
    }

    public static function url(string $v, int $max = 255): bool
    {
        $v = trim($v);
        if ($v === '') return true;
        if (strlen($v) > $max) return false;
        return (bool)preg_match('#^https?://[a-z0-9.-]+#i', $v);
    }

    public static function lang(string $v, array $allowed): bool
    {
        return in_array($v, $allowed, true);
    }
}
