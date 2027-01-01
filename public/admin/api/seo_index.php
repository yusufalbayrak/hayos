<?php
// Uretim köprüsü: /admin/api/seo_index.php isteğini front-controller'a iletir.
$_SERVER['REQUEST_URI'] = '/admin/api/seo_index.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__, 2) . '/router.php';
