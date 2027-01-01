<?php
// Migration: tema dosya editoru geri-alma (snapshot) kayitlari. Tekrar calistirilabilir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS theme_edits (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        theme_id INT UNSIGNED NOT NULL,
        path VARCHAR(255) NOT NULL,
        content_before MEDIUMTEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_theme_path (theme_id, path)
    ) ENGINE=InnoDB');
};