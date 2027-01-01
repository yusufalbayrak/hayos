<?php
// 056: Kategorilere SEO alanlari eklendi (acilir duzenleme sayfasi verisi).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $cols = $pdo->query("SHOW COLUMNS FROM categories")->fetchAll(PDO::FETCH_COLUMN);
    foreach ([
        'descr' => "ADD COLUMN descr VARCHAR(255) NOT NULL DEFAULT '' AFTER name",
        'meta_title' => "ADD COLUMN meta_title VARCHAR(160) NOT NULL DEFAULT '' AFTER descr",
        'meta_description' => "ADD COLUMN meta_description VARCHAR(300) NOT NULL DEFAULT '' AFTER meta_title",
        'og_image' => "ADD COLUMN og_image VARCHAR(255) NOT NULL DEFAULT '' AFTER meta_description",
        'no_index' => "ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image",
    ] as $col => $ddl) {
        if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE categories $ddl");
    }
};