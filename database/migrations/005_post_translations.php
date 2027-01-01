<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS post_translations (
        post_id INT UNSIGNED NOT NULL,
        lang VARCHAR(8) NOT NULL DEFAULT \'en\',
        title VARCHAR(200) NOT NULL DEFAULT \'\',
        descr VARCHAR(200) NOT NULL DEFAULT \'\',
        ozet TEXT NOT NULL,
        body MEDIUMTEXT NOT NULL,
        faq JSON NULL,
        cover_alt VARCHAR(200) NOT NULL DEFAULT \'\',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (post_id, lang),
        CONSTRAINT fk_tr_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
};
