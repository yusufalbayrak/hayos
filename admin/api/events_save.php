<?php
// Takvim: etkinlik ekle/guncelle/sil (gercek ev_time kolonu).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$action = (string)($b['action'] ?? 'save');
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $stmt = $pdo->prepare('SELECT id FROM events WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) fail('not_found', 404);
    $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$id]);
    audit('event_delete', (string)$id);
    out(['ok' => true]);
}
$id = (int)($b['id'] ?? 0);
$date = (string)($b['date'] ?? '');
$title = trim((string)($b['title'] ?? ''));
$time = trim((string)($b['time'] ?? ''));
$colors = ['blue', 'pur', 'grn', 'org', 'pnk'];
$color = in_array($b['color'] ?? '', $colors, true) ? $b['color'] : 'blue';
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
if (!$parsed || $parsed->format('Y-m-d') !== $date || $title === '' || mb_strlen($title) > 200) fail('required', 422);
$evTime = null;
if ($time !== '') {
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) fail('time', 422);
    $evTime = $time . ':00';
}
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT id FROM events WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) fail('not_found', 404);
    $pdo->prepare('UPDATE events SET ev_date = ?, ev_time = ?, title = ?, color = ? WHERE id = ?')->execute([$date, $evTime, $title, $color, $id]);
    audit('event_save', (string)$id);
    out(['ok' => true, 'id' => $id]);
}
$pdo->prepare('INSERT INTO events (ev_date, ev_time, title, color) VALUES (?, ?, ?, ?)')->execute([$date, $evTime, $title, $color]);
$id = (int)$pdo->lastInsertId();
audit('event_save', (string)$id);
out(['ok' => true, 'id' => $id], 201);
