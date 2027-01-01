<?php
// 067: licenses — eklenti lisans kayitlari (anahtar sifreli saklanir).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS licenses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        plugin_slug VARCHAR(64) NOT NULL,
        license_key_enc LONGTEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'unlicensed',
        plan VARCHAR(40) NULL,
        expires_at DATE NULL,
        domain VARCHAR(190) NULL,
        last_error TEXT NULL,
        last_validated_at DATETIME NULL,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_licenses_slug (plugin_slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
