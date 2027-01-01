<?php
// 023: categories tablosu + posts.category_id (canonical runner'da yoktu;
// admin/db/migrations altindaki tek seferlik dosya otomatik kosmuyordu).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(64) NOT NULL,
        color VARCHAR(16) NOT NULL DEFAULT 'blue',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug)
    ) ENGINE=InnoDB");

    // posts.category_id (categories_list.php JOIN'ler; yoksa ucar).
    $columns = $pdo->query("SHOW COLUMNS FROM posts LIKE 'category_id'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN category_id INT UNSIGNED NULL DEFAULT NULL AFTER descr');
        $pdo->exec('ALTER TABLE posts ADD INDEX idx_category_id (category_id)');
    }
};
