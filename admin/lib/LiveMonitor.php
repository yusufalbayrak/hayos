<?php
declare(strict_types=1);

/**
 * Canli site izleme: sitemap.xml'deki ayni-host URL'leri HTTP ile tarar,
 * kirik linkleri ve yavas sayfalari raporlar. Rapor storage/seo/live-monitor-latest.json.
 */
final class LiveMonitor
{
    public static function normalizeBaseUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') return null;
        if (!str_contains($url, '://')) $url = 'https://' . $url;
        $p = parse_url($url);
        if (!is_array($p)) return null;
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $host = strtolower((string)($p['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') return null;
        if (!preg_match('/^[a-z0-9.-]+$/', $host) && !preg_match('/^\[[0-9a-f:]+\]$/', $host)) return null;
        $port = isset($p['port']) ? ':' . (int)$p['port'] : '';
        return $scheme . '://' . $host . $port;
    }

    /** @return list<string> */
    public static function parseSitemap(string $xml, string $baseUrl): array
    {
        $baseHost = strtolower((string)parse_url($baseUrl, PHP_URL_HOST));
        $basePort = parse_url($baseUrl, PHP_URL_PORT);
        $baseScheme = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME));
        $urls = [];
        if ($xml === '') return [];
        if (preg_match_all('~<loc>\s*(.*?)\s*</loc>~is', $xml, $m)) {
            foreach ($m[1] as $raw) {
                $loc = html_entity_decode(trim((string)$raw), ENT_QUOTES | ENT_XML1, 'UTF-8');
                $p = parse_url($loc);
                if (!is_array($p)) continue;
                $scheme = strtolower((string)($p['scheme'] ?? ''));
                $host = strtolower((string)($p['host'] ?? ''));
                if (!in_array($scheme, ['http', 'https'], true) || $scheme !== $baseScheme || $host !== $baseHost) continue;
                $port = $p['port'] ?? null;
                if ((string)($port ?? '') !== (string)($basePort ?? '')) continue;
                $urls[] = $loc;
            }
        }
        $urls = array_values(array_unique($urls));
        return array_slice($urls, 0, 200);
    }

    /** @return array<string,mixed> */
    public static function summarize(array $results, string $baseUrl, string $checkedAt, int $slowMs = 2500): array
    {
        $pages = [];
        $broken = [];
        $slow = [];
        $totalMs = 0;
        foreach ($results as $r) {
            $url = (string)($r['url'] ?? '');
            $status = (int)($r['status'] ?? 0);
            $ms = max(0, (int)($r['time_ms'] ?? 0));
            $totalMs += $ms;
            $pages[] = ['url' => $url, 'status' => $status, 'time_ms' => $ms, 'bytes' => (int)($r['bytes'] ?? 0)];
            if ($status < 200 || $status >= 400) $broken[] = ['url' => $url, 'status' => $status, 'error' => (string)($r['error'] ?? '')];
            elseif ($ms > $slowMs) $slow[] = ['url' => $url, 'time_ms' => $ms];
        }
        $count = count($pages);
        return [
            'ok' => $count > 0 && $broken === [],
            'base_url' => $baseUrl,
            'checked_at' => $checkedAt,
            'pages_checked' => $count,
            'avg_ms' => $count > 0 ? (int)round($totalMs / $count) : 0,
            'broken_count' => count($broken),
            'slow_count' => count($slow),
            'broken' => $broken,
            'slow' => $slow,
            'pages' => $pages,
        ];
    }

    /** @return array{status:int,time_ms:int,bytes:int,body:string,error:string} */
    public static function fetch(string $url, int $timeout = 10): array
    {
        $start = microtime(true);
        $status = 0;
        $body = '';
        $bytes = 0;
        $error = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $buf = '';
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'HayOS-LiveMonitor/1.0',
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buf, &$bytes): int {
                    $bytes += strlen($chunk);
                    if (strlen($buf) < 262144) $buf .= substr($chunk, 0, 262144 - strlen($buf));
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            if ($ok === false) $error = (string)curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            $body = $buf;
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'HayOS-LiveMonitor/1.0']]);
            $body = (string)@file_get_contents($url, false, $ctx);
            $bytes = strlen($body);
            $headers = $http_response_header ?? [];
            if (isset($headers[0]) && preg_match('/\s(\d{3})\s/', (string)$headers[0], $m)) $status = (int)$m[1];
            if ($body === '' && $status === 0) $error = 'fetch_failed';
        }
        return [
            'status' => $status,
            'time_ms' => (int)round((microtime(true) - $start) * 1000),
            'bytes' => $bytes,
            'body' => $body,
            'error' => $error,
        ];
    }

    /**
     * @param null|callable(string,int):array{status:int,time_ms:int,bytes:int,body?:string,error?:string} $fetcher
     * @return array<string,mixed>
     */
    public static function run(string $baseUrl, int $maxUrls = 25, int $timeout = 10, int $slowMs = 2500, ?callable $fetcher = null): array
    {
        $base = self::normalizeBaseUrl($baseUrl);
        if ($base === null) return ['ok' => false, 'error' => 'invalid_url', 'base_url' => $baseUrl, 'checked_at' => gmdate('c'), 'pages_checked' => 0, 'avg_ms' => 0, 'broken_count' => 0, 'slow_count' => 0, 'broken' => [], 'slow' => [], 'pages' => []];
        $fetcher ??= static fn(string $url, int $timeout): array => self::fetch($url, $timeout);
        $maxUrls = max(1, min(100, $maxUrls));
        $sitemap = $fetcher($base . '/sitemap.xml', $timeout);
        $urls = ((int)($sitemap['status'] ?? 0) === 200) ? self::parseSitemap((string)($sitemap['body'] ?? ''), $base) : [];
        if ($urls === []) $urls = [$base . '/'];
        $urls = array_slice($urls, 0, $maxUrls);
        $results = [];
        foreach ($urls as $url) {
            $r = $fetcher($url, $timeout);
            $results[] = [
                'url' => $url,
                'status' => (int)($r['status'] ?? 0),
                'time_ms' => (int)($r['time_ms'] ?? 0),
                'bytes' => (int)($r['bytes'] ?? 0),
                'error' => (string)($r['error'] ?? ''),
            ];
        }
        return self::summarize($results, $base, gmdate('c'), $slowMs);
    }

    public static function save(array $report, ?string $root = null): string
    {
        $root = $root !== null ? rtrim($root, '/') : dirname(__DIR__, 2);
        $dir = $root . '/storage/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/live-monitor-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return $path;
    }

    public static function latest(?string $root = null): ?array
    {
        $root = $root !== null ? rtrim($root, '/') : dirname(__DIR__, 2);
        $path = $root . '/storage/seo/live-monitor-latest.json';
        if (!is_file($path)) return null;
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}
