<?php
/**
 * GscClient - Google Search Console (Search Analytics) istemcisi (Faz 4).
 *
 * Kimlik: servis hesabi JSON anahtari (storage/gsc/service-account.json).
 * Akis: JWT (RS256, openssl_sign) -> OAuth2 token (cache'li) ->
 * webmasters/v3/sites/{property}/searchAnalytics/query.
 * Son 28 gun: toplam tiklama/gosterim/CTR/pozisyon + en iyi sorgular ve
 * sayfalar. Sonuc storage/seo/gsc-latest.json'e yazilir.
 * HTTP katmani disaridan enjekte edilebilir (test/staging icin).
 */
declare(strict_types=1);

final class GscClient
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const API_BASE = 'https://www.googleapis.com/webmasters/v3';
    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public static function credPath(string $storageDir): string
    {
        return rtrim($storageDir, '/') . '/gsc/service-account.json';
    }

    /** Servis hesabi JSON'unu dogrular. @return array<string,mixed>|null */
    public static function validateServiceAccount(string $json): ?array
    {
        $d = json_decode($json, true);
        if (!is_array($d)) return null;
        if (($d['type'] ?? '') !== 'service_account') return null;
        $email = trim((string)($d['client_email'] ?? ''));
        $key = (string)($d['private_key'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
        if (!str_contains($key, 'BEGIN PRIVATE KEY') || !str_contains($key, 'END PRIVATE KEY')) return null;
        return $d;
    }

    public static function saveCredential(string $storageDir, string $json): bool
    {
        if (self::validateServiceAccount($json) === null) return false;
        $path = self::credPath($storageDir);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        if (@file_put_contents($path, $json, LOCK_EX) === false) return false;
        @chmod($path, 0600);
        return true;
    }

    public static function removeCredential(string $storageDir): bool
    {
        $path = self::credPath($storageDir);
        $ok = true;
        if (is_file($path)) $ok = @unlink($path);
        $tok = rtrim($storageDir, '/') . '/gsc/token.json';
        if (is_file($tok)) @unlink($tok);
        return $ok;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/gsc-latest.json';
        if (!is_file($path)) return null;
        $d = json_decode((string)@file_get_contents($path), true);
        return is_array($d) ? $d : null;
    }

    /**
     * Bağlantı durumu (panel için).
     * @return array{connected:bool,email:string,property:string,last:array<string,mixed>|null}
     */
    public static function status(string $storageDir, string $domain, string $propertyOverride = ''): array
    {
        $out = ['connected' => false, 'email' => '', 'property' => self::property($domain, $propertyOverride), 'last' => self::loadReport($storageDir)];
        $path = self::credPath($storageDir);
        if (!is_file($path)) return $out;
        $cred = self::validateServiceAccount((string)@file_get_contents($path));
        if ($cred === null) return $out;
        $out['connected'] = true;
        $out['email'] = (string)$cred['client_email'];
        return $out;
    }

    /** GSC property bicimi: 'sc-domain:alan' ya da 'https://alan/'. */
    public static function property(string $domain, string $override = ''): string
    {
        $override = trim($override);
        if ($override !== '') return $override;
        $domain = trim($domain);
        if ($domain === '') return '';
        if (str_starts_with($domain, 'sc-domain:')) return $domain;
        if (!str_contains($domain, '://')) $domain = 'https://' . $domain;
        return rtrim($domain, '/') . '/';
    }

    public static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** RS256 imzali JWT (servis hesabi assertion). */
    public static function jwt(array $cred, ?int $now = null): string
    {
        $now = $now ?? time();
        $header = self::base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}');
        $claims = self::base64url(json_encode([
            'iss' => (string)$cred['client_email'],
            'scope' => self::SCOPE,
            'aud' => (string)($cred['token_uri'] ?? self::TOKEN_URL),
            'iat' => $now,
            'exp' => $now + 3600,
        ]) ?: '{}');
        $input = $header . '.' . $claims;
        $key = (string)$cred['private_key'];
        $sig = '';
        if (!@openssl_sign($input, $sig, $key, OPENSSL_ALGO_SHA256)) return '';
        return $input . '.' . self::base64url($sig);
    }

    /** Varsayilan HTTP katmani: [status, body]. @return array{status:int,body:string} */
    public static function http(string $method, string $url, array $headers, string $body, int $timeout = 15): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) return ['status' => 0, 'body' => ''];
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            $resp = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return ['status' => $status, 'body' => is_string($resp) ? $resp : ''];
        }
        $ctx = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
        }
        return ['status' => $status, 'body' => is_string($resp) ? $resp : ''];
    }

    /** Access token: cache gecerli degilse JWT ile yeni alir. */
    public static function accessToken(string $storageDir, array $cred, ?callable $http = null): string
    {
        $http = $http ?? [self::class, 'http'];
        $cacheFile = rtrim($storageDir, '/') . '/gsc/token.json';
        if (is_file($cacheFile)) {
            $c = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($c) && (int)($c['exp'] ?? 0) > time() + 60 && ($c['token'] ?? '') !== '') {
                return (string)$c['token'];
            }
        }
        $jwt = self::jwt($cred);
        if ($jwt === '') return '';
        $body = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);
        $res = $http('POST', (string)($cred['token_uri'] ?? self::TOKEN_URL), [
            'Content-Type: application/x-www-form-urlencoded',
        ], $body);
        if (($res['status'] ?? 0) !== 200) return '';
        $json = json_decode((string)($res['body'] ?? ''), true);
        $token = is_array($json) ? (string)($json['access_token'] ?? '') : '';
        if ($token === '') return '';
        $exp = time() + max(60, (int)($json['expires_in'] ?? 3600));
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        @file_put_contents($cacheFile, json_encode(['token' => $token, 'exp' => $exp]), LOCK_EX);
        @chmod($cacheFile, 0600);
        return $token;
    }

    /**
     * searchAnalytics/query cagrisi. @param array<string,mixed> $payload
     * @return list<array<string,mixed>> rows (bos: hata)
     */
    public static function query(string $property, string $token, array $payload, ?callable $http = null): array
    {
        $http = $http ?? [self::class, 'http'];
        $url = self::API_BASE . '/sites/' . rawurlencode($property) . '/searchAnalytics/query';
        $res = $http('POST', $url, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ], json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');
        if (($res['status'] ?? 0) !== 200) return [];
        $json = json_decode((string)($res['body'] ?? ''), true);
        $rows = is_array($json) ? ($json['rows'] ?? []) : [];
        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Satirlari ozete cevirir: toplamlar + ilk satirlar.
     * @param list<array<string,mixed>> $rows
     * @return array{total:array{clicks:int,impressions:int,ctr:float,position:float}, rows:list<array<string,mixed>>}
     */
    public static function summarize(array $rows): array
    {
        $clicks = 0;
        $impressions = 0;
        $posWeighted = 0.0;
        $out = [];
        foreach ($rows as $r) {
            $c = (int)($r['clicks'] ?? 0);
            $i = (int)($r['impressions'] ?? 0);
            $p = (float)($r['position'] ?? 0);
            $clicks += $c;
            $impressions += $i;
            $posWeighted += $p * $i;
            $out[] = [
                'key' => (string)(($r['keys'][0] ?? '') ?: ''),
                'clicks' => $c,
                'impressions' => $i,
                'ctr' => round($i > 0 ? $c / $i : 0.0, 4),
                'position' => round($p, 1),
            ];
        }
        return [
            'total' => [
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => round($impressions > 0 ? $clicks / $impressions : 0.0, 4),
                'position' => round($impressions > 0 ? $posWeighted / $impressions : 0.0, 1),
            ],
            'rows' => $out,
        ];
    }

    /**
     * Son N gunu ceker ve storage/seo/gsc-latest.json'e yazar.
     * @return array<string,mixed> rapor (ok=false + error alani hata durumunda)
     */
    public static function fetch(string $storageDir, string $domain, string $propertyOverride = '', int $days = 28, ?callable $http = null): array
    {
        $status = self::status($storageDir, $domain, $propertyOverride);
        if (!$status['connected']) {
            return ['ok' => false, 'error' => 'not_connected', 'message' => 'No Search Console connection: upload the service account key.'];
        }
        if ($status['property'] === '') {
            return ['ok' => false, 'error' => 'no_property', 'message' => 'GSC property is not configured (site domain is empty).'];
        }
        $cred = self::validateServiceAccount((string)@file_get_contents(self::credPath($storageDir)));
        if ($cred === null) return ['ok' => false, 'error' => 'bad_credential', 'message' => 'Service account key is invalid.'];
        return self::fetchWithCredential($storageDir, $domain, $status['property'], $cred, $days, $http, false);
    }

    /**
     * Entegrasyon kasasindaki servis hesabi bilgileriyle GSC verisi ceker.
     * $withIndex=true ise sitemap API'sinden gonderilen/indekslenen sayi da eklenir.
     * @param array<string,mixed> $cred
     * @return array<string,mixed>
     */
    public static function fetchWithCredential(string $storageDir, string $domain, string $property, array $cred, int $days = 28, ?callable $http = null, bool $withIndex = false): array
    {
        if ($property === '') $property = self::property($domain);
        if ($property === '') return ['ok' => false, 'error' => 'no_property', 'message' => 'GSC property is not configured.'];
        $token = self::accessToken($storageDir, $cred, $http);
        if ($token === '') return ['ok' => false, 'error' => 'auth', 'message' => 'Google OAuth token could not be obtained (key unauthorised or network error).'];

        $end = date('Y-m-d', time() - 86400 * 2); // GSC verisi 2 gun gecikmeli
        $start = date('Y-m-d', strtotime($end . ' -' . max(1, $days - 1) . ' days'));
        $range = ['startDate' => $start, 'endDate' => $end];

        $totalRows = self::query($property, $token, $range + ['rowLimit' => 1], $http);
        $queryRows = self::query($property, $token, $range + ['dimensions' => ['query'], 'rowLimit' => 10], $http);
        $pageRows = self::query($property, $token, $range + ['dimensions' => ['page'], 'rowLimit' => 10], $http);
        if ($totalRows === [] && $queryRows === [] && $pageRows === []) {
            return ['ok' => false, 'error' => 'empty', 'message' => 'Search Console response is empty (property unverified or no data).'];
        }
        $totals = self::summarize($totalRows)['total'];
        $report = [
            'version' => 1,
            'generated_at' => date('c'),
            'property' => $property,
            'days' => $days,
            'start' => $start,
            'end' => $end,
            'totals' => $totals,
            'top_queries' => array_slice(self::summarize($queryRows)['rows'], 0, 10),
            'top_pages' => array_slice(self::summarize($pageRows)['rows'], 0, 10),
        ];
        if ($withIndex) {
            $idx = self::sitemapIndex($property, $token, $http);
            if ($idx !== null) $report['index'] = $idx;
        }
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/gsc-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return ['ok' => true, 'report' => $report];
    }

    /**
     * Sitemaps API'si: gonderilen ve indekslenen sayfa sayilari (varsa).
     * @return array{submitted:int,indexed:int,sitemaps:int}|null
     */
    public static function sitemapIndex(string $property, string $token, ?callable $http = null): ?array
    {
        $http = $http ?? [self::class, 'http'];
        $url = self::API_BASE . '/sites/' . rawurlencode($property) . '/sitemaps';
        $res = $http('GET', $url, ['Authorization: Bearer ' . $token], '');
        if (($res['status'] ?? 0) !== 200) return null;
        $json = json_decode((string)($res['body'] ?? ''), true);
        $maps = is_array($json) ? ($json['sitemap'] ?? []) : [];
        if (!is_array($maps)) return null;
        $submitted = 0;
        $indexed = 0;
        foreach ($maps as $m) {
            foreach ((array)($m['contents'] ?? []) as $c) {
                $submitted += (int)($c['submitted'] ?? 0);
                $indexed += (int)($c['indexed'] ?? 0);
            }
        }
        return ['submitted' => $submitted, 'indexed' => $indexed, 'sitemaps' => count($maps)];
    }
}
