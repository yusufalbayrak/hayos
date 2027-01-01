<?php
/**
 * Haftalik GEO otomatik olcumu (GeoProbe::runDue) zamanlayicisi.
 *
 * Ayarlar (settings):
 *   geo_auto_weekly       '1' ise acik (varsayilan kapali)
 *   geo_auto_last_run     son denemenin unix zamani
 *   geo_auto_last_result  son denemenin JSON ozeti (asked/mentioned/errors/engine)
 *
 * Cron: publish-due.php ayni turda cagirir; ayrica dogrudan:
 *   0 6 * * 1 php /YOL/admin/lib/geo-probe-due.php   (pazartesi 06:00)
 * Aralik 7 gundur: cron gunluk calissa bile haftada bir olcum yapilir.
 */
declare(strict_types=1);

/**
 * @return array{ok:bool,ran:bool,reason?:string,next?:int,result?:array<string,mixed>}
 */
function hayos_geo_probe_due(PDO $pdo, string $storageDir, ?int $nowTs = null, int $intervalDays = 7): array
{
    $now = $nowTs ?? time();
    $intervalDays = max(1, $intervalDays);
    $get = static function (string $k) use ($pdo): string {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$k]);
            return (string)$st->fetchColumn();
        } catch (Throwable $e) {
            return '';
        }
    };
    if ($get('geo_auto_weekly') !== '1') {
        return ['ok' => true, 'ran' => false, 'reason' => 'disabled'];
    }
    $last = (int)$get('geo_auto_last_run');
    if ($last > 0 && ($now - $last) < $intervalDays * 86400) {
        return ['ok' => true, 'ran' => false, 'reason' => 'not_due', 'next' => $last + $intervalDays * 86400];
    }

    require_once __DIR__ . '/GeoProbe.php';
    $brand = trim($get('site_name'));
    $domain = $get('domain');
    $host = (string)(parse_url(preg_match('#^https?://#i', $domain) ? $domain : 'https://' . $domain, PHP_URL_HOST) ?? '');
    try {
        $res = GeoProbe::runDue($pdo, $storageDir, $brand, $host, null, GeoProbe::MAX_PER_RUN);
    } catch (Throwable $e) {
        $res = ['ok' => false, 'error' => 'exception', 'message' => $e->getMessage()];
    }
    // Entegrasyon tanimli degilse son calisma damgasi yazilmaz: kullanici
    // entegrasyonu ekler eklemez bir sonraki cron turunda olcum yapilir.
    if (empty($res['ok']) && ($res['error'] ?? '') === 'not_configured') {
        return ['ok' => false, 'ran' => false, 'reason' => 'not_configured'];
    }
    // Ozet bildirimi: secili kanallar (telegram / e-posta) varsa gonderilir.
    $notify = [];
    try {
        require_once __DIR__ . '/GeoNotify.php';
        $notify = GeoNotify::send($pdo, $storageDir, $res);
        if ($notify !== []) $res['notify'] = $notify;
    } catch (Throwable $e) {
        $notify = ['hata' => $e->getMessage()];
    }
    $save = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $save->execute(['geo_auto_last_run', (string)$now]);
    $save->execute(['geo_auto_last_result', json_encode(['at' => gmdate('c', $now)] + $res, JSON_UNESCAPED_UNICODE)]);
    return ['ok' => !empty($res['ok']), 'ran' => true, 'result' => $res, 'notify' => $notify];
}

/** Panel icin zamanlama ozeti (GEO Takibi sayfasi). @return array<string,mixed> */
function hayos_geo_probe_schedule(PDO $pdo, int $intervalDays = 7): array
{
    $get = static function (string $k) use ($pdo): string {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$k]);
            return (string)$st->fetchColumn();
        } catch (Throwable $e) {
            return '';
        }
    };
    $enabled = $get('geo_auto_weekly') === '1';
    $last = (int)$get('geo_auto_last_run');
    $decoded = json_decode($get('geo_auto_last_result'), true);
    $notify = ['telegram' => false, 'email' => false];
    try {
        require_once __DIR__ . '/GeoNotify.php';
        $notify = GeoNotify::channels($pdo);
    } catch (Throwable $e) {
    }
    return [
        'enabled' => $enabled,
        'interval_days' => $intervalDays,
        'last_run' => $last > 0 ? $last : null,
        'next_run' => $enabled ? ($last > 0 ? $last + $intervalDays * 86400 : time()) : null,
        'last_result' => is_array($decoded) ? $decoded : null,
        'notify' => $notify,
    ];
}

if ((php_sapi_name() === 'cli' || php_sapi_name() === 'phpdbg') && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require __DIR__ . '/../api/bootstrap.php';
    try {
        $geoStorage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $geoDue = hayos_geo_probe_due($pdo, $geoStorage);
    } catch (Throwable $e) {
        fwrite(STDERR, 'geo-probe-due: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (empty($geoDue['ran'])) {
        echo 'geo-probe-due: ' . (string)($geoDue['reason'] ?? 'atlandi') . "\n";
        exit(0);
    }
    $gr = $geoDue['result'] ?? [];
    echo 'geo-probe-due: ' . (int)($gr['asked'] ?? 0) . ' soru soruldu, ' . (int)($gr['mentioned'] ?? 0) . ' yanitta marka gecti'
        . ((int)($gr['errors'] ?? 0) > 0 ? ', ' . (int)$gr['errors'] . ' hata' : '') . "\n";
    exit(!empty($geoDue['ok']) ? 0 : 1);
}
