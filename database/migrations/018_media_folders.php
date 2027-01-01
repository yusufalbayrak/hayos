<?php
// Migration: medya klasorleri. Tekrar calistirilabilir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS media_folders (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(60) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_folder_name (name)
    ) ENGINE=InnoDB');
    $c = $pdo->query("SHOW COLUMNS FROM media LIKE 'folder'")->fetch();
    if (!$c) {
        $pdo->exec("ALTER TABLE media ADD COLUMN folder VARCHAR(60) NOT NULL DEFAULT '' AFTER orig_name");
    }
};