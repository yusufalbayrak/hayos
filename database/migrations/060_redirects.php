<?php
// 060: redirects tablosu — slug değişikliğinde otomatik 301 kaydı.
// from_path normalize edilmiş (küçük harf, başta /, sonda / yok, .html yok)
// kaynak; to_path hedef yol veya https URL. Elle girilen kurallar
// settings.redirects_json'da kalır; RedirectService ikisini birleştirir
// (elle girilen aynı kaynağı ezer). Idempotent.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS redirects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            from_path VARCHAR(255) NOT NULL,
            to_path VARCHAR(255) NOT NULL,
            source VARCHAR(32) NOT NULL DEFAULT 'manual',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_redirects_from (from_path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
