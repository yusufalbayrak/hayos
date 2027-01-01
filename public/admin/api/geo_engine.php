<?php
// Uretim köprüsü: /admin/api/geo_engine.php isteğini front-controller'a iletir.
$_SERVER['REQUEST_URI'] = '/admin/api/geo_engine.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__, 2) . '/router.php';
