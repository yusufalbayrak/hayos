<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Tek kullanimlik sihirli giris jetonlari: 10 dakika gecerli, kullanimda tukenir.
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_token (token_hash),
        KEY idx_admin_exp (admin_id, expires_at),
        CONSTRAINT fk_login_token_admin FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
