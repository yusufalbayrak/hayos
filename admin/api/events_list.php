<?php
// Takvim: etkinlik listesi (?y=2026&m=8). ev_time gercek DB kolonu.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();
$y = (int)($_GET['y'] ?? 0);
$m = (int)($_GET['m'] ?? 0);
$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
if ($from !== '' || $to !== '') {
    $f = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
    if (($from !== '' && (!$f || $f->format('Y-m-d') !== $from)) || ($to !== '' && (!$t || $t->format('Y-m-d') !== $to))) fail('required', 422);
    $stmt = $pdo->prepare('SELECT id, ev_date, ev_time, title, color FROM events WHERE ev_date >= ? AND ev_date <= ? ORDER BY ev_date ASC, ev_time ASC');
    $stmt->execute([$from, $to]);
    out(['ok' => true, 'events' => $stmt->fetchAll()]);
}
if ($y < 2000 || $y > 2100 || $m < 1 || $m > 12) fail('required', 422);
$stmt = $pdo->prepare('SELECT id, ev_date, ev_time, title, color FROM events WHERE YEAR(ev_date) = ? AND MONTH(ev_date) = ? ORDER BY ev_date ASC, ev_time ASC');
$stmt->execute([$y, $m]);
out(['ok' => true, 'events' => $stmt->fetchAll()]);
