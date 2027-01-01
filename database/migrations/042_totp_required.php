<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Yeni hesaplar icin TOTP kurulum zorunlulugu bayragi.
    // Mevcut hesaplar 0 kalir (muaf); davet sirasinda 1 yazilir.
    $c = $pdo->query("SHOW COLUMNS FROM admins LIKE 'totp_required'")->fetch();
    if (!$c) {
        $pdo->exec('ALTER TABLE admins ADD COLUMN totp_required TINYINT NOT NULL DEFAULT 0 AFTER status');
    }
};
