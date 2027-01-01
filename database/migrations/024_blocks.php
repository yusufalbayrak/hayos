<?php
// Migration: blok tabanlı tema desteği (Faz 1) + saf HTML/PHP motoru (Faz 2).
// `themes` tablosuna `engine` alanı eklenir; blok düzenleme geçmişi için `theme_blocks` tablosu oluşturulur.
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Idempotent kolon ekleme: MySQL 'ADD COLUMN IF NOT EXISTS' desteklemez
    // (MariaDB'ye ozgu). information_schema ile guard'la; migration tarayicidan
    // tekrar tekrar calisabildigi icin idempotency sart.
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    // blocks_json sütunu ekle (manifest_json sonrası)
    if (!$hasColumn($pdo, 'themes', 'blocks_json')) {
        $pdo->exec('ALTER TABLE themes ADD COLUMN blocks_json JSON NULL AFTER manifest_json');
    }
    // Şablon motoru: mustache | raw | php (varsayılan mustache)
    if (!$hasColumn($pdo, 'themes', 'engine')) {
        $pdo->exec("ALTER TABLE themes ADD COLUMN engine ENUM('mustache','raw','php') NOT NULL DEFAULT 'mustache' AFTER blocks_json");
    }

    // Blok düzenleme geçmişi
    $pdo->exec('CREATE TABLE IF NOT EXISTS theme_blocks (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        theme_id INT UNSIGNED NOT NULL,
        role VARCHAR(32) NOT NULL,
        content LONGTEXT NOT NULL,
        checksum CHAR(64) NOT NULL DEFAULT "",
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_theme_block (theme_id, role),
        KEY idx_block_role (role),
        CONSTRAINT fk_block_theme FOREIGN KEY (theme_id) REFERENCES themes (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
