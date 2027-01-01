<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Tema kaynak yolu: kutuphanedeki kopya hangi tema dosyasindan geldiyse
    // burada sabitlenir. Baslik (orig_name) degisse bile tema listesiyle
    // eslesme bozulmaz; ayni gorsel iki kez gorunmez.
    // Idempotent: kolon varsa atlanir; mevcut kayitlar geriye doldurulur.
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM media') as $r) $cols[(string)$r['Field']] = true;
    } catch (Throwable $e) {
        return;
    }
    if (!isset($cols['theme_path'])) {
        try {
            $pdo->exec('ALTER TABLE media ADD COLUMN theme_path VARCHAR(255) NULL DEFAULT NULL AFTER folder');
        } catch (Throwable $e) {
            // Kolon baska islemde acildi; yok say.
        }
    }
    try {
        $pdo->exec("UPDATE media SET theme_path = orig_name WHERE theme_path IS NULL AND folder <> '' AND orig_name LIKE '%/%'");
    } catch (Throwable $e) {
        // Tablo yoksa sessiz gec.
    }
};
