<?php
declare(strict_types=1);

namespace MiniCms\Security;

// API anahtari: `hayos_` + 48 hex. Ham deger DB'ye yazilmaz; sha256'si tutulur.
final class ApiKey
{
    public const PREFIX = 'hayos_';

    /** @return array{key:string,hash:string,prefix:string} */
    public static function mint(): array
    {
        $key = self::PREFIX . bin2hex(random_bytes(24));
        return ['key' => $key, 'hash' => hash('sha256', $key), 'prefix' => substr($key, 0, 12)];
    }

    public static function validFormat(string $key): bool
    {
        return (bool)preg_match('/^hayos_[a-f0-9]{48}$/', $key);
    }

    /** Authorization: Bearer ... basligindan anahtari cikarir (yoksa ''). */
    public static function fromHeader(): string
    {
        $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('apache_request_headers')) {
            $all = apache_request_headers();
            if (is_array($all)) {
                foreach ($all as $k => $v) {
                    if (strtolower((string)$k) === 'authorization') { $h = (string)$v; break; }
                }
            }
        }
        if (!str_starts_with($h, 'Bearer ')) return '';
        return trim(substr($h, 7));
    }
}
