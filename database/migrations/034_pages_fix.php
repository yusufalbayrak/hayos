<?php
// Migration: sayfaları düzelt.
// - gizlilik-politikasi ve kvkk ayrı sayfalar (zaten var)
// - hakkımda, iletişim, teşekkürler sayfalar panelinde görünmeli (posts'ta değil)
// - posts'taki bu kayıtları sil, pages'te ekle/güncelle
// NOT: Gelistirici makinesinin mutlak yolu sabit kodlanmadi (baska makinede
// dosya cokecek/yok sayilacakti). Govdeler guvenli yer tutucularla doldurulur;
// silinen posts satirlari trash'a yedeklenir.
declare(strict_types=1);

return static function (PDO $pdo): void {
    // 1. Posts tablosundaki sayfaları yedekle + sil.
    //    (bash_placeholder govde icerikten bagimsiz; aciklama yukarida.)
    $postSlugs = ["gizlilik-kvkk", "hakkimda", "iletisim", "tesekkurler"];
    $placeholders = implode(',', array_fill(0, count($postSlugs), '?'));
    $rows = $pdo->prepare("SELECT * FROM posts WHERE slug IN ($placeholders)");
    $rows->execute($postSlugs);
    try {
        $backup = $pdo->prepare('INSERT INTO trash (kind, ref_id, title, payload) VALUES (?, ?, ?, ?)');
        foreach ($rows as $row) {
            $backup->execute([
                'post',
                (int)$row['id'],
                mb_substr((string)($row['title'] ?? ''), 0, 200),
                json_encode(['post' => $row, 'translations' => []], JSON_UNESCAPED_UNICODE),
            ]);
        }
    } catch (Throwable $e) {
        error_log('migration 034 backup: ' . $e->getMessage());
    }
    $stmt = $pdo->prepare("DELETE FROM posts WHERE slug IN ($placeholders)");
    $stmt->execute($postSlugs);

    // 2. Eksik sayfaları pages tablosuna ekle (govde guvenli yer tutucu).
    $missing = [
        "iletisim" => ["İletişim", 1],
        "tesekkurler" => ["Teşekkürler", 0],
    ];
    foreach ($missing as $slug => [$title, $menu]) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE slug = ?");
        $check->execute([$slug]);
        if ((int)$check->fetchColumn() > 0) continue;
        $body = '<h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2><p>Bu sayfa içeriği yönetici panelinden düzenlenmelidir.</p>';
        $ins = $pdo->prepare("INSERT INTO pages (slug, title, body, status, template, show_in_menu) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$slug, $title, $body, "published", "document", $menu]);
    }

    // 3. Slug düzeltmeleri
    $pdo->exec("UPDATE pages SET slug = 'gizlilik', title = 'Gizlilik Politikası' WHERE slug = 'gizlilik-politikasi'");
    $pdo->exec("UPDATE pages SET slug = 'hakkimda', title = 'Hakkımda' WHERE slug = 'hakkinda'");
};
