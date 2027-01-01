<?php
declare(strict_types=1);

// index.php ile ayni gelistirme girisi: derlenmis assetler public/ altindan
// yuklenir, oturum ve uygulama kodu kanonik public admin girisinde kalir.
define('HAYOS_ADMIN_ASSET_BASE', '/admin/assets/');
require dirname(__DIR__) . '/public/admin/login.php';
