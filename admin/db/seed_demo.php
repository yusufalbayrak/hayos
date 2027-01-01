<?php
// Demo veri paketi: bos kurulum sonrasi ornek icerik Yukler.
// Kullanim: php admin/db/seed_demo.php
// Urun kurulumu bos baslar; bu dosya yalnizca tanitim/dogrulama icindir.
// Tekrar calistirmak guvenlidir (slug varsa atlar).
declare(strict_types=1);
require_once __DIR__ . '/../lib/config-loader.php';
$cfg = panel_config();
if (!$cfg) { fwrite(STDERR, "yapilandirma yok\n"); exit(1); }
$pdo = new PDO(
    'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4',
    $cfg['db_user'],
    $cfg['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$demo = [
    ['ornek-ilk-yazi', 'Örnek: ilk yazını yayınla', 'Reklam', 'Bu demo yazıyı düzenle ya da sil, yerine kendi içeriğini koy.'],
    ['ornek-medya-kullanimi', 'Örnek: medya ve kapak görseli', 'Web Tasarım', 'Medya ekranından görsel yükle, yazıya kapak olarak seç.'],
];
$ins = $pdo->prepare("INSERT INTO posts (slug, file, title, descr, category, status, published_at, cover_alt, ozet, body, faq, words, reading_min, seo_score)
  VALUES (:slug, :file, :title, :descr, :cat, 'published', NOW(), 'Demo kapak alt metni', :ozet, :body, '[]', 60, 1, 80)
  ON DUPLICATE KEY UPDATE slug = slug");
foreach ($demo as $d) {
    $body = '<p>' . $d[3] . ' Bu metin en az 200 kelime kuralını tek başına karşılamaz; yayın kurallarını görmek için SEO paneline bak.</p>';
    $ins->execute([
        'slug' => $d[0], 'file' => $d[0] . '.html', 'title' => $d[1],
        'descr' => mb_substr($d[1] . ' - demo açıklama metni, arama sonucunda görünür.', 0, 160),
        'cat' => $d[2], 'ozet' => $d[3], 'body' => $body,
    ]);
}
echo "demo ok: " . count($demo) . " yazi\n";
