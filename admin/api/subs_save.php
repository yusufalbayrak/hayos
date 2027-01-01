<?php
// Abone ekle/guncelle. E-posta benzersizdir. SaaS kalintisi role/plan/bill YOK.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$id = (int)($b['id'] ?? 0);
$name = trim((string)($b['name'] ?? ''));
$email = trim((string)($b['email'] ?? ''));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('required', 422);
$chk = $pdo->prepare('SELECT id FROM subscribers WHERE email = ? LIMIT 1');
$chk->execute([$email]);
$hit = $chk->fetch();
if ($hit && (int)$hit['id'] !== $id) fail('email_taken', 409);
$stats = ['Aktif', 'Bekliyor', 'Pasif', 'Hata', 'Çıktı'];
$st = in_array($b['status'] ?? '', $stats, true) ? $b['status'] : 'Bekliyor';
if ($id > 0) {
    $stmt = $pdo->prepare('UPDATE subscribers SET name = ?, email = ?, status = ? WHERE id = ?');
    $stmt->execute([$name, $email, $st, $id]);
    audit('subs_save', (string)$id);
    out(['ok' => true, 'id' => $id]);
}
$stmt = $pdo->prepare('INSERT INTO subscribers (name, email, status) VALUES (?, ?, ?)');
$stmt->execute([$name, $email, $st]);
$id = (int)$pdo->lastInsertId();
audit('subs_save', (string)$id);
out(['ok' => true, 'id' => $id], 201);
