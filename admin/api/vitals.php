<?php
// Core Web Vitals toplama ucu: herkese acik, kimliksiz beacon alir (LCP/CLS/INP).
// Bot filtresi + IP tabanli hiz siniri; yol ve deger dogrulanir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/WebVitals.php';

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['admin_id'])) {
    session_abort();
    $n = session_name();
    if ($n !== '' && isset($_COOKIE[$n])) @setcookie($n, '', time() - 42000, '/admin');
}
$ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
$bots = ['bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'headless', 'phantom', 'selenium', 'puppeteer', 'curl', 'wget', 'python-', 'ahrefs', 'semrush'];
if ($ua === '') out(['ok' => true, 'stored' => 0, 'reason' => 'bot']);
foreach ($bots as $sig) if (str_contains($ua, $sig)) out(['ok' => true, 'stored' => 0, 'reason' => 'bot']);
if (!RateLimit::hit($pdo, 'webvitals', 120, 3600, RateLimit::trustedProxies())) {
    out(['ok' => true, 'stored' => 0, 'reason' => 'rate_limit']);
}

$b = body();
$path = mb_substr(trim((string)($b['path'] ?? '')), 0, 200);
if ($path === '' || !preg_match('#^/(?:[a-z0-9][a-z0-9/_-]{0,180}(?:\.html)?)?$#', $path)) fail('unknown_page', 404);
$device = in_array(($b['device'] ?? ''), ['mobile', 'desktop'], true) ? (string)$b['device'] : null;
$metrics = is_array($b['metrics'] ?? null) ? $b['metrics'] : [];
WebVitals::ensure($pdo);
$stored = 0;
foreach (WebVitals::METRICS as $m => $_) {
    if (!array_key_exists($m, $metrics)) continue;
    if (!is_numeric($metrics[$m])) continue;
    if (WebVitals::record($pdo, $path, $m, (float)$metrics[$m], $device)) $stored++;
}
out(['ok' => true, 'stored' => $stored]);
