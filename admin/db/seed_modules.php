<?php
// Yeni modul tohumlari: mevcut panel icerigi gercek kayit olur.
declare(strict_types=1);
require_once __DIR__ . '/../lib/config-loader.php';
$cfg = panel_config();
if (!$cfg) { fwrite(STDERR, "yapilandirma yok\n"); exit(1); }
$pdo = new PDO('mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4', $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ((int)$pdo->query('SELECT COUNT(*) c FROM mails')->fetch()['c'] === 0) {
    $mails = [
        ['Murat K.', 'murat@ornek.com', 'Restoran için site teklifi', 'Merhaba, restoranım için site ve harita kaydı istiyorum. Fiyat alabilir miyim? Menü ve rezervasyon bölümü de olsun.', 'Gelen Kutusu', 1],
        ['Elif S.', 'elif@ornek.com', 'Reklamlar tıklanıyor ama satış yok', 'Meta reklamlarım tıklanıyor ama satış gelmiyor. Hesabı inceleyip ön görüşmede konuşabilir miyiz? Günlük bütçem 500 TL.', 'Gelen Kutusu', 1],
        ['Hakan D.', 'hakan@ornek.com', 'Sepet terk oranı yüksek', 'E-ticaret sitemde sepet terk oranı %78. Otomasyon ve hatırlatma e-postası kuruyor musunuz?', 'Gelen Kutusu', 0],
        ['Bülten', 'sistem', 'Ağustos bülteni gönderildi', 'Ağustos bülteni 1.240 aboneye gönderildi. Açılma oranı %42, tıklama %9.', 'Gelen Kutusu', 0],
    ];
    $st = $pdo->prepare('INSERT INTO mails (sender_name, sender_email, subject, body, folder, unread) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($mails as $m) $st->execute($m);
    echo "mails: 4\n";
}
if ((int)$pdo->query('SELECT COUNT(*) c FROM events')->fetch()['c'] === 0) {
    $pdo->exec("INSERT INTO events (ev_date, title, color) VALUES ('2026-08-11', 'Ekip Toplantısı', 'blue'), ('2026-08-11', 'Tasarım Revizyonu', 'pur'), ('2026-08-15', 'Ürün Lansmanı', 'grn'), ('2026-08-18', 'Müşteri Sunumu', 'org'), ('2026-08-20', 'Doğum Günü', 'pnk')");
    echo "events: 5\n";
}
echo "tohum ok\n";
