<?php
declare(strict_types=1);

namespace MiniCms\Controllers;

use MiniCms\Http\Request;
use MiniCms\Http\Response;
use MiniCms\Security\RateLimit;
use MiniCms\Support\Validator;

final class AuthController
{
    public static function login(\PDO $pdo): void
    {
        if (Request::method() !== 'POST') Response::fail('method', 405);
        RateLimit::check($pdo, 'auth:login', 10, 900);
        $b = Request::body();
        $u = trim((string)($b['username'] ?? ''));
        $p = (string)($b['password'] ?? '');
        $code = trim((string)($b['totp'] ?? ''));
        if (!Validator::username($u) || $p === '') Response::fail('auth', 401);
        $r = self::attempt($pdo, $u, $p, $code);
        if (!$r['ok']) Response::fail($r['error'], $r['code']);
        $csrf = self::establish($pdo, $r['id']);
        Response::json(['ok' => true, 'csrf' => $csrf, 'totp_setup_required' => (bool)($r['totp_setup_required'] ?? false)]);
    }

    /**
     * Kimlik doğrulama çekirdeği: çıktı üretmez, exit yapmaz.
     * JSON API (login) ve no-JS HTML formu (public/admin/login.php) ortak kullanır;
     * kilit/TOTP/audit kuralları tek kaynaktadır.
     * @return array{ok:bool,id:int,error:string,code:int}
     */
    public static function attempt(\PDO $pdo, string $u, string $p, string $code): array
    {
        $ip = Request::clientIp(RateLimit::trustedProxies());
        $gate = $pdo->prepare('SELECT fails, locked_until, updated_at FROM login_attempts WHERE ip = ? AND username = ? LIMIT 1');
        $gate->execute([$ip, $u]);
        $g = $gate->fetch();
        if ($g && $g['locked_until'] !== null && strtotime((string)$g['locked_until']) > time()) {
            return ['ok' => false, 'id' => 0, 'error' => 'locked', 'code' => 429];
        }
        try {
            // Kullanici adi VEYA e-posta ile giris. E-posta NULL olabilir,
            // o yuzden eslesme iki alanda tanimli; kullanici adinda "@" olamayacagi
            // icin iki kisisel kayit cakismaz.
            $stmt = $pdo->prepare('SELECT id, username, pass_hash, totp_secret, totp_required FROM admins WHERE username = ? OR email = ? LIMIT 1');
            $stmt->execute([$u, $u]);
            $row = $stmt->fetch();
        } catch (\PDOException $e) {
            // 042 oncesi sema: bayrak kolonu yoksa zorunluluk da yoktur.
            $stmt = $pdo->prepare('SELECT id, pass_hash, totp_secret FROM admins WHERE username = ? LIMIT 1');
            $stmt->execute([$u]);
            $row = $stmt->fetch();
            if (is_array($row)) $row['totp_required'] = 0;
        }
        if (!$row || !password_verify($p, (string)$row['pass_hash'])) {
            return self::recordFail($pdo, $g, $ip, $u);
        }
        if (($row['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'id' => 0, 'error' => 'disabled', 'code' => 403];
        }
        if (!empty($row['totp_secret'])) {
            if ($code === '') {
                return self::recordFail($pdo, $g, $ip, $u, 'totp_required');
            }
            if (!\MiniCms\Security\Totp::verify((string)$row['totp_secret'], $code)) {
                return self::recordFail($pdo, $g, $ip, $u, 'totp');
            }
        }
        $pdo->prepare('DELETE FROM login_attempts WHERE ip = ? AND username = ?')->execute([$ip, $u]);
        try {
            $pdo->exec('DELETE FROM login_attempts WHERE updated_at < NOW() - INTERVAL 1 DAY');
        } catch (\Throwable $e) {
        }
        return ['ok' => true, 'id' => (int)$row['id'], 'role' => (string)($row['role'] ?? 'admin'), 'totp_setup_required' => !empty($row['totp_required']) && empty($row['totp_secret']), 'error' => '', 'code' => 200];
    }

    /**
     * Başarısız giriş denemesini kaydeder ve sonucu döner.
     * Davranis: TOTP eksikliği/yanlışı da parola hatasıyla aynı sayacı artırır
     * (kilit bypass'ı önlenir; hata kodu $error ile korunur).
     */
    private static function recordFail(\PDO $pdo, array|false $g, string $ip, string $u, string $error = 'auth'): array
    {
        usleep(300000);
        $fails = $g ? ((int)$g['fails'] + 1) : 1;
        if ($g && $g['updated_at'] !== null && (time() - strtotime((string)$g['updated_at'])) > 15 * 60) $fails = 1;
        $lock = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
        $pdo->prepare('INSERT INTO login_attempts (ip, username, fails, locked_until) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE fails = VALUES(fails), locked_until = VALUES(locked_until)')->execute([$ip, $u, $fails, $lock]);
        return ['ok' => false, 'id' => 0, 'error' => $lock ? 'locked' : $error, 'code' => $lock ? 429 : 401];
    }

    /** Oturumu kurar (session fixation için ID yeniler), CSRF jetonunu döner. */
    public static function establish(\PDO $pdo, int $id): string
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $id;
        $roleRow = $pdo->prepare('SELECT role FROM admins WHERE id = ? LIMIT 1');
        $roleRow->execute([$id]);
        $_SESSION['admin_role'] = (string)($roleRow->fetchColumn() ?: 'admin');
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['login_at'] = time();
        $_SESSION['last_activity'] = time();
        try {
            $pdo->prepare('INSERT INTO audit_log (admin_id, action) VALUES (?, ?)')->execute([$id, 'login']);
        } catch (\Throwable $e) {
        }
        // Basarili kimlik dogrulaması giris sayacini sifirlar. Aksi halde
        // RateLimit::check() her denemeyi sayar (dogru parola dahil) ve
        // 10 kez dogru giris bile 15 dk kilit verir.
        try {
            \MiniCms\Security\RateLimit::clear($pdo, 'auth:login');
        } catch (\Throwable $e) {
        }
        return (string)$_SESSION['csrf'];
    }

    public static function logout(): void
    {
        if (Request::method() !== 'POST') Response::fail('method', 405);
        \MiniCms\Http\Middleware::csrfCheck();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        Response::json(['ok' => true]);
    }

    public static function me(\PDO $pdo): void
    {
        $id = $_SESSION['admin_id'] ?? null;
        if (!is_int($id) || $id <= 0) Response::fail('auth', 401);
        Response::json(['ok' => true, 'id' => $id, 'role' => (string)($_SESSION['admin_role'] ?? 'admin')]);
    }
}
