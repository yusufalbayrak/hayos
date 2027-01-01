<?php
// Tek migration kaynagi: database/migrations (MiniCms\DB\Migrations varsayilani).
declare(strict_types=1);
require_once __DIR__ . '/../../app/autoload.php';

use MiniCms\DB\Migrations;

require_once __DIR__ . '/../lib/config-loader.php';
$cfg = panel_config();
if (!$cfg) {
    fwrite(STDERR, "yapilandirma yok\n");
    exit(1);
}
$pdo = new PDO(
    'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4',
    $cfg['db_user'],
    $cfg['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$m = new Migrations($pdo);
try {
    $done = $m->run();
    foreach ($done as $d) echo '-- ' . $d . "\n";
    $root = dirname(__DIR__, 2);
    $starter = (new \MiniCms\Services\ThemeProvisioner($pdo, [
        'themes_dir' => $root . '/storage/themes',
        'releases_dir' => $root . '/storage/releases',
        'public' => $root . '/public',
    ]))->ensure();
    if (!$starter['ok']) throw new RuntimeException('başlangıç teması: ' . $starter['message']);
} catch (Throwable $e) {
    fwrite(STDERR, 'HATA: ' . $e->getMessage() . "\n");
    fwrite(STDERR, "Kurtarma: son yedeğe dön (storage/backups/*.sql), hatalı migration dosyasını düzeltip tekrar çalıştır.\n");
    exit(1);
}
echo "migrate ok\n";
