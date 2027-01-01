<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS trash (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(16) NOT NULL,
        ref_id INT UNSIGNED NOT NULL DEFAULT 0,
        title VARCHAR(200) NOT NULL DEFAULT \'\',
        payload MEDIUMTEXT NOT NULL,
        deleted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_trash_kind (kind)
    ) ENGINE=InnoDB');
};
