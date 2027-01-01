<?php
// 069: satıcı ürün başvuruları (ZIP yükleme + moderasyon).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS store_submissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        seller_slug VARCHAR(64) NOT NULL,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(120) NOT NULL,
        version VARCHAR(40) NOT NULL,
        description TEXT NULL,
        author VARCHAR(120) NOT NULL DEFAULT '',
        type VARCHAR(8) NOT NULL DEFAULT 'paid',
        license_required TINYINT(1) NOT NULL DEFAULT 1,
        price_cents INT UNSIGNED NOT NULL DEFAULT 0,
        currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
        zip_file VARCHAR(190) NOT NULL,
        zip_sha256 CHAR(64) NOT NULL,
        zip_size INT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        review_note TEXT NULL,
        submitted_at DATETIME NULL,
        reviewed_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_submissions_slug (slug),
        KEY idx_submissions_seller (seller_slug, status),
        KEY idx_submissions_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
