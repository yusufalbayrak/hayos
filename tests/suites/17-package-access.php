<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php';

// Paket kademeleri: core < pro < commerce (kumulatif).
t('paket: core temel modulleri acar, pro ve commerce modullerini kapatir', ModuleAccess::editionAllows('pages', 'core') === true && ModuleAccess::editionAllows('geo', 'core') === false && ModuleAccess::editionAllows('store', 'core') === false);
t('paket: pro growth ve fleet acar, magaza modullerini kapatir', ModuleAccess::editionAllows('geo', 'pro') === true && ModuleAccess::editionAllows('seo_panosu', 'pro') === true && ModuleAccess::editionAllows('fleet', 'pro') === true && ModuleAccess::editionAllows('store', 'pro') === false && ModuleAccess::editionAllows('pages', 'pro') === true);
t('paket: commerce tum modulleri acar', ModuleAccess::editionAllows('store', 'commerce') === true && ModuleAccess::editionAllows('payouts', 'commerce') === true && ModuleAccess::editionAllows('fleet', 'commerce') === true && ModuleAccess::editionAllows('geo', 'commerce') === true);
t('paket: gecersiz paket degeri guvenli varsayilana duser', ModuleAccess::normalizeEdition('hacker') === 'commerce' && ModuleAccess::normalizeEdition('') === 'commerce');

// Rol esigi: okuma/duzenleme/admin ayrimi; bilinmeyen modul admin.
t('rol: icerik yazar/editor/admin, sistem modulleri admin', ModuleAccess::minRole('posts') === 'author' && ModuleAccess::minRole('media') === 'editor' && ModuleAccess::minRole('settings') === 'admin' && ModuleAccess::minRole('store') === 'admin' && ModuleAccess::minRole('bilinmeyen-modul') === 'admin');
t('rol: allows paket ve rolu birlikte uygular', ModuleAccess::allows('media', 'editor', 'core') === true && ModuleAccess::allows('media', 'author', 'core') === false && ModuleAccess::allows('store', 'admin', 'pro') === false && ModuleAccess::allows('store', 'admin', 'commerce') === true && ModuleAccess::allows('settings', 'editor', 'commerce') === false);

// API ucu -> modul haritasi: modulsuz auth/public uclar disinda her uc kapsanir.
t('api: modul eslemesi ornek uclari dogru baglar', ModuleAccess::endpointModule('store.php') === 'store' && ModuleAccess::endpointModule('geo.php') === 'geo' && ModuleAccess::endpointModule('media_list.php') === 'media' && ModuleAccess::endpointModule('settings_save.php') === 'settings' && ModuleAccess::endpointModule('auth_login.php') === null && ModuleAccess::endpointModule('track.php') === null && ModuleAccess::endpointModule('modules_list.php') === null);
$__apiDir = dirname(__DIR__, 2) . '/admin/api';
$__actual = array_map('basename', glob($__apiDir . '/*.php') ?: []);
$__known = array_merge(ModuleAccess::mappedEndpoints(), ModuleAccess::publicOrAuthEndpoints());
$__missing = array_values(array_diff($__actual, $__known));
t('api: her panel ucu modul veya public listesinde', $__missing === []);
$__extra = array_values(array_diff($__known, $__actual));
t('api: esleme listesinde olmayan dosya yok', $__extra === []);

// Kablolama: bootstrap kapisi, stats/modules uclari ve arayuz.
$__bootSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/app/bootstrap.php');
$__modsSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php');
$__settingsSaveSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/settings_save.php');
t('kablolama: requireAuth modul + paket kapisini uygular', str_contains($__bootSrc, 'ModuleAccess::allowsEndpoint') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php'), 'public static function allowsEndpoint'));
t('kablolama: modul listesi ModuleAccess ile filtrelenir ve paket doner', str_contains($__modsSrc, 'ModuleAccess::editionAllows') && str_contains($__modsSrc, "'edition' => \$edition"));
t('kablolama: panel_edition ayari kaydedilir ve dogrulanir', str_contains($__settingsSaveSrc, "'panel_edition'") && str_contains($__settingsSaveSrc, "in_array(\$value, ['core', 'pro', 'commerce']"));
$__shellSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/app-shell.tsx');
$__modulesTsx = (string)file_get_contents(dirname(__DIR__, 2) . '/src/lib/modules.tsx');
$__settingsPage = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/settings-page.tsx');
t('arayuz: rota kapisi, paket etiketi ve ayar secimi bagli', str_contains($__shellSrc, 'moduleForPath') && str_contains($__shellSrc, 'blockedModule') && str_contains($__modulesTsx, 'export function moduleForPath') && str_contains($__settingsPage, 'panel_edition'));
