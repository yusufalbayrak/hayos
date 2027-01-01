<?php
// Medya etiketi yonetimi: tum medya kayitlarinda bir etiketi yeniden adlandir/sil.
// JSON govde: { action: "rename"|"delete", name, to? }.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
require_once __DIR__ . '/../lib/MediaSchema.php';
MediaSchema::ensureTags($pdo);

$b = body();
$action = (string)($b['action'] ?? '');
if (!in_array($action, ['rename', 'delete'], true)) fail('action', 422);
$name = mb_strtolower(trim((string)str_replace(',', ' ', (string)($b['name'] ?? ''))));
if ($name === '' || mb_strlen($name) > 30) fail('name', 422);

$to = '';
if ($action === 'rename') {
    $to = mb_strtolower(trim((string)str_replace(',', ' ', (string)($b['to'] ?? ''))));
    if ($to === '' || mb_strlen($to) > 30) fail('to', 422);
    if ($to === $name) out(['ok' => true, 'affected' => 0]);
}

$rows = $pdo->query("SELECT id, tags FROM media WHERE tags <> ''")->fetchAll();
$update = $pdo->prepare('UPDATE media SET tags = ? WHERE id = ?');
$affected = 0;
$pdo->beginTransaction();
try {
    foreach ($rows as $row) {
        $tags = array_values(array_filter(array_map('trim', explode(',', (string)$row['tags'])), static fn(string $t): bool => $t !== ''));
        if (!in_array($name, $tags, true)) continue;
        $next = [];
        foreach ($tags as $t) {
            if ($t === $name) {
                if ($action === 'rename' && !in_array($to, $next, true)) $next[] = $to;
                continue;
            }
            if (!in_array($t, $next, true)) $next[] = $t;
        }
        $update->execute([implode(',', $next), (int)$row['id']]);
        $affected++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail('store', 500);
}
audit('media_tag_' . $action, $name . ($to !== '' ? ' -> ' . $to : ''));
out(['ok' => true, 'affected' => $affected]);
