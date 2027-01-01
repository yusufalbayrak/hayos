<?php
// Migration: tüm sayfaları panelde görünür yap.
// Kullanıcı listesi: hizmetler, uygulamalar, kurslar, e-kitaplar, notlar, girisimler,
// hakkinda, kesif-gorusmesi, kvkk, gizlilik-politikasi, mesafeli-sozlesme,
// sartlar-kosullar, bulten, kitap-detay, kurs-detay
declare(strict_types=1);

return static function (PDO $pdo): void {
    // show_in_menu kolonu varsa tüm satırları görünür yap
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute(['pages', 'show_in_menu']);
    if ((int)$stmt->fetchColumn() > 0) {
        $pdo->exec("UPDATE pages SET show_in_menu = 1");
    }
};
