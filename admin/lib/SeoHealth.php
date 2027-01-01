<?php
/**
 * SeoHealth - SEO/GEO/hız/kapı raporlarını tek "sağlık" özetinde toplar.
 *
 * Panel ana sayfasındaki tek kart için: her parça 0-100 arası bir puana
 * indirgenir (raporlar yoksa ilgili parça null kalır ve ortalamaya girmez):
 *  - seo:   SeoAudit site puanı (varsa)
 *  - geo:   GeoAudit site puanı (varsa)
 *  - perf:  PerfGate uyarı sayısı → 100 - uyarı×4 (alt sınır 0)
 *  - gate:  SeoGate hata sayısı → 100 - hata×20 (alt sınır 0)
 * overall: mevcut parçaların ortalaması; harf notu SeoAudit eşikleriyle aynı
 * (A ≥ 90, B ≥ 75, C ≥ 60, D < 60).
 */
declare(strict_types=1);

final class SeoHealth
{
    public const SECTIONS = ['seo', 'geo', 'perf', 'gate'];

    /** @return array<string,mixed> */
    public static function collect(PDO $pdo, string $storageDir): array
    {
        foreach (['SeoAudit', 'GeoAudit', 'SeoGate', 'PerfGate', 'WebVitals'] as $cls) {
            $f = __DIR__ . '/' . $cls . '.php';
            if (is_file($f)) require_once $f;
        }

        $seo = ['score' => null, 'grade' => null, 'at' => '', 'pages' => 0, 'issues' => []];
        $seoReport = class_exists('SeoAudit') ? SeoAudit::load($storageDir) : null;
        if (is_array($seoReport) && isset($seoReport['summary'])) {
            $s = (array)$seoReport['summary'];
            $seo = [
                'score' => (int)($s['score'] ?? 0),
                'grade' => (string)($s['grade'] ?? ''),
                'at' => (string)($seoReport['generated_at'] ?? ''),
                'pages' => (int)($s['pages'] ?? 0),
                'issues' => self::topIssues((array)($s['issues'] ?? []), (array)SeoAudit::ISSUE_LABELS),
            ];
        }

        $geo = ['score' => null, 'grade' => null, 'at' => '', 'pages' => 0, 'llms' => null, 'ai_policy' => null, 'issues' => []];
        $geoReport = class_exists('GeoAudit') ? GeoAudit::load($storageDir) : null;
        if (is_array($geoReport) && isset($geoReport['summary'])) {
            $s = (array)$geoReport['summary'];
            $labels = [];
            foreach (['ISSUE_LABELS', 'SITE_ISSUE_LABELS'] as $c) {
                $const = 'GeoAudit::' . $c;
                if (defined($const) && is_array(constant($const))) $labels += (array)constant($const);
            }
            $geo = [
                'score' => (int)($s['score'] ?? 0),
                'grade' => (string)($s['grade'] ?? ''),
                'at' => (string)($geoReport['generated_at'] ?? ''),
                'pages' => (int)($s['pages'] ?? 0),
                'llms' => !empty($s['llms']['exists']),
                'ai_policy' => !empty($s['ai_policy']['explicit']),
                'issues' => self::topIssues((array)($s['issues'] ?? []), $labels),
            ];
        }

        $perf = ['score' => null, 'at' => '', 'warnings' => 0, 'ok' => null];
        $perfReport = class_exists('PerfGate') ? PerfGate::loadReport($storageDir) : null;
        if (is_array($perfReport) && isset($perfReport['summary'])) {
            $warn = (int)($perfReport['summary']['warnings'] ?? 0);
            $perf = [
                'score' => max(0, 100 - $warn * 4),
                'at' => (string)($perfReport['generated_at'] ?? ''),
                'warnings' => $warn,
                'ok' => !empty($perfReport['ok']),
            ];
        }

        $gate = ['score' => null, 'at' => '', 'errors' => 0, 'warnings' => 0, 'ok' => null];
        $gateReport = class_exists('SeoGate') ? SeoGate::loadReport($storageDir) : null;
        if (is_array($gateReport) && isset($gateReport['summary'])) {
            $errors = (int)($gateReport['summary']['errors'] ?? 0);
            $gate = [
                'score' => max(0, 100 - $errors * 20),
                'at' => (string)($gateReport['generated_at'] ?? ''),
                'errors' => $errors,
                'warnings' => (int)($gateReport['summary']['warnings'] ?? 0),
                'ok' => !empty($gateReport['ok']),
            ];
        }

        // Gerçek kullanıcı ölçümü (Web Vitals): puan parçası değil, bilgi.
        $vitals = null;
        if (class_exists('WebVitals')) {
            try {
                $v = WebVitals::summary($pdo, 30);
                if (!empty($v['has_data'])) {
                    $totals = (array)($v['totals'] ?? []);
                    $vitals = [
                        'overall_rating' => (string)($v['overall_rating'] ?? 'none'),
                        'lcp' => ['p75' => $totals['lcp']['p75'] ?? null, 'rating' => $totals['lcp']['rating'] ?? null],
                        'cls' => ['p75' => $totals['cls']['p75'] ?? null, 'rating' => $totals['cls']['rating'] ?? null],
                        'inp' => ['p75' => $totals['inp']['p75'] ?? null, 'rating' => $totals['inp']['rating'] ?? null],
                    ];
                }
            } catch (Throwable $e) {
                $vitals = null;
            }
        }

        $scores = [];
        foreach ([$seo, $geo, $perf, $gate] as $p) {
            if (($p['score'] ?? null) !== null) $scores[] = (int)$p['score'];
        }
        $overall = $scores !== [] ? (int)round(array_sum($scores) / count($scores)) : null;

        return [
            'overall' => $overall,
            'grade' => $overall === null ? null : self::grade($overall),
            'seo' => $seo,
            'geo' => $geo,
            'perf' => $perf,
            'gate' => $gate,
            'vitals' => $vitals,
            'generated_at' => gmdate('c'),
        ];
    }

    /**
     * @param array<string,int> $issues kod => sayı
     * @param array<string,array{0:string,1:int}> $labels
     * @return list<array{code:string,label:string,count:int}>
     */
    private static function topIssues(array $issues, array $labels): array
    {
        $rows = [];
        foreach ($issues as $code => $n) {
            if ((int)$n <= 0) continue;
            $rows[] = ['code' => (string)$code, 'label' => (string)($labels[$code][0] ?? $code), 'count' => (int)$n];
        }
        usort($rows, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
        return array_slice($rows, 0, 3);
    }

    public static function grade(int $score): string
    {
        return $score >= 90 ? 'A' : ($score >= 75 ? 'B' : ($score >= 60 ? 'C' : 'D'));
    }
}
