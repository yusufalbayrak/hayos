<?php
declare(strict_types=1);

// Mevcut kurulumlari ileri tasir: cover_image kolonu + ceviri durum kolonu.
// Temiz kurulum schema.sql'den gelir; bu dosya yalnizca eski DB'leri yakalar.
return static function (PDO $pdo): void {
    $check = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $check->execute(['posts', 'cover_image']);
    if ((int)$check->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN cover_image VARCHAR(200) NULL AFTER cover_alt');
    }
    $check->execute(['post_translations', 'status']);
    if ((int)$check->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE post_translations ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'draft'");
    }
};
