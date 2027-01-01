<?php
// Uygulama logları: app.log (hata), audit_log (panel etkinliği), 404.log (site trafik)
// Eski davranış PIC error_log dosyasını okuyordu; gerçek veri kaynakları bunlardır.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
global $pdo;
$storageRoot = hayos_log_dir();

$appLines = [];
$appPath = $storageRoot . '/app.log';
if (is_file($appPath)) {
    // En son 200 satır (memory sınır: geriye-yönlü, son 256 KB).
    $size = (int)@filesize($appPath);
    if ($size > 0) {
        $fp = @fopen($appPath, 'rb');
        if ($fp) {
            $limitBytes = 262144;
            $buffer = '';
            $readBack = $size;
            while ($readBack > 0 && strlen($buffer) < $limitBytes) {
                $read = (int)min(4096, $readBack, $limitBytes - strlen($buffer));
                fseek($fp, $readBack - $read);
                $buffer = (string)fread($fp, $read) . $buffer;
                $readBack -= $read;
            }
            fclose($fp);
            $lines = preg_split('/\r?\n/', $buffer, -1, PREG_SPLIT_NO_EMPTY);
            if (count($lines) > 200) $lines = array_slice($lines, count($lines) - 200);
            $appLines = array_values(array_map(static function ($line) {
                return trim(strip_tags(\MiniCms\Support\Log::scrub((string)$line)));
            }, $lines));
        }
    }
}

// Panel etkinliği (audit_log): son 200 kayıt, en yeni üstte.
$audit = [];
try {
    $rows = $pdo->query('SELECT id, admin_id, action, detail, created_at FROM audit_log ORDER BY id DESC LIMIT 200')->fetchAll();
    $audit = array_map(static function (array $r): array {
        return [
            'id' => (int)$r['id'],
            'admin_id' => (int)$r['admin_id'],
            'action' => \MiniCms\Support\Log::scrub((string)$r['action']),
            'detail' => \MiniCms\Support\Log::scrub((string)$r['detail']),
            'created_at' => (string)$r['created_at'],
        ];
    }, $rows);
} catch (Throwable $e) {
    // audit tablosu yoksa panel logu boştur; hata app.log'a gider.
}

// Site 404 sayacı: yol bazında ilk 10 (IP/UA loglanmaz).
$notFound = [];
$f404 = $storageRoot . '/404.log';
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
    foreach (array_slice($counts, 0, 10, true) as $p => $c) $notFound[] = ['path' => $p, 'hits' => $c];
}

// Eski error_log geriye uyumlu fallback: varsa ayrı kanalda gösterilir.
$errorLogLines = [];
$errorLogFile = (string)ini_get('error_log');
if ($errorLogFile !== '' && is_file($errorLogFile)) {
    $size = (int)@filesize($errorLogFile);
    if ($size > 0) {
        $fp = @fopen($errorLogFile, 'rb');
        if ($fp) {
            $limitBytes = 262144;
            $buffer = '';
            $readBack = $size;
            while ($readBack > 0 && strlen($buffer) < $limitBytes) {
                $read = (int)min(4096, $readBack, $limitBytes - strlen($buffer));
                fseek($fp, $readBack - $read);
                $buffer = (string)fread($fp, $read) . $buffer;
                $readBack -= $read;
            }
            fclose($fp);
            $lines = preg_split('/\r?\n/', $buffer, -1, PREG_SPLIT_NO_EMPTY);
            if (count($lines) > 200) $lines = array_slice($lines, count($lines) - 200);
            $errorLogLines = array_values(array_map(static function ($line) {
                return trim(strip_tags(\MiniCms\Support\Log::scrub((string)$line)));
            }, $lines));
        }
    }
}

out([
    'ok' => true,
    'app' => $appLines,
    'audit' => $audit,
    'not_found' => $notFound,
    'error_log' => $errorLogLines,
]);