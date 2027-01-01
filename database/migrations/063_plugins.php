<?php
// 063: plugins — eklenti kaydi (manifest, durum, ayarlar). Idempotent.
// Yerel tek dosya eklentiler (storage/plugins/*.php) ayri ve eski yol olarak kalir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS plugins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(120) NOT NULL DEFAULT '',
        version VARCHAR(32) NOT NULL DEFAULT '',
        author VARCHAR(120) NOT NULL DEFAULT '',
        description TEXT NULL,
        manifest_json LONGTEXT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'disabled',
        error_message TEXT NULL,
        settings_json LONGTEXT NULL,
        installed_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_plugins_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
