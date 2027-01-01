<?php
declare(strict_types=1);

namespace MiniCms\Security;

/**
 * Uploaded theme scripts are only safe when the public site and the admin panel
 * use different hosts. Paths and cookie flags are not an origin boundary.
 */
final class ThemePolicy
{
    /**
     * Ortam degiskeni oku. mod_php ile PHP-FPM arasinda fark var:
     * .htaccess'teki SetEnv mod_php'de getenv()'e, FPM'de ise yalnizca
     * $_SERVER'a duser. Ikisine de bakmadan host ayrimini atlatiyoruz.
     */
    private static function env(string $key): string
    {
        $v = getenv($key);
        if ($v === false || $v === '') {
            $v = (string)($_SERVER[$key] ?? '');
        }
        if ($v === '') {
            // Uygulama koku disindaki .env (FPM ortaminda surec env'i gormez).
            static $dotenv = null;
            if ($dotenv === null) {
                $dotenv = [];
                $f = dirname(__DIR__, 2) . '/.env';
                if (is_file($f)) {
                    foreach ((array)file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                        $line = trim((string)$line);
                        if ($line === '' || $line[0] === '#') continue;
                        $pos = strpos($line, '=');
                        if ($pos === false) continue;
                        $k = trim(substr($line, 0, $pos));
                        $val = trim(substr($line, $pos + 1));
                        if (strlen($val) >= 2 && (($val[0] === '"' && str_ends_with($val, '"')) || ($val[0] === "'" && str_ends_with($val, "'")))) {
                            $val = substr($val, 1, -1);
                        }
                        $dotenv[$k] = $val;
                    }
                }
            }
            $v = (string)($dotenv[$key] ?? '');
        }
        if ($v === '') {
            // Son carede uygulamanin kendi hosts.php dosyasi.
            static $cfg = null;
            if ($cfg === null) {
                $f = dirname(__DIR__) . '/hosts.php';
                $cfg = is_file($f) ? (array)(require $f) : [];
            }
            $map = ['MINICMS_ADMIN_HOST' => 'admin', 'MINICMS_SITE_HOST' => 'site'];
            $v = (string)($cfg[$map[$key] ?? ''] ?? '');
        }
        return $v;
    }

    public static function adminHost(): string
    {
        return self::normaliseHost(self::env('MINICMS_ADMIN_HOST'));
    }

    public static function siteHost(): string
    {
        return self::normaliseHost(self::env('MINICMS_SITE_HOST'));
    }

    /**
     * Panel ve site ayri hostlarda calisirken panelin gorsel onizlemeleri ve
     * "Siteyi gor" baglantisi icin sitenin gercek kokeni (semali + gerekirse port).
     */
    public static function siteOrigin(): string
    {
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
        $site = self::siteHost();
        if ($site === '') {
            $httpHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
            return $httpHost !== '' ? $scheme . '://' . $httpHost : '';
        }
        $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
        $defaultPort = $scheme === 'https' ? 443 : 80;
        if (!str_contains($site, ':') && $port > 0 && $port !== $defaultPort) {
            $site .= ':' . $port;
        }
        return $scheme . '://' . $site;
    }

    public static function scriptsMayRun(): bool
    {
        $admin = self::adminHost();
        $site = self::siteHost();
        return $admin !== '' && $site !== '' && !hash_equals($admin, $site);
    }

    public static function requestMatches(string $surface): bool
    {
        $expected = $surface === 'admin' ? self::adminHost() : self::siteHost();
        if ($expected === '') return true;
        $actual = self::normaliseHost((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        return $actual !== '' && hash_equals($expected, $actual);
    }

    public static function siteCsp(bool $scriptsEnabled, ?bool $twoHost = null): string
    {
        // $twoHost: null ise COGRU (dev router) ortam degiskenlerine bakar.
        // Apache ciktisini ureten publisher CLI sureci ortam degiskenlerini
        // gormedigi icin Kesin deger gecmek zorundadir; aksi halde her yayin
        // "script-src 'none'" uretir ve tema JS'i uretimde calismaz.
        $mayRun = $twoHost === null ? self::scriptsMayRun() : $twoHost;
        $activeScripts = $scriptsEnabled && $mayRun;
        $scriptSrc = $activeScripts ? "'self'" : "'none'";
        $connectSrc = $activeScripts ? "'self'" : "'none'";
        if ($activeScripts) {
            $adminHost = self::adminHost();
            if ($adminHost !== '' && !hash_equals($adminHost, self::siteHost())) {
                $connectSrc .= ' https://' . $adminHost;
            }
        }
        $formAction = "'self'";
        // Fontlar YEREL sunulur (assets/fonts/); Google Fonts'a bagimlilik
        // kaldirildi. Izin listesi bosKalir: uzak font kaynagi olmayan bir
        // sitede ek CSS/font origin'i sadece saldiri yuzeyi olur.
        $fontCss = '';
        $fontFiles = '';
        return "default-src 'self'; script-src {$scriptSrc}; style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; font-src 'self' data:; connect-src {$connectSrc}; "
            . "form-action {$formAction}; frame-src https://maps.google.com https://www.google.com https://www.youtube.com https://player.vimeo.com; object-src 'none'; base-uri 'self'; frame-ancestors 'self'";
    }

    /**
     * Yayinlanan .htaccess (Apache) icin CSP secimi. Uc moddan dogru olani
     * secer; dev router (public/router.php) ile ayni sonucu uretir.
     *
     * - scripts_enabled degil: script-src 'none' (JS zaten basilmaz)
     * - admin/site ayri host: 'self' yeterli
     * - TEK host (paylasimli hosting): sandbox. Aksi halde siteCsp(true)
     *   'none' uretir ve temanin JS'i (tema toggle, mobil menu, reveal)
     *   tarayicida sessizce calismaz; bu yuzden sandbox sart.
     */
    public static function publishedSiteCsp(bool $scriptsEnabled, string $siteUrl, bool $twoHost = false): string
    {
        $mayRun = $twoHost || self::scriptsMayRun();
        if ($mayRun) return self::siteCsp($scriptsEnabled, true);
        if (!$scriptsEnabled) return self::siteCsp(false, true);
        $host = self::normaliseHost($siteUrl);
        if ($host === '') return self::siteCsp(false, true);
        $scheme = str_starts_with(strtolower(trim($siteUrl)), 'http://') ? 'http' : 'https';
        return self::sandboxedSiteCsp($host, $scheme);
    }

    /**
     * Tek hostta scriptli tema yayini: belge CSP sandbox ile opaque origin'e
     * alinir (allow-scripts + allow-forms). Tema JS'i calisir ancak admin
     * oturumune, cookie'ye ve kimlikli admin API'lerine erisemez; iletisim
     * formu (kimliksiz POST) calismaya devam eder. Harici script'ler opaque
     * origin'de 'self' ile eslesmediginden acik host kaynagi kullanilir.
     */
    public static function sandboxedSiteCsp(string $host, string $scheme): string
    {
        $host = strtolower(trim($host));
        $scheme = strtolower(trim($scheme)) === 'https' ? 'https' : 'http';
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?::\d{1,5})?$|^\[(?:[a-f0-9:]+)\](?::\d{1,5})?$/', $host)
            && !in_array($host, ['localhost'], true)) {
            return self::siteCsp(false);
        }
        $scriptSrc = "{$scheme}://{$host}";
        return "default-src 'self'; script-src {$scriptSrc}; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "img-src 'self' data: https:; font-src 'self' data: https://fonts.gstatic.com; connect-src 'self'; "
            . "form-action 'self'; frame-src https://maps.google.com https://www.google.com https://www.youtube.com https://player.vimeo.com; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; "
            . "sandbox allow-scripts allow-forms";
    }

    private static function normaliseHost(string $host): string
    {
        $host = strtolower(trim($host));
        if ($host === '') return '';
        if (str_contains($host, '://')) {
            $parsed = parse_url($host, PHP_URL_HOST);
            $host = is_string($parsed) ? strtolower($parsed) : '';
        } else {
            $host = preg_replace('/:\d+$/', '', $host) ?? '';
        }
        if ($host === 'localhost') return 'localhost';
        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host)
            ? $host
            : '';
    }
}
