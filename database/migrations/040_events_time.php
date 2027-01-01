<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Etkinlik saati (takvim API'si icin gercek kolon). 014 kaldirildi;
    // taze kurulumlarda events uclari kirilmasin diye burada tutulur.
    $c = $pdo->query("SHOW COLUMNS FROM events LIKE 'ev_time'")->fetch();
    if (!$c) {
        $pdo->exec('ALTER TABLE events ADD COLUMN ev_time TIME NULL DEFAULT NULL AFTER ev_date');
    }
};
