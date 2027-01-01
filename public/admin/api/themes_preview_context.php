<?php
// Uretim köprüsü. Sunucu var olmayan .php yollarini front-controller'a
// yonlendirmediği için API uçları public/ altinda fiziksel olmalı.
// Bu dosya sadece isteği router'a verir; tum kimlik/oturum/Middleware
// isleyi router yapar.
$_SERVER['REQUEST_URI'] = '/admin/api/themes_preview_context.php' . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
require dirname(__DIR__, 2) . '/router.php';
