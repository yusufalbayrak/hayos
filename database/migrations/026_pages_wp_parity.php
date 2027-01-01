<?php
// Migration: sayfa WP paritesi (Faz A) - kapak, aciklama, hiyerarsi, sira + sayfa revizyonlari.
// - pages.cover_image/cover_alt: one cikan gorsel (medya kutuphanesinden).
// - pages.descr: meta aciklama (bossa govdeden/metadan turetilir).
// - pages.parent_id: ust sayfa (hiyerarsik URL); pages.sort_order: manuel sira.
// - page_revisions: sayfa icerik surumleri (otomatik kayit + geri yukleme).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $addColumn = static function (PDO $pdo, string $sql): void {
        // Yarış koruması: eşzamanlı iki koşu da eksik görüp ALTER deneyebilir;
        // ikincinin "Duplicate column" (1060) hatası zararsızdır, yutulur.
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    };

    if (!$hasColumn($pdo, 'pages', 'cover_image')) {
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN cover_image VARCHAR(200) NULL DEFAULT NULL AFTER template');
    }
    if (!$hasColumn($pdo, 'pages', 'cover_alt')) {
        $addColumn($pdo, "ALTER TABLE pages ADD COLUMN cover_alt VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_image");
    }
    if (!$hasColumn($pdo, 'pages', 'descr')) {
        $addColumn($pdo, "ALTER TABLE pages ADD COLUMN descr VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_alt");
    }
    if (!$hasColumn($pdo, 'pages', 'parent_id')) {
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN parent_id INT UNSIGNED NULL DEFAULT NULL AFTER descr');
    }
    if (!$hasColumn($pdo, 'pages', 'sort_order')) {
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER parent_id');
    }

    $pdo->exec('CREATE TABLE IF NOT EXISTS page_revisions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        page_id INT UNSIGNED NOT NULL,
        title VARCHAR(200) NOT NULL,
        body MEDIUMTEXT NOT NULL,
        template VARCHAR(16) NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_page_rev (page_id)
    ) ENGINE=InnoDB');
};
