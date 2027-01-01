<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Yazi kategori tutarliligi: category (ad) dogru kaynaktir; category_id
    // eski doldurmada tutarsiz kalmisti (hepsi 2). Adi eslesen kategorinin
    // id'sini yaz; eslesmeyen satirlara dokunma. Tekrar calismak guvenlidir.
    $hasCat = $pdo->query("SHOW COLUMNS FROM posts LIKE 'category'")->fetch();
    $hasCid = $pdo->query("SHOW COLUMNS FROM posts LIKE 'category_id'")->fetch();
    if (!$hasCat || !$hasCid) return;
    try {
        $pdo->exec('UPDATE posts p JOIN categories c ON c.name = p.category SET p.category_id = c.id WHERE p.category_id IS NULL OR p.category_id != c.id');
    } catch (Throwable $e) {
        // categories tablosu yoksa sessiz gec (cekirdek kurulum).
    }
};
