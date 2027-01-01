<?php
// Canonical migration: tema paketleri + yayin (release) kayitlari.
// Lifecycle: themes.status installed -> validating -> ready -> building -> active
// Hata durumunda: validating/building -> failed. theme_releases her build icin bir satir tutar.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS themes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(100) NOT NULL,
        version VARCHAR(32) NOT NULL,
        author VARCHAR(100) NOT NULL DEFAULT \'\',
        description VARCHAR(255) NOT NULL DEFAULT \'\',
        manifest_json JSON NOT NULL,
        storage_path VARCHAR(255) NOT NULL,
        checksum CHAR(64) NOT NULL DEFAULT \'\',
        status ENUM(\'installed\',\'validating\',\'ready\',\'building\',\'active\',\'failed\',\'invalid\') NOT NULL DEFAULT \'installed\',
        error_code VARCHAR(64) NULL DEFAULT NULL,
        error_message VARCHAR(255) NOT NULL DEFAULT \'\',
        installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        activated_at TIMESTAMP NULL DEFAULT NULL,
        UNIQUE KEY uniq_slug_version (slug, version),
        INDEX idx_status (status)
    ) ENGINE=InnoDB');

    $pdo->exec('CREATE TABLE IF NOT EXISTS theme_releases (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        theme_id INT UNSIGNED NULL DEFAULT NULL,
        slug VARCHAR(64) NOT NULL,
        version VARCHAR(32) NOT NULL,
        release_name VARCHAR(64) NOT NULL UNIQUE,
        path VARCHAR(255) NOT NULL,
        checksum CHAR(64) NOT NULL DEFAULT \'\',
        status ENUM(\'validating\',\'ready\',\'building\',\'active\',\'failed\',\'archived\') NOT NULL DEFAULT \'validating\',
        error_code VARCHAR(64) NULL DEFAULT NULL,
        error_message VARCHAR(255) NOT NULL DEFAULT \'\',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        activated_at TIMESTAMP NULL DEFAULT NULL,
        INDEX idx_release_theme (slug, version),
        INDEX idx_release_status (status),
        CONSTRAINT fk_release_theme FOREIGN KEY (theme_id) REFERENCES themes (id) ON DELETE SET NULL
    ) ENGINE=InnoDB');

    // Aktif/onceki tema isaretleri (settings uzerinden).
    $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('previous_theme', '')");
    $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('active_theme', '')");

    // Gercek varsayilan tema dosyalari migration icinde uydurulmaz.
    // Installer/CLI ThemeProvisioner ile paketli temayi storage'a kurup yayinlar.
};
