<?php
declare(strict_types=1);

namespace MiniCms\Services;

// Sirali gonderim: SMTP ayarlari tamamsa SMTP, degilse mail() fallback.
// Basarisizlikta RuntimeException('mail_failed') — sessiz basari YOK.
final class Mailer
{
    /** @param array<string,string> $s */
    public static function send(\PDO $pdo, string $to, string $subject, string $body): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('email');
        $s = [];
        try {
            $rows = $pdo->query("SELECT k, v FROM settings WHERE k IN ('smtp_host','smtp_port','smtp_user','smtp_pass','smtp_from','domain')")->fetchAll();
            foreach ((array)$rows as $r) $s[(string)$r['k']] = (string)$r['v'];
        } catch (\Throwable $e) {
        }
        $host = trim($s['smtp_host'] ?? '');
        if ($host !== '') {
            self::viaSmtp($host, (int)($s['smtp_port'] ?? 587), $s['smtp_user'] ?? '', self::smtpPass($pdo), $s['smtp_from'] ?? '', $to, $subject, $body);
            return;
        }
        $domain = trim($s['domain'] ?? '');
        $fromHost = $domain !== '' ? (string)parse_url(str_contains($domain, '://') ? $domain : 'https://' . $domain, PHP_URL_HOST) : 'localhost';
        $headers = 'From: no-reply@' . preg_replace('/^www\./', '', (string)$fromHost) . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
        if (!@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers)) {
            error_log('mailer mail() FAILED to=' . substr($to, 0, 3) . '***');
            throw new \RuntimeException('mail_failed');
        }
    }

    /**
     * SMTP parolasi cozum sirasi: ortam (HAYOS_SMTP_PASS) > gizli dosya > DB (legacy).
     * DB'de deger varsa ve dosya deposu yazilabilirse tek seferlik tasir, DB'yi temizler.
     */
    public static function smtpPass(\PDO $pdo): string
    {
        $env = getenv('HAYOS_SMTP_PASS');
        if ($env !== false && $env !== '') return $env;
        $file = self::secretFile();
        if ($file !== '') {
            $v = @file_get_contents($file);
            if (is_string($v) && rtrim($v, "\r\n") !== '') return rtrim($v, "\r\n");
        }
        $db = '';
        try {
            $db = (string)$pdo->query("SELECT v FROM settings WHERE k = 'smtp_pass' LIMIT 1")->fetchColumn();
        } catch (\Throwable $e) {
        }
        if ($db !== '' && $file !== '' && self::ensureDir(dirname($file))) {
            if (@file_put_contents($file, $db, LOCK_EX) !== false) {
                @chmod($file, 0600);
                try {
                    $pdo->prepare("UPDATE settings SET v = '' WHERE k = 'smtp_pass'")->execute();
                } catch (\Throwable $e) {
                }
                return $db;
            }
        }
        return $db;
    }

    /** Kayitli parola var mi (tasiyici etki yok). */
    public static function hasStoredPass(\PDO $pdo): bool
    {
        $env = getenv('HAYOS_SMTP_PASS');
        if ($env !== false && $env !== '') return true;
        $file = self::secretFile();
        if ($file !== '' && is_file($file) && (int)@filesize($file) > 0) return true;
        try {
            return (string)$pdo->query("SELECT v FROM settings WHERE k = 'smtp_pass' LIMIT 1")->fetchColumn() !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Parolayi gizli dosyaya yazar (0600). Depo yoksa/yazilamazsa istisna. */
    public static function storePass(string $pass): void
    {
        $file = self::secretFile();
        if ($file === '' || !self::ensureDir(dirname($file))) throw new \RuntimeException('no_store');
        if (@file_put_contents($file, $pass, LOCK_EX) === false) throw new \RuntimeException('store_failed');
        @chmod($file, 0600);
    }

    private static function secretFile(): string
    {
        if (!function_exists('panel_secrets_dir')) return '';
        $dir = panel_secrets_dir();
        return $dir === '' ? '' : $dir . '/smtp_pass';
    }

    private static function ensureDir(string $dir): bool
    {
        if (is_dir($dir)) return is_writable($dir);
        return @mkdir($dir, 0700, true);
    }

    private static function viaSmtp(string $host, int $port, string $user, string $pass, string $from, string $to, string $subject, string $body): void
    {
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('smtp_from');
        $from = $from !== '' ? $from : 'no-reply@' . $host;
        $port = $port > 0 ? $port : 587;
        $fp = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 10);
        if (!$fp) throw new \RuntimeException('mail_failed');
        $rd = static function () use ($fp): string { $o = ''; while ($l = fgets($fp, 515)) { $o .= $l; if (preg_match('/^\d{3} /', $l)) break; } return $o; };
        $wr = static function (string $c) use ($fp, $rd): string { fwrite($fp, $c . "\r\n"); return $rd(); };
        $rd();
        // Firsatci STARTTLS: sunucu duyuruyorsa sifrelenmis kanala gecilir.
        // Kripto basarisizsa FAIL-CLOSED (duz devam YOK); duyuru yoksa duz devam + log.
        $ehlo = $wr('EHLO ' . gethostname());
        if (preg_match('/^250[ -].*STARTTLS/im', $ehlo)) {
            $stls = $wr('STARTTLS');
            if (!str_starts_with($stls, '220')) throw new \RuntimeException('mail_failed');
            $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                error_log('mailer STARTTLS crypto FAILED host=' . $host);
                throw new \RuntimeException('mail_failed');
            }
            $wr('EHLO ' . gethostname());
        } else {
            error_log('mailer STARTTLS missing host=' . $host . ' (duz devam)');
        }
        if ($user !== '') { $wr('AUTH LOGIN'); $wr(base64_encode($user)); $wr(base64_encode($pass)); }
        $wr('MAIL FROM:<' . $from . '>');
        $wr('RCPT TO:<' . $to . '>');
        $wr('DATA');
        fwrite($fp, 'From: ' . $from . "\r\nTo: " . $to . "\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $body . "\r\n.\r\n");
        $rd();
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
    }
}
