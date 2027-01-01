<?php
// 059: locations (sube) tablosu — şubeler birinci sınıf varlık.
// Her satır bir şube: ad, yapılandırılmış adres, koordinat, telefon,
// çalışma saatleri. SchemaService bu satırları LocalBusiness düğümlerine
// (parentOrganization/department) çevirir. Idempotent: tablo varsa dokunulmaz.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS locations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            slug VARCHAR(120) NOT NULL DEFAULT '',
            street VARCHAR(200) NOT NULL DEFAULT '',
            locality VARCHAR(120) NOT NULL DEFAULT '',
            region VARCHAR(120) NOT NULL DEFAULT '',
            postal_code VARCHAR(20) NOT NULL DEFAULT '',
            country VARCHAR(2) NOT NULL DEFAULT '',
            lat VARCHAR(20) NOT NULL DEFAULT '',
            lng VARCHAR(20) NOT NULL DEFAULT '',
            phone VARCHAR(40) NOT NULL DEFAULT '',
            email VARCHAR(160) NOT NULL DEFAULT '',
            opening_hours VARCHAR(255) NOT NULL DEFAULT '',
            is_primary TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_locations_active (active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
