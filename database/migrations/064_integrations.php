<?php
// 064: integrations — entegrasyon kayitlari (saglayici basina tek kayit,
// kimlik bilgileri IntegrationVault tarafindan sifreli saklanir). Idempotent.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS integrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(64) NOT NULL,
        name VARCHAR(120) NOT NULL DEFAULT '',
        category VARCHAR(40) NOT NULL DEFAULT '',
        credentials_enc LONGTEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'configured',
        last_error TEXT NULL,
        last_checked_at DATETIME NULL,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_integrations_provider (provider)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
