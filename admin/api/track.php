<?php
// Ziyaret sayaci: kimliksiz, herkese acik. Beacon ile cagrilir.
// Yalnizca bilinen sayfa yollari sayilir; bilinmeyen yol 404 alir, kayit dusmez.
// Hiz siniri: kalici IP-hash tabanli (rate_limits) + bot filtreleme.
// Zamanlanmis yayin burada calismaz (cron yapar).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/AiReferral.php';

use MiniCms\Http\Request;
use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

// Anonim ziyaret sayacinda oturum YAZILMAMALI: middleware session baslatir
// (last_activity yazimi dosya/cerez olustururdu). Kimliksiz istekte oturumu
// iptal et + cerezi temizle -> her anonim istek icin kalici depo buyumez.
if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['admin_id'])) {
    session_abort();
    $n = session_name();
    if ($n !== '' && isset($_COOKIE[$n])) {
        @setcookie($n, '', time() - 42000, '/admin');
    }
}

$b = body();
$path = mb_substr(trim((string)($b['path'] ?? '')), 0, 200);
$event = trim((string)($b['event'] ?? ''));
if ($path === '' || !str_starts_with($path, '/')) fail('required', 422);
// Temiz URL'ler (/hizmetler, /notlar, /kategori/x) ve eski .html yollari kabul edilir.
// 404 bildiriminde (event=404) yol herhangi bir adres olabilir: desen uygulanmaz.
if ($event !== '404' && !preg_match('#^/(?:[a-z0-9][a-z0-9/_-]{0,180}(?:\.html)?)?$#', $path)) fail('unknown_page', 404);

// AI yonlendirme siniflandirmasi: referrer basligi/govdesi + utm_source.
$ref = trim((string)($b['referrer'] ?? ''));
if ($ref === '') $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
$ai = AiReferral::classify($ref, trim((string)($b['utm_source'] ?? '')));
$refHost = AiReferral::hostOf($ref);
$aiSource = $ai['source'] ?? null;

// Bot filtreleme: acik bot UA + bos UA + headless isaretleri kayit disi.
$ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
$bots = ['bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'headless', 'phantom', 'selenium', 'puppeteer', 'curl', 'wget', 'python-', 'ahrefs', 'semrush'];
foreach ($bots as $sig) {
    if ($ua !== '' && str_contains($ua, $sig)) out(['ok' => true, 'tracked' => false, 'reason' => 'bot']);
}
if ($ua === '') out(['ok' => true, 'tracked' => false, 'reason' => 'bot']);

// 404 bildirimi: bulunamayan adres kayip URL listesine yazilir (pageviews'a
// girmez). Ayni yol saatte en fazla 5 kez sayilir; bot filtresi yukarida.
if ($event === '404') {
    require_once __DIR__ . '/../lib/MissingUrls.php';
    $mp = MissingUrls::normalize($path);
    if ($mp === '') out(['ok' => true, 'tracked' => false]);
    if (!RateLimit::hit($pdo, 'missing404:' . md5($mp), 5, 3600, RateLimit::trustedProxies())) {
        out(['ok' => true, 'tracked' => false]);
    }
    MissingUrls::record($pdo, $mp, $refHost);
    out(['ok' => true, 'tracked' => true, 'missing' => $mp]);
}

// Kalici IP-hash tabanli rate limit: saatte yol basina 20 (canonical RateLimit).
$bucket = 'pageview:' . $path;
if (!RateLimit::hit($pdo, $bucket, 20, 3600, RateLimit::trustedProxies())) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'rate_limit']);
    exit;
}

// Cift sayim engeli (30 dk): oturum yerine kalici IP-hash kovasi.
// Cerez/sunucu deposu olusturmaz; pencere basina TEK kayit (max 1).
if (!RateLimit::hit($pdo, 'pageview30:' . $path, 1, 1800, RateLimit::trustedProxies())) {
    out(['ok' => true, 'tracked' => false]);
}
AiReferral::ensure($pdo);
$pdo->prepare('INSERT INTO pageviews (path, referrer_host, ai_source) VALUES (?, ?, ?)')->execute([
    $path,
    $refHost !== '' ? $refHost : null,
    $aiSource,
]);
out(['ok' => true, 'tracked' => true, 'ai_source' => $aiSource]);
