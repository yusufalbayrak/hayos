<?php
// 071: Fleet (çok site konsolu) — bağlı siteler ve şifreli Fleet anahtarları.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS fleet_sites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        url VARCHAR(190) NOT NULL,
        panel_url VARCHAR(255) NULL,
        key_enc LONGTEXT NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        last_seen_at DATETIME NULL,
        last_error TEXT NULL,
        meta_json MEDIUMTEXT NULL,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_fleet_url (url),
        KEY idx_fleet_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
