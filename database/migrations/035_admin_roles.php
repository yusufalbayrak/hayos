<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // admins: rol + durum. Mevcut satirlar admin/active olur (veri korunur).
    foreach (['role' => "ADD COLUMN role ENUM('admin','editor','author') NOT NULL DEFAULT 'admin'",
              'status' => "ADD COLUMN status ENUM('active','disabled') NOT NULL DEFAULT 'active'"] as $col => $ddl) {
        $c = $pdo->query("SHOW COLUMNS FROM admins LIKE '$col'")->fetch();
        if (!$c) $pdo->exec("ALTER TABLE admins $ddl");
    }
    // Parola sifirlama jetonlari: tek kullanimlik, 1 saatlik.
    $pdo->exec('CREATE TABLE IF NOT EXISTS password_resets (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_token (token_hash),
        KEY idx_admin_exp (admin_id, expires_at),
        CONSTRAINT fk_reset_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
