<?php
declare(strict_types=1);

use MiniCms\Security\Totp;
use MiniCms\Support\Log;
use MiniCms\Support\Str;
use MiniCms\Support\Validator;

// --- Fleet (cok site konsolu) ---
require_once dirname(__DIR__, 2) . '/admin/lib/FleetManager.php';
require_once dirname(__DIR__, 2) . '/admin/lib/FleetSchedules.php';
t('fleet: site adresi normalize (https, semasiz=https, http yalniz loopback, disi ret)', FleetManager::normalizeUrl('https://ornek.example.com/') === 'https://ornek.example.com' && FleetManager::normalizeUrl('ornek.example.com') === 'https://ornek.example.com' && FleetManager::normalizeUrl('http://127.0.0.1:8090/') === 'http://127.0.0.1:8090' && FleetManager::normalizeUrl('http://localhost:8080') === 'http://localhost:8080' && FleetManager::normalizeUrl('http://panel.localhost:8090') === 'http://panel.localhost:8090' && FleetManager::normalizeUrl('http://ornek.example.com') === null && FleetManager::normalizeUrl('ftp://ornek.example.com') === null && FleetManager::normalizeUrl('https://user:pass@ornek.example.com') === null);
try {
    $__flPdo = new PDO(
        'mysql:host=' . getenv('PANEL_DB_HOST') . ';dbname=' . getenv('PANEL_DB_NAME') . ';charset=utf8mb4',
        (string)getenv('PANEL_DB_USER'),
        (string)getenv('PANEL_DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    FleetManager::ensure($__flPdo);
    $__flOldKey = FleetManager::setting($__flPdo, 'fleet_key');
    $__flPdo->exec('DELETE FROM fleet_sites');
    $__flStore = rtrim(sys_get_temp_dir(), '/') . '/hayos-fleet-' . bin2hex(random_bytes(4));
    mkdir($__flStore, 0777, true);

    $__flKey = FleetManager::rotateKey($__flPdo);
    $__flPayload = FleetManager::agentPayload($__flPdo, $__flStore);
    t('fleet: anahtar uretimi/dogrulamasi ve agent yuku alanlari', str_starts_with($__flKey, 'hf_') && strlen($__flKey) === 51 && FleetManager::siteKey($__flPdo) === $__flKey && FleetManager::verifyKey($__flPdo, $__flKey) === true && FleetManager::verifyKey($__flPdo, 'yanlis') === false && FleetManager::verifyKey($__flPdo, '') === false && ($__flPayload !== [] && array_key_exists('site_name', $__flPayload) && array_key_exists('version', $__flPayload) && array_key_exists('release', $__flPayload) && array_key_exists('plugins_enabled', $__flPayload) && array_key_exists('seo_score', $__flPayload) && array_key_exists('geo_score', $__flPayload) && array_key_exists('orders_paid', $__flPayload) && array_key_exists('pending_submissions', $__flPayload) && array_key_exists('pending_payouts', $__flPayload) && array_key_exists('time', $__flPayload)) && $__flPayload['time'] !== '');

    $__flSite = FleetManager::addSite($__flPdo, $__flStore, ['name' => 'Zz Fleet Site', 'url' => 'https://ornek.example.com/', 'panel_url' => 'panel.ornek.example.com', 'key' => $__flKey]);
    $__flEnc = (string)$__flPdo->query('SELECT key_enc FROM fleet_sites WHERE id = ' . (int)$__flSite['id'])->fetchColumn();
    $__flDup = '';
    try { FleetManager::addSite($__flPdo, $__flStore, ['name' => 'Kopya', 'url' => 'https://ornek.example.com', 'key' => $__flKey]); } catch (Throwable $e) { $__flDup = $e->getMessage(); }
    $__flBadHttp = '';
    try { FleetManager::addSite($__flPdo, $__flStore, ['name' => 'Http', 'url' => 'http://ornek.example.com', 'key' => $__flKey]); } catch (Throwable $e) { $__flBadHttp = $e->getMessage(); }
    $__flShort = '';
    try { FleetManager::addSite($__flPdo, $__flStore, ['name' => 'Kisa', 'url' => 'https://kisa.example.com', 'key' => 'kisa']); } catch (Throwable $e) { $__flShort = $e->getMessage(); }
    t('fleet: site ekleme, sifreli anahtar, tekil URL ve dogrulamalar', ($__flSite['status'] ?? '') === 'pending' && ($__flSite['url'] ?? '') === 'https://ornek.example.com' && ($__flSite['panel_url'] ?? '') === 'https://panel.ornek.example.com' && str_contains($__flEnc, ':') === false && $__flEnc !== '' && !str_contains($__flEnc, $__flKey) && ($__flSite['key_tail'] ?? '') === '…' . substr($__flKey, -6) && str_contains($__flDup, 'zaten') && str_contains($__flBadHttp, 'https') && str_contains($__flShort, '16-200'));

    $__flReq = [];
    $__flHttpOk = static function (string $m, string $u, array $h, string $b, int $t = 10) use (&$__flReq): array {
        $__flReq = ['method' => $m, 'url' => $u, 'headers' => implode("\n", $h), 'body' => $b];
        return ['status' => 200, 'body' => json_encode(['ok' => true, 'data' => ['site_name' => 'Uzak Site', 'domain' => 'ornek.example.com', 'version' => '0.1.0', 'theme' => 'ornek-tema', 'release' => 'release_x', 'release_at' => '2026-12-28T00:00:00+00:00', 'plugins_enabled' => 2, 'seo_score' => 78, 'geo_score' => 67, 'orders_paid' => 3, 'pending_submissions' => 1, 'pending_payouts' => 0, 'time' => '2026-12-28T01:00:00+00:00']])];
    };
    $__flPing = FleetManager::pingSite($__flPdo, $__flStore, (int)$__flSite['id'], $__flHttpOk);
    t('fleet: ping basarili olunca online + meta kaydedilir (basliklar dogru)', ($__flPing['status'] ?? '') === 'online' && ($__flPing['last_seen_at'] ?? '') !== '' && ($__flPing['meta']['site_name'] ?? '') === 'Uzak Site' && ($__flPing['meta']['seo_score'] ?? 0) === 78 && ($__flPing['meta']['orders_paid'] ?? 0) === 3 && ($__flReq['method'] ?? '') === 'GET' && str_ends_with((string)($__flReq['url'] ?? ''), '/api/fleet/agent') && str_contains((string)($__flReq['headers'] ?? ''), 'X-Fleet-Key: ' . $__flKey));
    $__flHttp500 = static fn(string $m, string $u, array $h, string $b, int $t = 10): array => ['status' => 500, 'body' => json_encode(['ok' => false, 'error' => 'server', 'message' => 'Sunucu hatasi'])];
    $__flPingFail = FleetManager::pingSite($__flPdo, $__flStore, (int)$__flSite['id'], $__flHttp500);
    t('fleet: HTTP hatasi offline ve last_error olarak kaydedilir', ($__flPingFail['status'] ?? '') === 'offline' && str_contains((string)($__flPingFail['last_error'] ?? ''), 'HTTP 500') && str_contains((string)($__flPingFail['last_error'] ?? ''), 'Sunucu hatasi'));
    $__flHttpBad = static fn(string $m, string $u, array $h, string $b, int $t = 10): array => ['status' => 200, 'body' => 'bozuk-json'];
    $__flPingBad = FleetManager::pingSite($__flPdo, $__flStore, (int)$__flSite['id'], $__flHttpBad);
    t('fleet: gecersiz agent yaniti offline olur', ($__flPingBad['status'] ?? '') === 'offline' && str_contains((string)($__flPingBad['last_error'] ?? ''), 'geçersiz'));

    // Uzaktan aksiyonlar (toplu islem)
    $__flActReq = [];
    $__flActHttp = static function (string $m, string $u, array $h, string $b, int $t = 10) use (&$__flActReq): array {
        $__flActReq = ['method' => $m, 'url' => $u, 'headers' => implode("\n", $h), 'body' => $b];
        $act = (string)(json_decode($b, true)['action'] ?? '');
        $data = ['site_name' => 'Aksiyon Site', 'domain' => 'ornek.example.com', 'version' => '0.1.0', 'theme' => 'tema', 'release' => 'release_eski', 'release_at' => '2026-12-28T00:00:00+00:00', 'plugins_enabled' => 1, 'seo_score' => 80, 'geo_score' => 70, 'orders_paid' => 2, 'pending_submissions' => 0, 'pending_payouts' => 0, 'time' => '2026-12-28T02:00:00+00:00'];
        if ($act === 'cache_purge') return ['status' => 200, 'body' => json_encode(['ok' => true, 'data' => $data, 'action' => ['action' => 'cache_purge', 'ok' => false, 'skipped' => true, 'message' => 'Cloudflare entegrasyonu tanımlı değil.', 'result' => ['skipped' => true]]])];
        return ['status' => 200, 'body' => json_encode(['ok' => true, 'data' => $data, 'action' => ['action' => 'rebuild', 'ok' => true, 'skipped' => false, 'message' => 'Site yeniden yayınlandı.', 'result' => ['ok' => true, 'release' => 'release_yeni', 'version' => '1.0.9']]])];
    };
    $__flAct = FleetManager::runAction($__flPdo, $__flStore, (int)$__flSite['id'], 'rebuild', $__flActHttp);
    $__flActSite = FleetManager::getSite($__flPdo, $__flStore, (int)$__flSite['id']);
    t('fleet: rebuild aksiyonu POST + X-Fleet-Key ile calisir, meta gunceller', ($__flAct['status'] ?? '') === 'success' && ($__flAct['release'] ?? '') === 'release_yeni' && str_contains((string)($__flAct['message'] ?? ''), 'yeniden yayınlandı') && ($__flActReq['method'] ?? '') === 'POST' && str_contains((string)($__flActReq['headers'] ?? ''), 'X-Fleet-Key: ' . $__flKey) && str_contains((string)($__flActReq['headers'] ?? ''), 'Content-Type: application/json') && ((json_decode((string)($__flActReq['body'] ?? ''), true)['action'] ?? '') === 'rebuild') && ($__flActSite['status'] ?? '') === 'online' && ($__flActSite['meta']['site_name'] ?? '') === 'Aksiyon Site');
    $__flActSkip = FleetManager::runAction($__flPdo, $__flStore, (int)$__flSite['id'], 'cache_purge', $__flActHttp);
    t('fleet: cache_purge yapilandirilmamis siteyi atlandi isaretler', ($__flActSkip['status'] ?? '') === 'skipped' && str_contains((string)($__flActSkip['message'] ?? ''), 'Cloudflare'));
    $__flActFailHttp = static fn(string $m, string $u, array $h, string $b, int $t = 10): array => ['status' => 200, 'body' => json_encode(['ok' => true, 'data' => [], 'action' => ['action' => 'rebuild', 'ok' => false, 'skipped' => false, 'message' => 'SEO skoru eşiği: puan 40, en az 70 gerekli.', 'result' => ['ok' => false]]])];
    $__flActFail = FleetManager::runAction($__flPdo, $__flStore, (int)$__flSite['id'], 'rebuild', $__flActFailHttp);
    $__flAct401Http = static fn(string $m, string $u, array $h, string $b, int $t = 10): array => ['status' => 401, 'body' => json_encode(['ok' => false, 'error' => 'fleet_auth', 'message' => 'Fleet anahtarı geçersiz.'])];
    $__flAct401 = FleetManager::runAction($__flPdo, $__flStore, (int)$__flSite['id'], 'rebuild', $__flAct401Http);
    $__flActBad = '';
    try { FleetManager::runAction($__flPdo, $__flStore, (int)$__flSite['id'], 'shell_exec', $__flActHttp); } catch (Throwable $e) { $__flActBad = $e->getMessage(); }
    $__flActEmpty = '';
    try { FleetManager::runActionAll($__flPdo, $__flStore, [], 'rebuild', $__flActHttp); } catch (Throwable $e) { $__flActEmpty = $e->getMessage(); }
    t('fleet: aksiyon hatalari (kapi reddi, HTTP 401, bilinmeyen aksiyon, bos secim)', ($__flActFail['status'] ?? '') === 'failed' && str_contains((string)($__flActFail['message'] ?? ''), 'SEO skoru') && ($__flAct401['status'] ?? '') === 'failed' && str_contains((string)($__flAct401['message'] ?? ''), 'HTTP 401') && str_contains((string)($__flAct401['message'] ?? ''), 'Fleet anahtarı geçersiz') && str_contains($__flActBad, 'Bilinmeyen Fleet aksiyonu') && str_contains($__flActEmpty, 'En az bir site'));

    $__flSite2 = FleetManager::addSite($__flPdo, $__flStore, ['name' => 'Ikinci Site', 'url' => 'https://iki.ornek.test', 'key' => $__flKey]);
    $__flAll = FleetManager::pingAll($__flPdo, $__flStore, $__flHttpOk);
    $__flList = FleetManager::listSites($__flPdo, $__flStore);
    $__flOnline = count(array_filter($__flAll, static fn(array $s): bool => ($s['status'] ?? '') === 'online'));
    t('fleet: toplu yoklama ve listeleme', count($__flAll) === 2 && $__flOnline === 2 && count($__flList) === 2 && (FleetManager::getSite($__flPdo, $__flStore, (int)$__flSite2['id'])['status'] ?? '') === 'online');
    $__flBatch = FleetManager::runActionAll($__flPdo, $__flStore, [(int)$__flSite['id'], (int)$__flSite2['id']], 'rebuild', $__flActHttp);
    $__flSum = FleetManager::summarizeResults($__flBatch);
    t('fleet: toplu aksiyon secili sitelerde calisir ve ozetlenir', count($__flBatch) === 2 && ($__flSum['total'] ?? 0) === 2 && ($__flSum['success'] ?? 0) === 2 && ($__flSum['failed'] ?? 0) === 0 && ($__flSum['skipped'] ?? 1) === 0);
    $__flDel = FleetManager::deleteSite($__flPdo, (int)$__flSite2['id']);
    t('fleet: site silme', $__flDel === true && FleetManager::getSite($__flPdo, $__flStore, (int)$__flSite2['id']) === null && count(FleetManager::listSites($__flPdo, $__flStore)) === 1);

    // Zamanlanmis planlar
    FleetSchedules::ensure($__flPdo);
    $__flPdo->exec('DELETE FROM fleet_schedules');
    $__flFut = date('Y-m-d H:i:00', time() + 3600);
    $__flPlanOnce = FleetSchedules::create($__flPdo, ['name' => 'Gece rebuild', 'action' => 'rebuild', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'once', 'run_at' => str_replace(' ', 'T', substr($__flFut, 0, 16))]);
    $__flPastErr = '';
    try { FleetSchedules::create($__flPdo, ['name' => 'Gecmis', 'action' => 'rebuild', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'once', 'run_at' => date('Y-m-d H:i', time() - 3600)]); } catch (Throwable $e) { $__flPastErr = $e->getMessage(); }
    $__flActErr = '';
    try { FleetSchedules::create($__flPdo, ['name' => 'Kotu', 'action' => 'rm_rf', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'daily', 'time_of_day' => '09:00']); } catch (Throwable $e) { $__flActErr = $e->getMessage(); }
    $__flSiteErr = '';
    try { FleetSchedules::create($__flPdo, ['name' => 'Yok', 'action' => 'rebuild', 'site_ids' => [999999], 'frequency' => 'daily', 'time_of_day' => '09:00']); } catch (Throwable $e) { $__flSiteErr = $e->getMessage(); }
    $__flTimeErr = '';
    try { FleetSchedules::create($__flPdo, ['name' => 'Saat', 'action' => 'rebuild', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'daily', 'time_of_day' => '25:99']); } catch (Throwable $e) { $__flTimeErr = $e->getMessage(); }
    t('fleet plan: tek seferlik plan ve dogrulamalar', ($__flPlanOnce['status'] ?? '') === 'active' && ($__flPlanOnce['frequency'] ?? '') === 'once' && ($__flPlanOnce['next_run_at'] ?? '') === $__flFut && ($__flPlanOnce['site_ids'] ?? []) === [(int)$__flSite['id']] && str_contains($__flPastErr, 'gelecekte') && str_contains($__flActErr, 'Bilinmeyen Fleet aksiyonu') && str_contains($__flSiteErr, 'Fleet listesinde yok') && str_contains($__flTimeErr, 'HH:MM'));
    $__flPlanInt = FleetSchedules::create($__flPdo, ['name' => 'Aralikli rebuild', 'action' => 'rebuild', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'interval', 'interval_minutes' => '60']);
    $__flPlanDaily = FleetSchedules::create($__flPdo, ['name' => 'Gunluk onbellek', 'action' => 'cache_purge', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'daily', 'time_of_day' => '09:30']);
    $__flPlanWeekly = FleetSchedules::create($__flPdo, ['name' => 'Haftalik rebuild', 'action' => 'rebuild', 'site_ids' => [(int)$__flSite['id']], 'frequency' => 'weekly', 'weekday' => '1', 'time_of_day' => '10:00']);
    $__flNext1 = FleetSchedules::nextAfterRow(['frequency' => 'daily', 'time_of_day' => '09:30'], strtotime('2026-12-28 08:00:00'));
    $__flNext2 = FleetSchedules::nextAfterRow(['frequency' => 'daily', 'time_of_day' => '09:30'], strtotime('2026-12-28 10:00:00'));
    $__flNext3 = FleetSchedules::nextAfterRow(['frequency' => 'weekly', 'weekday' => 1, 'time_of_day' => '10:00'], strtotime('2026-12-28 11:00:00'));
    t('fleet plan: aralikli/gunluk/haftalik sonraki calisma hesaplari', ($__flPlanInt['frequency'] ?? '') === 'interval' && ($__flPlanInt['interval_minutes'] ?? 0) === 60 && strtotime((string)($__flPlanInt['next_run_at'] ?? '')) > time() && ($__flPlanDaily['time_of_day'] ?? '') === '09:30' && ($__flPlanWeekly['weekday'] ?? 0) === 1 && date('N', strtotime((string)($__flPlanWeekly['next_run_at'] ?? ''))) === '1' && str_ends_with((string)($__flPlanWeekly['next_run_at'] ?? ''), '10:00:00') && $__flNext1 === '2026-12-28 09:30:00' && $__flNext2 === '2026-12-29 09:30:00' && $__flNext3 === '2027-01-04 10:00:00');

    // Vadesi gelenleri calistir: aralikli plani gecmise cek
    $__flPdo->prepare("UPDATE fleet_schedules SET next_run_at = '2020-01-01 00:00:00' WHERE id = ?")->execute([(int)$__flPlanInt['id']]);
    $__flNowT = time();
    $__flDue = FleetSchedules::runDue($__flPdo, $__flStore, $__flActHttp, $__flNowT);
    $__flIntAfter = FleetSchedules::get($__flPdo, (int)$__flPlanInt['id']);
    t('fleet plan: vadesi gelen aralikli plan calisir, sonuc ve sonraki zaman yazilir', ($__flDue['due'] ?? 0) === 1 && ($__flDue['ran'] ?? 0) === 1 && ($__flDue['summary']['success'] ?? 0) === 1 && ($__flDue['summary']['total'] ?? 0) === 1 && ($__flIntAfter['last_status'] ?? '') === 'success' && ($__flIntAfter['run_count'] ?? 0) === 1 && ($__flIntAfter['last_summary']['success'] ?? 0) === 1 && is_array($__flIntAfter['last_results'] ?? null) && strtotime((string)($__flIntAfter['next_run_at'] ?? '')) > $__flNowT);
    $__flDue2 = FleetSchedules::runDue($__flPdo, $__flStore, $__flActHttp, $__flNowT);
    t('fleet plan: ayni anda ikinci kez calismaz (cift calisma korumasi)', ($__flDue2['due'] ?? -1) === 0 && ($__flDue2['ran'] ?? -1) === 0);

    // Tek seferlik plan vadesi gelince done olur
    $__flPdo->prepare("UPDATE fleet_schedules SET next_run_at = '2020-01-01 00:00:00' WHERE id = ?")->execute([(int)$__flPlanOnce['id']]);
    $__flDueOnce = FleetSchedules::runDue($__flPdo, $__flStore, $__flActHttp, $__flNowT);
    $__flOnceAfter = FleetSchedules::get($__flPdo, (int)$__flPlanOnce['id']);
    $__flOnceToggle = '';
    try { FleetSchedules::toggle($__flPdo, (int)$__flPlanOnce['id']); } catch (Throwable $e) { $__flOnceToggle = $e->getMessage(); }
    t('fleet plan: tek seferlik plan calisinca done olur ve geri acilmaz', ($__flDueOnce['ran'] ?? 0) === 1 && ($__flOnceAfter['status'] ?? '') === 'done' && ($__flOnceAfter['next_run_at'] ?? 'x') === '' && ($__flOnceAfter['run_count'] ?? 0) === 1 && str_contains($__flOnceToggle, 'Tamamlanmış'));

    // Duraklat / etkinlestir
    $__flPausedPlan = FleetSchedules::toggle($__flPdo, (int)$__flPlanInt['id']);
    $__flPdo->prepare("UPDATE fleet_schedules SET next_run_at = '2020-01-01 00:00:00' WHERE id = ?")->execute([(int)$__flPlanInt['id']]);
    $__flDuePaused = FleetSchedules::runDue($__flPdo, $__flStore, $__flActHttp, $__flNowT);
    $__flResumed = FleetSchedules::toggle($__flPdo, (int)$__flPlanInt['id']);
    t('fleet plan: duraklatilan plan calismaz, etkinlestirilince sonraki zaman ileri alinir', ($__flPausedPlan['status'] ?? '') === 'paused' && ($__flDuePaused['due'] ?? -1) === 0 && ($__flResumed['status'] ?? '') === 'active' && strtotime((string)($__flResumed['next_run_at'] ?? '')) > $__flNowT);

    // Elle calistirma (runNow) + basarisizlik durumu
    $__flRunNow = FleetSchedules::runNow($__flPdo, $__flStore, (int)$__flPlanInt['id'], $__flActHttp);
    $__flRunFail = FleetSchedules::runNow($__flPdo, $__flStore, (int)$__flPlanDaily['id'], $__flActFailHttp);
    t('fleet plan: elle calistirma sonucu ve basarisizlik durumu kaydedilir', ($__flRunNow['last_status'] ?? '') === 'success' && ($__flRunNow['summary']['success'] ?? 0) === 1 && ($__flRunNow['schedule']['run_count'] ?? 0) === 2 && ($__flRunFail['last_status'] ?? '') === 'failed' && ($__flRunFail['summary']['failed'] ?? 0) === 1 && str_contains((string)($__flRunFail['schedule']['last_results'][0]['message'] ?? ''), 'SEO skoru'));
    $__flPlanDel = FleetSchedules::delete($__flPdo, (int)$__flPlanDaily['id']);
    t('fleet plan: plan silme', $__flPlanDel === true && FleetSchedules::get($__flPdo, (int)$__flPlanDaily['id']) === null);
    $__flPdo->exec('DELETE FROM fleet_schedules');

    $__flPdo->exec('DELETE FROM fleet_sites');
    FleetManager::saveSetting($__flPdo, 'fleet_key', $__flOldKey);
    $__flClear = static function (string $d) use (&$__flClear): void {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = $d . '/' . $f; is_dir($p) ? $__flClear($p) : @unlink($p); }
        @rmdir($d);
    };
    $__flClear($__flStore);
} catch (Throwable $e) {
    echo 'SKIP fleet db testleri: ' . $e->getMessage() . "\n";
}

$__flFiles = ['database/migrations/071_fleet_sites.php', 'database/migrations/072_fleet_schedules.php', 'admin/lib/FleetManager.php', 'admin/lib/FleetSchedules.php', 'admin/lib/fleet-due.php', 'admin/api/fleet.php', 'public/admin/api/fleet.php', 'public/fleet-agent.php', 'src/features/operations/fleet-page.tsx', 'docs/FLEET.md'];
$__flMissing = array_values(array_filter($__flFiles, static fn($f) => !is_file(dirname(__DIR__, 2) . '/' . $f)));
$__flRouterSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php');
$__flMw = (string)file_get_contents(dirname(__DIR__, 2) . '/app/Http/Middleware.php');
$__flMods = (string)file_get_contents(dirname(__DIR__, 2) . '/config/modules.php');
$__flMl = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/modules_list.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ModuleAccess.php');
$__flRouter = (string)file_get_contents(dirname(__DIR__, 2) . '/src/app/router.tsx');
$__flAgentSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/fleet-agent.php');
$__flApiSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/fleet.php');
$__flPageSrc = (string)fleetPageSource();
$__flDocSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/FLEET.md');
t('fleet: modul dosyalari, rotalar, middleware muafiyeti, menu ve toplu islem kablolamasi ayarli', $__flMissing === [] && str_contains($__flRouterSrc, '/api/fleet/agent') && str_contains($__flMw, '/api/fleet/agent') && str_contains($__flMods, "'fleet' =>") && str_contains($__flMods, "'label' => 'Fleet'") && str_contains($__flMl, "'fleet'") && str_contains($__flMl, "'fleet' => 'admin'") && str_contains($__flRouter, "path: 'fleet'") && str_contains($__flAgentSrc, "cache_purge") && str_contains($__flAgentSrc, "site_rebuild()") && str_contains($__flApiSrc, "case 'run_action'") && str_contains($__flPageSrc, "action: 'run_action'") && str_contains($__flPageSrc, 'fl_batch_title') && str_contains($__flDocSrc, 'Toplu işlemler') && str_contains($__flApiSrc, "case 'schedule_create'") && str_contains($__flApiSrc, "case 'schedule_run_due'") && str_contains($__flDocSrc, 'Zamanlanmış toplu işlemler') && str_contains($__flPageSrc, 'fl_schedules_title') && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/publish-due.php'), 'FleetSchedules::runDue'));

// Tema sözleşmesi: tek kaynak ThemeValidator/FormPolicy; üretilen dosyalar güncel mi?
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeContract.php';
$__tc = ThemeContract::build();
t('tema sozlesmesi: dogrulayici sabitleri birebir', $__tc['schema_versions'] === ThemeValidator::SUPPORTED_SCHEMA_VERSIONS
    && $__tc['engines'] === ThemeValidator::ALLOWED_ENGINES
    && $__tc['files']['required'] === ThemeValidator::REQUIRED_FILES
    && $__tc['files']['allowed_extensions'] === ThemeValidator::ALLOWED_EXTENSIONS
    && $__tc['files']['php_extensions'] === ThemeValidator::PHP_EXTENSIONS
    && $__tc['files']['forbidden_extensions'] === ThemeValidator::FORBIDDEN_EXTENSIONS
    && $__tc['files']['forbidden_basenames'] === ThemeValidator::FORBIDDEN_BASENAMES
    && $__tc['raw_vars'] === ThemeValidator::ALLOWED_RAW_VARS
    && $__tc['manifest']['allowed_keys'] === ThemeValidator::ALLOWED_MANIFEST_KEYS
    && $__tc['manifest']['required_template_roles'] === ThemeValidator::REQUIRED_TEMPLATES
    && $__tc['manifest']['block_roles'] === ThemeValidator::BLOCK_ROLES
    && $__tc['manifest']['allowed_supports'] === ThemeValidator::ALLOWED_SUPPORTS
    && $__tc['security']['allowed_form_actions'] === \MiniCms\Support\FormPolicy::allowed()
    && $__tc['security']['allowed_external_hosts'] === ThemeValidator::FONT_HOSTS
    && $__tc['limits']['zip_bytes'] === ThemeValidator::MAX_ZIP_BYTES
    && $__tc['limits']['expanded_bytes'] === ThemeValidator::MAX_TOTAL_SIZE
    && $__tc['limits']['single_file_bytes'] === ThemeValidator::MAX_FILE_SIZE
    && $__tc['limits']['file_count'] === ThemeValidator::MAX_FILE_COUNT
    && $__tc['limits']['compression_ratio'] === ThemeValidator::MAX_RATIO);
$__tcJson = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/theme-contract.json');
t('tema sozlesmesi: docs/theme-contract.json guncel', $__tcJson === ThemeContract::json() && (json_decode($__tcJson, true)['contract_version'] ?? null) === ThemeContract::CONTRACT_VERSION);
$__tcLlms = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/llms.txt');
t('tema sozlesmesi: docs/llms.txt guncel ve kisa', $__tcLlms === ThemeContract::llms() && mb_strlen($__tcLlms) < 6000 && str_contains($__tcLlms, 'theme.json') && str_contains($__tcLlms, 'page.h1'));
$__tcPromptsTs = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/themes-prompts.ts');
t('tema sozlesmesi: panel prompt modulu guncel', $__tcPromptsTs === ThemeContract::tsPromptsModule() && str_contains($__tcPromptsTs, 'THEME_CHECKLIST_PROMPT') && str_contains($__tcPromptsTs, 'THEME_CONTRACT_JSON') && str_contains($__tcPromptsTs, 'THEME_LLMS_TEXT'));
$__tcRoad = ThemeContract::roadmapPrompt();
$__tcMig = ThemeContract::migrationPrompt();
$__tcCheck = ThemeContract::checklistPrompt();
t('tema sozlesmesi: promptlar surum, limitler ve raw kurallarini icerir', str_contains($__tcRoad, 'v' . ThemeContract::CONTRACT_VERSION)
    && str_contains($__tcRoad, (string)ThemeValidator::MAX_FILE_COUNT)
    && str_contains($__tcRoad, 'page.h1')
    && str_contains($__tcMig, 'page.h1')
    && str_contains($__tcCheck, '/api/contact')
    && str_contains($__tcCheck, '{{ page.h1 }}')
    && mb_strlen($__tcRoad) < 20000 && mb_strlen($__tcMig) < 20000);
$__tcPageSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/themes-page.tsx');
t('tema sozlesmesi: panelde kompakt AI sekmesi ve sozlesme sekmesi var', str_contains($__tcPageSrc, 'value="checklist"')
    && str_contains($__tcPageSrc, 'value="contract"')
    && str_contains($__tcPageSrc, 'THEME_CHECKLIST_PROMPT')
    && str_contains($__tcPageSrc, 'THEME_CONTRACT_JSON')
    && str_contains($__tcPageSrc, 'THEME_LLMS_TEXT'));

// Tema yazarları: herkese açık uçlar, örnek tema paketi ve satıcı portalı rehberi.
require_once dirname(__DIR__, 2) . '/admin/lib/ThemeExample.php';
$__exZip = null;
try {
    $__exZip = ThemeExample::createZip();
    $__exValidator = new ThemeValidator();
    $__exResult = $__exValidator->validate($__exZip, 'ornek-tema.zip');
    $__exValidator->cleanup();
    $__exFiles = ThemeExample::files();
    t('tema ornegi: validator temiz', ($__exResult['ok'] ?? false) === true
        && ($__exResult['errors'] ?? []) === []
        && ($__exResult['warnings'] ?? []) === []);
    t('tema ornegi: zorunlu dosyalar, bloklar ve page.html var', in_array('theme.json', $__exFiles, true)
        && in_array('index.html', $__exFiles, true)
        && in_array('posts.html', $__exFiles, true)
        && in_array('post.html', $__exFiles, true)
        && in_array('404.html', $__exFiles, true)
        && in_array('page.html', $__exFiles, true)
        && in_array('blocks/footer.html', $__exFiles, true)
        && in_array('assets/css/style.css', $__exFiles, true));
} catch (Throwable $e) {
    t('tema ornegi: validator temiz', false);
    t('tema ornegi: zorunlu dosyalar, bloklar ve page.html var', false);
} finally {
    if (is_string($__exZip) && is_file($__exZip)) @unlink($__exZip);
}
$__routerSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/router.php');
t('tema sozlesmesi: herkese acik JSON, llms ve ornek ZIP uclari routerda', str_contains($__routerSrc, "'/theme-contract.json'")
    && str_contains($__routerSrc, "'/theme-llms.txt'")
    && str_contains($__routerSrc, "ThemePolicy::requestMatches('admin')")
    && str_contains($__routerSrc, "'/theme-example.zip'")
    && str_contains($__routerSrc, 'ThemeContract::json()')
    && str_contains($__routerSrc, 'ThemeContract::llms()')
    && str_contains($__routerSrc, 'ThemeExample::createZip()'));
$__sellerSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/public/admin/seller.php');
t('satici portali: tema yazari rehberi bagli', str_contains($__sellerSrc, 'function sellerThemeGuide')
    && str_contains($__sellerSrc, 'Tema Yazarı Rehberi')
    && str_contains($__sellerSrc, 'href="/theme-contract.json"')
    && str_contains($__sellerSrc, 'href="/llms.txt"')
    && str_contains($__sellerSrc, 'href="/theme-example.zip"')
    && substr_count($__sellerSrc, 'sellerThemeGuide()') >= 2);
t('panel: sozlesme sekmesinde herkese acik link ve indir dugmeleri var', str_contains($__tcPageSrc, 'function copyLink')
    && str_contains($__tcPageSrc, 'href="/theme-contract.json" download="theme-contract.json"')
    && str_contains($__tcPageSrc, "copyLink('/theme-contract.json')")
    && str_contains($__tcPageSrc, "copyLink('/llms.txt')")
    && str_contains($__tcPageSrc, 'href="/theme-example.zip"'));

// Monolit ayrıştırma: büyük yayın/doğrulama sınıfları trait dosyalarına bölünmüş kalmalı.
$__tpMain = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php');
$__tpTraits = glob(dirname(__DIR__, 2) . '/admin/lib/ThemePublisher/*.php') ?: [];
$__tvMain = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/lib/ThemeValidator.php');
$__tvTraits = glob(dirname(__DIR__, 2) . '/admin/lib/ThemeValidator/*.php') ?: [];
t('mimari: ThemePublisher traitlere ayrildi', count($__tpTraits) >= 8
    && str_contains($__tpMain, 'use ThemePublisherPublishTrait;')
    && str_contains($__tpMain, 'use ThemePublisherRenderTrait;')
    && count(explode("\n", $__tpMain)) < 400);
t('mimari: ThemeValidator traitlere ayrildi', count($__tvTraits) >= 5
    && str_contains($__tvMain, 'use ThemeValidatorArchiveTrait;')
    && str_contains($__tvMain, 'use ThemeValidatorScanTrait;')
    && count(explode("\n", $__tvMain)) < 300);
