<?php
declare(strict_types=1);

// GEO coklu AI saglayici profilleri: her motor (ChatGPT/Gemini/Perplexity/…)
// icin ayri OpenAI uyumlu uc nokta. API anahtari IntegrationVault sifrelemesi
// (storage/.vault-key) ile saklanir.
return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS geo_providers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        engine VARCHAR(24) NOT NULL DEFAULT 'other',
        base_url VARCHAR(255) NOT NULL,
        model VARCHAR(80) NOT NULL,
        api_key_enc TEXT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        last_run DATETIME NULL,
        last_result VARCHAR(500) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_geo_provider_engine (engine)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
