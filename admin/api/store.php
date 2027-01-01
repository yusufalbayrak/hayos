<?php
// Magaza + lisans yonetimi (admin): katalog ayarlari, katalog yenileme,
// lisans kaydi/dogrulama/silme, katalogdan lisans kontrollu kurulum.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/PluginStore.php';
header('Content-Type: application/json; charset=utf-8');

requireRole('admin');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$domain = LicenseManager::setting($pdo, 'domain');
$pm = new PluginManager($pdo, $storage . '/plugins');
LicenseManager::ensure($pdo);
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $slugs = [];
    foreach ($pm->listPlugins() as $pl) $slugs[$pl['slug']] = ['version' => $pl['version'], 'enabled' => $pl['enabled'], 'status' => $pl['status']];
    out([
        'ok' => true,
        'catalog' => PluginStore::load($storage),
        'installed' => $slugs,
        'licenses' => LicenseManager::all($pdo, $storage),
        'config' => [
            'catalog_url' => LicenseManager::setting($pdo, 'store_catalog_url'),
            'public_key' => LicenseManager::setting($pdo, 'store_public_key'),
            'signing_key_set' => LicenseManager::signingKeySet($pdo, $storage),
        ],
        'domain' => $domain,
    ]);
}
if ($method !== 'POST') fail('method', 405);

$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'config':
            $url = trim((string)($b['catalog_url'] ?? ''));
            $pub = trim((string)($b['public_key'] ?? ''));
            if ($url !== '' && !\MiniCms\Services\UpdateService::urlAllowed($url)) {
                throw new InvalidArgumentException('Katalog adresi güvenli bir https URL olmalı.');
            }
            if ($pub !== '' && !\MiniCms\Services\UpdateService::publicKeyValid($pub)) {
                throw new InvalidArgumentException('Mağaza açık anahtarı base64 Ed25519 (32 bayt) biçiminde olmalı.');
            }
            $signing = trim((string)($b['signing_key'] ?? ''));
            if ($signing !== '') LicenseManager::saveSigningKey($pdo, $storage, $signing);
            LicenseManager::saveSetting($pdo, 'store_catalog_url', $url);
            LicenseManager::saveSetting($pdo, 'store_public_key', $pub);
            audit('store_config', $url !== '' ? $url : '-');
            out(['ok' => true, 'config' => ['catalog_url' => $url, 'public_key' => $pub, 'signing_key_set' => LicenseManager::signingKeySet($pdo, $storage)]]);

        case 'catalog_refresh':
            \MiniCms\Security\RateLimit::check($pdo, 'store_catalog', 20, 3600);
            $cache = PluginStore::refresh($pdo, $storage);
            audit('store_catalog_refresh', 'items=' . count($cache['items']));
            out(['ok' => true, 'catalog' => $cache]);

        case 'license_save':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) throw new InvalidArgumentException('Eklenti slug biçimi geçersiz.');
            $token = trim((string)($b['license_key'] ?? ''));
            if ($token === '') throw new InvalidArgumentException('Lisans anahtarı boş olamaz.');
            $rec = LicenseManager::save($pdo, $storage, $slug, $token, $domain);
            audit('store_license', $slug . ' ' . (string)$rec['status']);
            out(['ok' => true, 'license' => $rec, 'licenses' => LicenseManager::all($pdo, $storage)]);

        case 'license_revalidate':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) throw new InvalidArgumentException('Eklenti slug biçimi geçersiz.');
            $rec = LicenseManager::revalidate($pdo, $storage, $slug, $domain);
            audit('store_license_revalidate', $slug . ' ' . (string)$rec['status']);
            out(['ok' => true, 'license' => $rec, 'licenses' => LicenseManager::all($pdo, $storage)]);

        case 'license_delete':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) throw new InvalidArgumentException('Eklenti slug biçimi geçersiz.');
            LicenseManager::delete($pdo, $slug);
            audit('store_license_delete', $slug);
            out(['ok' => true, 'licenses' => LicenseManager::all($pdo, $storage)]);

        case 'install':
            $slug = trim((string)($b['slug'] ?? ''));
            if (!PluginManager::slugValid($slug)) throw new InvalidArgumentException('Eklenti slug biçimi geçersiz.');
            $catalog = PluginStore::load($storage);
            if ($catalog === null) throw new RuntimeException('Katalog önbelleği boş. Önce "Kataloğu yenile" düğmesine basın.');
            $res = PluginStore::install($pdo, $storage, $pm, $slug, $catalog, $domain);
            audit('store_install', $slug . ' ' . (string)($res['item']['version'] ?? ''));
            out(['ok' => true, 'plugin' => $res['plugin'], 'item' => $res['item'], 'installed' => $pm->listPlugins()]);

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('store_error', 422, ['message' => $e->getMessage()]);
}
