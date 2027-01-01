<?php
// Form yonetimi: liste + kaydet/sil + gonderim listesi/okundu/sil (editor+).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;
use MiniCms\Services\FormService;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $action = (string)($_GET['action'] ?? 'list');
    if ($action === 'submissions') {
        $fid = (int)($_GET['form_id'] ?? 0);
        if ($fid <= 0) fail('required', 422);
        $st = $pdo->prepare('SELECT id, data, is_read, created_at FROM form_submissions WHERE form_id = ? ORDER BY id DESC LIMIT 100');
        $st->execute([$fid]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) $r['data'] = json_decode((string)$r['data'], true) ?: [];
        unset($r);
        out(['ok' => true, 'submissions' => $rows]);
    }
    $forms = $pdo->query('SELECT f.id, f.name, f.slug, f.fields, f.created_at, (SELECT COUNT(*) FROM form_submissions s WHERE s.form_id = f.id) AS subs FROM forms f ORDER BY f.id DESC')->fetchAll();
    foreach ($forms as &$f) {
        $f['subs'] = (int)$f['subs'];
        $dec = json_decode((string)$f['fields'], true);
        $f['fields'] = is_array($dec) ? $dec : [];
    }
    unset($f);
    out(['ok' => true, 'forms' => $forms]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'forms:admin', 60, 600);
$b = body();
$action = (string)($b['action'] ?? '');
if ($action === 'save') {
    $id = (int)($b['id'] ?? 0);
    $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 120);
    $slug = mb_substr(trim((string)($b['slug'] ?? '')), 0, 80);
    $fields = $b['fields'] ?? null;
    if ($name === '' || !preg_match('/^[a-z0-9-]{1,80}$/', $slug)) fail('required', 422);
    $errors = FormService::validateFields($fields);
    if ($errors !== []) fail('invalid', 422, ['issues' => array_slice($errors, 0, 5)]);
    $json = json_encode(array_values($fields), JSON_UNESCAPED_UNICODE);
    if ($id > 0) {
        $chk = $pdo->prepare('SELECT id FROM forms WHERE slug = ? AND id <> ? LIMIT 1');
        $chk->execute([$slug, $id]);
        if ($chk->fetch()) fail('slug_taken', 409);
        $pdo->prepare('UPDATE forms SET name = ?, slug = ?, fields = ? WHERE id = ?')->execute([$name, $slug, $json, $id]);
        audit('form_update', $slug);
        out(['ok' => true, 'updated' => true]);
    }
    $chk = $pdo->prepare('SELECT id FROM forms WHERE slug = ? LIMIT 1');
    $chk->execute([$slug]);
    if ($chk->fetch()) fail('slug_taken', 409);
    $pdo->prepare('INSERT INTO forms (name, slug, fields) VALUES (?, ?, ?)')->execute([$name, $slug, $json]);
    audit('form_create', $slug);
    out(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $pdo->prepare('DELETE FROM forms WHERE id = ?')->execute([$id]);
    audit('form_delete', 'id=' . $id);
    out(['ok' => true]);
}
if ($action === 'read') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $pdo->prepare('UPDATE form_submissions SET is_read = 1 WHERE id = ?')->execute([$id]);
    out(['ok' => true]);
}
if ($action === 'delete_sub') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $pdo->prepare('DELETE FROM form_submissions WHERE id = ?')->execute([$id]);
    out(['ok' => true]);
}
fail('action', 400);
