<?php
// Yönetici kurtarma: CLI'dan çalışır. Parola sıfırlar veya 2FA kapatır.
// Kullanım: php app/recover.php --user=yusuf --password='YeniGucluParola123' [--disable-2fa]
declare(strict_types=1);
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('cli only');
}
$opts = getopt('', ['user:', 'password::', 'disable-2fa']);
$user = trim((string)($opts['user'] ?? ''));
if ($user === '') {
    fwrite(STDERR, "Kullanim: php app/recover.php --user=KULLANICI [--password='...' ] [--disable-2fa]\n");
    exit(2);
}
require_once __DIR__ . '/../admin/lib/config-loader.php';
$cfg = panel_config();
if (!$cfg) {
    fwrite(STDERR, "yapilandirma yok\n");
    exit(1);
}
$pdo = new PDO(
    'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_name'] . ';charset=utf8mb4',
    $cfg['db_user'],
    $cfg['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$chk = $pdo->prepare('SELECT id FROM admins WHERE username = ? LIMIT 1');
$chk->execute([$user]);
$row = $chk->fetch();
if (!$row) {
    fwrite(STDERR, "kullanici yok\n");
    exit(1);
}
if (isset($opts['disable-2fa'])) {
    $pdo->prepare('UPDATE admins SET totp_secret = NULL WHERE id = ?')->execute([(int)$row['id']]);
    error_log('recover: 2FA disabled for user=' . $user);
    echo "2FA kapatildi\n";
}
if (!empty($opts['password'])) {
    $p = (string)$opts['password'];
    if (strlen($p) < 12) {
        fwrite(STDERR, "parola en az 12 karakter\n");
        exit(1);
    }
    $pdo->prepare('UPDATE admins SET pass_hash = ? WHERE id = ?')->execute([password_hash($p, PASSWORD_DEFAULT), (int)$row['id']]);
    // NOT: parolanin kendisi loglanmaz; ps gorunurlugune dikkat:
    // kabuk gecmisine dusmemesi icin --password yerine ortam degiskeni tercih edin.
    error_log('recover: password reset for user=' . $user);
    echo "parola sifirlandi\n";
}
echo "ok\n";
