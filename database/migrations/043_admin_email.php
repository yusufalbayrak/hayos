<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Yonetici e-postasi: davet/bildirim/sifirlama icin. Bos birakilabilir;
    // doluysa benzersiz olmalidir (NULL'lar cakismaz).
    $c = $pdo->query("SHOW COLUMNS FROM admins LIKE 'email'")->fetch();
    if (!$c) {
        $pdo->exec('ALTER TABLE admins ADD COLUMN email VARCHAR(160) NULL DEFAULT NULL AFTER username');
        $pdo->exec('CREATE UNIQUE INDEX idx_admins_email ON admins (email)');
    }
};
