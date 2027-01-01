<?php
// Yedek: liste + al + geri yükle. Liste/kayıt: auth. Geri yükleme onaylı POST.
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
requireRole('admin');

use MiniCms\Services\BackupService;

$root = dirname(__DIR__, 2);
$svc = new BackupService($pdo, $root);
$action = (string)($_GET['action'] ?? 'list');
if ($action === 'list') {
    out(['ok' => true, 'backups' => $svc->list()]);
}
if ($action === 'run') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $stamp = $svc->run();
    audit('backup_run', $stamp);
    out(['ok' => true, 'stamp' => $stamp], 201);
}
if ($action === 'rehearse') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $b = body();
    $stamp = (string)($b['stamp'] ?? '');
    $result = $svc->rehearse($stamp);
    if (empty($result['ok'])) {
        fail((string)($result['error'] ?? 'rehearsal_failed'), 422, ['details' => $result]);
    }
    audit('backup_rehearse', (string)($result['stamp'] ?? '') . ' mode:' . (string)($result['mode'] ?? ''));
    out(['ok' => true, 'rehearsal' => $result]);
}
if ($action === 'restore') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $b = body();
    if (($b['confirm'] ?? '') !== 'GERI-YUKLE') fail('confirm', 422);
    try {
        $svc->restore((string)($b['stamp'] ?? ''));
    } catch (RuntimeException $e) {
        // Ham istisna istemciye sizdirilmaz; kod listesi API.md'de sabit.
        $code = $e->getMessage();
        if (!in_array($code, ['bad stamp', 'notfound', 'read'], true)) $code = 'store';
        fail($code, 422);
    }
    audit('backup_restore', (string)($b['stamp'] ?? ''));
    out(['ok' => true]);
}
fail('action', 400);
