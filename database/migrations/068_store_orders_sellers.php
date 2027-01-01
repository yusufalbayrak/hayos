<?php
// 068: satıcı hesapları + mağaza siparişleri (ödeme, lisans üretimi).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sellers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(190) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'active',
        commission_rate DECIMAL(5,2) NOT NULL DEFAULT 20.00,
        payout_note TEXT NULL,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_sellers_slug (slug),
        UNIQUE KEY uq_sellers_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS store_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_no VARCHAR(32) NOT NULL,
        plugin_slug VARCHAR(64) NOT NULL,
        plugin_name VARCHAR(120) NOT NULL DEFAULT '',
        seller_slug VARCHAR(64) NULL,
        buyer_email VARCHAR(190) NOT NULL,
        buyer_name VARCHAR(120) NOT NULL DEFAULT '',
        amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
        currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
        provider VARCHAR(20) NOT NULL DEFAULT 'manual',
        provider_ref VARCHAR(160) NOT NULL DEFAULT '',
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        license_key_enc LONGTEXT NULL,
        license_plan VARCHAR(40) NULL,
        license_expires_at DATE NULL,
        created_at DATETIME NULL,
        paid_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_orders_no (order_no),
        KEY idx_orders_seller (seller_slug, status),
        KEY idx_orders_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
