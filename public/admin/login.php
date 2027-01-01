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
require_once $__appRoot . '/admin/lib/config-loader.php';
require_once __DIR__ . '/asset-manifest.php';

if (!panel_config()) {
    // Kurulum yokken ham hata sayfasi gosterme: dogrudan kurulum sihirbazina git.
    header('Location: /admin/install.php', true, 302);
    exit;
}

require $__appRoot . '/app/bootstrap.php';
use MiniCms\Http\Middleware;
$now = time();
$authed = isset($_SESSION['admin_id']) && !Middleware::sessionExpired($now);
if ($authed) {
    header('Location: index.php');
    exit;
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none';">
<title>Giriş - HayOS</title>
<?= admin_asset_tags('src/login.tsx') ?>
</head>
<body>
<div id="hayos-login"></div>
<noscript>
  <!-- Giriş formu React icinde uretilir; JS kapali/yuklenemedigi durumda
  kullaniciya goruslu yol gosterilir. Eski surumdeki server-tarafi POST
  formu kaldirildigi icin bu mesaj ZORUNLUDUR: aksi halde sayfa sessizce
  bos kalir ve kimse neden giris yapamadigini anlamaz. -->
  <div style="max-width:32rem;margin:4rem auto;padding:1.5rem;font:16px/1.5 system-ui,sans-serif;border:1px solid #ccc;border-radius:8px">
    <h1 style="margin:0 0 .5rem;font-size:1.25rem">Giriş yapılamıyor</h1>
    <p style="margin:0">Bu sayfa giriş formunu çalıştırmak için JavaScript kullanır. Lütfen tarayıcınızda JavaScript'i etkinleştirin veya <a href="/admin/">paneli</a> tekrar açın.</p>
  </div>
</noscript>
</body>
</html>
