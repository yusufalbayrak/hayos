<?php
// GEO takibi (Faz 4): sabit soru seti + aylik kayit tablosu.
// GET ?period=YYYY-MM: sorular, donem kayitlari, istatistik.
// POST {action}: prompt_add | prompt_toggle | prompt_delete | run_save | run_delete.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
require_once __DIR__ . '/../lib/GeoStore.php';
require_once __DIR__ . '/../lib/geo-probe-due.php';
require_once __DIR__ . '/../lib/GeoProviders.php';

GeoStore::ensure($pdo);
GeoStore::seedDefaults($pdo);
GeoStore::ensureOpenPrompts($pdo);

$brand = '';
try {
    $v = $pdo->query("SELECT v FROM settings WHERE k = 'site_name' LIMIT 1")->fetchColumn();
    $brand = is_string($v) ? trim($v) : '';
} catch (Throwable $e) {
}
$sector = '';
try {
    $v = $pdo->query("SELECT v FROM settings WHERE k = 'geo_sector' LIMIT 1")->fetchColumn();
    $sector = is_string($v) ? trim($v) : '';
} catch (Throwable $e) {
}
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $period = trim((string)($_GET['period'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $period)) $period = date('Y-m');
    $prompts = GeoStore::listPrompts($pdo);
    foreach ($prompts as &$p) $p['text'] = GeoStore::renderText((string)$p['prompt'], $brand, $sector);
    unset($p);
    $runs = GeoStore::listRuns($pdo, $period);
    out([
        'ok' => true,
        'period' => $period,
        'sector' => $sector,
        'periods' => GeoStore::periods($pdo),
        'engines' => GeoStore::ENGINES,
        'prompts' => $prompts,
        'runs' => $runs,
        'stats' => GeoStore::stats($prompts, $runs),
        // Haftalik otomatik olcum zamanlamasi (panel anahtari + son sonuc).
        'auto' => hayos_geo_probe_schedule($pdo),
        // Donem bazli trend (son 8 ay): panelde oran cubuklari.
        'trend' => GeoStore::trend($pdo, 8),
        // Coklu AI saglayici profilleri (anahtar donmez, has_key bayragi).
        'providers' => GeoProviders::list($pdo),
        // Onceki doneme gore marka gecmeyi kaybeden sorular (uyari karti) +
        // her biri icin tekill icerik brifi (ContentBrief::fromGeoQuestion).
        'dropped' => (static function () use ($pdo): array {
            $d = GeoStore::dropped($pdo);
            require_once __DIR__ . '/../lib/ContentBrief.php';
            $gBrand = '';
            try {
                $gBrand = (string)$pdo->query("SELECT v FROM settings WHERE k = 'site_name' LIMIT 1")->fetchColumn();
            } catch (Throwable $e) {
            }
            foreach ($d['items'] as &$it) {
                $it['brief'] = ContentBrief::fromGeoQuestion((string)$it['prompt'], $gBrand);
            }
            unset($it);
            return $d;
        })(),
    ]);
}

if ($method === 'POST') {
    $b = body();
    $action = (string)($b['action'] ?? '');
    if ($action === 'auto_weekly') {
        // Haftalik otomatik olcum anahtari (panelden acilir/kapanir).
        $enabled = !empty($b['enabled']);
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
            ->execute(['geo_auto_weekly', $enabled ? '1' : '0']);
        // Ilk acilista hicbir kanal secilmemisse ikisi birden (Telegram + e-posta)
        // varsayilan olur; kullanici sonra tek tek kapatabilir.
        if ($enabled) {
            require_once __DIR__ . '/../lib/GeoNotify.php';
            $chNow = GeoNotify::channels($pdo);
            if (!$chNow['telegram'] && !$chNow['email']) {
                GeoNotify::saveChannels($pdo, ['telegram' => true, 'email' => true]);
            }
        }
        audit('geo.auto_weekly', $enabled ? 'acik' : 'kapali');
        out(['ok' => true, 'auto' => hayos_geo_probe_schedule($pdo)]);
    }
    if ($action === 'provider_test') {
        // Tek soru denemesi: profil ayarlari calisiyor mu (olcum kaydi yazilmaz).
        require_once __DIR__ . '/../lib/GeoProbe.php';
        global $config;
        $storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) fail('provider_test', 422, ['message' => 'Invalid profile']);
        \MiniCms\Security\RateLimit::check($pdo, 'geo_provider_test', 10, 60);
        $res = GeoProbe::test($pdo, $storage, $id);
        GeoProviders::markTest($pdo, $id, $res);
        audit('geo.provider_test', 'id=' . $id . ' ok=' . (!empty($res['ok']) ? '1' : '0'));
        out(array_merge(['ok' => true], $res));
    }
    if ($action === 'provider_save') {
        // Yeni AI saglayici profili ekle/guncelle (api_key bos = eskisini koru).
        global $config;
        $storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $res = GeoProviders::save($pdo, $b, $storage);
        if (empty($res['ok'])) fail('provider_save', 422, ['message' => (string)($res['error'] ?? 'Kaydedilemedi')]);
        audit('geo.provider_save', 'id=' . (int)$res['id']);
        out(['ok' => true, 'id' => $res['id'], 'providers' => GeoProviders::list($pdo)]);
    }
    if ($action === 'provider_toggle') {
        $id = (int)($b['id'] ?? 0);
        $active = !empty($b['active']);
        if ($id <= 0 || !GeoProviders::toggle($pdo, $id, $active)) fail('provider_toggle', 422, ['message' => 'Profile could not be opened: another active profile may exist for the same engine']);
        audit('geo.provider_toggle', 'id=' . $id . ' active=' . ($active ? '1' : '0'));
        out(['ok' => true, 'providers' => GeoProviders::list($pdo)]);
    }
    if ($action === 'provider_delete') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) fail('provider_delete', 422, ['message' => 'Invalid profile']);
        GeoProviders::delete($pdo, $id);
        audit('geo.provider_delete', 'id=' . $id);
        out(['ok' => true, 'providers' => GeoProviders::list($pdo)]);
    }
    if ($action === 'auto_notify') {
        // Haftalik ozet bildirimi kanallari (Telegram / e-posta).
        require_once __DIR__ . '/../lib/GeoNotify.php';
        $ch = GeoNotify::saveChannels($pdo, $b);
        audit('geo.auto_notify', ($ch['telegram'] ? 'telegram ' : '') . ($ch['email'] ? 'email' : ''));
        out(['ok' => true, 'notify' => $ch]);
    }
    if ($action === 'sector') {
        // Kesif sorularinda {sektor} yerine yazilacak sektör ifadesi.
        $sector = trim((string)($b['sector'] ?? ''));
        if (mb_strlen($sector) > 80) fail('sector', 422, ['field' => 'sector']);
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
            ->execute(['geo_sector', $sector]);
        out(['ok' => true, 'sector' => $sector]);
    }
    if ($action === 'prompt_add') {
        $prompt = trim((string)($b['prompt'] ?? ''));
        $category = trim((string)($b['category'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 300) fail('invalid_prompt', 422, ['field' => 'prompt', 'message' => 'Question must be 1-300 characters.']);
        if (mb_strlen($category) > 40) fail('invalid_category', 422, ['field' => 'category']);
        try {
            $id = GeoStore::addPrompt($pdo, $prompt, $category);
        } catch (RuntimeException $e) {
            fail('limit', 422, ['message' => 'En fazla ' . GeoStore::MAX_PROMPTS . ' soru eklenebilir.']);
        }
        audit('geo.prompt_add', '#' . $id);
        out(['ok' => true, 'id' => $id]);
    }
    if ($action === 'prompt_toggle') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) fail('invalid_id', 422);
        GeoStore::togglePrompt($pdo, $id);
        audit('geo.prompt_toggle', '#' . $id);
        out(['ok' => true]);
    }
    if ($action === 'prompt_delete') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) fail('invalid_id', 422);
        GeoStore::deletePrompt($pdo, $id);
        audit('geo.prompt_delete', '#' . $id);
        out(['ok' => true]);
    }
    if ($action === 'run_save') {
        $promptId = (int)($b['prompt_id'] ?? 0);
        $period = trim((string)($b['period'] ?? ''));
        $engine = trim((string)($b['engine'] ?? ''));
        $mentioned = !empty($b['mentioned']);
        $source = trim((string)($b['source_url'] ?? ''));
        $note = trim((string)($b['note'] ?? ''));
        $chk = $pdo->prepare('SELECT 1 FROM geo_prompts WHERE id = ? LIMIT 1');
        $chk->execute([$promptId]);
        if (!$chk->fetchColumn()) fail('prompt', 422, ['field' => 'prompt_id']);
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) fail('period', 422, ['field' => 'period']);
        if (!isset(GeoStore::ENGINES[$engine])) fail('engine', 422, ['field' => 'engine']);
        if ($source !== '' && (!preg_match('#^https?://#i', $source) || !filter_var($source, FILTER_VALIDATE_URL) || mb_strlen($source) > 500)) {
            fail('source_url', 422, ['field' => 'source_url', 'message' => 'Source URL must start with https://.']);
        }
        if (mb_strlen($note) > 500) fail('note', 422, ['field' => 'note']);
        $id = GeoStore::saveRun($pdo, $promptId, $period, $engine, $mentioned, $source, $note);
        audit('geo.run_save', '#' . $id);
        out(['ok' => true, 'id' => $id]);
    }
    if ($action === 'auto_run') {
        // AI gorunurluk entegrasyonu (vault: ai_visibility) ile aktif sorulari
        // oto-sorar; sonuclar run_save ile ayni yere (geo_runs) yazilir.
        require_once __DIR__ . '/../lib/GeoProbe.php';
        global $config;
        \MiniCms\Security\RateLimit::check($pdo, 'geo_auto_run', 3, 60);
        $storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $host = '';
        try {
            $d = (string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn();
            $host = (string)(parse_url(preg_match('#^https?://#i', $d) ? $d : 'https://' . $d, PHP_URL_HOST) ?? '');
        } catch (Throwable $e) {
        }
        $periodIn = trim((string)($b['period'] ?? ''));
        $res = GeoProbe::runDue($pdo, $storage, $brand, $host, preg_match('/^\d{4}-\d{2}$/', $periodIn) ? $periodIn : null, 12);
        if (empty($res['ok']) && ($res['error'] ?? '') === 'not_configured') {
            fail('not_configured', 409, ['message' => 'AI Visibility integration is not configured (Integrations → AI Visibility (GEO)).']);
        }
        if (empty($res['ok'])) fail('auto_run_failed', 422, ['message' => 'Auto-measurement could not be started: ' . (string)($res['error'] ?? 'bilinmeyen')]);
        audit('geo_auto_run', 'asked=' . (int)$res['asked'] . ' mentioned=' . (int)$res['mentioned'] . ' period=' . (string)$res['period']);
        out(array_merge(['ok' => true], $res));
    }
    if ($action === 'run_delete') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) fail('invalid_id', 422);
        GeoStore::deleteRun($pdo, $id);
        audit('geo.run_delete', '#' . $id);
        out(['ok' => true]);
    }
    fail('invalid_action', 422);
}

fail('method', 405);
