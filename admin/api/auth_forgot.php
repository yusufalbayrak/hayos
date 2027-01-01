<?php
// Parola sifirlama istegi: HERKESE ACIK, kullanici sayimi sizdirmaz (her zaman ok doner).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'auth:forgot', 5, 3600);
$b = body();
$username = trim((string)($b['username'] ?? ''));
$email = trim((string)($b['email'] ?? ''));
$byEmail = false;
if ($username !== '' && \MiniCms\Support\Validator::username($username)) {
    $st = $pdo->prepare("SELECT id, email FROM admins WHERE username = ? AND status = 'active' LIMIT 1");
    $st->execute([$username]);
    $row = $st->fetch();
} elseif ($email !== '' && \MiniCms\Support\Validator::email($email)) {
    // 043 oncesi semada kolon yoktur: sessiz basari (sayim sizmaz).
    try {
        $st = $pdo->prepare("SELECT id, email FROM admins WHERE email = ? AND status = 'active' LIMIT 1");
        $st->execute([$email]);
        $row = $st->fetch();
        $byEmail = true;
    } catch (Throwable $e) {
        $row = false;
    }
} else {
    $row = false;
}
if (!empty($row)) {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (admin_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))')
        ->execute([(int)$row['id'], hash('sha256', $token)]);
    // Jeton once kullanicinin kendi e-postasina gider; yoksa settings.email
    // bildirim adresine bilgi duser; hicbiri yoksa sessiz basari.
    try {
        $direct = (string)($row['email'] ?? '');
        if ($direct !== '' && filter_var($direct, FILTER_VALIDATE_EMAIL)) {
            \MiniCms\Services\Mailer::send($pdo, $direct, 'Parola sıfırlama', "Jeton (1 saat geçerli, tek kullanımlık):\n$token");
        } else {
            $notify = (string)$pdo->query("SELECT v FROM settings WHERE k = 'email' LIMIT 1")->fetchColumn();
            if ($notify !== '' && filter_var($notify, FILTER_VALIDATE_EMAIL)) {
                \MiniCms\Services\Mailer::send($pdo, $notify, 'Parola sıfırlama isteği', "Kullanıcı: $username\nJeton (1 saat geçerli, tek kullanımlık):\n$token");
            }
        }
    } catch (\Throwable $e) {
        error_log('auth_forgot notify FAILED');
    }
    audit('auth_forgot', $byEmail ? $email : $username);
}
usleep(300000); // zamanlama sizintisi yok: basari/basarisizlik ayni sure
out(['ok' => true]);
