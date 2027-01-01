<?php
// 050: Sayfa amac kolonu (normal/home/posts/legal/checkout)
// Hafif: tek kolon, mevcut satirlar 'normal' kalir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    };
    $addColumn = static function (PDO $pdo, string $sql): void {
        try { $pdo->exec($sql); } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    };
    if (!$hasColumn($pdo, 'pages', 'purpose'))
        $addColumn($pdo, "ALTER TABLE pages ADD COLUMN purpose VARCHAR(24) NOT NULL DEFAULT 'normal' AFTER template");
};
