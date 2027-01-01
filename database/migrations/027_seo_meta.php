<?php
// 027: SEO meta alanları (posts + pages)
// Hafif: sadece 6 yeni kolon, 0 yeni tablo, 0 sorgu ek yük
declare(strict_types=1);

return static function (PDO $pdo): void {
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    };
    $addColumn = static function (PDO $pdo, string $sql): void {
        try { $pdo->exec($sql); } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    };
    // posts
    if (!$hasColumn($pdo, 'posts', 'meta_title'))
        $addColumn($pdo, 'ALTER TABLE posts ADD COLUMN meta_title VARCHAR(200) NULL DEFAULT NULL AFTER seo_score');
    if (!$hasColumn($pdo, 'posts', 'meta_description'))
        $addColumn($pdo, 'ALTER TABLE posts ADD COLUMN meta_description VARCHAR(200) NULL DEFAULT NULL AFTER meta_title');
    if (!$hasColumn($pdo, 'posts', 'og_image'))
        $addColumn($pdo, 'ALTER TABLE posts ADD COLUMN og_image VARCHAR(200) NULL DEFAULT NULL AFTER meta_description');
    if (!$hasColumn($pdo, 'posts', 'no_index'))
        $addColumn($pdo, 'ALTER TABLE posts ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image');
    // pages
    if (!$hasColumn($pdo, 'pages', 'meta_title'))
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN meta_title VARCHAR(200) NULL DEFAULT NULL');
    if (!$hasColumn($pdo, 'pages', 'meta_description'))
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN meta_description VARCHAR(200) NULL DEFAULT NULL AFTER meta_title');
    if (!$hasColumn($pdo, 'pages', 'og_image'))
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN og_image VARCHAR(200) NULL DEFAULT NULL AFTER meta_description');
    if (!$hasColumn($pdo, 'pages', 'no_index'))
        $addColumn($pdo, 'ALTER TABLE pages ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image');
};
