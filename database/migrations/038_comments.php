<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Ziyaretci yorumlari: varsayilan beklemede, moderasyonla yayinlanir.
    $pdo->exec('CREATE TABLE IF NOT EXISTS comments (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        post_id INT UNSIGNED NOT NULL,
        author_name VARCHAR(80) NOT NULL DEFAULT "",
        author_email VARCHAR(160) NOT NULL DEFAULT "",
        body TEXT NOT NULL,
        status ENUM("bekliyor","onayli","spam") NOT NULL DEFAULT "bekliyor",
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_post_status (post_id, status),
        CONSTRAINT fk_comment_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
