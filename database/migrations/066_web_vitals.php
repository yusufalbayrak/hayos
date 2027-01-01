<?php
// 066: web_vitals - gercek kullanici Core Web Vitals olcumleri (LCP/CLS/INP).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS web_vitals (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        path VARCHAR(200) NOT NULL,
        metric VARCHAR(8) NOT NULL,
        value DOUBLE NOT NULL,
        rating VARCHAR(8) NOT NULL DEFAULT 'good',
        device VARCHAR(8) NULL,
        viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_wv_metric_date (metric, viewed_at),
        INDEX idx_wv_path (path(120))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
