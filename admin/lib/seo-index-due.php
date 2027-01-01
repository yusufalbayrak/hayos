<?php
/**
 * Gunluk SEO indeks/trafik otomatik tazeleme (SeoIndex::run) zamanlayicisi.
 *
 * Ayarlar (settings):
 *   seo_index_auto_daily      '1' ise acik (varsayilan kapali)
 *   seo_index_auto_last_run   son denemenin unix zamani
 *   seo_index_auto_last_result son denemenin JSON ozeti
 *
 * Cron: publish-due.php ayni turda cagirir; ayrica dogrudan:
 *   0 5 * * * php /YOL/admin/lib/seo-index-due.php
 * Aralik 24 saattir; cron daha sik calissa bile gunde bir calisir.
 */
declare(strict_types=1);

/**
 * @return array{ok:bool,ran:bool,reason?:string,next?:int,result?:array<string,mixed>}
 */
function hayos_seo_index_due(PDO $pdo, string $storageDir, ?int $nowTs = null, int $intervalHours = 24): array
{
    $now = $nowTs ?? time();
    $intervalHours = max(1, $intervalHours);
    $get = static function (string $k) use ($pdo): string {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$k]);
            return (string)$st->fetchColumn();
        } catch (Throwable $e) {
            return '';
        }
    };
    if ($get('seo_index_auto_daily') !== '1') {
        return ['ok' => true, 'ran' => false, 'reason' => 'disabled'];
    }
    $last = (int)$get('seo_index_auto_last_run');
    if ($last > 0 && ($now - $last) < $intervalHours * 3600) {
        return ['ok' => true, 'ran' => false, 'reason' => 'not_due', 'next' => $last + $intervalHours * 3600];
    }

    require_once __DIR__ . '/SeoIndex.php';
    $domain = trim($get('domain'));
    if ($domain === '') $domain = (string)(parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?? '');
    $tracker = new SeoIndex($pdo, $storageDir, $domain);
    $configured = $tracker->configured();
    if (!in_array(true, $configured, true)) {
        // Entegrasyon yoksa damga yazilmaz: kullanici hesabi ekler eklemez
        // bir sonraki cron turunda veri cekilir.
        return ['ok' => false, 'ran' => false, 'reason' => 'not_configured'];
    }
    try {
        $report = $tracker->run();
    } catch (Throwable $e) {
        return ['ok' => false, 'ran' => false, 'reason' => 'exception', 'message' => $e->getMessage()];
    }
    $providers = [];
    $anyOk = false;
    foreach ((array)($report['providers'] ?? []) as $key => $p) {
        $ok = !empty($p['ok']);
        if ($ok) $anyOk = true;
        $providers[(string)$key] = ['ok' => $ok, 'error' => (string)($p['error'] ?? '')];
    }
    $summary = ['at' => gmdate('c', $now), 'providers' => $providers];
    try {
        $save = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        $save->execute(['seo_index_auto_last_run', (string)$now]);
        $save->execute(['seo_index_auto_last_result', json_encode($summary, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {
        // Ayar yazilamasa bile rapor storage/seo/index-latest.json'a yazildi.
    }
    return ['ok' => $anyOk, 'ran' => true, 'result' => $summary];
}

/** Panel icin zamanlama ozeti. @return array<string,mixed> */
function hayos_seo_index_schedule(PDO $pdo, int $intervalHours = 24): array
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
    $enabled = $get('seo_index_auto_daily') === '1';
    $last = (int)$get('seo_index_auto_last_run');
    $decoded = json_decode($get('seo_index_auto_last_result'), true);
    return [
        'enabled' => $enabled,
        'interval_hours' => $intervalHours,
        'last_run' => $last > 0 ? $last : null,
        'next_run' => $enabled ? ($last > 0 ? $last + $intervalHours * 3600 : time()) : null,
        'last_result' => is_array($decoded) ? $decoded : null,
    ];
}

if ((php_sapi_name() === 'cli' || php_sapi_name() === 'phpdbg') && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    // CLI'de HTTP_HOST yoktur; bootstrap'taki admin host esigini asmak icin
    // .env'deki MINICMS_ADMIN_HOST degerini kullan.
    if (empty($_SERVER['HTTP_HOST'])) {
        $envHost = '';
        $envFile = dirname(__DIR__, 2) . '/.env';
        if (is_file($envFile)) {
            foreach ((array)file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim((string)$line);
                if (str_starts_with($line, 'MINICMS_ADMIN_HOST=')) {
                    $envHost = trim(substr($line, strlen('MINICMS_ADMIN_HOST=')), " \t\"'");
                    break;
                }
            }
        }
        $_SERVER['HTTP_HOST'] = $envHost !== '' ? $envHost : 'localhost';
        if (empty($_SERVER['REQUEST_URI'])) $_SERVER['REQUEST_URI'] = '/admin/api/cron.php';
    }
    require __DIR__ . '/../api/bootstrap.php';
    try {
        $seoStorage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $seoDue = hayos_seo_index_due($pdo, $seoStorage);
    } catch (Throwable $e) {
        fwrite(STDERR, 'seo-index-due: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (empty($seoDue['ran'])) {
        echo 'seo-index-due: ' . (string)($seoDue['reason'] ?? 'atlandi') . "\n";
        exit(0);
    }
    $parts = [];
    foreach ((array)($seoDue['result']['providers'] ?? []) as $k => $p) {
        $parts[] = $k . '=' . (!empty($p['ok']) ? 'ok' : 'hata');
    }
    echo 'seo-index-due: ' . implode(', ', $parts) . "\n";
    exit(!empty($seoDue['ok']) ? 0 : 1);
}
