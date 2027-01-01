<?php
// Guncelleme kanali: ayarlar (feed URL / kanal / acik anahtar), imzali feed
// kontrolu ve onbellekteki surumu uygulama. Manuel ZIP yolu: update_apply.php.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/UpdateChannel.php';
header('Content-Type: application/json; charset=utf-8');

use MiniCms\Services\BackupService;
use MiniCms\Services\UpdateService;

requireRole('admin');
global $pdo, $config;
$root = (string)($config['paths']['root'] ?? dirname(__DIR__, 2));
$storage = (string)($config['paths']['storage'] ?? $root . '/storage');
$current = (string)($config['product']['version'] ?? '0.0.0');
$channel = new UpdateChannel($pdo, $storage);
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    out([
        'ok' => true,
        'current' => $current,
        'config' => $channel->config(),
        'last_check' => $channel->lastCheck(),
        'history' => $channel->history(),
    ]);
}
if ($method !== 'POST') fail('method', 405);

$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'save':
            $cfg = $channel->saveConfig([
                'feed_url' => $b['feed_url'] ?? '',
                'channel' => $b['channel'] ?? 'stable',
                'public_key' => $b['public_key'] ?? '',
            ]);
            audit('update_channel_save', $cfg['channel'] . ' ' . ($cfg['feed_url'] !== '' ? $cfg['feed_url'] : '-'));
            out(['ok' => true, 'config' => $cfg]);

        case 'check':
            \MiniCms\Security\RateLimit::check($pdo, 'update:check', 20, 3600);
            $res = $channel->check($current);
            audit('update_check', ($res['update_available'] ? 'var:' . (string)($res['release']['version'] ?? '') : 'yok'));
            out(['ok' => true, 'result' => $res]);

        case 'apply':
            \MiniCms\Security\RateLimit::check($pdo, 'update:apply', 3, 3600);
            set_time_limit(0);
            ignore_user_abort(true);
            $rel = $channel->verifiedCachedRelease($current); // imza + surum yeniden dogrulanir
            $maintFile = $root . '/storage/.maintenance.json';
            file_put_contents($maintFile, json_encode(['enabled' => true, 'message' => 'An update is being applied. We will be back shortly.', 'allowed_ips' => [], 'updated_at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE));
            $tmp = '';
            try {
                $dbBackup = (new BackupService($pdo, $root))->run();
                $tmp = UpdateService::downloadToTemp((string)$rel['zip_url']);
                $result = UpdateService::applyFromFile($pdo, $root, $tmp, (string)$rel['sha256'], true, $current, (string)$rel['version']);
                $channel->appendHistory([
                    'at' => gmdate('c'),
                    'from' => $current,
                    'version' => (string)$rel['version'],
                    'channel' => (string)$rel['channel'],
                    'steps' => $result['steps'] ?? [],
                    'db_backup' => $dbBackup,
                ]);
                audit('update_apply_channel', $rel['version'] . ' db=' . $dbBackup);
                out(['ok' => true, 'version' => $result['version'], 'steps' => $result['steps'], 'db_backup' => $dbBackup]);
            } catch (RuntimeException $e) {
                audit('update_failed', $e->getMessage());
                fail('update_failed', 500, ['message' => $e->getMessage()]);
            } finally {
                @unlink($maintFile);
                if ($tmp !== '') @unlink($tmp);
            }

        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('update_channel_error', 422, ['message' => $e->getMessage()]);
}
