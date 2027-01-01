<?php
// Yapilandirma yalnızca ortam değişkenlerinden veya web kökü dışındaki gizli dosyadan okunur.
declare(strict_types=1);
function panel_config(): array {
    $h = getenv('PANEL_DB_HOST');
    if ($h !== false && $h !== '') {
        $config = [
            'db_host' => $h,
            'db_name' => (string)getenv('PANEL_DB_NAME'),
            'db_user' => (string)getenv('PANEL_DB_USER'),
            'db_pass' => (string)getenv('PANEL_DB_PASS'),
        ];
        return $config['db_name'] !== '' && $config['db_user'] !== '' ? $config : [];
    }
    // Uygulamaya ozel yapilandirma: ayni hosting hesabinda birden fazla HayOS
    // sitesi varken ~/.panel-secrets/config.php tek dosyadir ve son kurulan
    // siteyi gosterir. Bu yuzden once bu uygulamanin admin/config.php'sine bakilir
    // (uygulama docroot disindaysa dosya sizmis olmaz).
    $appConfig = dirname(__DIR__) . '/config.php';
    if (is_file($appConfig)) {
        $c = require $appConfig;
        if (is_array($c) && isset($c['db_host'], $c['db_name'], $c['db_user'])) return $c;
    }
    $dir = panel_secrets_dir();
    if ($dir === '') return [];
    $file = $dir . '/config.php';
    if (is_file($file)) {
        $c = require $file;
        if (is_array($c) && isset($c['db_host'], $c['db_name'], $c['db_user'], $c['db_pass'])) return $c;
    }
    return [];
}
/** Gizli dosyalarin dizini (0600 duzeyinde saklanir). Bos donerse dosya deposu yok. */
function panel_secrets_dir(): string
{
    $env = getenv('HAYOS_SECRETS_DIR');
    if ($env !== false && $env !== '') return rtrim($env, '/');
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if ($home !== '') return rtrim($home, '/') . '/.panel-secrets';

    // Shared-hosting PHP-FPM commonly omits HOME. The site document root has
    // the stable /home/<account>/domains/<domain>/public_html shape, so derive
    // the account directory without putting secrets inside the web root.
    $documentRoot = trim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($documentRoot === '') return '';
    $segments = explode('/', $documentRoot);
    $domainsIndex = array_search('domains', $segments, true);
    if ($domainsIndex === false || $domainsIndex === 0) return '';
    $accountHome = '/' . implode('/', array_slice($segments, 0, $domainsIndex));
    if (!is_dir($accountHome)) return '';
    return $accountHome . '/.panel-secrets';
}
