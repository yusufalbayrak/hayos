<?php
// Bing Webmaster API istemcisi (yalniz API anahtariyla):
// GetCrawlStats (indeksteki sayfa sayisi), GetQueryStats (sorgu trafigi),
// GetUrlSubmissionQuota (gunluk/aylik kota). Rapor: storage/seo/bing-latest.json.
declare(strict_types=1);

require_once __DIR__ . '/GscClient.php';

final class BingClient
{
    public const API_BASE = 'https://ssl.bing.com/webmaster/api.svc/json/';

    public static function validateKey(string $key): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9_-]{16,128}$/', trim($key));
    }

    public static function siteUrl(string $domainOrUrl): string
    {
        $u = trim($domainOrUrl);
        if ($u === '') return '';
        if (!preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
        return str_ends_with($u, '/') ? $u : $u . '/';
    }

    /** @return array{status:int,body:string} */
    public static function http(string $method, string $url, array $headers, string $body, int $timeout = 15): array
    {
        return GscClient::http($method, $url, $headers, $body, $timeout);
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $f = rtrim($storageDir, '/') . '/seo/bing-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /**
     * @return array<string,mixed> ok=false + error durumunda
     */
    public static function fetch(string $storageDir, string $siteUrl, string $apiKey, ?callable $http = null, int $days = 28): array
    {
        $site = self::siteUrl($siteUrl);
        if ($site === '') return ['ok' => false, 'error' => 'no_site', 'message' => 'A site URL is required for Bing.'];
        if (!self::validateKey($apiKey)) return ['ok' => false, 'error' => 'bad_key', 'message' => 'Bing API key is invalid.'];
        $http = $http ?? [self::class, 'http'];
        $q = 'siteUrl=' . rawurlencode($site) . '&apikey=' . rawurlencode(trim($apiKey));

        $crawlRes = $http('GET', self::API_BASE . 'GetCrawlStats?' . $q, ['Accept: application/json'], '');
        if (($crawlRes['status'] ?? 0) !== 200) {
            return ['ok' => false, 'error' => 'http_' . (int)($crawlRes['status'] ?? 0), 'message' => 'Bing API response could not be fetched (HTTP ' . (int)($crawlRes['status'] ?? 0) . ').'];
        }
        $crawl = json_decode((string)($crawlRes['body'] ?? ''), true);
        $rows = is_array($crawl) && is_array($crawl['d'] ?? null) ? $crawl['d'] : [];
        $latest = $rows !== [] ? $rows[count($rows) - 1] : [];
        // Son satiri tarihe gore sec (API sirali dondurse de guvenli).
        $bestTs = -1;
        foreach ($rows as $r) {
            $ts = self::rowTime((string)($r['Date'] ?? ''));
            if ($ts >= $bestTs) { $bestTs = $ts; $latest = $r; }
        }
        $inIndex = (int)($latest['InIndex'] ?? $latest['InIndexTotal'] ?? 0);
        $crawled = (int)($latest['CrawledPages'] ?? 0);
        $errors = (int)($latest['CrawlErrorsTotal'] ?? $latest['CrawlErrors'] ?? 0);

        $queryRes = $http('GET', self::API_BASE . 'GetQueryStats?' . $q, ['Accept: application/json'], '');
        $queries = [];
        $clicks = 0;
        $impressions = 0;
        $posWeighted = 0.0;
        if (($queryRes['status'] ?? 0) === 200) {
            $qj = json_decode((string)($queryRes['body'] ?? ''), true);
            foreach ((array)($qj['d'] ?? []) as $r) {
                $term = trim((string)($r['Query'] ?? ''));
                if ($term === '') continue;
                $c = (int)($r['Clicks'] ?? 0);
                $i = (int)($r['Impressions'] ?? 0);
                $p = (float)($r['AvgImpressionPosition'] ?? 0);
                $clicks += $c;
                $impressions += $i;
                $posWeighted += $p * $i;
                if (!isset($queries[$term])) $queries[$term] = ['query' => $term, 'clicks' => 0, 'impressions' => 0, 'position_sum' => 0.0];
                $queries[$term]['clicks'] += $c;
                $queries[$term]['impressions'] += $i;
                $queries[$term]['position_sum'] += $p * $i;
            }
        }
        $topQueries = [];
        foreach ($queries as $term => $d) {
            $imp = (int)$d['impressions'];
            $topQueries[] = [
                'query' => $term,
                'clicks' => (int)$d['clicks'],
                'impressions' => $imp,
                'ctr' => round($imp > 0 ? $d['clicks'] / $imp : 0.0, 4),
                'position' => round($imp > 0 ? $d['position_sum'] / $imp : 0.0, 1),
            ];
        }
        usort($topQueries, static fn(array $a, array $b): int => $b['impressions'] <=> $a['impressions']);
        $topQueries = array_slice($topQueries, 0, 10);

        $quotaRes = $http('GET', self::API_BASE . 'GetUrlSubmissionQuota?' . $q, ['Accept: application/json'], '');
        $quota = [];
        if (($quotaRes['status'] ?? 0) === 200) {
            $qt = json_decode((string)($quotaRes['body'] ?? ''), true);
            $qd = is_array($qt) ? ($qt['d'] ?? []) : [];
            if (is_array($qd)) $quota = ['daily' => (int)($qd['DailyQuota'] ?? 0), 'monthly' => (int)($qd['MonthlyQuota'] ?? 0)];
        }

        $report = [
            'version' => 1,
            'provider' => 'bing',
            'generated_at' => date('c'),
            'site_url' => $site,
            'days' => $days,
            'in_index' => $inIndex,
            'crawled_pages' => $crawled,
            'crawl_errors' => $errors,
            'totals' => [
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => round($impressions > 0 ? $clicks / $impressions : 0.0, 4),
                'position' => round($impressions > 0 ? $posWeighted / $impressions : 0.0, 1),
            ],
            'top_queries' => $topQueries,
            'quota' => $quota,
        ];
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/bing-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return ['ok' => true, 'report' => $report];
    }

    private static function rowTime(string $date): int
    {
        // "/Date(1700000000000-0700)/" ya da ISO tarih
        if (preg_match('/\/Date\((\d+)/', $date, $m)) return (int)($m[1] / 1000);
        $ts = strtotime($date);
        return $ts === false ? -1 : $ts;
    }
}
