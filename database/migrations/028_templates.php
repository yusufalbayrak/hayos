<?php
// Migration: içerik şablonları
// Hafif: 1 yeni tablo
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS content_templates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(16) NOT NULL,
        name VARCHAR(120) NOT NULL,
        body MEDIUMTEXT NOT NULL,
        created_by INT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_type (type)
    ) ENGINE=InnoDB");
};
