<?php
// Token ile draft içerik önizleme (auth gerektirmez)
declare(strict_types=1);

require __DIR__ . '/api/bootstrap.php';

$encoded = (string)($_GET['d'] ?? '');
if ($encoded === '') { http_response_code(404); exit('Bulunamadı'); }

$parts = explode('|', base64_decode($encoded), 2);
if (count($parts) !== 2) { http_response_code(400); exit('Geçersiz token'); }

$token = $parts[0];
$payload = $parts[1];
$payloadParts = explode('|', $payload, 2);
if (count($payloadParts) !== 2) { http_response_code(400); exit('Geçersiz payload'); }

// Sabit varsayılan anahtar asla kullanılmaz: güvenli anahtar
// yapılandırılmamışsa token'lar doğrulanamaz (kabul edilmez).
$secret = share_secret();
if ($secret === '') { http_response_code(500); exit('Paylaşım gizli anahtarı yapılandırılmadı'); }
$expectedToken = hash_hmac('sha256', $payload, $secret);
if (!hash_equals($expectedToken, $token)) { http_response_code(403); exit('Geçersiz token'); }

$id = (int)$payloadParts[0];
$slug = $payloadParts[1];

$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ? AND slug = ? LIMIT 1');
$stmt->execute([$id, $slug]);
$post = $stmt->fetch();
if (!$post) { http_response_code(404); exit('Yazı bulunamadı'); }

// Basit HTML çıktısı (tema yok)
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:");
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Önizleme: <?= htmlspecialchars($post['title'] ?? '') ?></title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; max-width: 700px; margin: 0 auto; padding: 40px 20px; color: #1a1a1a; line-height: 1.6; }
        .badge { display: inline-block; padding: 4px 12px; background: #f0f0f0; border-radius: 999px; font-size: 12px; color: #666; margin-bottom: 20px; }
        h1 { margin: 0 0 12px; font-size: 32px; }
        .meta { color: #888; font-size: 14px; margin-bottom: 24px; }
        .content { font-size: 16px; }
        .content p { margin: 0 0 16px; }
    </style>
</head>
<body>
    <div class="badge">Önizleme — yayınlanmamış içerik</div>
    <h1><?= htmlspecialchars($post['title'] ?? 'Başlıksız') ?></h1>
    <div class="meta">Yazar: <?= htmlspecialchars($post['author_name'] ?? '') ?> · <?= $post['published_at'] ? date('d.m.Y', strtotime($post['published_at'])) : 'Taslak' ?></div>
    <div class="content">
        <?= $post['body'] ?? '<p>İçerik yok.</p>' ?>
    </div>
</body>
</html>
