<?php
// 070: satıcı hakedişleri (payout talepleri) + siparişlerde payout_id.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS seller_payouts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        payout_no VARCHAR(32) NOT NULL,
        seller_slug VARCHAR(64) NOT NULL,
        currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
        gross_cents INT UNSIGNED NOT NULL DEFAULT 0,
        commission_cents INT UNSIGNED NOT NULL DEFAULT 0,
        amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
        order_count INT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(12) NOT NULL DEFAULT 'requested',
        payout_ref VARCHAR(120) NOT NULL DEFAULT '',
        admin_note TEXT NULL,
        requested_at DATETIME NULL,
        processed_at DATETIME NULL,
        created_at DATETIME NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_payouts_no (payout_no),
        KEY idx_payouts_seller (seller_slug, status),
        KEY idx_payouts_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $cols = $pdo->query("SHOW COLUMNS FROM store_orders LIKE 'payout_id'")->fetchAll(PDO::FETCH_ASSOC);
    if ($cols === []) {
        $pdo->exec('ALTER TABLE store_orders ADD COLUMN payout_id INT NULL DEFAULT NULL, ADD KEY idx_orders_payout (payout_id)');
    }
};
