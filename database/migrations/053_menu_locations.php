<?php
declare(strict_types=1);

// Menü konumları (header/footer/mobile) + kolon düzeni:
// - menus.columns: footer menüsünde 4/3/1 (tek parça) kolon seçeneği.
// - Varsayılan header/footer/mobile menüleri; yoksa oluşturulur.
// - Menü ITEM'ları boşsa tema sabit linkleri DB'ye taşınır (idempotent):
//   kullanıcı "hep DB, boşsa boş" dedi; tema şablonlarında fallback kalmayacak.
return static function (PDO $pdo): void {
    try {
        $c = $pdo->query("SHOW COLUMNS FROM menus LIKE 'columns'")->fetch();
        if (!$c) $pdo->exec("ALTER TABLE menus ADD COLUMN columns TINYINT UNSIGNED NOT NULL DEFAULT 4 AFTER label");
    } catch (Throwable $e) {
        if (!str_contains(strtolower($e->getMessage()), 'doesn\'t exist')) throw $e;
    }

    $defaults = [
        'header' => ['primary', 'Main Menu', 4],
        'footer' => ['footer', 'Footer Menu', 4],
        'mobile' => ['mobile', 'Mobile Menu', 3],
    ];
    $menuIds = [];
    foreach ($defaults as $slug => [$location, $label, $columns]) {
        try {
            $hit = $pdo->prepare('SELECT id FROM menus WHERE slug = ? LIMIT 1');
            $hit->execute([$slug]);
            $row = $hit->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $menuIds[$slug] = (int)$row['id'];
                $pdo->prepare('UPDATE menus SET columns = ?, label = ? WHERE id = ?')
                    ->execute([$columns, $label, $menuIds[$slug]]);
                continue;
            }
            $pdo->prepare('INSERT INTO menus (slug, location, label, columns) VALUES (?, ?, ?, ?)')
                ->execute([$slug, $location, $label, $columns]);
            $menuIds[$slug] = (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            // Tablo yoksa veya yarış durumunda sessiz geç (029 daha önce koşacak).
            if (isset($menuIds[$slug])) continue;
        }
    }

    // Tema sabit linkleri -> DB menü item'ları (yalnızca o menüde hiç item yoksa).
    $seed = [
        'header' => [
            ['Ana Sayfa', '/'],
            ['Hizmetler', '/hizmetler'],
            ['Uygulamalar', '/uygulamalar'],
            ['Kurslar', '/kurslar'],
            ['E-Kitaplar', '/e-kitaplar'],
            ['Notlar', '/notlar'],
            ['Initiatives', '/girisimler'],
            ['About', '/hakkimda'],
        ],
        'footer' => [
            ['KVKK', '/kvkk'],
            ['Distance Selling Agreement', '/mesafeli-sozlesme'],
            ['Terms and Conditions', '/sartlar-kosullar'],
            ['Privacy Policy', '/gizlilik-politikasi'],
        ],
        'mobile' => [
            ['Ana Sayfa', '/'],
            ['Hizmetler', '/hizmetler'],
            ['Intro Call', '/kesif-gorusmesi'],
        ],
    ];
    foreach ($seed as $slug => $items) {
        if (!isset($menuIds[$slug])) continue;
        $mid = $menuIds[$slug];
        try {
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE menu_id = ?');
            $cnt->execute([$mid]);
            if ((int)$cnt->fetchColumn() > 0) continue;
            $ins = $pdo->prepare('INSERT INTO menu_items (menu_id, parent_id, label, url, target, sort_order) VALUES (?, NULL, ?, ?, \'_self\', ?)');
            foreach ($items as $i => [$label, $url]) {
                $ins->execute([$mid, $label, $url, $i]);
            }
        } catch (Throwable $e) {
            // Tablo yoksa sessiz geç.
        }
    }
};