<?php
// Vadesi gelen zamanlanmis yazi ve sayfalari yayinlar + siteyi uretir (D3).
// Calisma yollari: cron (ornek: * * * * * php .../admin/lib/publish-due.php)
// veya panel ici firsatci tetikleyici (kimlikli trafikte dakikada en fazla bir kez).
// Dogrudan web erisimi yasaktir; panel tetikleyici işlevi çağırır.
declare(strict_types=1);

/** @return array{n:int,ok:bool,message?:string} */
function hayos_publish_due(PDO $pdo): array
{
// Zamanlanmis yayin kapaliysa (ayar) hicbir vade islemez.
if (function_exists('feature_enabled') && !feature_enabled($pdo, 'feature_scheduled_publish', true)) {
    return ['n' => 0, 'ok' => true];
}
// Eski kurulumda scheduled_at kolonu yoksa sayfa adimi atlanir (yazi akisi korunur).
$hasPageSched = false;
try {
    $hasPageSched = (bool)$pdo->query("SHOW COLUMNS FROM pages LIKE 'scheduled_at'")->fetch();
} catch (Throwable $e) {
    $hasPageSched = false;
}
$pdo->beginTransaction();
try {
    $rows = $pdo->query("SELECT id FROM posts WHERE status = 'scheduled' AND published_at <= NOW() FOR UPDATE")->fetchAll();
    $update = $pdo->prepare("UPDATE posts SET status = 'published' WHERE id = ? AND status = 'scheduled'");
    $n = 0;
    $publishedIds = [];
    foreach ($rows as $row) {
        $update->execute([(int)$row['id']]);
        if ($update->rowCount() > 0) {
            $n++;
            $publishedIds[] = (int)$row['id'];
        }
    }
    $publishedPageIds = [];
    if ($hasPageSched) {
        $prows = $pdo->query("SELECT id FROM pages WHERE status = 'scheduled' AND scheduled_at <= NOW() FOR UPDATE")->fetchAll();
        $pupdate = $pdo->prepare("UPDATE pages SET status = 'published' WHERE id = ? AND status = 'scheduled'");
        foreach ($prows as $prow) {
            $pupdate->execute([(int)$prow['id']]);
            if ($pupdate->rowCount() > 0) {
                $n++;
                $publishedPageIds[] = (int)$prow['id'];
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
$publication = $n > 0 ? site_rebuild() : ['ok' => true];
$markDir = function_exists('hayos_log_dir') ? hayos_log_dir() : dirname(__DIR__, 2) . '/storage/logs';
if (!is_dir($markDir)) @mkdir($markDir, 0755, true);
@file_put_contents($markDir . '/publish-due.last', (string)time());
if ($n > 0) {
    if (!$publication['ok']) {
        // Rebuild basarisizsa statuleri geri al ki sonraki cron retry etsin.
        // Yoksa yazi published kalir ama site uretilmemis olur (kayip retry).
        try {
            $revert = $pdo->prepare("UPDATE posts SET status = 'scheduled' WHERE id = ? AND status = 'published'");
            foreach ($publishedIds as $pid) {
                $revert->execute([$pid]);
            }
            $revertPage = $pdo->prepare("UPDATE pages SET status = 'scheduled' WHERE id = ? AND status = 'published'");
            foreach ($publishedPageIds as $pid) {
                $revertPage->execute([$pid]);
            }
        } catch (Throwable $e) {
            fwrite(STDERR, 'publish-due: revert basarisiz: ' . $e->getMessage() . "\n");
        }
        return ['n' => $n, 'ok' => false, 'message' => (string)($publication['message'] ?? 'bilinmeyen hata')];
    }
    return ['n' => $n, 'ok' => true];
}
return ['n' => 0, 'ok' => true];
}

if ((php_sapi_name() === 'cli' || php_sapi_name() === 'phpdbg') && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    // CLI'de HTTP_HOST yoktur; bootstrap'taki admin-host esigini asmak icin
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
        $hayosDueResult = hayos_publish_due($pdo);
    } catch (Throwable $e) {
        fwrite(STDERR, 'publish-due: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!$hayosDueResult['ok']) {
        fwrite(STDERR, 'publish-due: icerik yayinlandi fakat site uretilemedi: ' . ($hayosDueResult['message'] ?? 'bilinmeyen hata') . "\n");
        exit(1);
    }
    echo $hayosDueResult['n'] > 0 ? "publish-due: {$hayosDueResult['n']} icerik yayinlandi\n" : "publish-due: vade yok\n";
    // Fleet zamanlanmis toplu islemleri (ayni cron turu icinde).
    try {
        require_once __DIR__ . '/FleetSchedules.php';
        $fleetStorage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $fleetDue = FleetSchedules::runDue($pdo, $fleetStorage);
        if (($fleetDue['ran'] ?? 0) > 0) {
            $fs = $fleetDue['summary'];
            echo 'publish-due: ' . $fleetDue['ran'] . ' fleet plani calisti (basarili ' . $fs['success'] . ', atlanan ' . $fs['skipped'] . ', hata ' . $fs['failed'] . ")\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'publish-due fleet: ' . $e->getMessage() . "\n");
    }
    // Haftalik GEO otomatik olcumu (geo_auto_weekly acikken 7 gunde bir).
    try {
        require_once __DIR__ . '/geo-probe-due.php';
        $geoDue = hayos_geo_probe_due($pdo, rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/'));
        if (!empty($geoDue['ran'])) {
            $gr = $geoDue['result'] ?? [];
            echo 'publish-due geo: ' . (int)($gr['asked'] ?? 0) . ' soru, ' . (int)($gr['mentioned'] ?? 0) . " marka gecti\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'publish-due geo: ' . $e->getMessage() . "\n");
    }
    // Gunluk SEO indeks/trafik otomatik tazeleme (GSC/Bing/Yandex, gunde bir).
    try {
        require_once __DIR__ . '/seo-index-due.php';
        $seoStorage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
        $seoDue = hayos_seo_index_due($pdo, $seoStorage);
        if (!empty($seoDue['ran'])) {
            $parts = [];
            foreach ((array)($seoDue['result']['providers'] ?? []) as $k => $p) {
                $parts[] = $k . '=' . (!empty($p['ok']) ? 'ok' : 'hata');
            }
            echo 'publish-due seo: ' . implode(', ', $parts) . "\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'publish-due seo: ' . $e->getMessage() . "\n");
    }
}
