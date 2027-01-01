<?php
declare(strict_types=1);

// GEO profil baglanti testi sonucu: last_test + last_test_at (idempotent).
return static function (PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM geo_providers LIKE 'last_test'")->fetch()) {
        $pdo->exec("ALTER TABLE geo_providers ADD COLUMN last_test VARCHAR(200) NOT NULL DEFAULT '' AFTER last_result, ADD COLUMN last_test_at DATETIME NULL AFTER last_test");
    }
};
