<?php
// Arama motoru dogrulama dosyalari (GSC / Bing Webmaster): storage/verification
// altinda saklanir, yayinda site kokune kopyalanir (VerificationFiles).
// GET: liste; POST (multipart, alan: file): yukle; DELETE {name}: sil.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/VerificationFiles.php';

$storageDir = (string)($config['paths']['storage'] ?? '');
if ($storageDir === '') {
    $storageDir = dirname(__DIR__, 2) . '/storage';
}
$dir = rtrim($storageDir, '/') . '/verification';
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    out(['ok' => true, 'files' => VerificationFiles::listFiles($dir)]);
}

if ($method === 'POST') {
    $f = $_FILES['file'] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fail('file', 422, ['field' => 'file', 'message' => 'File could not be uploaded.']);
    }
    if ((int)($f['size'] ?? 0) > VerificationFiles::MAX_BYTES) {
        fail('too_large', 422, ['field' => 'file', 'message' => 'File is too large (max 64 KB).']);
    }
    $name = basename(trim((string)($f['name'] ?? '')));
    $content = (string)@file_get_contents((string)$f['tmp_name']);
    $err = VerificationFiles::validate($name, $content);
    if ($err !== '') {
        $msg = match ($err) {
            'name' => 'File name must follow Google (google<code>.html), Yandex (yandex_<code>.html) or Bing (BingSiteAuth.xml) format.',
            'size' => 'File is too large (max 64 KB).',
            default => 'File content does not match the verification format.',
        };
        fail($err === 'name' ? 'invalid_name' : ($err === 'size' ? 'too_large' : 'invalid_content'), 422, ['field' => 'file', 'message' => $msg]);
    }
    if (!VerificationFiles::save($dir, $name, $content)) fail('store', 500);
    $saved = VerificationFiles::canonicalName($name);
    audit('verification.upload', $saved);
    out_with_publication(['saved' => $saved, 'files' => VerificationFiles::listFiles($dir)], site_rebuild());
}

if ($method === 'DELETE') {
    $b = body();
    $name = basename(trim((string)($b['name'] ?? '')));
    if ($name === '' || !VerificationFiles::isAllowedName($name)) fail('invalid_name', 422, ['field' => 'name']);
    $name = VerificationFiles::canonicalName($name);
    if (!VerificationFiles::delete($dir, $name)) fail('not_found', 404, ['message' => 'File not found.']);
    audit('verification.delete', $name);
    out_with_publication(['deleted' => $name, 'files' => VerificationFiles::listFiles($dir)], site_rebuild());
}

fail('method', 405);
