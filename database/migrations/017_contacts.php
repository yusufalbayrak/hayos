<?php
// Migration: kisiler (contacts) uygulamasi. Tekrar calistirilabilir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS contacts (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(190) NOT NULL DEFAULT \'\',
        phone VARCHAR(40) NOT NULL DEFAULT \'\',
        company VARCHAR(120) NOT NULL DEFAULT \'\',
        department VARCHAR(64) NOT NULL DEFAULT \'\',
        address VARCHAR(255) NOT NULL DEFAULT \'\',
        notes MEDIUMTEXT NOT NULL,
        starred TINYINT(1) NOT NULL DEFAULT 0,
        freq INT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB');
};