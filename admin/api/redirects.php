<?php
// Yonlendirme yoneticisi: slug degisikliklerinde 301 (statik yayin uyumlu).
// GET -> {ok, redirects:[{from,to}]}
// POST {redirects:[{from,to}]} -> validate + settings(redirects_json) + rebuild.
// Router public/site/.redirects.json okur (DB'siz, dosya tabanli); yayin
// ThemePublisher::exportRedirects ile uretilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
global $pdo;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $raw = '';
    try {
        $raw = (string)$pdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
    } catch (Throwable $e) {
        $raw = '';
    }
    $list = $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($list)) $list = [];
    // Otomatik kayitlar (slug degisikligi -> redirects tablosu) ayri alanda:
    // panel elle listeyi duzenler, otomatik kurallar yayinda birlestirilir.
    require_once __DIR__ . '/../lib/RedirectService.php';
    out(['ok' => true, 'redirects' => array_values($list), 'auto' => RedirectService::tableRules($pdo)]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$list = $b['redirects'] ?? null;
if (!is_array($list)) fail('invalid', 422, ['message' => 'redirects dizisi zorunlu.']);
if (count($list) > 2000) fail('too_many', 422, ['message' => 'En fazla 2000 yönlendirme (maks).']);
$out = [];
$seen = [];
foreach ($list as $r) {
    if (!is_array($r)) fail('invalid', 422);
    $from = trim((string)($r['from'] ?? ''));
    $to = trim((string)($r['to'] ?? ''));
    if ($from === '' && $to === '') continue;
    // from: site-ici yol (/...), to: site-ici yol veya https URL.
    if (!preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $from)) fail('invalid_from', 422, ['message' => "Geçersiz kaynak: $from"]);
    if ($from === '/') fail('invalid_from', 422, ['message' => 'Kaynak / olamaz.']);
    $toLocal = preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $to) === 1;
    $toRemote = preg_match('#^https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+$#i', $to) === 1;
    if (!$toLocal && !$toRemote) fail('invalid_to', 422, ['message' => "Geçersiz hedef: $to"]);
    if ($from === $to) fail('invalid', 422, ['message' => "Kaynak=hedef: $from"]);
    $key = strtolower($from);
    if (isset($seen[$key])) fail('duplicate', 422, ['message' => "Yinelenen kaynak: $from"]);
    $seen[$key] = true;
    $out[] = ['from' => $from, 'to' => $to];
}
try {
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $stmt->execute(['redirects_json', json_encode(array_values($out), JSON_UNESCAPED_SLASHES)]);
} catch (Throwable $e) {
    error_log('redirects save: ' . $e->getMessage());
    fail('store', 500);
}
$publication = site_rebuild();
audit('redirects_save', count($out) . ' kural');
out_with_publication(['saved_count' => count($out), 'redirects' => array_values($out)], $publication);
