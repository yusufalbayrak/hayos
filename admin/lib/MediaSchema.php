<?php
declare(strict_types=1);

// Medya tablosu sema yardimcilari: eksik kolonlari guvenli sekilde ekler (self-heal).
// MySQL ADD COLUMN IF NOT EXISTS desteklemedigi icin information_schema kontrolu yapilir.
final class MediaSchema
{
    public static function ensureTags(\PDO $pdo): void
    {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM media LIKE 'tags'");
            if ($check && $check->fetch()) return;
            $pdo->exec("ALTER TABLE media ADD COLUMN tags TEXT NOT NULL DEFAULT ('')");
        } catch (\Throwable $e) {
            error_log('MediaSchema::ensureTags: ' . $e->getMessage());
        }
    }

    public static function ensureDescription(\PDO $pdo): void
    {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM media LIKE 'description'");
            if ($check && $check->fetch()) return;
            $pdo->exec('ALTER TABLE media ADD COLUMN description TEXT NOT NULL DEFAULT (\'\') AFTER caption');
        } catch (\Throwable $e) {
            error_log('MediaSchema::ensureDescription: ' . $e->getMessage());
        }
    }

    public static function ensureVariants(\PDO $pdo): void
    {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM media LIKE 'variants'");
            if ($check && $check->fetch()) return;
            $pdo->exec('ALTER TABLE media ADD COLUMN variants TEXT NULL DEFAULT NULL AFTER height');
        } catch (\Throwable $e) {
            error_log('MediaSchema::ensureVariants: ' . $e->getMessage());
        }
    }

    public static function ensureThemePath(\PDO $pdo): void
    {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM media LIKE 'theme_path'");
            if (!$check || !$check->fetch()) {
                $pdo->exec('ALTER TABLE media ADD COLUMN theme_path VARCHAR(255) NULL DEFAULT NULL AFTER folder');
            }
            $pdo->exec("UPDATE media SET theme_path = orig_name WHERE theme_path IS NULL AND folder <> '' AND orig_name LIKE '%/%'");
        } catch (\Throwable $e) {
            error_log('MediaSchema::ensureThemePath: ' . $e->getMessage());
        }
    }
}
