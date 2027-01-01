<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Sayfa duzenleyici paritesi (yazi editoru seviyesi): ozet sekmesi,
    // SSS karti, SEO puani, planli yayin tarihi. Idempotent: kolon varsa atlanir.
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM pages') as $r) $cols[(string)$r['Field']] = true;
    } catch (Throwable $e) {
        return;
    }
    $ddl = [
        'ozet' => 'ALTER TABLE pages ADD COLUMN ozet MEDIUMTEXT NULL DEFAULT NULL AFTER descr',
        'faq' => 'ALTER TABLE pages ADD COLUMN faq MEDIUMTEXT NULL DEFAULT NULL AFTER ozet',
        'seo_score' => 'ALTER TABLE pages ADD COLUMN seo_score TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER faq',
        'scheduled_at' => 'ALTER TABLE pages ADD COLUMN scheduled_at DATETIME NULL DEFAULT NULL AFTER status',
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
