<?php
declare(strict_types=1);

// --- Ilk yayin kontrol listesi (SiteReadiness) ---
require_once dirname(__DIR__, 2) . '/admin/lib/SiteReadiness.php';
$__rEmpty = SiteReadiness::evaluate([]);
t('site readiness: bos sinyallerde 4 adim da acik', $__rEmpty['done'] === 0 && $__rEmpty['total'] === 4 && count($__rEmpty['steps']) === 4 && $__rEmpty['published'] === false && $__rEmpty['published_at'] === null);
$__rFull = SiteReadiness::evaluate([
    'site_name' => 'Şenol Optik',
    'domain' => 'senoloptik.com.tr',
    'active_theme' => true,
    'content_count' => 3,
    'published' => true,
    'published_at' => '2026-12-28T12:00:00+03:00',
]);
t('site readiness: tum sinyaller tamamlanir ve yayin tarihi tasinir', $__rFull['done'] === 4 && $__rFull['published'] === true && $__rFull['published_at'] === '2026-12-28T12:00:00+03:00' && array_column($__rFull['steps'], 'done') === [true, true, true, true]);
$__rHalf = SiteReadiness::evaluate(['site_name' => 'X', 'domain' => '', 'active_theme' => false, 'content_count' => 1, 'published' => false]);
t('site readiness: eksik alan adi site adimini kapatir, icerik adimi acilir', $__rHalf['done'] === 1 && $__rHalf['steps'][0]['done'] === false && $__rHalf['steps'][2]['done'] === true);
$__statsSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/stats_get.php');
t('site readiness: stats ucu onboarding alanini SiteReadiness ile doldurur', str_contains($__statsSrc, 'SiteReadiness::evaluate') && str_contains($__statsSrc, "'onboarding' => \$onboarding") && str_contains($__statsSrc, "FROM themes WHERE status = 'active'"));
$__dashSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/dashboard/dashboard-onboarding-card.tsx');
$__shellSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/app-shell.tsx');
t('panel: onboarding sunucu durumunu kullanir ve yayin dugmesi bagli', str_contains($__dashSrc, 'stats.onboarding') && str_contains($__dashSrc, '<PublishButton') && str_contains($__dashSrc, 'onPublished'));
t('panel: komut paleti yalniz gorunen nav gruplarini listeler', str_contains($__shellSrc, 'navGroups.map((group)') && !str_contains($__shellSrc, 'const mainItems') && !str_contains($__shellSrc, 'const systemItems'));

require_once dirname(__DIR__, 2) . '/admin/lib/Onboarding.php';
$__obPdo = new PDO('sqlite::memory:');
$__obPdo->exec('CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)');
$__obPdo->exec('CREATE TABLE themes (id INTEGER PRIMARY KEY, status TEXT)');
$__obSig = Onboarding::signals($__obPdo);
$__obEval = SiteReadiness::evaluate($__obSig);
t('onboarding: yeni kurulumda hicbir adim otomatik tamamlanmaz', $__obEval['done'] === 0 && $__obSig['published'] === false);
Onboarding::mark($__obPdo, 'site');
Onboarding::mark($__obPdo, 'theme');
Onboarding::mark($__obPdo, 'content');
Onboarding::mark($__obPdo, 'publish');
$__obSig2 = Onboarding::signals($__obPdo);
$__obEval2 = SiteReadiness::evaluate($__obSig2);
t('onboarding: dort kullanici eylemi sonrasi 4/4 olur', $__obEval2['done'] === 4 && $__obSig2['published'] === true && $__obSig2['published_at'] !== null);
$__statsSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/stats_get.php');
t('onboarding: stats otomatik icerik/tema yerine Onboarding sinyallerini kullanir', str_contains($__statsSrc, 'Onboarding::signals($pdo)') && str_contains($__statsSrc, "has_active_theme"));
$__publishSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/site_publish.php');
$__publishTrait = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/PublishTrait.php');
t('onboarding: ilk yayin yalnizca acik yayinla eyleminde isaretlenir', str_contains($__publishSrc, "Onboarding::mark(\$pdo, 'publish')") && str_contains($__publishSrc, 'FirstRunMetrics::markPublished') && !str_contains($__publishTrait, 'markPublished'));
$__ssSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
$__taSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_activate.php');
$__ppSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/posts_publish.php');
t('onboarding: site/tema/icerik uclari ilgili adimi isaretler', str_contains($__ssSrc, 'markSiteIfReady') && str_contains($__taSrc, "Onboarding::mark(\$pdo, 'theme')") && str_contains($__ppSrc, "Onboarding::mark(\$pdo, 'content')"));
t('onboarding: eski kurulumlar icin backfill migration vardir', is_file(dirname(__DIR__, 2) . '/database/migrations/073_onboarding_backfill.php'));
$__assets = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/AssetsTrait.php');
t('htaccess: kuyruk egik kurali gercek dizinleri atlar', str_contains($__assets, 'RewriteCond %{REQUEST_FILENAME} !-d') && str_contains($__assets, 'RewriteRule ^(.+?)/\\$ /\\$1 [L,R=301]'));
$__life2 = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/LifecycleTrait.php');
$__sp = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/site_publish.php');
t('yayin: panel/admin sembolik baglantilari korunur', str_contains($__life2, 'is_dir($kaynak) || is_link($kaynak)') && str_contains($__life2, '!file_exists($hedef) && !is_link($hedef)') && str_contains($__sp, 'is_link($v)'));
$__contentTrait = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/ContentTrait.php');
$__assetsTpl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/AssetsTrait.php');
t('yazi url: yeni yazilar temiz /<slug> kullanir, eski article- adresleri 301 olur', str_contains($__contentTrait, "(\$p['slug'] . '.html')") && str_contains($__assetsTpl, 'Eski article-<slug> adresleri') && str_contains($__assetsTpl, "'article-' . \$ps") && !str_contains($__contentTrait, "('article-' . \$p['slug'] . '.html')"));
