#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Toplu 301 yönlendirme içe aktarma (CSV: from,to).
 *
 * Kullanım:
 *   php scripts/redirects-import.php dosya.csv             (mevcutlarla birleştirir)
 *   php scripts/redirects-import.php dosya.csv --replace   (mevcut listeyi değiştirir)
 *   php scripts/redirects-import.php dosya.csv --dry-run   (yazmaz, özet basar)
 *
 * Kurallar panel ile aynıdır (bkz. admin/api/redirects.php):
 *   from: /... (site içi yol), to: /... veya https://...
 *   En fazla 2000 kural; yinelenen kaynakta son giren kazanır.
 * CSV başlık satırı (from,to) atlanır. Yorum satırları (#) yok sayılır.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$argvList = $argv ?? [];
$file = '';
$replace = false;
$dryRun = false;
foreach (array_slice($argvList, 1) as $a) {
    if ($a === '--replace') $replace = true;
    elseif ($a === '--dry-run') $dryRun = true;
    elseif ($file === '') $file = $a;
}
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Kullanım: php scripts/redirects-import.php dosya.csv [--replace] [--dry-run]\n");
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';
global $pdo, $config;

const MAX_REDIRECTS = 2000;

// Panel ile aynı doğrulama desenleri.
$validFrom = static fn(string $v): bool => preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $v) === 1 && $v !== '/';
$validTo = static fn(string $v): bool => preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $v) === 1
    || preg_match('#^https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+$#i', $v) === 1;

// Mevcut liste
$existing = [];
try {
    $raw = (string)$pdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
    $decoded = $raw !== '' ? json_decode($raw, true) : [];
    if (is_array($decoded)) {
        foreach ($decoded as $r) {
            if (!is_array($r)) continue;
            $f = trim((string)($r['from'] ?? ''));
            $t = trim((string)($r['to'] ?? ''));
            if ($f !== '' && $t !== '') $existing[strtolower($f)] = ['from' => $f, 'to' => $t];
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Uyarı: mevcut yönlendirmeler okunamadı: {$e->getMessage()}\n");
}

$merged = $replace ? [] : $existing;

$fh = fopen($file, 'rb');
if ($fh === false) {
    fwrite(STDERR, "Dosya açılamadı: $file\n");
    exit(1);
}
$added = 0;
$updated = 0;
$skipped = [];
$lineNo = 0;
$first = true;
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
    $lineNo++;
    if ($row === [null] || $row === []) continue;
    $from = trim((string)($row[0] ?? ''));
    $to = trim((string)($row[1] ?? ''));
    if ($from === '' && $to === '') continue;
    if ($first && $lineNo === 1 && strtolower($from) === 'from' && strtolower($to) === 'to') { $first = false; continue; }
    $first = false;
    if (str_starts_with($from, '#')) continue;
    if (!$validFrom($from)) { $skipped[] = "satır $lineNo: geçersiz kaynak ($from)"; continue; }
    if (!$validTo($to)) { $skipped[] = "satır $lineNo: geçersiz hedef ($to)"; continue; }
    if ($from === $to) { $skipped[] = "satır $lineNo: kaynak=hedef ($from)"; continue; }
    $key = strtolower($from);
    if (isset($merged[$key])) $updated++; else $added++;
    $merged[$key] = ['from' => $from, 'to' => $to];
    if (count($merged) > MAX_REDIRECTS) {
        $skipped[] = "satır $lineNo: 2000 sınırı aşıldı, kalanlar atlandı";
        break;
    }
}
fclose($fh);

$out = array_values($merged);
echo "içe aktarılan: " . count($out) . " kural (yeni: $added, güncellenen: $updated)\n";
foreach (array_slice($skipped, 0, 20) as $s) echo "  atlandı: $s\n";
if (count($skipped) > 20) echo '  ... ve ' . (count($skipped) - 20) . " uyarı daha\n";

if ($dryRun) {
    echo "dry-run: yazılmadı.\n";
    exit(0);
}

$stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
$stmt->execute(['redirects_json', json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
echo "settings.redirects_json güncellendi.\n";

try {
    $res = (new \MiniCms\Services\PublicationService($pdo, $config))->rebuild();
    echo 'yayın: ' . json_encode($res, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Uyarı: yayın yenilenemedi ({$e->getMessage()}). Panelden Yayınla'ya basın.\n");
}
