<?php
// Tek tik guncelleme: release ZIP uygula (admin only).
// POST {zip_url, sha256?} -> indir + dogrula + kod yedegi + ac + migrate + uret.
// Basarisizlikta kod geri yuklenir, bakim modu kapatilir, adim raporlanir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'update:apply', 3, 3600);

use MiniCms\Services\BackupService;
use MiniCms\Services\UpdateService;

set_time_limit(0);
ignore_user_abort(true);
global $config;
$root = (string)($config['paths']['root'] ?? dirname(__DIR__, 2));
$current = (string)($config['product']['version'] ?? '0.0.0');
$b = body();
$url = trim((string)($b['zip_url'] ?? ''));
$sha = trim((string)($b['sha256'] ?? ''));
if ($url === '' || !UpdateService::urlAllowed($url)) fail('url', 422);
if ($sha !== '' && !preg_match('/^[a-f0-9]{64}$/i', $sha)) fail('sha256', 422);
// Surum ZIP dosya adindan okunur; indirilen dosya gecici ada sahip oldugu
// icin (tempnam -> hayos-upd-XXXX) dosya adindan okunamaz. URL'den ayristirip
// ACIKCA geciririz; surum bilinmiyorsa guncelleme calismaz (regresyon korumasi).
$declared = UpdateService::parseVersion(rawurldecode((string)(parse_url($url, PHP_URL_PATH) ?: '')));
if ($declared === null) fail('version_unknown', 422, ['message' => 'Version could not be read: the URL must look like hayos-vX.Y.Z.zip.']);

$maintFile = $root . '/storage/.maintenance.json';
file_put_contents($maintFile, json_encode(['enabled' => true, 'message' => 'An update is being applied. We will be back shortly.', 'allowed_ips' => [], 'updated_at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE));
$tmp = '';
try {
    $dbBackup = (new BackupService($pdo, $root))->run();
    $tmp = UpdateService::downloadToTemp($url);
    $result = UpdateService::applyFromFile($pdo, $root, $tmp, $sha !== '' ? $sha : null, true, $current, $declared);
    audit('update_apply', ($result['version'] ?? '?') . ' db=' . $dbBackup);
    out(['ok' => true, 'version' => $result['version'], 'steps' => $result['steps'], 'db_backup' => $dbBackup]);
} catch (RuntimeException $e) {
    audit('update_failed', $e->getMessage());
    fail('update_failed', 500, ['step' => $e->getMessage()]);
} finally {
    @unlink($maintFile);
    if ($tmp !== '') @unlink($tmp);
}
