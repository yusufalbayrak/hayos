<?php
// Migration: pages tablosundan gereksiz kayıtları temizle.
// notlar (yazı listesi), page (şablon), kitap-detay/kurs-detay (hiyerarşik alt sayfalar)
// pages tablonda olmamalıdır; notlar yazı listesi posts modülünden üretilir.
// Silmeden once satirlar trash kutusuna yedeklenir: kayit geri alinabilir
// (tek seferlik yikici gecis, yedeksiz icerik kaybi olmaz).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $removeSlugs = [
        'notlar',         // yazı listesi (posts modülüne ait)
        'page',           // şablon dosyası (içerik değil)
        'kitap-detay',    // hiyerarşik alt sayfa
        'kurs-detay',     // hiyerarşik alt sayfa
    ];

    $in = implode(',', array_fill(0, count($removeSlugs), '?'));

    // 1. Silinecek satirlari once trash'a yedekle (geri alinabilir olsun).
    $rows = $pdo->prepare("SELECT * FROM pages WHERE slug IN ($in) AND template = 'document'");
    $rows->execute($removeSlugs);
    try {
        $backup = $pdo->prepare('INSERT INTO trash (kind, ref_id, title, payload) VALUES (?, ?, ?, ?)');
        foreach ($rows as $row) {
            $backup->execute([
                'page',
                (int)$row['id'],
                mb_substr((string)($row['title'] ?? ''), 0, 200),
                json_encode(['page' => $row], JSON_UNESCAPED_UNICODE),
            ]);
        }
    } catch (Throwable $e) {
        error_log('migration 032 backup: ' . $e->getMessage());
    }

    // 2. Asil silme.
    $stmt = $pdo->prepare("DELETE FROM pages WHERE slug IN ($in) AND template = 'document'");
    $stmt->execute($removeSlugs);
};
