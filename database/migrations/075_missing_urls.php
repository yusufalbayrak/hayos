<?php
// Kayip URL (404) izleme: 404 sayfasindan gelen bildirimler burada toplanir;
// panelden tek tikla yonlendirme/yoksayma yapilabilir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS missing_urls (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        path VARCHAR(190) NOT NULL,
        hits INT UNSIGNED NOT NULL DEFAULT 1,
        referrer_host VARCHAR(120) NULL DEFAULT NULL,
        status ENUM('open','ignored','redirected') NOT NULL DEFAULT 'open',
        first_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_missing_urls_path (path),
        KEY idx_missing_urls_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
