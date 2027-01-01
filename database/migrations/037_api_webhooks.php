<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // API anahtarlari: ham deger saklanmaz, sha256'si tutulur.
    $pdo->exec('CREATE TABLE IF NOT EXISTS api_keys (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        name VARCHAR(80) NOT NULL DEFAULT "",
        key_hash CHAR(64) NOT NULL,
        prefix VARCHAR(16) NOT NULL DEFAULT "",
        scope VARCHAR(16) NOT NULL DEFAULT "read",
        last_used_at DATETIME NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_key (key_hash),
        KEY idx_admin (admin_id),
        CONSTRAINT fk_key_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    // Giden webhooklar: olay -> URL (HMAC imzali).
    $pdo->exec('CREATE TABLE IF NOT EXISTS webhooks (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event VARCHAR(32) NOT NULL,
        url VARCHAR(500) NOT NULL DEFAULT "",
        secret VARCHAR(64) NOT NULL DEFAULT "",
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_event (event)
    ) ENGINE=InnoDB');
};
