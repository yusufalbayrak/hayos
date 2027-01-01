<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Sayfa duzenleyici paritesi: yazi editorundeki "Kisa aciklama" alani.
    // Idempotent: kolon varsa atlanir.
    try {
        $has = $pdo->query("SHOW COLUMNS FROM pages LIKE 'short'")->fetch();
    } catch (Throwable $e) {
        return;
    }
    if ($has) return;
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN short VARCHAR(120) NOT NULL DEFAULT '' AFTER title");
    } catch (Throwable $e) {
        // Kolon baska islemde acildi; yok say.
    }
};
