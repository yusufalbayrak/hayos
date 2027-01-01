<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Yazi sahipligi: yazar yalniz kendi satirlarini gorur/duzenler.
    // Mevcut sahipsiz satirlar en eski yoneticiye gecer (kayip yok).
    $c = $pdo->query("SHOW COLUMNS FROM posts LIKE 'owner_admin_id'")->fetch();
    if (!$c) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN owner_admin_id INT NULL DEFAULT NULL AFTER id');
        $pdo->exec('CREATE INDEX idx_posts_owner ON posts (owner_admin_id)');
    }
    $first = $pdo->query('SELECT id FROM admins ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($first) {
        $pdo->prepare('UPDATE posts SET owner_admin_id = ? WHERE owner_admin_id IS NULL')->execute([(int)$first]);
    }
};
