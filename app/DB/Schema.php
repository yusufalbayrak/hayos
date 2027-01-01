<?php
declare(strict_types=1);

namespace MiniCms\DB;

// pages tablosunun eski kurulumlarda kolon içermemesi durumunda
// her kayıt/güncelleme işleminden önce tüm kolonların varlığı garanti edilir.
// Her kolon için INFORMATION_SCHEMA kontrolü + ALTER TABLE; mevcut kolon atlanır.
final class Schema
{
    private static bool $pagesEnsured = false;

    public static function ensurePages(\PDO $pdo): void
    {
        if (self::$pagesEnsured) return;

        $has = static function (string $col) use ($pdo): bool {
            $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'pages\' AND COLUMN_NAME = ?');
            $s->execute([$col]);
            return (int)$s->fetchColumn() > 0;
        };
        $add = static function (string $sql) use ($pdo): void {
            try { $pdo->exec($sql); } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
            }
        };

        if (!$has('short'))               $add("ALTER TABLE pages ADD COLUMN short VARCHAR(120) NOT NULL DEFAULT '' AFTER title");
        if (!$has('hero_title'))          $add("ALTER TABLE pages ADD COLUMN hero_title VARCHAR(200) NOT NULL DEFAULT '' AFTER short");
        if (!$has('hero_subtitle'))       $add("ALTER TABLE pages ADD COLUMN hero_subtitle VARCHAR(300) NOT NULL DEFAULT '' AFTER hero_title");
        if (!$has('blocks'))              $add("ALTER TABLE pages ADD COLUMN blocks MEDIUMTEXT NULL DEFAULT NULL AFTER body");
        if (!$has('category'))            $add("ALTER TABLE pages ADD COLUMN category VARCHAR(64) NOT NULL DEFAULT '' AFTER short");
        if (!$has('category_id'))         $add("ALTER TABLE pages ADD COLUMN category_id INT UNSIGNED NULL DEFAULT NULL AFTER category");
        if (!$has('template'))            $add("ALTER TABLE pages ADD COLUMN template VARCHAR(16) NULL DEFAULT NULL AFTER status");
        if (!$has('cover_image'))         $add("ALTER TABLE pages ADD COLUMN cover_image VARCHAR(200) NULL DEFAULT NULL AFTER template");
        if (!$has('cover_alt'))           $add("ALTER TABLE pages ADD COLUMN cover_alt VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_image");
        if (!$has('descr'))               $add("ALTER TABLE pages ADD COLUMN descr VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_alt");
        if (!$has('ozet'))                $add("ALTER TABLE pages ADD COLUMN ozet MEDIUMTEXT NULL DEFAULT NULL AFTER descr");
        if (!$has('faq'))                 $add("ALTER TABLE pages ADD COLUMN faq MEDIUMTEXT NULL DEFAULT NULL AFTER ozet");
        if (!$has('seo_score'))           $add("ALTER TABLE pages ADD COLUMN seo_score TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER faq");
        if (!$has('scheduled_at'))        $add("ALTER TABLE pages ADD COLUMN scheduled_at DATETIME NULL DEFAULT NULL AFTER status");
        if (!$has('meta_title'))          $add("ALTER TABLE pages ADD COLUMN meta_title VARCHAR(200) NULL DEFAULT NULL AFTER seo_score");
        if (!$has('meta_description'))    $add("ALTER TABLE pages ADD COLUMN meta_description VARCHAR(200) NULL DEFAULT NULL AFTER meta_title");
        if (!$has('og_image'))            $add("ALTER TABLE pages ADD COLUMN og_image VARCHAR(200) NULL DEFAULT NULL AFTER meta_description");
        if (!$has('no_index'))            $add("ALTER TABLE pages ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image");
        if (!$has('parent_id'))           $add("ALTER TABLE pages ADD COLUMN parent_id INT UNSIGNED NULL DEFAULT NULL AFTER descr");
        if (!$has('sort_order'))          $add("ALTER TABLE pages ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER parent_id");
        if (!$has('purpose'))             $add("ALTER TABLE pages ADD COLUMN purpose VARCHAR(24) NOT NULL DEFAULT 'normal' AFTER template");
        if (!$has('path'))                $add("ALTER TABLE pages ADD COLUMN path VARCHAR(255) NULL DEFAULT NULL AFTER slug");
        if (!$has('cta_show'))            $add("ALTER TABLE pages ADD COLUMN cta_show TINYINT(1) NOT NULL DEFAULT 1 AFTER no_index");
        if (!$has('cta_title'))           $add("ALTER TABLE pages ADD COLUMN cta_title VARCHAR(200) NOT NULL DEFAULT '' AFTER cta_show");
        if (!$has('cta_text'))            $add("ALTER TABLE pages ADD COLUMN cta_text VARCHAR(300) NOT NULL DEFAULT '' AFTER cta_title");
        if (!$has('cta_button'))          $add("ALTER TABLE pages ADD COLUMN cta_button VARCHAR(80) NOT NULL DEFAULT '' AFTER cta_text");
        if (!$has('cta_link'))            $add("ALTER TABLE pages ADD COLUMN cta_link VARCHAR(255) NOT NULL DEFAULT '' AFTER cta_button");

        // Bayrak en sonda set edilir: ortada bir DDL hatasi olursa
        // bir sonraki cagri kaldigi yerden devam edebilsin.
        self::$pagesEnsured = true;
    }
}
