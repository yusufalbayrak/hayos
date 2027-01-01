<?php
// Kategori aciklamasi (descr) arsiv sayfasinin gorunur giris metni olarak da
// kullanilabiliyor; varchar(255) uzun aciklamalari kesiyordu -> TEXT.
declare(strict_types=1);

return static function (PDO $pdo): void {
    try {
        $col = $pdo->query("SHOW COLUMNS FROM categories LIKE 'descr'")->fetch(PDO::FETCH_ASSOC);
        if (is_array($col) && stripos((string)($col['Type'] ?? ''), 'text') === false) {
            $pdo->exec('ALTER TABLE categories MODIFY COLUMN descr TEXT NOT NULL');
        }
    } catch (Throwable $e) {
        error_log('categories descr text: ' . $e->getMessage());
    }
};
