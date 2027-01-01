<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Sayfa duzenleyici paritesi: yazi editorundeki Kategori alani.
    // category (ad) dogru kaynaktir; category_id secimden gelir.
    // Idempotent: kolon varsa atlanir.
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM pages') as $r) $cols[(string)$r['Field']] = true;
    } catch (Throwable $e) {
        return;
    }
    $ddl = [
        'category' => "ALTER TABLE pages ADD COLUMN category VARCHAR(64) NOT NULL DEFAULT '' AFTER short",
        'category_id' => 'ALTER TABLE pages ADD COLUMN category_id INT UNSIGNED NULL DEFAULT NULL AFTER category',
    ];
    foreach ($ddl as $col => $sql) {
        if (isset($cols[$col])) continue;
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // Kolon baska islemde acildi; yok say.
        }
    }
};
