<?php
// Eklenti magazasi: https katalog feed'i, onbellek, lisans kontrollu kurulum.
// Katalog semasi: schema_version 1, items[]. Her paket icin https zip_url +
// sha256 zorunlu; lisans zorunlu ise kurulum oncesi LicenseManager kontrolu.
declare(strict_types=1);

require_once __DIR__ . '/LicenseManager.php';
require_once __DIR__ . '/PluginManager.php';
require_once __DIR__ . '/GscClient.php';
require_once __DIR__ . '/../../app/Services/UpdateService.php';

final class PluginStore
{
    public const MAX_FEED_BYTES = 524288;
    public const MAX_ITEMS = 200;

    public static function cachePath(string $storageDir): string
    {
        return rtrim($storageDir, '/') . '/store/catalog-latest.json';
    }

    /** @return array<string,mixed>|null */
    public static function load(string $storageDir): ?array
    {
        $f = self::cachePath($storageDir);
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /**
     * Katalog JSON'unu dogrular ve normalize eder.
     * @param array<string,mixed> $raw
     * @return array{ok:bool,error:string,items:list<array<string,mixed>>}
     */
    public static function normalize(array $raw): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'items' => []];
        if ((int)($raw['schema_version'] ?? 1) !== 1) return $fail('Katalog schema_version desteklenmiyor.');
        $items = $raw['items'] ?? null;
        if (!is_array($items)) return $fail('Catalog items array is required.');
        if (count($items) > self::MAX_ITEMS) return $fail('Catalog contains too many items.');
        $out = [];
        $seen = [];
        foreach ($items as $i => $it) {
            if (!is_array($it)) return $fail("items[$i] must be an object.");
            $slug = trim((string)($it['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) return $fail("items[$i] slug is invalid.");
            if (isset($seen[$slug])) return $fail("items[$i] duplicate slug: $slug");
            $seen[$slug] = true;
            $name = trim((string)($it['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) return $fail("items[$i] name zorunlu (1-120).");
            $version = trim((string)($it['version'] ?? ''));
            if (!preg_match('/^\d+\.\d+(?:\.\d+)?(?:-[A-Za-z0-9.-]+)?$/', $version)) return $fail("items[$i] version is invalid.");
            $type = in_array(($it['type'] ?? 'free'), ['free', 'paid'], true) ? (string)($it['type'] ?? 'free') : 'free';
            $licenseReq = array_key_exists('license_required', $it) ? (bool)$it['license_required'] : ($type === 'paid');
            $url = trim((string)($it['zip_url'] ?? ''));
            if (!\MiniCms\Services\UpdateService::urlAllowed($url)) return $fail("items[$i] zip_url must be a secure https address.");
            $fileVer = \MiniCms\Services\UpdateService::parseVersion(rawurldecode((string)(parse_url($url, PHP_URL_PATH) ?: '')));
            // zip adi hayos-vX surumune zorlanmaz; eklenti paketi farkli adlandirilabilir.
            $sha = strtolower(trim((string)($it['sha256'] ?? '')));
            if (!preg_match('/^[a-f0-9]{64}$/', $sha)) return $fail("items[$i] sha256 must be 64 hex characters.");
            $homepage = trim((string)($it['homepage'] ?? ''));
            if ($homepage !== '' && !\MiniCms\Services\UpdateService::urlAllowed($homepage)) return $fail("items[$i] homepage must be a secure https address.");
            $priceCents = isset($it['price_cents']) && is_numeric($it['price_cents']) ? max(0, (int)$it['price_cents']) : 0;
            $currency = strtoupper(trim((string)($it['currency'] ?? 'TRY')));
            if (!in_array($currency, ['TRY', 'USD', 'EUR'], true)) $currency = 'TRY';
            $sellerSlug = trim((string)($it['seller_slug'] ?? ''));
            if ($sellerSlug !== '' && !PluginManager::slugValid($sellerSlug)) return $fail("items[$i] seller_slug is invalid.");
            $out[] = [
                'slug' => $slug,
                'name' => $name,
                'version' => $version,
                'description' => mb_substr(trim((string)($it['description'] ?? '')), 0, 1000),
                'author' => mb_substr(trim((string)($it['author'] ?? '')), 0, 120),
                'type' => $type,
                'license_required' => $licenseReq,
                'price' => mb_substr(trim((string)($it['price'] ?? ($type === 'paid' ? 'Paid' : 'Free'))), 0, 40),
                'price_cents' => $priceCents,
                'currency' => $currency,
                'seller_slug' => $sellerSlug,
                'zip_url' => $url,
                'sha256' => $sha,
                'size' => max(0, (int)($it['size'] ?? 0)),
                'homepage' => $homepage,
                'requires' => is_array($it['requires'] ?? null) ? $it['requires'] : [],
            ];
        }
        return ['ok' => true, 'error' => '', 'items' => $out];
    }

    /**
     * Katalog feed'ini indirir, dogrular ve onbellege yazar.
     * @return array<string,mixed>
     */
    public static function refresh(PDO $pdo, string $storageDir, ?string $urlOverride = null, ?callable $http = null): array
    {
        $url = trim((string)($urlOverride ?? LicenseManager::setting($pdo, 'store_catalog_url')));
        if ($url === '') throw new InvalidArgumentException('Catalog URL is not configured.');
        if (!\MiniCms\Services\UpdateService::urlAllowed($url)) throw new InvalidArgumentException('Catalog URL must be a secure https URL.');
        $http = $http ?? [GscClient::class, 'http'];
        $res = $http('GET', $url, ['Accept: application/json'], '', 15);
        $status = (int)($res['status'] ?? 0);
        if ($status !== 200) throw new RuntimeException('Katalog indirilemedi (HTTP ' . $status . ').');
        $body = (string)($res['body'] ?? '');
        if ($body === '' || strlen($body) > self::MAX_FEED_BYTES) throw new RuntimeException('Catalog size is invalid.');
        $raw = json_decode($body, true);
        if (!is_array($raw)) throw new RuntimeException('Catalog is not valid JSON.');
        $norm = self::normalize($raw);
        if (!$norm['ok']) throw new RuntimeException((string)$norm['error']);
        // Onaylı yerel satıcı ürünlerini uzak katalogla birleştir.
        $items = $norm['items'];
        $local = self::localItems($pdo, $storageDir);
        if ($local !== []) {
            $localSlugs = array_column($local, 'slug');
            $items = array_values(array_filter($items, static fn(array $it): bool => !in_array($it['slug'] ?? '', $localSlugs, true)));
            $items = array_merge($items, $local);
        }
        $cache = ['fetched_at' => date('c'), 'url' => $url, 'schema_version' => 1, 'items' => $items];
        $path = self::cachePath($storageDir);
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents($path, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return $cache;
    }

    /**
     * Onaylanmış satıcı başvurularından yerel katalog öğeleri üretir.
     * zip_url: <domain>/store/download/<slug>, sha256 başvuru paketiyle aynı.
     * @return list<array<string,mixed>>
     */
    public static function localItems(PDO $pdo, string $storageDir, ?string $baseUrl = null): array
    {
        try {
            $rows = $pdo->query("SELECT * FROM store_submissions WHERE status = 'approved' ORDER BY slug ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        $rawBase = trim((string)($baseUrl ?? LicenseManager::setting($pdo, 'domain')));
        if ($rawBase !== '' && !preg_match('#^https?://#i', $rawBase)) $rawBase = 'https://' . $rawBase;
        $base = rtrim($rawBase, '/');
        if (!\MiniCms\Services\UpdateService::urlAllowed($base)) return [];
        $out = [];
        foreach ($rows as $r) {
            $slug = (string)$r['slug'];
            $url = $base . '/store/download/' . $slug;
            if (!\MiniCms\Services\UpdateService::urlAllowed($url)) continue;
            $priceCents = (int)$r['price_cents'];
            $currency = (string)$r['currency'];
            $type = (string)$r['type'] === 'paid' ? 'paid' : 'free';
            $out[] = [
                'slug' => $slug,
                'name' => (string)$r['name'],
                'version' => (string)$r['version'],
                'description' => (string)($r['description'] ?? ''),
                'author' => (string)($r['author'] ?? ''),
                'type' => $type,
                'license_required' => (bool)$r['license_required'],
                'price' => $priceCents > 0 ? number_format($priceCents / 100, 2, ',', '.') . ' ' . $currency : ($type === 'paid' ? 'Paid' : 'Free'),
                'price_cents' => $priceCents,
                'currency' => $currency,
                'seller_slug' => (string)$r['seller_slug'],
                'zip_url' => $url,
                'sha256' => (string)$r['zip_sha256'],
                'size' => (int)$r['zip_size'],
                'homepage' => '',
                'requires' => [],
                'source' => 'local',
            ];
        }
        return $out;
    }

    /**
     * Önbellekteki katalogda yerel (onaylı başvuru) öğelerini senkronlar.
     * @return array<string,mixed> güncel katalog
     */
    public static function syncLocal(PDO $pdo, string $storageDir): array
    {
        $catalog = self::load($storageDir);
        if ($catalog === null) $catalog = ['fetched_at' => date('c'), 'url' => 'local', 'schema_version' => 1, 'items' => []];
        $existing = array_values(array_filter((array)($catalog['items'] ?? []), static fn($it): bool => is_array($it) && ($it['source'] ?? '') !== 'local'));
        $local = self::localItems($pdo, $storageDir);
        $localSlugs = array_column($local, 'slug');
        $existing = array_values(array_filter($existing, static fn(array $it): bool => !in_array($it['slug'] ?? '', $localSlugs, true)));
        $catalog['items'] = array_merge($existing, $local);
        $catalog['schema_version'] = 1;
        $path = self::cachePath($storageDir);
        if (!is_dir(dirname($path))) @mkdir(dirname($path), 0775, true);
        @file_put_contents($path, json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return $catalog;
    }

    /**
     * Katalogdaki paketi kurar. Lisans gerekiyorsa aktif lisans sart; indirilen
     * dosyanin sha256 degeri katalogla karsilastirilir.
     * @param array<string,mixed> $catalog load() cikitisi
     * @return array<string,mixed> kurulan eklenti
     */
    public static function install(PDO $pdo, string $storageDir, PluginManager $pm, string $slug, array $catalog, string $siteDomain, ?callable $download = null): array
    {
        $item = null;
        foreach ((array)($catalog['items'] ?? []) as $it) if (($it['slug'] ?? '') === $slug) { $item = $it; break; }
        if ($item === null) throw new InvalidArgumentException('Package not found in the catalog: ' . $slug);
        if (!empty($item['license_required']) || ($item['type'] ?? 'free') === 'paid') {
            if (!LicenseManager::isActive($pdo, $storageDir, $slug, $siteDomain)) {
                throw new RuntimeException('A valid licence is required for this plugin. Add the licence key from the Store screen.');
            }
        }
        $zip = $download !== null ? (string)$download($item) : \MiniCms\Services\UpdateService::downloadToTemp((string)$item['zip_url']);
        if ($zip === '' || !is_file($zip)) throw new RuntimeException('Paket indirilemedi.');
        try {
            $actual = hash_file('sha256', $zip);
            if (!is_string($actual) || !hash_equals((string)$item['sha256'], strtolower($actual))) {
                throw new RuntimeException('Package sha256 verification failed (checksum).');
            }
            $plugin = $pm->installZip($zip, basename((string)(parse_url((string)$item['zip_url'], PHP_URL_PATH) ?: 'plugin.zip')));
            return ['plugin' => $plugin, 'item' => ['slug' => $slug, 'name' => $item['name'], 'version' => $item['version']]];
        } finally {
            if (is_file($zip)) @unlink($zip);
        }
    }
}
