<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS post_revisions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        post_id INT UNSIGNED NOT NULL,
        title VARCHAR(200) NOT NULL DEFAULT \'\',
        body MEDIUMTEXT NOT NULL,
        ozet TEXT NOT NULL,
        faq JSON NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rev_post (post_id),
        CONSTRAINT fk_rev_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
        key_hash CHAR(64) PRIMARY KEY,
        window_start DATETIME NOT NULL,
        attempts INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB');
    // İletişim talebi durumları: yeni, görüşüldü, kazanıldı, kapandı
    $chk = $pdo->query("SHOW COLUMNS FROM mails LIKE 'status'")->fetch();
    if (!$chk) {
        $pdo->exec("ALTER TABLE mails ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'yeni' AFTER folder");
    }
    $chk = $pdo->query("SHOW COLUMNS FROM mails LIKE 'archived'")->fetch();
    if (!$chk) {
        $pdo->exec('ALTER TABLE mails ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0 AFTER status');
    }
    // Bülten izin geçmişi + çıkış tokeni (double opt-in)
    foreach (['consent_source' => "ADD COLUMN consent_source VARCHAR(64) NOT NULL DEFAULT ''",
              'consent_at' => 'ADD COLUMN consent_at DATETIME NULL DEFAULT NULL',
              'unsubscribe_token' => 'ADD COLUMN unsubscribe_token VARCHAR(64) NULL DEFAULT NULL'] as $col => $ddl) {
        $c = $pdo->query("SHOW COLUMNS FROM subscribers LIKE '$col'")->fetch();
        if (!$c) $pdo->exec("ALTER TABLE subscribers $ddl");
    }
    try { $pdo->exec('CREATE INDEX idx_sub_token ON subscribers (unsubscribe_token)'); } catch (Throwable $e) {}
    // Yönetici 2FA + kurtarma
    foreach (['totp_secret' => 'ADD COLUMN totp_secret VARCHAR(64) NULL DEFAULT NULL',
              'recovery_hash' => 'ADD COLUMN recovery_hash VARCHAR(255) NULL DEFAULT NULL'] as $col => $ddl) {
        $c = $pdo->query("SHOW COLUMNS FROM admins LIKE '$col'")->fetch();
        if (!$c) $pdo->exec("ALTER TABLE admins $ddl");
    }
    // Yazı etiketleri
    $pdo->exec('CREATE TABLE IF NOT EXISTS post_tags (
        post_id INT UNSIGNED NOT NULL,
        tag VARCHAR(64) NOT NULL,
        PRIMARY KEY (post_id, tag),
        CONSTRAINT fk_tag_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    // Çeviri onay akışı: draft -> reviewed -> published
    try {
        $pdo->exec("ALTER TABLE post_translations MODIFY status VARCHAR(16) NOT NULL DEFAULT 'draft'");
    } catch (Throwable $e) {
    }
};
