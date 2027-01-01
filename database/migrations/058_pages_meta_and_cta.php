<?php
// 058: pages meta/cta/path/blocks kolonlari (Schema::ensurePages ile ayni set).
// Eski kurulumlarda bu kolonlar yalnizca runtime Schema ile ekleniyordu;
// yayin akisi (ThemePublisher) DDL calistirmiyordu -> INSERT/SELECT patlardi.
// Idempotent: mevcut kolonlar dokunulmaz.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $has = static function (PDO $pdo, string $column): bool {
        $s = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'pages\' AND COLUMN_NAME = ?'
        );
        $s->execute([$column]);
        return (int)$s->fetchColumn() > 0;
    };
    $add = static function (PDO $pdo, string $sql): void {
        try { $pdo->exec($sql); } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    };

    if (!$has($pdo, 'hero_title')) $add($pdo, "ALTER TABLE pages ADD COLUMN hero_title VARCHAR(200) NOT NULL DEFAULT '' AFTER short");
    if (!$has($pdo, 'hero_subtitle')) $add($pdo, "ALTER TABLE pages ADD COLUMN hero_subtitle VARCHAR(300) NOT NULL DEFAULT '' AFTER hero_title");
    if (!$has($pdo, 'blocks')) $add($pdo, "ALTER TABLE pages ADD COLUMN blocks MEDIUMTEXT NULL DEFAULT NULL AFTER body");
    if (!$has($pdo, 'path')) $add($pdo, "ALTER TABLE pages ADD COLUMN path VARCHAR(255) NULL DEFAULT NULL AFTER slug");
    if (!$has($pdo, 'cta_show')) $add($pdo, "ALTER TABLE pages ADD COLUMN cta_show TINYINT(1) NOT NULL DEFAULT 1 AFTER no_index");
    if (!$has($pdo, 'cta_title')) $add($pdo, "ALTER TABLE pages ADD COLUMN cta_title VARCHAR(200) NOT NULL DEFAULT '' AFTER cta_show");
    if (!$has($pdo, 'cta_text')) $add($pdo, "ALTER TABLE pages ADD COLUMN cta_text VARCHAR(300) NOT NULL DEFAULT '' AFTER cta_title");
    if (!$has($pdo, 'cta_button')) $add($pdo, "ALTER TABLE pages ADD COLUMN cta_button VARCHAR(80) NOT NULL DEFAULT '' AFTER cta_text");
    if (!$has($pdo, 'cta_link')) $add($pdo, "ALTER TABLE pages ADD COLUMN cta_link VARCHAR(255) NOT NULL DEFAULT '' AFTER cta_button");
};