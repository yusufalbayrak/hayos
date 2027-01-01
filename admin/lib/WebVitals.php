<?php
// Core Web Vitals (RUM): LCP / CLS / INP olcumlerini saklar ve p75 ozetleri
// uretir. Esikler Google CWV: LCP 2500/4000 ms, CLS 0.1/0.25, INP 200/500 ms.
declare(strict_types=1);

final class WebVitals
{
    public const METRICS = ['lcp' => 'LCP', 'cls' => 'CLS', 'inp' => 'INP'];
    public const THRESHOLDS = [
        'lcp' => ['good' => 2500, 'poor' => 4000],
        'cls' => ['good' => 0.1, 'poor' => 0.25],
        'inp' => ['good' => 200, 'poor' => 500],
    ];
    public const RATINGS = ['good' => 'Good', 'ni' => 'Needs improvement', 'poor' => 'Poor'];
    public const MAX_VALUES = ['lcp' => 60000, 'cls' => 10, 'inp' => 120000];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS web_vitals (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(200) NOT NULL,
            metric VARCHAR(8) NOT NULL,
            value DOUBLE NOT NULL,
            rating VARCHAR(8) NOT NULL DEFAULT 'good',
            device VARCHAR(8) NULL,
            viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_wv_metric_date (metric, viewed_at),
            INDEX idx_wv_path (path(120))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function rating(string $metric, float $value): string
    {
        $t = self::THRESHOLDS[$metric] ?? null;
        if ($t === null) return 'good';
        if ($value <= $t['good']) return 'good';
        if ($value <= $t['poor']) return 'ni';
        return 'poor';
    }

    /**
     * Tek olcum kaydeder. Gecersiz metrik/deger sessizce atlanir (false doner).
     */
    public static function record(PDO $pdo, string $path, string $metric, float $value, ?string $device = null): bool
    {
        if (!isset(self::METRICS[$metric])) return false;
        if (!is_finite($value) || $value < 0) return false;
        $max = self::MAX_VALUES[$metric] ?? 60000;
        if ($value > $max) $value = $max;
        $path = mb_substr($path, 0, 200);
        $device = $device !== null && in_array($device, ['mobile', 'desktop'], true) ? $device : null;
        try {
            $pdo->prepare('INSERT INTO web_vitals (path, metric, value, rating, device) VALUES (?,?,?,?,?)')
                ->execute([$path, $metric, round($value, 4), self::rating($metric, $value), $device]);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @param list<float> $values */
    public static function p75(array $values): float
    {
        if ($values === []) return 0.0;
        sort($values, SORT_NUMERIC);
        $idx = (int)floor(0.75 * (count($values) - 1));
        return (float)$values[$idx];
    }

    /** @return array<string,mixed> */
    public static function summary(PDO $pdo, int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $totals = [];
        $overallOk = true;
        $hasAny = false;
        foreach (array_keys(self::METRICS) as $metric) {
            $st = $pdo->prepare('SELECT value, rating FROM web_vitals WHERE metric = ? AND viewed_at >= ? ORDER BY value ASC LIMIT 20000');
            $st->execute([$metric, $since]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            $values = [];
            $dist = ['good' => 0, 'ni' => 0, 'poor' => 0];
            foreach ($rows as $r) {
                $values[] = (float)$r['value'];
                $rt = (string)$r['rating'];
                if (isset($dist[$rt])) $dist[$rt]++;
            }
            $samples = count($values);
            $p75 = self::p75($values);
            $rating = $samples > 0 ? self::rating($metric, $p75) : 'good';
            if ($samples > 0) { $hasAny = true; if ($rating !== 'good') $overallOk = false; }
            $totals[$metric] = ['p75' => $metric === 'cls' ? round($p75, 3) : (int)round($p75), 'rating' => $rating, 'samples' => $samples, 'distribution' => $dist];
        }

        // Sayfa bazli en kotu LCP (en az 1 ornek)
        $st = $pdo->prepare('SELECT path, metric, value FROM web_vitals WHERE viewed_at >= ? ORDER BY id DESC LIMIT 20000');
        $st->execute([$since]);
        $byPath = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $path = (string)$r['path'];
            $metric = (string)$r['metric'];
            if (!isset($byPath[$path])) $byPath[$path] = ['path' => $path, 'samples' => 0, 'lcp' => [], 'cls' => [], 'inp' => []];
            if (!isset($byPath[$path][$metric])) continue;
            $byPath[$path][$metric][] = (float)$r['value'];
            $byPath[$path]['samples']++;
        }
        $pages = [];
        foreach ($byPath as $p) {
            $row = ['path' => $p['path'], 'samples' => $p['samples']];
            foreach (array_keys(self::METRICS) as $metric) {
                $vals = $p[$metric];
                $row[$metric . '_p75'] = $vals === [] ? null : ($metric === 'cls' ? round(self::p75($vals), 3) : (int)round(self::p75($vals)));
                $row[$metric . '_rating'] = $vals === [] ? null : self::rating($metric, self::p75($vals));
            }
            $pages[] = $row;
        }
        usort($pages, static function (array $a, array $b): int {
            $ax = $a['lcp_p75'] ?? -1;
            $bx = $b['lcp_p75'] ?? -1;
            return $bx <=> $ax;
        });
        $pages = array_slice($pages, 0, 10);

        return [
            'days' => $days,
            'since' => $since,
            'has_data' => $hasAny,
            'overall_rating' => !$hasAny ? 'none' : ($overallOk ? 'good' : (self::hasPoor($totals) ? 'poor' : 'ni')),
            'totals' => $totals,
            'pages' => $pages,
        ];
    }

    /** @param array<string,array{p75:int|float,rating:string,samples:int,distribution:array<string,int>}> $totals */
    private static function hasPoor(array $totals): bool
    {
        foreach ($totals as $t) if (($t['samples'] ?? 0) > 0 && ($t['rating'] ?? '') === 'poor') return true;
        return false;
    }
}
