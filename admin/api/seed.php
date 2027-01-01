<?php
// Site profili: tek tik demo icerigi (idempotent, admin only).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'seed:admin', 3, 3600);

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
audit('seed_demo');
$pub = function_exists('site_rebuild') ? site_rebuild() : ['ok' => true];
out(['ok' => true, 'seeded' => count($demo), 'publication' => $pub]);
