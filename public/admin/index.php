<?php
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$__appRoot = dirname(__DIR__, 2);
$__rootFile = dirname(__DIR__) . '/app_root.txt';
if (is_file($__rootFile)) {
    // Panel ayri docroot'tan calisirken uygulama koku app_root.txt ile verilir.
    $__cand = trim((string)@file_get_contents($__rootFile));
    if ($__cand !== '') {
        if ($__cand[0] !== '/') $__cand = dirname(__DIR__) . '/' . $__cand;
        if (is_dir($__cand)) $__appRoot = rtrim($__cand, '/');
    }
}
require_once $__appRoot . '/app/autoload.php';
require_once __DIR__ . '/asset-manifest.php';

use MiniCms\Http\Middleware;

Middleware::boot();
$now = time();
$authed = isset($_SESSION['admin_id']) && !Middleware::sessionExpired($now);
if (!$authed) {
    header('Location: login.php');
    exit;
}

// Panel ve site ayri alan adlarindan servis edilebilir; onizleme ve "Siteyi gor"
// baglantilari icin sitenin gercek kokenini HTML'e tasiyoruz.
$__siteOrigin = \MiniCms\Security\ThemePolicy::siteOrigin();
$__imgSrc = "'self' data: https:" . ($__siteOrigin !== '' ? ' ' . $__siteOrigin : '');
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta name="hayos-site-url" content="<?= htmlspecialchars($__siteOrigin, ENT_QUOTES) ?>">
<meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src <?= htmlspecialchars($__imgSrc, ENT_QUOTES) ?>; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'self';">
<title>HayOS Yönetim</title>
<?= admin_asset_tags('src/main.tsx') ?>
</head>
<body>
<div id="hayos-app"></div>
</body>
</html>
