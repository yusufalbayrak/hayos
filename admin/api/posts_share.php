<?php
// Draft paylaşım linki üret (signed token, DB tablosu yok)
// POST { id: 123 } -> { url: "/admin/preview.php?d=<token>" }
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$me = requireAuth();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$id = (int)(body()['id'] ?? 0);
if ($id <= 0) fail('id', 422);

// Yazıyı doğrula
$stmt = $pdo->prepare('SELECT id, slug, status FROM posts WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$post = $stmt->fetch();
if (!$post) fail('notfound', 404);

// Sahiplik: yazar yalniz kendi taslaginin paylasim linkini uretebilir;
// aksi halde baskasinin taslaginin kalici preview linki cikarilabilir (IDOR).
use MiniCms\Http\Access;
if (!Access::canEditPost($pdo, $id, $me, currentRole())) fail('forbidden', 403);

// Token: signed HMAC (kalıcı, yapılandırılabilir gizli anahtar)
$secret = share_secret();
if ($secret === '') fail('config', 500, ['message' => 'Share secret not configured']);
$payload = $id . '|' . $post['slug'];
$token = hash_hmac('sha256', $payload, $secret);
$encoded = base64_encode($token . '|' . $payload);

audit('posts_share', (string)$id);
out(['ok' => true, 'url' => '/admin/preview.php?d=' . urlencode($encoded)]);
