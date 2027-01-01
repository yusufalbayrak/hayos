<?php
// Tek kullanimlik sihirli giris bagi (kurtarma / form sorunu yedegi).
// GET ?token=<64hex> -> dogrula, tuket, oturum kur, /admin/'e yonlendir.
// Jeton 10 dakika gecerli, tek kullanimlik. Basarisizlik detayi sizdirilmaz.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use MiniCms\Controllers\AuthController;
use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'auth:magic', 10, 600);
$token = trim((string)($_GET['token'] ?? ''));
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    header('Location: /admin/login.php', true, 302);
    exit;
}
$th = hash('sha256', $token);
$st = $pdo->prepare('SELECT lt.id, lt.admin_id, lt.expires_at, lt.used_at, a.status FROM login_tokens lt JOIN admins a ON a.id = lt.admin_id WHERE lt.token_hash = ? LIMIT 1');
$st->execute([$th]);
$r = $st->fetch();
if (!$r || $r['used_at'] !== null || strtotime((string)$r['expires_at']) < time() || ($r['status'] ?? '') !== 'active') {
    // Zamanlama sizintisi yok: basariyla ayni yolda don.
    usleep(300000);
    header('Location: /admin/login.php', true, 302);
    exit;
}
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id FROM login_tokens WHERE id = ? FOR UPDATE');
    $lock->execute([(int)$r['id']]);
    if (!$lock->fetch()) {
        $pdo->rollBack();
        header('Location: /admin/login.php', true, 302);
        exit;
    }
    $pdo->prepare('UPDATE login_tokens SET used_at = NOW() WHERE id = ?')->execute([(int)$r['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    header('Location: /admin/login.php', true, 302);
    exit;
}
AuthController::establish($pdo, (int)$r['admin_id']);
audit('auth_magic', 'id=' . (int)$r['admin_id']);
header('Location: /admin/', true, 302);
exit;
