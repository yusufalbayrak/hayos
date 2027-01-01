<?php
declare(strict_types=1);

namespace MiniCms\Http;

use MiniCms\Security\ThemePolicy;
use MiniCms\Security\RateLimit;

// Ortak middleware: güvenlik başlıkları + MiniCms oturumu.
// Tüm API uçları ve panel buradan geçer (tek başlatma kodu).
final class Middleware
{
    public static function boot(): void
    {
        // Token bazli draft paylasim onizlemesi (/admin/preview.php) kimlik
        // gerektirmez ve ziyaretci host'unda acilabilmelidir; admin host esigini
        // atlar (login girisleri gibi), ancak kendi HMAC dogrulamasini yapar.
        $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        // Satici magazasinin herkese acik uclari site hostunda calisir.
        $isPublicStore = $path === '/store/catalog.json' || str_starts_with($path, '/store/download/') || $path === '/api/fleet/agent';
        if ($path !== '/admin/preview.php' && !$isPublicStore && !ThemePolicy::requestMatches('admin')) {
            $configured = ThemePolicy::adminHost() !== '' || ThemePolicy::siteHost() !== '';
            if ($configured) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'resource']);
                exit;
            }
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store, max-age=0');
        $siteOrigin = ThemePolicy::siteOrigin();
        $imgSrc = "'self' data: https:" . ($siteOrigin !== '' ? ' ' . $siteOrigin : '');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src {$imgSrc}; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'");
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            header('X-Frame-Options: SAMEORIGIN');
        }
        if (Request::isSecure(RateLimit::trustedProxies())) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        $cfg = [];
        $f = dirname(__DIR__, 2) . '/config/defaults.php';
        if (is_file($f)) $cfg = (array)require $f;
        $sessName = (string)($cfg['product']['session_name'] ?? 'minicms_sid');
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
            session_name($sessName);
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.cookie_path', '/admin');
            ini_set('session.use_strict_mode', '1');
            if (Request::isSecure(RateLimit::trustedProxies())) {
                ini_set('session.cookie_secure', '1');
            }
            session_start();
            // Idle + absolute timeout (config/defaults.php -> session).
            $t = self::timeouts();
            $idle = $t['idle'];
            $abs = $t['absolute'];
            $now = time();
            if (isset($_SESSION['admin_id'])) {
                $last = (int)($_SESSION['last_activity'] ?? $now);
                $loginAt = (int)($_SESSION['login_at'] ?? $now);
                if (($now - $last) > $idle || ($now - $loginAt) > $abs) {
                    $_SESSION = [];
                    session_destroy();
                    session_name($sessName);
                    session_start();
                }
            }
            $_SESSION['last_activity'] = $now;
        }
    }

    /**
     * Oturum zaman asimi ayarlari (TEK KAYNAK: config/defaults.php -> session).
     *
     * `idle_timeout` / `absolute_timeout` once burada iki kez yaziliyordu ve
     * HTML giris kapilarinda (`public/admin/index.php`, `login.php`) ve
     * `auth_me.php`'de SABIT `12 * 3600` olarak tekrarlaniyordu. Yonetici
     * config'de absolute_timeout'u 1 saate dusurse API uclari dogru davranir
     * ama HTML giris kapisi 12 saati uygulamaya devam ederdi.
     *
     * @return array{idle:int,absolute:int}
     */
    public static function timeouts(): array
    {
        $cfg = [];
        $f = dirname(__DIR__, 2) . '/config/defaults.php';
        if (is_file($f)) $cfg = (array)require $f;
        return [
            'idle' => (int)($cfg['session']['idle_timeout'] ?? 3600),
            'absolute' => (int)($cfg['session']['absolute_timeout'] ?? 43200),
        ];
    }

    /** Oturumun yazilan `login_at` ile yasam suresi doldu mu? */
    public static function sessionExpired(?int $now = null): bool
    {
        if (!isset($_SESSION['login_at'])) return false;
        $now ??= time();
        return ($now - (int)$_SESSION['login_at']) > self::timeouts()['absolute'];
    }

    public static function csrfCheck(): void
    {
        $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($m === 'GET' || $m === 'HEAD') return;
        $h = (string)($_SERVER['HTTP_X_CSRF'] ?? '');
        $s = (string)($_SESSION['csrf'] ?? '');
        if ($h === '' || $s === '' || !hash_equals($s, $h)) {
            Response::fail('csrf', 403);
        }
    }
}
