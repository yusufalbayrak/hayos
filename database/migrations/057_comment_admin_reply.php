<?php
// 057: Yorumlara yonetici-yaniti ayraci + yorum modu ayari (feature_comments).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $cols = $pdo->query("SHOW COLUMNS FROM comments")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('admin_reply', $cols, true)) {
        $pdo->exec("ALTER TABLE comments ADD COLUMN admin_reply TINYINT(1) NOT NULL DEFAULT 0 AFTER parent_id");
    }
    $has = $pdo->query("SELECT COUNT(*) FROM settings WHERE k = 'feature_comments'")->fetchColumn();
    if ((int)$has === 0) {
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['feature_comments', '1']);
    }
};