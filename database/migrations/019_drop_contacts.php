<?php
// 019: Kişiler (contacts) sahte CRM demo'su kaldırıldı; gerçek "Kişiler" verisi subscribers tablosundan gelir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('DROP TABLE IF EXISTS `contacts`');
};