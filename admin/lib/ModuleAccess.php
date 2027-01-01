<?php
declare(strict_types=1);

use MiniCms\Http\Access;

/**
 * Panel paket ve rol erisim politikasi: menü, rota ve API kapilari tek kaynaktan.
 * Paketler kumulatiftir: core < pro < commerce.
 */
final class ModuleAccess
{
    public const EDITIONS = ['core', 'pro', 'commerce'];
    public const DEFAULT_EDITION = 'commerce';
    public const EDITION_SETTING = 'panel_edition';

    /** Pro pakette acilan moduller (Commerce bunlari da kapsar). */
    private const PRO_MODULES = [
        'seo_panosu', 'seo_indeks', 'geo', 'geo_motoru', 'ai_referrals',
        'perf_engine', 'fleet', 'plugins', 'integrations',
    ];

    /** Yalniz Commerce pakette acilan moduller. */
    private const COMMERCE_MODULES = ['store', 'sellers', 'store_moderation', 'payouts'];

    /** Modul -> minimum rol. Bilinmeyen modul fail-closed: admin. */
    private const MIN_ROLE = [
        'pages' => 'editor', 'posts' => 'author', 'categories' => 'editor', 'media' => 'editor',
        'subscribers' => 'editor', 'search' => 'author', 'analytics' => 'author', 'comments' => 'editor',
        'forms' => 'editor', 'templates' => 'admin', 'menus' => 'admin', 'logs' => 'admin',
        'themes' => 'admin', 'geo' => 'editor', 'geo_motoru' => 'editor', 'ai_referrals' => 'editor',
        'perf_engine' => 'editor', 'seo_panosu' => 'editor', 'seo' => 'editor', 'seo_denetimi' => 'editor',
        'seo_indeks' => 'admin', 'redirects' => 'admin', 'locations' => 'admin', 'settings' => 'admin',
        'plugins' => 'admin', 'integrations' => 'admin', 'store' => 'admin', 'sellers' => 'admin',
        'store_moderation' => 'admin', 'payouts' => 'admin', 'fleet' => 'admin', 'security' => 'author',
        'mail' => 'editor', 'system' => 'admin', 'users' => 'admin', 'api' => 'admin',
    ];

    /** API script basename (uzantisiz) -> modul anahtari. */
    private const ENDPOINTS = [
        'pages' => ['pages_assign', 'pages_autosave', 'pages_delete', 'pages_list', 'pages_save', 'pages_status'],
        'posts' => ['post_translate', 'post_translate_auto', 'posts_archive', 'posts_autosave', 'posts_delete', 'posts_duplicate', 'posts_get', 'posts_list', 'posts_publish', 'posts_share', 'posts_slug', 'preview', 'revisions', 'trash'],
        'categories' => ['categories', 'categories_list'],
        'media' => ['media_delete', 'media_edit', 'media_folder', 'media_import', 'media_list', 'media_replace', 'media_save', 'media_tags', 'media_upload'],
        'subscribers' => ['subs_delete', 'subs_export', 'subs_list', 'subs_save', 'newsletter'],
        'comments' => ['comments'],
        'forms' => ['forms'],
        'templates' => ['templates', 'templates_delete', 'blocks_list', 'block_save'],
        'menus' => ['menus'],
        'analytics' => ['stats_get', 'events_list', 'events_save', 'onboarding_confirm'],
        'search' => ['search'],
        'themes' => ['themes_activate', 'themes_delete', 'themes_export', 'themes_file_get', 'themes_file_history', 'themes_file_save', 'themes_file_undo', 'themes_files', 'themes_gallery', 'themes_gallery_install', 'themes_import', 'themes_list', 'themes_live_frame', 'themes_preview', 'themes_preview_context', 'themes_rollback', 'themes_upload', 'prompts', 'site_publish'],
        'seo' => ['seo_scan', 'seo_gate', 'seo_audit', 'verification'],
        'seo_panosu' => ['seo_dashboard', 'gsc', 'seo_health'],
        'seo_indeks' => ['seo_index'],
        'geo' => ['geo'],
        'geo_motoru' => ['geo_engine'],
        'ai_referrals' => ['ai_referrals'],
        'perf_engine' => ['perf_purge', 'perf_vitals'],
        'redirects' => ['redirects', 'duplicates'],
        'locations' => ['locations'],
        'plugins' => ['plugins'],
        'integrations' => ['integrations', 'webhooks'],
        'api' => ['api_keys'],
        'store' => ['store', 'store_orders', 'store_submissions'],
        'sellers' => ['sellers'],
        'payouts' => ['payouts'],
        'fleet' => ['fleet'],
        'mail' => ['mail_test', 'mails_delete', 'mails_read'],
        'settings' => ['settings_get', 'settings_save'],
        'users' => ['users_list', 'users_save'],
        'system' => ['backups', 'debug_log', 'live_monitor', 'maintenance', 'seed', 'sys_health', 'transfer_export', 'transfer_import', 'update_apply', 'update_channel'],
        'logs' => ['logs'],
    ];

    /** Giris, health, izleme ve webhook gibi modulsuz uclar. */
    private const PUBLIC_OR_AUTH_ENDPOINTS = [
        'auth_csrf', 'auth_forgot', 'auth_login', 'auth_logout', 'auth_magic', 'auth_me', 'auth_passwd', 'auth_reset',
        'bootstrap', 'health', 'modules_list', 'newsletter_subscribe', 'store_webhook', 'totp', 'track', 'vitals',
    ];

    /**
     * API ucu icin tek karar noktasi. Yazar, yazi editorundeki baglanti
     * seciciyi besleyen pages_list baslik listesini okuyabilir; ?id=N govde
     * okumasi editor ister (pages_list.php ayrıca denetler).
     */
    public static function allowsEndpoint(string $endpoint, string $role, string $edition, array $query = []): bool
    {
        $endpoint = (string)preg_replace('/\.php$/i', '', basename($endpoint));
        if ($endpoint === 'pages_list' && $role === 'author' && (int)($query['id'] ?? 0) === 0) {
            return true;
        }
        $module = self::endpointModule($endpoint);
        return $module === null || self::allows($module, $role, $edition);
    }

    public static function normalizeEdition(?string $edition): string
    {
        $e = strtolower(trim((string)$edition));
        return in_array($e, self::EDITIONS, true) ? $e : self::DEFAULT_EDITION;
    }

    public static function edition(PDO $pdo): string
    {
        try {
            $stmt = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $stmt->execute([self::EDITION_SETTING]);
            $value = $stmt->fetchColumn();
            if ($value !== false && $value !== null && trim((string)$value) !== '') return self::normalizeEdition((string)$value);
        } catch (Throwable $e) {
        }
        return self::DEFAULT_EDITION;
    }

    public static function moduleEdition(string $module): string
    {
        if (in_array($module, self::COMMERCE_MODULES, true)) return 'commerce';
        if (in_array($module, self::PRO_MODULES, true)) return 'pro';
        return 'core';
    }

    public static function editionAllows(string $module, string $edition): bool
    {
        $rank = ['core' => 0, 'pro' => 1, 'commerce' => 2];
        $have = $rank[self::normalizeEdition($edition)] ?? 0;
        $need = $rank[self::moduleEdition($module)] ?? 0;
        return $have >= $need;
    }

    public static function minRole(string $module): string
    {
        return self::MIN_ROLE[$module] ?? 'admin';
    }

    public static function allows(string $module, string $role, string $edition): bool
    {
        return self::editionAllows($module, $edition) && Access::allows($role, self::minRole($module));
    }

    public static function endpointModule(string $script): ?string
    {
        $name = strtolower(pathinfo($script, PATHINFO_FILENAME));
        if ($name === '' || in_array($name, self::PUBLIC_OR_AUTH_ENDPOINTS, true)) return null;
        foreach (self::ENDPOINTS as $module => $scripts) {
            if (in_array($name, $scripts, true)) return $module;
        }
        return null;
    }

    /** @return list<string> */
    public static function mappedEndpoints(): array
    {
        $all = [];
        foreach (self::ENDPOINTS as $scripts) {
            foreach ($scripts as $script) $all[] = $script . '.php';
        }
        return $all;
    }

    /** @return list<string> */
    public static function publicOrAuthEndpoints(): array
    {
        return array_map(static fn(string $name): string => $name . '.php', self::PUBLIC_OR_AUTH_ENDPOINTS);
    }
}
