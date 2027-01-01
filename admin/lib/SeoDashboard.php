<?php
/**
 * SeoDashboard - panel SEO panosu verisi (Faz 4).
 *
 * Tek cagrida mevcut raporlardan ozet kartlar + sayfa bazli "eksik" listesi
 * kurar: SEO kapisi (gate-latest), performans (perf-latest), IndexNow,
 * CSS hatti, dogrulama dosyalari, robots AI politikasi, sitemap URL sayisi,
 * GSC baglanti durumu ve son veri ozeti.
 */
declare(strict_types=1);

require_once __DIR__ . '/SeoGate.php';
require_once __DIR__ . '/PerfGate.php';
require_once __DIR__ . '/CssPipeline.php';
require_once __DIR__ . '/IndexNow.php';
require_once __DIR__ . '/RobotsPolicy.php';
require_once __DIR__ . '/VerificationFiles.php';
require_once __DIR__ . '/GscClient.php';
require_once __DIR__ . '/LinkChecker.php';

final class SeoDashboard
{
    /**
     * @param array<string,string> $settings
     * @return array<string,mixed>
     */
    public static function build(string $storageDir, array $settings, string $siteDir, string $verificationDir): array
    {
        $gate = SeoGate::loadReport($storageDir);
        $perf = PerfGate::loadReport($storageDir);
        $indexnow = IndexNow::loadReport($storageDir);
        $css = CssPipeline::loadReport($storageDir);
        $links = LinkChecker::loadReport($storageDir);
        $domain = (string)($settings['domain'] ?? '');
        $gsc = GscClient::status($storageDir, $domain, (string)($settings['gsc_property'] ?? ''));

        $robotsClosed = (string)($settings['seo_robots'] ?? '') === '0';
        $robotsBlocked = RobotsPolicy::parseDisallow((string)($settings['seo_ai_disallow'] ?? ''));
        $robotsAllowed = count(RobotsPolicy::BOTS) - count($robotsBlocked);

        $verify = VerificationFiles::listFiles($verificationDir);

        // Sitemap URL sayisi (yayindaki sitemap.xml'den).
        $sitemapUrls = 0;
        $smFile = rtrim($siteDir, '/') . '/sitemap.xml';
        if (is_file($smFile)) {
            $sitemapUrls = (int)preg_match_all('#<loc>\s*[^<\s]+\s*</loc>#i', (string)@file_get_contents($smFile));
        }

        $cards = [
            'gate' => [
                'ok' => (bool)($gate['ok'] ?? false),
                'generated_at' => (string)($gate['generated_at'] ?? ''),
                'pages' => (int)($gate['summary']['pages'] ?? 0),
                'errors' => (int)($gate['summary']['errors'] ?? 0),
                'warnings' => (int)($gate['summary']['warnings'] ?? 0),
                'failing_pages' => (int)($gate['summary']['failing_pages'] ?? 0),
            ],
            'perf' => [
                'ok' => (bool)($perf['ok'] ?? false),
                'generated_at' => (string)($perf['generated_at'] ?? ''),
                'pages' => (int)($perf['summary']['pages'] ?? 0),
                'warnings' => (int)($perf['summary']['warnings'] ?? 0),
                'breaching_pages' => (int)($perf['summary']['breaching_pages'] ?? 0),
            ],
            'indexnow' => [
                'status' => (string)($indexnow['status'] ?? 'none'),
                'reason' => (string)($indexnow['reason'] ?? ''),
                'urls' => (int)($indexnow['urls'] ?? 0),
                'http' => (int)($indexnow['http'] ?? 0),
                'generated_at' => (string)($indexnow['generated_at'] ?? ''),
                'enabled' => (string)($settings['indexnow_enabled'] ?? '1') !== '0',
            ],
            'css' => [
                'files' => (int)($css['files'] ?? 0),
                'saved_bytes' => (int)($css['saved_bytes'] ?? 0),
                'removed_faces' => (int)($css['removed_faces'] ?? 0),
                'data_uri_fonts' => is_array($css['data_uri_fonts'] ?? null) ? count($css['data_uri_fonts']) : 0,
                'extracted_fonts' => is_array($css['extracted_fonts'] ?? null) ? count($css['extracted_fonts']) : 0,
                'extracted_bytes' => (int)($css['extracted_bytes'] ?? 0),
                'generated_at' => (string)($css['generated_at'] ?? ''),
            ],
            'robots' => [
                'closed' => $robotsClosed,
                'blocked' => count($robotsBlocked),
                'allowed' => max(0, $robotsAllowed),
                'blocked_bots' => $robotsBlocked,
            ],
            'verification' => [
                'count' => count($verify),
                'names' => array_map(static fn(array $f): string => (string)$f['name'], $verify),
            ],
            'links' => [
                'ok' => (bool)($links['summary']['ok'] ?? false),
                'generated_at' => (string)($links['generated_at'] ?? ''),
                'pages' => (int)($links['summary']['pages'] ?? 0),
                'links' => (int)($links['summary']['links'] ?? 0),
                'assets' => (int)($links['summary']['assets'] ?? 0),
                'broken_links' => (int)($links['summary']['broken_links'] ?? 0),
                'broken_assets' => (int)($links['summary']['broken_assets'] ?? 0),
                'redirected' => (int)($links['summary']['redirected'] ?? 0),
                'chains' => (int)($links['summary']['chains'] ?? 0),
                'loops' => (int)($links['summary']['loops'] ?? 0),
            ],
            'sitemap' => ['urls' => $sitemapUrls],
            'gsc' => $gsc,
        ];

        // Eksik listesi: gate hatalari/uyarilari + perf uyarilari kod bazinda.
        $issues = [];
        $addIssue = static function (string $source, string $code, string $file) use (&$issues): void {
            if (!isset($issues[$source . '|' . $code])) {
                $issues[$source . '|' . $code] = ['source' => $source, 'code' => $code, 'count' => 0, 'pages' => []];
            }
            $issues[$source . '|' . $code]['count']++;
            if (count($issues[$source . '|' . $code]['pages']) < 20 && !in_array($file, $issues[$source . '|' . $code]['pages'], true)) $issues[$source . '|' . $code]['pages'][] = $file;
        };
        $pageStats = [];
        $addPage = static function (string $file, string $kind, int $n) use (&$pageStats): void {
            if (!isset($pageStats[$file])) $pageStats[$file] = ['file' => $file, 'errors' => 0, 'warnings' => 0, 'perf' => 0];
            $pageStats[$file][$kind] += $n;
        };
        foreach ((array)($gate['pages'] ?? []) as $p) {
            $file = (string)($p['file'] ?? '');
            foreach ((array)($p['errors'] ?? []) as $e) {
                $addIssue('gate_error', (string)($e['code'] ?? ''), $file);
            }
            foreach ((array)($p['warnings'] ?? []) as $w) {
                $addIssue('gate_warning', (string)($w['code'] ?? ''), $file);
            }
            $ec = (int)($p['error_count'] ?? 0);
            $wc = (int)($p['warning_count'] ?? 0);
            if ($ec > 0) $addPage($file, 'errors', $ec);
            if ($wc > 0) $addPage($file, 'warnings', $wc);
        }
        foreach ((array)($perf['pages'] ?? []) as $p) {
            $file = (string)($p['file'] ?? '');
            $ws = (array)($p['warnings'] ?? []);
            foreach ($ws as $w) $addIssue('perf', (string)($w['code'] ?? ''), $file);
            if ($ws !== []) $addPage($file, 'perf', count($ws));
        }
        foreach ((array)($links['pages'] ?? []) as $p) {
            $file = (string)($p['file'] ?? '');
            foreach ((array)($p['issues'] ?? []) as $iss) {
                $ico = (string)($iss['code'] ?? '');
                $code = $ico === 'broken' ? 'link_broken' : ($ico === 'broken_asset' ? 'asset_broken' : 'link_' . $ico);
                $addIssue('links', $code, $file);
            }
        }
        $issueList = array_values($issues);
        usort($issueList, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
        $pageList = array_values($pageStats);
        usort($pageList, static function (array $a, array $b): int {
            $sa = $a['errors'] * 10 + $a['warnings'] + $a['perf'];
            $sb = $b['errors'] * 10 + $b['warnings'] + $b['perf'];
            return $sb <=> $sa;
        });

        return [
            'version' => 1,
            'generated_at' => date('c'),
            'domain' => $domain,
            'cards' => $cards,
            'issues' => array_slice($issueList, 0, 40),
            'pages' => array_slice($pageList, 0, 20),
        ];
    }
}
