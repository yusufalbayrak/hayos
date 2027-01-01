<?php
// Yandex Webmaster API v4 istemcisi (OAuth token):
// /user (user_id), /hosts (host_id), search-urls/in-search/history (aramadaki
// sayfa sayisi), indexing/history (HTTP 2XX vb.). Rapor: storage/seo/yandex-latest.json.
declare(strict_types=1);

require_once __DIR__ . '/GscClient.php';

final class YandexClient
{
    public const API_BASE = 'https://api.webmaster.yandex.net/v4';

    public static function validateToken(string $token): bool
    {
        $t = trim($token);
        return strlen($t) >= 20 && !preg_match('/\s/', $t);
    }

    public static function hostIdFor(string $domain): string
    {
        $d = strtolower(trim($domain));
        $d = (string)preg_replace('#^https?://#i', '', $d);
        $d = rtrim($d, '/');
        return 'https:' . $d . ':443';
    }

    /** @return array{status:int,body:string} */
    public static function http(string $method, string $url, array $headers, string $body, int $timeout = 15): array
    {
        return GscClient::http($method, $url, $headers, $body, $timeout);
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $f = rtrim($storageDir, '/') . '/seo/yandex-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /**
     * @param array<string,mixed> $creds token, user_id?, host_id?
     * @return array<string,mixed>
     */
    public static function fetch(string $storageDir, array $creds, string $domain, ?callable $http = null, int $days = 30): array
    {
        $token = trim((string)($creds['token'] ?? ''));
        if (!self::validateToken($token)) return ['ok' => false, 'error' => 'bad_token', 'message' => 'Yandex OAuth token is invalid.'];
        $http = $http ?? [self::class, 'http'];
        $headers = ['Authorization: OAuth ' . $token, 'Accept: application/json'];

        $get = static function (string $path) use ($http, $headers): array {
            $res = $http('GET', self::API_BASE . $path, $headers, '');
            $status = (int)($res['status'] ?? 0);
            $json = $status === 200 ? json_decode((string)($res['body'] ?? ''), true) : null;
            return ['status' => $status, 'json' => is_array($json) ? $json : null];
        };

        $userId = trim((string)($creds['user_id'] ?? ''));
        if ($userId === '') {
            $u = $get('/user/');
            if ($u['status'] !== 200 || !is_array($u['json'])) return ['ok' => false, 'error' => 'http_' . $u['status'], 'message' => 'Yandex user info could not be fetched (HTTP ' . $u['status'] . ').'];
            $userId = (string)($u['json']['user_id'] ?? '');
        }
        if ($userId === '' || !preg_match('/^\d+$/', $userId)) return ['ok' => false, 'error' => 'no_user', 'message' => 'Yandex user_id belirlenemedi.'];

        $hostId = trim((string)($creds['host_id'] ?? ''));
        if ($hostId === '') {
            $h = $get('/user/' . rawurlencode($userId) . '/hosts/');
            if ($h['status'] !== 200 || !is_array($h['json'])) return ['ok' => false, 'error' => 'http_' . $h['status'], 'message' => 'Yandex site list could not be fetched (HTTP ' . $h['status'] . ').'];
            $wanted = self::hostIdFor($domain);
            $hostAscii = strtolower((string)preg_replace('#^https?://#i', '', $domain));
            $hostAscii = rtrim((string)preg_replace('#/.*$#', '', $hostAscii), '/');
            foreach ((array)($h['json']['hosts'] ?? []) as $host) {
                $hid = (string)($host['host_id'] ?? '');
                $ah = strtolower((string)($host['ascii_host_url'] ?? ''));
                if ($hid === $wanted || ($hostAscii !== '' && str_contains($ah, $hostAscii))) { $hostId = $hid; break; }
            }
        }
        if ($hostId === '') return ['ok' => false, 'error' => 'no_host', 'message' => 'This site was not found in the Yandex Webmaster account.'];

        $dateTo = gmdate('Y-m-d');
        $dateFrom = gmdate('Y-m-d', time() - max(1, $days) * 86400);
        $qs = '?date_from=' . rawurlencode($dateFrom) . '&date_to=' . rawurlencode($dateTo);
        $base = '/user/' . rawurlencode($userId) . '/hosts/' . rawurlencode($hostId);
        // Yandex bazi yeni hostlarda veriyi henuz yuklemis olmaz (host_data_status=NOT_LOADED);
        // bu durumu bos veri hatasindan ayir ki panel anlasilir mesaj gostersin.
        $hostInfo = $get($base . '/');
        if (($hostInfo['status'] === 200) && (($hostInfo['json']['host_data_status'] ?? '') === 'NOT_LOADED')) {
            return ['ok' => false, 'error' => 'host_not_loaded', 'message' => 'Yandex Webmaster has not uploaded data for this site yet (NOT_LOADED). The daily refresh fills it in automatically once Yandex prepares the data.'];
        }

        $inSearch = null;
        $hist = $get($base . '/search-urls/in-search/history/' . $qs);
        if ($hist['status'] === 200 && is_array($hist['json'])) {
            $points = $hist['json']['history'] ?? [];
            if (is_array($points) && $points !== []) {
                $last = $points[count($points) - 1];
                $inSearch = (int)($last['value'] ?? 0);
            }
        }

        $indexing = [];
        $idx = $get($base . '/indexing/history/' . $qs);
        if ($idx['status'] === 200 && is_array($idx['json'])) {
            foreach ((array)($idx['json']['indicators'] ?? []) as $code => $points) {
                if (!is_array($points) || $points === []) continue;
                $last = $points[count($points) - 1];
                $indexing[(string)$code] = (int)($last['value'] ?? 0);
            }
        }

        if ($inSearch === null && $indexing === []) {
            return ['ok' => false, 'error' => 'empty', 'message' => 'Yandex Webmaster data could not be fetched (no permission or no data).'];
        }
        $report = [
            'version' => 1,
            'provider' => 'yandex',
            'generated_at' => date('c'),
            'user_id' => $userId,
            'host_id' => $hostId,
            'days' => $days,
            'in_search' => $inSearch,
            'indexing' => $indexing,
        ];
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/yandex-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return ['ok' => true, 'report' => $report];
    }
}
