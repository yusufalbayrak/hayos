<?php
// Uretim köprüsü: /admin/api/ai_referrals.php isteğini front-controller'a iletir.
$_SERVER['REQUEST_URI'] = '/admin/api/ai_referrals.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__, 2) . '/router.php';
