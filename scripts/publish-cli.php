<?php
// Aktif temayi CLI'dan yayinlar (panel API'sine gerek kalmadan).
// Kullanim: php scripts/publish-cli.php [--site=/docroot] [--config=/yol/config.php] [--json]
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("cli only\n"); }

$root = dirname(__DIR__);
$opts = getopt('', ['site::', 'config::', 'json']);
$siteOpt = isset($opts['site']) ? trim((string)$opts['site']) : '';
$configOpt = isset($opts['config']) ? trim((string)$opts['config']) : '';
$asJson = array_key_exists('json', $opts);

$fail = static function (string $msg) use ($asJson): never {
    if ($asJson) { echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE), "\n"; }
    else { fwrite(STDERR, "yayin hatasi: $msg\n"); }
    exit(1);
};

// 1) VT bilgileri: --config > HAYOS_CONFIG > app/admin/config.php > panel_config()
$creds = [];
$candidates = array_filter([$configOpt, (string)getenv('HAYOS_CONFIG'), $root . '/admin/config.php']);
foreach ($candidates as $cf) {
    if (is_file($cf)) {
        $c = require $cf;
        if (is_array($c) && isset($c['db_host'], $c['db_name'], $c['db_user'])) { $creds = $c; break; }
    }
}
if ($creds === []) {
    require_once $root . '/admin/lib/config-loader.php';
    if (function_exists('panel_config')) $creds = panel_config();
}
if ($creds === []) $fail('VT yapilandirmasi bulunamadi (admin/config.php ya da PANEL_DB_* / ~/.panel-secrets)');

foreach (['/app/autoload.php', '/app/Support/Content.php', '/admin/lib/ThemeValidator.php', '/admin/lib/ThemeRenderer.php', '/admin/lib/ThemeRepository.php', '/admin/lib/ThemePublisher.php'] as $req) {
    if (!is_file($root . $req)) $fail('eksik dosya: ' . $req);
    require_once $root . $req;
}

try {
    // Uzun yayinlarda MySQL baglantisi kopabilir (2006/2013): ResilientPdo
    // ayni DSN ile otomatik yeniden baglanir.
    require_once $root . '/admin/lib/ResilientPdo.php';
    $pdo = new ResilientPdo(
        'mysql:host=' . $creds['db_host'] . ';dbname=' . $creds['db_name'] . ';charset=utf8mb4',
        (string)$creds['db_user'],
        (string)($creds['db_pass'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $themesDir = $root . '/storage/themes';
    $relDir = $root . '/storage/releases';
    $repo = new ThemeRepository($pdo, $themesDir);
    $active = $repo->getActive();
    if (!$active) $fail('aktif tema yok');
    if ($siteOpt !== '') putenv('HAYOS_SITE_DIR=' . rtrim($siteOpt, '/'));
    $config = ['paths' => [
        'root' => $root, 'storage' => $root . '/storage', 'themes_dir' => $themesDir,
        'releases_dir' => $relDir, 'uploads_dir' => $root . '/storage/uploads',
        'logs_dir' => $root . '/storage/logs', 'public' => $root . '/public',
    ]];
    $pub = new ThemePublisher($pdo, $root . '/public', $relDir, new ThemeRenderer((string)$active['storage_path']), $repo, $config);
    $r = $pub->publish((string)$active['slug'], (string)$active['version']);
} catch (Throwable $e) {
    $fail($e->getMessage());
}

if (!($r['ok'] ?? false)) $fail((string)($r['message'] ?? $r['error'] ?? 'bilinmeyen hata'));
$out = [
    'ok' => true,
    'slug' => (string)$active['slug'],
    'version' => (string)$active['version'],
    'release' => (string)($r['release'] ?? ''),
    'message' => (string)($r['message'] ?? 'Site yayinlandi'),
];
if ($asJson) { echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n"; }
else { echo "yayin ok: {$out['slug']} {$out['version']} release={$out['release']}\n"; }
