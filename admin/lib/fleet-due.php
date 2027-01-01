<?php
// Fleet zamanlanmis planlarini vadesi gelenler icin calistirir (CLI).
// Cron: publish-due.php zaten bunu cagirir; ayrica ornek:
//   * * * * * /usr/bin/php /var/www/site/admin/lib/fleet-due.php
declare(strict_types=1);

if (!(php_sapi_name() === 'cli' || php_sapi_name() === 'phpdbg')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/FleetSchedules.php';
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
try {
    $res = FleetSchedules::runDue($pdo, $storage);
} catch (Throwable $e) {
    fwrite(STDERR, 'fleet-due: ' . $e->getMessage() . "\n");
    exit(1);
}
$sum = $res['summary'];
if ($res['ran'] > 0) {
    echo 'fleet-due: ' . $res['ran'] . ' plan calisti (basarili ' . $sum['success'] . ', atlanan ' . $sum['skipped'] . ', hata ' . $sum['failed'] . ")\n";
} else {
    echo "fleet-due: vade yok\n";
}
