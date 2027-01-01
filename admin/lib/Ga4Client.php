<?php
// GA4 Data API istemcisi: servis hesabi JSON'u (analytics.readonly) ile son N
// gunun aktif kullanici / oturum / goruntuleme ve en iyi sayfa/kanal ozeti.
// Rapor: storage/seo/ga4-latest.json.
declare(strict_types=1);

require_once __DIR__ . '/GscClient.php';

final class Ga4Client
{
    public const API_BASE = 'https://analyticsdata.googleapis.com/v1beta';
    public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    public static function validatePropertyId(string $id): bool
    {
        return preg_match('/^\d{3,}$/', trim($id)) === 1;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $f = rtrim($storageDir, '/') . '/seo/ga4-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    private static function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** Servis hesabi JWT'si (analytics.readonly). @param array<string,mixed> $cred */
    private static function jwt(array $cred): string
    {
        $email = (string)($cred['client_email'] ?? '');
        $key = (string)($cred['private_key'] ?? '');
        if ($email === '' || $key === '') return '';
        $now = time();
        $h = self::b64u((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $c = self::b64u((string)json_encode([
            'iss' => $email,
            'scope' => self::SCOPE,
            'aud' => (string)($cred['token_uri'] ?? GscClient::TOKEN_URL),
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $data = $h . '.' . $c;
        if (!openssl_sign($data, $sig, $key, OPENSSL_ALGO_SHA256)) return '';
        return $data . '.' . self::b64u($sig);
    }

    public static function accessToken(string $storageDir, array $cred, ?callable $http = null): string
    {
        $http = $http ?? [self::class, 'http'];
        $cacheFile = rtrim($storageDir, '/') . '/ga4/token.json';
        if (is_file($cacheFile)) {
            $c = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($c) && (int)($c['exp'] ?? 0) > time() + 60 && ($c['token'] ?? '') !== '' && ($c['scope'] ?? '') === self::SCOPE) {
                return (string)$c['token'];
            }
        }
        $jwt = self::jwt($cred);
        if ($jwt === '') return '';
        $body = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);
        $res = $http('POST', (string)($cred['token_uri'] ?? GscClient::TOKEN_URL), [
            'Content-Type: application/x-www-form-urlencoded',
        ], $body);
        if (($res['status'] ?? 0) !== 200) return '';
        $json = json_decode((string)($res['body'] ?? ''), true);
        $token = is_array($json) ? (string)($json['access_token'] ?? '') : '';
        if ($token === '') return '';
        $exp = time() + max(60, (int)($json['expires_in'] ?? 3600));
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        @file_put_contents($cacheFile, json_encode(['token' => $token, 'exp' => $exp, 'scope' => self::SCOPE]), LOCK_EX);
        @chmod($cacheFile, 0600);
        return $token;
    }

    /** @return array{status:int,json:array<string,mixed>|null} */
    private static function report(string $propertyId, string $token, array $payload, ?callable $http = null): array
    {
        $http = $http ?? [self::class, 'http'];
        $url = self::API_BASE . '/properties/' . rawurlencode($propertyId) . ':runReport';
        $res = $http('POST', $url, ['Content-Type: application/json', 'Authorization: Bearer ' . $token], (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $status = (int)($res['status'] ?? 0);
        $json = $status === 200 ? json_decode((string)($res['body'] ?? ''), true) : null;
        return ['status' => $status, 'json' => is_array($json) ? $json : null];
    }

    public static function http(string $method, string $url, array $headers, string $body, int $timeout = 15): array
    {
        return GscClient::http($method, $url, $headers, $body, $timeout);
    }

    /**
     * @param array<string,mixed> $cred servis hesabi JSON'u
     * @return array<string,mixed>
     */
    public static function fetch(string $storageDir, string $propertyId, array $cred, int $days = 28, ?callable $http = null): array
    {
        $propertyId = trim($propertyId);
        if (!self::validatePropertyId($propertyId)) {
            return ['ok' => false, 'error' => 'bad_property', 'message' => 'GA4 property ID must be numeric (e.g. 392817537).'];
        }
        if (GscClient::validateServiceAccount((string)json_encode($cred)) === null) {
            return ['ok' => false, 'error' => 'bad_credential', 'message' => 'Service account key is invalid.'];
        }
        $token = self::accessToken($storageDir, $cred, $http);
        if ($token === '') return ['ok' => false, 'error' => 'auth', 'message' => 'GA4 OAuth belirteci alinamadi.'];

        $end = gmdate('Y-m-d', time() - 86400);
        $start = gmdate('Y-m-d', strtotime($end . ' -' . max(1, $days - 1) . ' days'));
        $range = ['startDate' => $start, 'endDate' => $end];

        $tot = self::report($propertyId, $token, [
            'dateRanges' => [$range],
            'metrics' => [['name' => 'activeUsers'], ['name' => 'sessions'], ['name' => 'screenPageViews']],
        ], $http);
        if ($tot['status'] !== 200 || $tot['json'] === null) {
            $msg = (string)($tot['json']['error']['message'] ?? '');
            return ['ok' => false, 'error' => 'http_' . $tot['status'], 'message' => $msg !== '' ? $msg : 'GA4 verisi alinamadi (HTTP ' . $tot['status'] . ').'];
        }
        $mv = $tot['json']['rows'][0]['metricValues'] ?? [];
        $totals = [
            'active_users' => (int)($mv[0]['value'] ?? 0),
            'sessions' => (int)($mv[1]['value'] ?? 0),
            'page_views' => (int)($mv[2]['value'] ?? 0),
        ];

        $pages = self::report($propertyId, $token, [
            'dateRanges' => [$range],
            'dimensions' => [['name' => 'pagePath']],
            'metrics' => [['name' => 'screenPageViews']],
            'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
            'limit' => 5,
        ], $http);
        $topPages = [];
        foreach ((array)($pages['json']['rows'] ?? []) as $r) {
            $topPages[] = ['path' => (string)($r['dimensionValues'][0]['value'] ?? ''), 'page_views' => (int)($r['metricValues'][0]['value'] ?? 0)];
        }

        $channels = self::report($propertyId, $token, [
            'dateRanges' => [$range],
            'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
            'metrics' => [['name' => 'sessions']],
            'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
            'limit' => 5,
        ], $http);
        $topChannels = [];
        foreach ((array)($channels['json']['rows'] ?? []) as $r) {
            $topChannels[] = ['channel' => (string)($r['dimensionValues'][0]['value'] ?? ''), 'sessions' => (int)($r['metricValues'][0]['value'] ?? 0)];
        }

        $report = [
            'version' => 1,
            'provider' => 'ga4',
            'generated_at' => date('c'),
            'property_id' => $propertyId,
            'days' => $days,
            'totals' => $totals,
            'top_pages' => $topPages,
            'top_channels' => $topChannels,
        ];
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/ga4-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return ['ok' => true, 'report' => $report];
    }
}
