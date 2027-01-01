<?php
// Klasor ekle/sil/yeniden adlandir. Silinen klasordeki medya "Klasorsuz"e tasinir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$action = (string)($b['action'] ?? 'create');
$name = trim((string)($b['name'] ?? ''));
if ($name === '' || mb_strlen($name) > 60 || str_contains($name, '/') || str_starts_with($name, '.')) fail('required', 422);

if ($action === 'delete') {
    $stmt = $pdo->prepare('DELETE FROM media_folders WHERE name = ?');
    $stmt->execute([$name]);
    if ($stmt->rowCount() === 0) fail('notfound', 404);
    $pdo->prepare("UPDATE media SET folder = '' WHERE folder = ?")->execute([$name]);
    audit('media_folder_delete', $name);
    out(['ok' => true]);
}
if ($action === 'rename') {
    $newName = trim((string)($b['new_name'] ?? ''));
    if ($newName === '' || mb_strlen($newName) > 60 || str_contains($newName, '/') || str_starts_with($newName, '.')) fail('required', 422);
    $stmt = $pdo->prepare('SELECT id FROM media_folders WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    if (!$stmt->fetch()) fail('notfound', 404);
    $chk = $pdo->prepare('SELECT id FROM media_folders WHERE name = ? LIMIT 1');
    $chk->execute([$newName]);
    if ($chk->fetch()) fail('exists', 409);
    $pdo->prepare('UPDATE media_folders SET name = ? WHERE name = ?')->execute([$newName, $name]);
    $pdo->prepare('UPDATE media SET folder = ? WHERE folder = ?')->execute([$newName, $name]);
    audit('media_folder_rename', $name . ' -> ' . $newName);
    out(['ok' => true]);
}

$stmt = $pdo->prepare('SELECT id FROM media_folders WHERE name = ? LIMIT 1');
$stmt->execute([$name]);
if ($stmt->fetch()) fail('exists', 409);
$pdo->prepare('INSERT INTO media_folders (name) VALUES (?)')->execute([$name]);
$newId = (int)$pdo->lastInsertId();
audit('media_folder_create', $name);
out(['ok' => true, 'id' => $newId], 201);