<?php
// Migration: menü sistemi (dosya cache'li)
// Hafif: 2 yeni tablo
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS menus (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(64) NOT NULL UNIQUE,
        location VARCHAR(32) NOT NULL,
        label VARCHAR(64) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_location (location)
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS menu_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        menu_id INT UNSIGNED NOT NULL,
        parent_id INT UNSIGNED NULL DEFAULT NULL,
        label VARCHAR(120) NOT NULL,
        url VARCHAR(500) NOT NULL,
        target VARCHAR(16) NOT NULL DEFAULT '_self',
        sort_order INT NOT NULL DEFAULT 0,
        icon VARCHAR(64) NULL DEFAULT NULL,
        object_type VARCHAR(16) NULL DEFAULT NULL,
        object_id INT UNSIGNED NULL DEFAULT NULL,
        CONSTRAINT fk_mi_menu FOREIGN KEY (menu_id) REFERENCES menus(id) ON DELETE CASCADE,
        CONSTRAINT fk_mi_parent FOREIGN KEY (parent_id) REFERENCES menu_items(id) ON DELETE CASCADE,
        INDEX idx_menu_sort (menu_id, sort_order)
    ) ENGINE=InnoDB");

    // Varsayılan menü (header)
    try {
        $check = $pdo->query("SELECT COUNT(*) FROM menus WHERE slug = 'header'")->fetchColumn();
        if ((int)$check === 0) {
            $pdo->exec("INSERT INTO menus (slug, location, label) VALUES ('header', 'primary', 'Main Menu')");
        }
    } catch (Throwable $e) {
        // Zaten var veya tablo yok
    }
};
