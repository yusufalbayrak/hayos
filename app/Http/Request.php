<?php
declare(strict_types=1);

namespace MiniCms\Http;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function body(int $maxBytes = 1048576): array
    {
        // JSON body boyut siniri (DoS korumasi): 1 MB varsayilan.
        $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > $maxBytes) {
            Response::fail('too_large', 413);
        }
        $raw = file_get_contents('php://input') ?: '';
        if (strlen($raw) > $maxBytes) {
            Response::fail('too_large', 413);
        }
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($raw !== '' && ($contentType === '' || str_contains($contentType, 'json'))) {
            $d = json_decode($raw, true);
            if (is_array($d)) return $d;
            // JSON beyan edilmis ama bozuk: sessiz $_POST fallback yok.
            if (str_contains($contentType, 'json') || ($raw !== '' && ($raw[0] === '{' || $raw[0] === '['))) {
                Response::fail('bad_json', 400);
            }
        } else {
            $d = json_decode($raw, true);
            if (is_array($d)) return $d;
        }
        return $_POST;
    }

    // Güvenilir proxy arkasında gerçek istemci IP'si. Sadece yapılandırmadaki
    // proxy'lerden geliyorsa X-Forwarded-For dikkate alınır.
    public static function clientIp(array $trustedProxies = []): string
    {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff !== '' && ($trustedProxies === ['*'] || in_array($remote, $trustedProxies, true))) {
            $first = trim(explode(',', $xff)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
        }
        return $remote;
    }

    /**
     * Uçtan uca TLS tespiti: HTTPS yanı sıra güvenilir proxy arkasından gelen
     * X-Forwarded-Proto da dikkate alınır (cookie Secure/HSTS doğru ayarlansın).
     * Bağlantı TCP katmanında zaten TLS'siz olabilir; bu yalnızca başlık doğrulamasıdır.
     */
    public static function isSecure(array $trustedProxies = []): bool
    {
        $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
        if ($https === 'on' || $https === '1') return true;
        $fwd = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? $_SERVER['HTTP_X_FORWARDED_PROTOCOL'] ?? '')));
        if ($fwd === 'https') {
            $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            if ($trustedProxies === ['*'] || in_array($remote, $trustedProxies, true)) return true;
        }
        return false;
    }

    /** Loopback istemci mi? (dev/test izinleri yalnızca yerel bağlantılara.) */
    public static function isLoopback(): bool
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        return $ip === '127.0.0.1' || $ip === '::1' || str_starts_with($ip, '127.');
    }
}
