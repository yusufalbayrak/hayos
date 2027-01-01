<?php
declare(strict_types=1);

// Gelistirmede PHP sunucusu proje kokunden acilirsa /admin/index.php yine
// kanonik public admin uygulamasini kullanir. Production web kokunde bu dosya
// erisilebilir degildir; yalnizca public/ yayinlanir.
define('HAYOS_ADMIN_ASSET_BASE', '/admin/assets/');
require dirname(__DIR__) . '/public/admin/index.php';
