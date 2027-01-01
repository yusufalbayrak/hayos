<?php
// Front-controller koprusu: LiteSpeed fiziksel olmayan .php yolunu router'a
// ulastirmadigi icin /admin/api/site_publish.php bu dosyadan router'a girer.
declare(strict_types=1);
$_SERVER['REQUEST_URI'] = '/admin/api/site_publish.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__, 2) . '/router.php';
