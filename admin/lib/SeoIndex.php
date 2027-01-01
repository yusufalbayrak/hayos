<?php
// Indeks takibi: entegrasyon kasasindaki kimlik bilgileriyle Google Search
// Console, Bing Webmaster ve Yandex Webmaster'dan indeks/trafik ozetlerini
// ceker; birlestirilmis raporu storage/seo/index-latest.json'a yazar.
declare(strict_types=1);

require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/GscClient.php';
require_once __DIR__ . '/BingClient.php';
require_once __DIR__ . '/YandexClient.php';
require_once __DIR__ . '/Ga4Client.php';

final class SeoIndex
{
    /** Vault provider -> rapor anahtari */
    public const PROVIDERS = [
        'google_search_console' => 'google_search_console',
        'google_analytics' => 'google_analytics',
        'bing_webmaster' => 'bing',
        'yandex_webmaster' => 'yandex',
    ];

    private PDO $pdo;
    private string $storageDir;
    private string $domain;

    public function __construct(PDO $pdo, string $storageDir, string $domain)
    {
        $this->pdo = $pdo;
        $this->storageDir = rtrim($storageDir, '/');
        $this->domain = trim($domain);
    }

    /** @return array<string,bool> vault'ta tum zorunlu alanlari kayitli mi */
    public function configured(): array
    {
        $vault = new IntegrationVault($this->pdo, $this->storageDir);
        $out = ['gsc' => false, 'ga4' => false, 'bing' => false, 'yandex' => false];
        foreach ($vault->listProviders() as $item) {
            $map = ['google_search_console' => 'gsc', 'google_analytics' => 'ga4', 'bing_webmaster' => 'bing', 'yandex_webmaster' => 'yandex'];
            if (!isset($map[$item['provider']])) continue;
            $ok = $item['configured'];
            foreach ($item['fields'] as $f) if (!empty($f['required']) && empty($f['set'])) $ok = false;
            $out[$map[$item['provider']]] = $ok;
        }
        return $out;
    }

    /**
     * Tum yapilandirilmis saglayicilari ceker. Ag cagrilari $http uzerinden
     * yapilir (test icin enjekte edilebilir; GscClient::http imzasiyla uyumlu).
     * @return array<string,mixed> rapor
     */
    public function run(?callable $http = null): array
    {
        $vault = new IntegrationVault($this->pdo, $this->storageDir);
        $gscCreds = $vault->getCredentials('google_search_console');
        $ga4Creds = $vault->getCredentials('google_analytics');
        $bingCreds = $vault->getCredentials('bing_webmaster');
        $yandexCreds = $vault->getCredentials('yandex_webmaster');

        $providers = [];

        // Google Search Console
        if ($gscCreds !== []) {
            $credRaw = (string)($gscCreds['service_account_json'] ?? '');
            $cred = GscClient::validateServiceAccount($credRaw);
            $property = trim((string)($gscCreds['property'] ?? ''));
            if ($cred === null) {
                $providers['google_search_console'] = ['configured' => true, 'ok' => false, 'error' => 'Service account JSON is invalid.'];
            } else {
                $res = GscClient::fetchWithCredential($this->storageDir, $this->domain, $property, $cred, 28, $http, true);
                if (!empty($res['ok']) && is_array($res['report'] ?? null)) {
                    $r = $res['report'];
                    $providers['google_search_console'] = [
                        'configured' => true, 'ok' => true, 'error' => '',
                        'property' => (string)($r['property'] ?? $property),
                        'days' => (int)($r['days'] ?? 28),
                        'totals' => $r['totals'] ?? [],
                        'in_index' => isset($r['index']['indexed']) ? (int)$r['index']['indexed'] : null,
                        'submitted' => isset($r['index']['submitted']) ? (int)$r['index']['submitted'] : null,
                        'top_queries' => $r['top_queries'] ?? [],
                        'generated_at' => (string)($r['generated_at'] ?? ''),
                    ];
                } else {
                    $providers['google_search_console'] = ['configured' => true, 'ok' => false, 'error' => (string)($res['message'] ?? 'GSC data could not be fetched.')];
                }
            }
        } else {
            $providers['google_search_console'] = ['configured' => false, 'ok' => false, 'error' => 'No integration record.'];
        }

        // Bing Webmaster
        if ($bingCreds !== []) {
            $key = (string)($bingCreds['api_key'] ?? '');
            $site = trim((string)($bingCreds['site_url'] ?? ''));
            if ($site === '') $site = $this->domain !== '' ? BingClient::siteUrl($this->domain) : '';
            $res = BingClient::fetch($this->storageDir, $site, $key, $http, 28);
            if (!empty($res['ok']) && is_array($res['report'] ?? null)) {
                $r = $res['report'];
                $providers['bing'] = [
                    'configured' => true, 'ok' => true, 'error' => '',
                    'site_url' => (string)($r['site_url'] ?? $site),
                    'days' => (int)($r['days'] ?? 28),
                    'in_index' => (int)($r['in_index'] ?? 0),
                    'crawled_pages' => (int)($r['crawled_pages'] ?? 0),
                    'crawl_errors' => (int)($r['crawl_errors'] ?? 0),
                    'totals' => $r['totals'] ?? [],
                    'quota' => $r['quota'] ?? [],
                    'top_queries' => $r['top_queries'] ?? [],
                    'generated_at' => (string)($r['generated_at'] ?? ''),
                ];
            } else {
                $providers['bing'] = ['configured' => true, 'ok' => false, 'error' => (string)($res['message'] ?? 'Bing data could not be fetched.')];
            }
        } else {
            $providers['bing'] = ['configured' => false, 'ok' => false, 'error' => 'No integration record.'];
        }

        // Yandex Webmaster
        if ($yandexCreds !== []) {
            $res = YandexClient::fetch($this->storageDir, $yandexCreds, $this->domain, $http, 30);
            if (!empty($res['ok']) && is_array($res['report'] ?? null)) {
                $r = $res['report'];
                $providers['yandex'] = [
                    'configured' => true, 'ok' => true, 'error' => '',
                    'host_id' => (string)($r['host_id'] ?? ''),
                    'days' => (int)($r['days'] ?? 30),
                    'in_search' => $r['in_search'] ?? null,
                    'indexing' => $r['indexing'] ?? [],
                    'generated_at' => (string)($r['generated_at'] ?? ''),
                ];
            } else {
                $providers['yandex'] = ['configured' => true, 'ok' => false, 'error' => (string)($res['message'] ?? 'Yandex data could not be fetched.')];
            }
        } else {
            $providers['yandex'] = ['configured' => false, 'ok' => false, 'error' => 'No integration record.'];
        }

        // Google Analytics 4 (Data API; GSC servis hesabi property'de Viewer olmali)
        if ($ga4Creds !== []) {
            $propId = trim((string)($ga4Creds['property_id'] ?? ''));
            $saCred = GscClient::validateServiceAccount((string)($gscCreds['service_account_json'] ?? ''));
            if ($propId === '') {
                $providers['google_analytics'] = ['configured' => true, 'ok' => false, 'error' => 'GA4 property ID is not configured (Integrations → Google Analytics 4).'];
            } elseif ($saCred === null) {
                $providers['google_analytics'] = ['configured' => true, 'ok' => false, 'error' => 'A GSC service account JSON is required for the GA4 Data API.'];
            } else {
                $res = Ga4Client::fetch($this->storageDir, $propId, $saCred, 28, $http);
                if (!empty($res['ok']) && is_array($res['report'] ?? null)) {
                    $r = $res['report'];
                    $providers['google_analytics'] = [
                        'configured' => true, 'ok' => true, 'error' => '',
                        'property_id' => (string)($r['property_id'] ?? $propId),
                        'days' => (int)($r['days'] ?? 28),
                        'totals' => $r['totals'] ?? [],
                        'top_pages' => $r['top_pages'] ?? [],
                        'top_channels' => $r['top_channels'] ?? [],
                        'generated_at' => (string)($r['generated_at'] ?? ''),
                    ];
                } else {
                    $providers['google_analytics'] = ['configured' => true, 'ok' => false, 'error' => (string)($res['message'] ?? 'GA4 data could not be fetched.')];
                }
            }
        } else {
            $providers['google_analytics'] = ['configured' => false, 'ok' => false, 'error' => 'No integration record.'];
        }

        $report = [
            'version' => 1,
            'generated_at' => date('c'),
            'domain' => $this->domain,
            'providers' => $providers,
        ];
        $this->save($report);
        return $report;
    }

    /** @return array<string,mixed>|null */
    public static function load(string $storageDir): ?array
    {
        $f = rtrim($storageDir, '/') . '/seo/index-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /** @param array<string,mixed> $report */
    private function save(array $report): void
    {
        $dir = $this->storageDir . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/index-latest.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
