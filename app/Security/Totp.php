<?php
declare(strict_types=1);

namespace MiniCms\Security;

// RFC 6238 TOTP (isteğe bağlı 2FA). Bağımlılık yok.
final class Totp
{
    public static function secret(int $bytes = 20): string
    {
        return self::b32encode(random_bytes($bytes));
    }

    public static function code(string $secret, ?int $time = null, int $step = 30, int $digits = 6): string
    {
        $key = self::b32decode($secret);
        // Gecersiz anahtar (orn. eski base64url) bos key'e donusmemeli:
        // bos anahtarla uretilecek kod hicbir kullanici kodunu dogrulamamali.
        if ($key === '') return '';
        $t = (int)floor(($time ?? time()) / $step);
        $msg = pack('N*', 0) . pack('N*', $t);
        $hash = hash_hmac('sha1', $msg, $key, true);
        $off = ord($hash[19]) & 0x0f;
        $n = ((ord($hash[$off]) & 0x7f) << 24) | (ord($hash[$off + 1]) << 16) | (ord($hash[$off + 2]) << 8) | ord($hash[$off + 3]);
        return str_pad((string)($n % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = trim($code);
        if (!preg_match('/^\d{6}$/', $code)) return false;
        if (self::b32decode($secret) === '') return false;
        $now = time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::code($secret, $now + $i * 30), $code)) return true;
        }
        return false;
    }

    public static function otpauthUrl(string $secret, string $account, string $issuer = 'MiniCMS'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer);
    }

    private static function b32decode(string $s): string
    {
        $s = strtoupper(rtrim($s, '='));
        $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        // Gecersiz karakter sessizce atlanmamali: farkli key'e donusur.
        if ($s !== '' && strspn($s, $map) !== strlen($s)) return '';
        $bits = '';
        for ($i = 0; $i < strlen($s); $i++) {
            $p = strpos($map, $s[$i]);
            if ($p === false) continue;
            $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $out .= chr((int)bindec(substr($bits, $i, 8)));
        }
        return $out;
    }

    private static function b32encode(string $data): string
    {
        $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $out = '';
        $bits = 0;
        $n = 0;
        for ($i = 0; $i < strlen($data); $i++) {
            $n = ($n << 8) | ord($data[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $out .= $map[($n >> ($bits - 5)) & 0x1f];
                $bits -= 5;
            }
        }
        if ($bits > 0) {
            $out .= $map[($n << (5 - $bits)) & 0x1f];
        }
        return $out;
    }
}
