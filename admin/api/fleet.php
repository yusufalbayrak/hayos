<?php
// Fleet konsolu (admin): bu sitenin Fleet anahtari + bagli sitelerin ekleme,
// yoklama (ping), toplu yoklama ve silme islemleri.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/FleetManager.php';
require_once __DIR__ . '/../lib/FleetSchedules.php';
header('Content-Type: application/json; charset=utf-8');
requireRole('admin');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$configOut = static function () use ($pdo): array {
    $domain = FleetManager::setting($pdo, 'domain');
    $display = '';
    if ($domain !== '') {
        $u = FleetManager::normalizeUrl(str_contains($domain, '://') ? $domain : 'https://' . $domain, 190, false);
        if ($u !== null) $display = $u . '/api/fleet/agent';
    }
    return [
        'site_key' => FleetManager::siteKey($pdo),
        'endpoint' => $display,
        'domain' => $domain,
    ];
};

if ($method === 'GET') {
    out(['ok' => true, 'sites' => FleetManager::listSites($pdo, $storage), 'schedules' => FleetSchedules::listAll($pdo), 'config' => $configOut()]);
}
if ($method !== 'POST') fail('method', 405);
$b = body();
$action = trim((string)($b['action'] ?? ''));
try {
    switch ($action) {
        case 'key_rotate':
            $key = FleetManager::rotateKey($pdo);
            audit('fleet_key_rotate');
            out(['ok' => true, 'config' => $configOut(), 'key' => $key]);
        case 'add':
            $site = FleetManager::addSite($pdo, $storage, [
                'name' => $b['name'] ?? '',
                'url' => $b['url'] ?? '',
                'panel_url' => $b['panel_url'] ?? '',
                'key' => $b['key'] ?? '',
            ]);
            $pinged = FleetManager::pingSite($pdo, $storage, (int)$site['id']);
            audit('fleet_site_add', $site['url'] . ' ' . $pinged['status']);
            out(['ok' => true, 'site' => $pinged, 'sites' => FleetManager::listSites($pdo, $storage)]);
        case 'ping':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $site = FleetManager::pingSite($pdo, $storage, $id);
            audit('fleet_site_ping', $id . ' ' . $site['status']);
            out(['ok' => true, 'site' => $site, 'sites' => FleetManager::listSites($pdo, $storage)]);
        case 'ping_all':
            $res = FleetManager::pingAll($pdo, $storage);
            $online = count(array_filter($res, static fn(array $s): bool => ($s['status'] ?? '') === 'online'));
            audit('fleet_ping_all', $online . '/' . count($res));
            out(['ok' => true, 'checked' => count($res), 'online' => $online, 'sites' => FleetManager::listSites($pdo, $storage)]);
        case 'run_action':
            $batchAction = trim((string)($b['batch_action'] ?? ''));
            $ids = is_array($b['ids'] ?? null) ? array_map('intval', $b['ids']) : [];
            $results = FleetManager::runActionAll($pdo, $storage, $ids, $batchAction);
            $summary = FleetManager::summarizeResults($results);
            audit('fleet_batch_action', $batchAction . ' ' . $summary['success'] . '/' . $summary['total'] . ' basarili, ' . $summary['failed'] . ' hata, ' . $summary['skipped'] . ' atlandi');
            out(['ok' => true, 'results' => $results, 'summary' => $summary, 'sites' => FleetManager::listSites($pdo, $storage)]);
        case 'schedule_create':
            $planIn = $b;
            $planIn['action'] = trim((string)($b['batch_action'] ?? ''));
            $plan = FleetSchedules::create($pdo, $planIn);
            audit('fleet_schedule_create', $plan['name'] . ' ' . $plan['action'] . ' ' . $plan['frequency']);
            out(['ok' => true, 'schedule' => $plan, 'schedules' => FleetSchedules::listAll($pdo)]);
        case 'schedule_toggle':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $plan = FleetSchedules::toggle($pdo, $id);
            audit('fleet_schedule_toggle', $plan['name'] . ' ' . $plan['status']);
            out(['ok' => true, 'schedule' => $plan, 'schedules' => FleetSchedules::listAll($pdo)]);
        case 'schedule_run':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $res = FleetSchedules::runNow($pdo, $storage, $id);
            $s = $res['summary'];
            audit('fleet_schedule_run', $id . ' ' . (string)$res['last_status'] . ' ' . (int)$s['success'] . '/' . (int)$s['total']);
            out(['ok' => true, 'results' => $res['results'], 'summary' => $s, 'last_status' => $res['last_status'], 'schedules' => FleetSchedules::listAll($pdo)]);
        case 'schedule_run_due':
            $res = FleetSchedules::runDue($pdo, $storage);
            audit('fleet_schedule_run_due', 'ran=' . $res['ran'] . '/' . $res['due']);
            out(['ok' => true, 'due' => $res['due'], 'ran' => $res['ran'], 'items' => $res['items'], 'summary' => $res['summary'], 'schedules' => FleetSchedules::listAll($pdo)]);
        case 'schedule_delete':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $old = FleetSchedules::get($pdo, $id);
            FleetSchedules::delete($pdo, $id);
            audit('fleet_schedule_delete', (string)($old['name'] ?? $id));
            out(['ok' => true, 'schedules' => FleetSchedules::listAll($pdo)]);
        case 'delete':
            $id = (int)($b['id'] ?? 0);
            if ($id <= 0) fail('id', 422);
            $old = FleetManager::getSite($pdo, $storage, $id);
            FleetManager::deleteSite($pdo, $id);
            audit('fleet_site_delete', (string)($old['url'] ?? $id));
            out(['ok' => true, 'sites' => FleetManager::listSites($pdo, $storage)]);
        default:
            fail('action', 400);
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    fail('fleet_error', 422, ['message' => $e->getMessage()]);
}
