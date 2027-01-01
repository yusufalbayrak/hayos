<?php
// Aktif tema ve modül yapılandırmasını döndürür
// Frontend bu endpoint'ten sidebar menüsü ve route'ları oluşturur
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') fail('method', 405);
RateLimit::check($pdo, 'modules_list', 30, 60);

// Bilgi sizintisi onlemi: aktif tema (slug/version/supports) ve modul envanteri
// yalniz kimlikli panel kullanicilarina acilir. Panel SPA'si login sonrasi
// calistigindan anonim cagrinin UI'a ihtiyaci yoktur.
if (function_exists('adminId') && adminId() === null) out(['ok' => true, 'modules' => [], 'theme' => null]);

// Kimlikli istek icin dolgu verisi: aktif tema + modul yapilandirmasi.
require_once __DIR__ . '/../lib/NavUsage.php';
require_once __DIR__ . '/../lib/ModuleAccess.php';
$modulesConfig = require dirname(__DIR__, 2) . '/config/modules.php';

// Aktif temayı bul
$activeTheme = null;
$supports = ['home', 'pages', 'posts', 'categories'];
try {
    $stmt = $pdo->query("SELECT slug, version, storage_path, manifest_json FROM themes WHERE status = 'active' LIMIT 1");
    $activeTheme = $stmt->fetch();
    if ($activeTheme) {
        $manifest = json_decode((string)$activeTheme['manifest_json'], true);
        $supports = $manifest['supports'] ?? ['home', 'pages', 'posts', 'categories'];
    }
} catch (Throwable $e) {
}

// Sadece temanın desteklediği + her zaman gösterilecek sistem modülleri
$activeModules = [];
$alwaysShow = ['media', 'subscribers', 'themes', 'seo_panosu', 'geo', 'geo_motoru', 'ai_referrals', 'perf_engine', 'seo', 'seo_denetimi', 'seo_indeks', 'settings', 'security', 'system', 'users', 'api', 'comments', 'forms', 'templates', 'menus', 'logs', 'analytics', 'plugins', 'integrations', 'store', 'sellers', 'store_moderation', 'payouts', 'fleet', 'mail', 'search', 'redirects', 'locations'];

foreach ($modulesConfig as $key => $mod) {
    $isAlways = in_array($key, $alwaysShow, true);
    $isSupported = in_array($key, $supports, true);

    // Eğer "home" destekleniyorsa pages/posts/categories'i göster
    if (in_array('home', $supports, true) && in_array($key, ['pages', 'posts', 'categories'], true)) {
        $isSupported = true;
    }

    if ($isAlways || $isSupported) {
        $activeModules[$key] = $mod;
    }
}

// Rol ve paket filtresi: tek kaynak ModuleAccess. Backend kapilari da ayni
// politikayi requireAuth icinde uygular; menu yalniz kullaniciya acik olani gosterir.
$role = function_exists('currentRole') ? currentRole() : '';
$edition = \ModuleAccess::edition($pdo);
if (adminId() !== null) {
    foreach (array_keys($activeModules) as $key) {
        if (!\ModuleAccess::editionAllows($key, $edition)) {
            unset($activeModules[$key]);
            continue;
        }
        if ($role !== '' && !\MiniCms\Http\Access::allows($role, \ModuleAccess::minRole($key))) {
            unset($activeModules[$key]);
        }
    }
}

// Aktif tema bilgisi
$theme = null;
if ($activeTheme) {
    $theme = [
        'slug' => $activeTheme['slug'],
        'version' => $activeTheme['version'],
        'supports' => $supports,
    ];
}

// Sidebar sıralaması: önce grup (content < system), sonra config'teki `sort`.
$groupRank = ['content' => 0, 'system' => 1];
$moduleRank = static function (array $mod) use ($groupRank): int {
    return $groupRank[$mod['group'] ?? ''] ?? 9;
};
uasort($activeModules, static function (array $a, array $b) use ($moduleRank): int {
    $byGroup = $moduleRank($a) <=> $moduleRank($b);
    if ($byGroup !== 0) return $byGroup;
    return ((int)($a['sort'] ?? PHP_INT_MAX)) <=> ((int)($b['sort'] ?? PHP_INT_MAX));
});

$usage = NavUsage::flags($pdo, dirname(__DIR__, 2) . '/storage');
out(['ok' => true, 'modules' => $activeModules, 'theme' => $theme, 'flags' => $usage, 'edition' => $edition, 'role' => $role]);
