<?php
// Sistem sagligi: surum, uretim, cron, yedek, depolama, zorunlu ayarlar.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
global $config, $pdo;
$root = (string)($config['paths']['root'] ?? dirname(__DIR__, 2));
$storageRoot = (string)($config['paths']['storage'] ?? ($root . '/storage'));
$health = [];
$health['app_version'] = (string)($config['product']['version'] ?? '0.1.0') . ' (HayOS)';
try {
    $migration = (string)$pdo->query('SELECT migration FROM schema_migrations ORDER BY migration DESC LIMIT 1')->fetchColumn();
    $health['schema_version'] = preg_match('/^(\d+)/', $migration, $m) ? (string)(int)$m[1] : $migration;
} catch (Throwable $e) {
    $health['schema_version'] = 'bilinmiyor';
}
$scheduled = 0;
try {
    $scheduled = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'scheduled'")->fetchColumn();
} catch (Throwable $e) {
    $scheduled = 0;
}
$health['scheduled'] = $scheduled;
$genAt = null;
foreach (['sitemap.xml', 'index.html'] as $f) {
    $p = (string)$config['paths']['public'] . '/site/' . $f;
    if (is_file($p)) {
        $t = filemtime($p);
        if ($genAt === null || $t > $genAt) $genAt = $t;
    }
}
$health['publication'] = $genAt ? date('d.m.Y H:i', $genAt) : 'yok';
$backup = 'yok';
$bd = $storageRoot . '/backups';
foreach ([$bd] as $cand) {
    if (!is_dir($cand)) continue;
    $files = glob($cand . '/*.sql*') ?: [];
    if ($files) {
        rsort($files);
        $t = date('d.m.Y H:i', (int)filemtime($files[0]));
        if ($backup === 'yok') $backup = $t;
    }
}
$health['backup'] = $backup;
// Cron (publish-due) son çalışma izi kalıcı storage altında tutulur.
$storageMark = $storageRoot . '/logs/publish-due.last';
$cronMark = $storageMark;
$health['cron_last'] = is_file($cronMark) ? date('d.m.Y H:i', (int)filemtime($cronMark)) : 'bilinmiyor';
// Disk / storage
$health['disk_free'] = function_exists('disk_free_space') ? round((float)disk_free_space($root) / 1073741824, 1) . ' GB free' : '?';
$upSize = 0;
$upDir = $storageRoot . '/uploads';
if (is_dir($upDir)) {
    foreach (glob($upDir . '/*') ?: [] as $f) {
        if (is_file($f)) $upSize += (int)filesize($f);
    }
}
$health['uploads'] = round($upSize / 1048576, 1) . ' MB';
$health['writable'] = (is_writable($upDir) ? 'uploads:ok ' : 'uploads:HATA ') . ((is_writable($bd) || (!is_dir($bd) && is_writable(dirname($bd)))) ? 'backups:ok' : 'backups:HATA');
// Çeviri sağlayıcısı + mail + base URL/HTTPS (gizli ayrıntı yok)
try {
    $health['translate_provider'] = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'translate_provider' LIMIT 1")->fetchColumn());
} catch (Throwable $e) { $health['translate_provider'] = ''; }
try {
    $health['newsletter_provider'] = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'newsletter_provider' LIMIT 1")->fetchColumn());
} catch (Throwable $e) { $health['newsletter_provider'] = ''; }
try {
    $dom = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn());
} catch (Throwable $e) { $dom = ''; }
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$health['base_url'] = $dom !== '' ? $dom : '(eksik)';
$health['https'] = $https ? 'açık' : 'kapalı';
// Son uygulama hataları (kişisel veri maskeli ilk 5 satır; ctx JSON maskesiz gitmez).
$health['errors'] = [];
$logPath = $storageRoot . '/logs/app.log';
if (is_file($logPath)) {
    $lines = @file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $tail = array_slice(array_reverse($lines), 0, 5);
    $health['errors'] = array_map(function ($l) {
        // Log satiri: "... [seviye] mesaj {ctx-json}"; ctx kismi yeniden maskelenir.
        if (preg_match('/^(.*?\])\s(.*?)(\s\{.*\})?$/s', (string)$l, $m)) {
            $ctx = $m[3] ?? '';
            if ($ctx !== '') $ctx = ' ' . \MiniCms\Support\Log::scrub($ctx);
            return $m[1] . ' ' . \MiniCms\Support\Log::scrub($m[2]) . $ctx;
        }
        return \MiniCms\Support\Log::scrub((string)$l);
    }, $tail);
}
// Zorunlu marka ayarlari eksikse acik hata
$missing = [];
try {
    $rows = $pdo->query("SELECT k, v FROM settings WHERE k IN ('site_name','author_name','domain')")->fetchAll();
    $map = [];
    foreach ($rows as $r) $map[$r['k']] = trim((string)$r['v']);
    foreach (['site_name' => 'Site name', 'author_name' => 'Author name', 'domain' => 'Domain'] as $k => $lbl) {
        if (($map[$k] ?? '') === '') $missing[] = $lbl;
    }
} catch (Throwable $e) {
    $missing[] = 'settings could not be read';
}
$health['missing'] = $missing;
// Yonlendirme sayisi (settings tabanli; yayinda .redirects.json).
try {
    $raw = (string)$pdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
    $rl = $raw !== '' ? json_decode($raw, true) : [];
    $health['redirects'] = is_array($rl) ? count($rl) : 0;
} catch (Throwable $e) { $health['redirects'] = 0; }
// 404 ilk 10 (gizlilik: yalnizca yol sayaci; IP/UA loglanmaz).
$health['not_found_top'] = [];
$f404 = $storageRoot . '/logs/404.log';
if (is_file($f404)) {
    $lines = @file($f404, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $counts = [];
    foreach ($lines as $l) {
        $parts = explode(' ', trim((string)$l), 2);
        $p = $parts[1] ?? $parts[0];
        if ($p === '') continue;
        $counts[$p] = ($counts[$p] ?? 0) + 1;
    }
    arsort($counts);
    $top = [];
    foreach (array_slice($counts, 0, 10, true) as $p => $c) $top[] = ['path' => $p, 'hits' => $c];
    $health['not_found_top'] = $top;
}
// İçerik sayaçları (panelin bağlı olduğu DB'de gerçekte ne var?).
// Sayfalar/Yazılar/Kategoriler/Medya boş görünüyorsa buradaki sayılar
// sorunun tema değil veri yokluğu (veya yanlış DB) olduğunu gösterir.
foreach (['content_pages' => 'pages', 'content_posts' => 'posts', 'content_categories' => 'categories', 'content_media' => 'media'] as $key => $table) {
    try {
        $health[$key] = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    } catch (Throwable $e) {
        $health[$key] = 'table missing';
    }
}
// Disk uyarisi: shared hosting kotasi icin erken sinyal.
$freeBytes = function_exists('disk_free_space') ? (float)@disk_free_space($root) : null;
$health['disk_warn'] = ($freeBytes !== null && $freeBytes < 524288000) || $upSize > 524288000;
// Eklentiler: bayrak + yuklenen dosya sayisi (sorun gidermede ilk bakis).
$health['plugins'] = !empty($config['features']['plugins'])
    ? count(glob($storageRoot . '/plugins/*.php') ?: []) . ' aktif'
    : 'kapali';
// PHP ortami: kurulum gereksinimleri + calisma limitleri (hizli sorun giderme).
$requirements = [
    'pdo_mysql' => 'PDO MySQL', 'mbstring' => 'MBString', 'dom' => 'DOM',
    'curl' => 'cURL', 'fileinfo' => 'Fileinfo', 'gd' => 'GD', 'zip' => 'Zip',
];
$reqChecks = [];
foreach ($requirements as $ext => $label) $reqChecks[$ext] = extension_loaded($ext);
$health['php'] = [
    'version' => PHP_VERSION,
    'ready' => !in_array(false, $reqChecks, true),
    'requirements' => $reqChecks,
    'runtime_limits' => [
        'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
        'post_max_size' => (string)ini_get('post_max_size'),
        'memory_limit' => (string)ini_get('memory_limit'),
        'max_execution_time' => ((string)ini_get('max_execution_time')) . ' s',
    ],
];
// Bakim modu durumu (maintenance.php ile ayni dosya, cift kaynak yok).
$mFile = $root . '/storage/.maintenance.json';
$health['maintenance'] = ['enabled' => false, 'message' => '', 'updated_at' => ''];
if (is_file($mFile)) {
    $mDec = json_decode((string)@file_get_contents($mFile), true);
    if (is_array($mDec)) {
        $health['maintenance'] = [
            'enabled' => !empty($mDec['enabled']),
            'message' => (string)($mDec['message'] ?? ''),
            'updated_at' => (string)($mDec['updated_at'] ?? ''),
        ];
    }
}
require_once __DIR__ . '/../lib/EnvironmentPreflight.php';
$health['preflight'] = EnvironmentPreflight::check($root);
out(['ok' => true, 'health' => $health]);
