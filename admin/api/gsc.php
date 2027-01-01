<?php
// Google Search Console baglantisi (Faz 4): servis hesabi JSON yukleme,
// durum, veri tazeleme (son 28 gun) ve baglantiyi kaldirma.
// GET: durum; POST multipart file: anahtar yukle; POST JSON {action:'refresh'}:
// veri cek; DELETE: baglantiyi kaldir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/GscClient.php';

$storage = (string)($config['paths']['storage'] ?? '');
if ($storage === '') $storage = dirname(__DIR__, 2) . '/storage';
$domain = '';
$property = '';
try {
    $rows = $pdo->query("SELECT k, v FROM settings WHERE k IN ('domain','gsc_property')")->fetchAll();
    foreach ($rows as $r) {
        if ($r['k'] === 'domain') $domain = (string)$r['v'];
        if ($r['k'] === 'gsc_property') $property = (string)$r['v'];
    }
} catch (Throwable $e) {
}
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    out(['ok' => true, 'gsc' => GscClient::status($storage, $domain, $property)]);
}

if ($method === 'POST') {
    $f = $_FILES['file'] ?? null;
    if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if ((int)($f['size'] ?? 0) > 32768) fail('too_large', 422, ['field' => 'file', 'message' => 'Anahtar dosyası çok büyük (en fazla 32 KB).']);
        $json = (string)@file_get_contents((string)$f['tmp_name']);
        if (GscClient::validateServiceAccount($json) === null) {
            fail('invalid_credential', 422, ['field' => 'file', 'message' => 'Geçerli bir Google servis hesabı JSON anahtarı değil.']);
        }
        if (!GscClient::saveCredential($storage, $json)) fail('store', 500, ['message' => 'Anahtar kaydedilemedi.']);
        audit('gsc.upload', 'service-account');
        out(['ok' => true, 'gsc' => GscClient::status($storage, $domain, $property)]);
    }
    $b = body();
    if ((string)($b['action'] ?? '') === 'refresh') {
        $res = GscClient::fetch($storage, $domain, $property, 28);
        if (empty($res['ok'])) {
            $code = (string)($res['error'] ?? 'gsc');
            $status = $code === 'not_connected' ? 409 : 502;
            fail($code, $status, ['message' => (string)($res['message'] ?? 'Search Console verisi alınamadı.')]);
        }
        audit('gsc.refresh', (string)($res['report']['property'] ?? ''));
        out(['ok' => true, 'gsc' => GscClient::status($storage, $domain, $property), 'report' => $res['report']]);
    }
    fail('invalid_action', 422);
}

if ($method === 'DELETE') {
    GscClient::removeCredential($storage);
    $rp = rtrim($storage, '/') . '/seo/gsc-latest.json';
    if (is_file($rp)) @unlink($rp);
    audit('gsc.disconnect', 'service-account');
    out(['ok' => true, 'gsc' => GscClient::status($storage, $domain, $property)]);
}

fail('method', 405);
