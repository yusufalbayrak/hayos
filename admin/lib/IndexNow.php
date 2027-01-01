<?php
/**
 * IndexNow — yayin sonrasi degisen URL'leri Bing/Yandex'e bildirir (Faz 3).
 *
 * Protokol: site kokunde `<anahtar>.txt` icinde anahtar metni yayinlanir;
 * `POST https://api.indexnow.org/indexnow` govdesi:
 *   { host, key, keyLocation, urlList: [...] }   (tek istekte <= 10.000 URL)
 * Basarili yanit 200 veya 202'dir. Yerel/test alan adlari, ayar kapaliysa
 * ya da HAYOS_INDEXNOW=0 ise ping atilmaz. HAYOS_INDEXNOW_ENDPOINT ortam
 * degiskeni ucu degistirir (test/staging icin).
 */
declare(strict_types=1);

final class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';
    public const MAX_URLS = 10000;

    /** 32 karakter hex anahtar (IndexNow 8-128 arasi izin verir). */
    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function isValidKey(string $key): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9-]{8,128}$/', $key);
    }

    public static function keyFileName(string $key): string
    {
        return $key . '.txt';
    }

    /** Ping atilmali mi? (ayar + yerel/test alan adi + ortam anahtari) */
    public static function shouldPing(string $domain, bool $enabled): bool
    {
        if (!$enabled) return false;
        if (getenv('HAYOS_INDEXNOW') === '0') return false;
        $host = self::host($domain);
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) return false;
        foreach (['localhost', '.localhost', '.test', '.local', '.example', '.invalid', '.internal'] as $suffix) {
            if ($host === 'localhost' || str_ends_with($host, $suffix)) return false;
        }
        if ($host === 'example.com' || str_ends_with($host, '.example.com')) return false;
        return true;
    }

    /** Alan adi ya da URL'den kucuk harf host cikarir (port ve yol atilir). */
    public static function host(string $domain): string
    {
        $d = trim($domain);
        if ($d === '') return '';
        if (!str_contains($d, '://')) $d = 'https://' . $d;
        $host = (string)(parse_url($d, PHP_URL_HOST) ?: '');
        return strtolower((string)preg_replace('/:\d+$/', '', $host));
    }

    /** Uc noktasi: ortam degiskeni varsa o, yoksa resmi endpoint. */
    public static function endpoint(): string
    {
        $env = (string)getenv('HAYOS_INDEXNOW_ENDPOINT');
        return $env !== '' ? $env : self::ENDPOINT;
    }

    /**
     * IndexNow govdesini kurar: yalniz ayni hostun http(s) URL'leri, tekilleşir,
     * en fazla MAX_URLS adet.
     * @param list<string> $urls
     * @return array{host:string,key:string,keyLocation:string,urlList:list<string>}
     */
    public static function payload(string $host, string $key, array $urls): array
    {
        $host = strtolower($host);
        $clean = [];
        foreach ($urls as $u) {
            $u = trim((string)$u);
            if ($u === '' || !preg_match('#^https?://#i', $u)) continue;
            if (self::host($u) !== $host) continue;
            $clean[$u] = true;
        }
        return [
            'host' => $host,
            'key' => $key,
            'keyLocation' => 'https://' . $host . '/' . self::keyFileName($key),
            'urlList' => array_slice(array_keys($clean), 0, self::MAX_URLS),
        ];
    }

    /**
     * Govdeyi gonderir; istisna firlatmaz.
     * @param array<string,mixed> $payload
     * @return array{ok:bool,status:int,error:string}
     */
    public static function send(string $endpoint, array $payload, int $timeout = 5): array
    {
        $urlList = $payload['urlList'] ?? [];
        if (!is_array($urlList) || $urlList === []) {
            return ['ok' => false, 'status' => 0, 'error' => 'empty'];
        }
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($body === false) return ['ok' => false, 'status' => 0, 'error' => 'json'];

        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            if ($ch === false) return ['ok' => false, 'status' => 0, 'error' => 'curl'];
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $resp = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = $resp === false ? (curl_error($ch) ?: 'network') : '';
            curl_close($ch);
            return ['ok' => in_array($status, [200, 202], true), 'status' => $status, 'error' => $err];
        }

        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=utf-8\r\n",
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($endpoint, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
        }
        return ['ok' => in_array($status, [200, 202], true), 'status' => $status, 'error' => $resp === false ? 'network' : ''];
    }

    /** Sonucu storage/seo/indexnow-latest.json'e yazar. */
    public static function saveReport(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/indexnow-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $path;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/indexnow-latest.json';
        if (!is_file($path)) return null;
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : null;
    }
}
