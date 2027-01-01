<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $check = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $check->execute(['posts', 'file']);
    if ((int)$check->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE posts ADD COLUMN file VARCHAR(180) NULL AFTER slug');
    }
};
