<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Yorumlar icin yanit (reply) destegi: parent_id ile 2 seviyeli ic ice
    // yorumlar. Idempotent: kolon varsa atlanir.
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM comments') as $r) $cols[(string)$r['Field']] = true;
    } catch (Throwable $e) {
        return;
    }
    if (isset($cols['parent_id'])) return;
    try {
        $pdo->exec('ALTER TABLE comments ADD COLUMN parent_id INT UNSIGNED NULL DEFAULT NULL AFTER post_id, ADD INDEX idx_parent (parent_id)');
    } catch (Throwable $e) {
        // Baska islemde acildi; yok say.
    }
};