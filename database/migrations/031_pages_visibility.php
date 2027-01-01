<?php
// Migration: sayfalara menü görünürlüğü ekle.
// page (şablon), notlar (yazı listesi), bulten, kesif-gorusmesi, detay sayfaları menüde gizlenir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    // show_in_menu kolonu yoksa ekle
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute(['pages', 'show_in_menu']);
    if ((int)$stmt->fetchColumn() === 0) {
        try {
            $pdo->exec("ALTER TABLE pages ADD COLUMN show_in_menu TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order");
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    }

    // Menüde görünmemesi gereken sayfalar
    $hiddenSlugs = [
        'page',           // şablon dosyası
        'notlar',         // yazı listesi (posts modülüne ait)
        'bulten',         // CTA
        'kesif-gorusmesi', // CTA
        'kitap-detay',    // hiyerarşik alt sayfa
        'kurs-detay',     // hiyerarşik alt sayfa
    ];

    $in = implode(',', array_fill(0, count($hiddenSlugs), '?'));
    $update = $pdo->prepare("UPDATE pages SET show_in_menu = 0 WHERE slug IN ($in)");
    $update->execute($hiddenSlugs);
};
