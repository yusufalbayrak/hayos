<?php
declare(strict_types=1);

namespace MiniCms\Security;

use MiniCms\Http\Request;
use PDO;
use Throwable;

// Proxy-aware hız sınırı. Tablo: rate_limits(bucket, window_start, attempts).
// bucket = "api:contact:<ip>" gibi; pencere dolunca sıfırlanır.
final class RateLimit
{
    /** Kova dolduysa false döner (çıktı üretmez; HTML akışlar için). */
    public static function hit(PDO $pdo, string $bucket, int $max, int $windowSec, array $trustedProxies = []): bool
    {
        $ip = Request::clientIp($trustedProxies);
        $key = hash('sha256', $bucket . ':' . $ip);
        try {
            return self::hitInner($pdo, $bucket, $ip, $key, $max, $windowSec);
        } catch (Throwable $e) {
            // Tablo yoksa (migration koşmamış kurulum) bir kez kurup tekrar dene.
            // Diğer hatalarda fail-closed: saldırgan DB hatası tetikleyerek
            // hız sınırını atlayamasın (kısa süreli PubMed kabul edilir).
            if (self::isMissingTable($e)) {
                try {
                    $pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
                        key_hash CHAR(64) PRIMARY KEY,
                        window_start DATETIME NOT NULL,
                        attempts INT UNSIGNED NOT NULL DEFAULT 0
                    ) ENGINE=InnoDB');
                    return self::hitInner($pdo, $bucket, $ip, $key, $max, $windowSec);
                } catch (Throwable $ignored) {
                    return true;
                }
            }
            error_log('RateLimit hit failed (fail-closed): ' . $e->getMessage());
            return false;
        }
    }

    private static function hitInner(PDO $pdo, string $bucket, string $ip, string $key, int $max, int $windowSec): bool
    {
        // Şema migration ile kurulur. Her ziyaretçi isteğinde DDL çalıştırmak hem
        // gecikme hem de gereksiz tablo kilidi üretir. Eski kovaları seyrek temizle.
        if (random_int(1, 100) === 1) {
            $pdo->exec('DELETE FROM rate_limits WHERE window_start < NOW() - INTERVAL 2 DAY');
        }
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT window_start, attempts FROM rate_limits WHERE key_hash = ? FOR UPDATE');
            $st->execute([$key]);
            $row = $st->fetch();
            $attempts = 1;
            $window = date('Y-m-d H:i:s');
            if ($row && strtotime((string)$row['window_start']) > time() - $windowSec) {
                $attempts = (int)$row['attempts'] + 1;
                $window = (string)$row['window_start'];
            }
            if ($attempts > $max) {
                $pdo->rollBack();
                return false;
            }
            $pdo->prepare('INSERT INTO rate_limits (key_hash, window_start, attempts) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE window_start = VALUES(window_start), attempts = VALUES(attempts)')
                ->execute([$key, $window, $attempts]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function check(PDO $pdo, string $bucket, int $max, int $windowSec, array $trustedProxies = []): void
    {
        if (!self::hit($pdo, $bucket, $max, $windowSec, $trustedProxies)) {
            http_response_code(429);
            header('Content-Type: application/json; charset=utf-8');
            // Mesaj insan dilinde (bkz. Response::messageFor); panel "message"
            // yoksa jenerik metin gostermek zorunda kalir.
            $message = class_exists('MiniCms\\Http\\Response')
                ? (\MiniCms\Http\Response::messageFor('rate_limit')['message'] ?? '')
                : 'Çok fazla deneme oldu.';
            echo json_encode(['ok' => false, 'error' => 'rate_limit', 'message' => $message, 'message_key' => 'rate_limit'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    /**
     * Kovayı sıfırlar (başarılı giriş sonrası).
     *
     * Neden: `check()` her denemeyi sayar, yani 10 kez DOĞRU giriş bile
     * kilitleyordu. Kilit WARKEN amaçlanan şeydir; başarılı kimlik
     * doğrulaması sayacı sıfırlamalıdır (bakış auth_login.php başlığı:
     * "Başarılı giriş sayacı sıfırlar").
     */
    public static function clear(PDO $pdo, string $bucket, array $trustedProxies = []): void
    {
        $ip = Request::clientIp($trustedProxies);
        $key = hash('sha256', $bucket . ':' . $ip);
        try {
            $pdo->prepare('DELETE FROM rate_limits WHERE key_hash = ?')->execute([$key]);
        } catch (Throwable $e) {
            // Sayacı sıfırlayamamak girişi engellemez; sessizce geç.
            error_log('RateLimit clear failed: ' . $e->getMessage());
        }
    }

    /** @return list<string> */
    public static function trustedProxies(): array
    {
        $f = dirname(__DIR__, 2) . '/config/defaults.php';
        if (!is_file($f)) return [];
        $cfg = (array)require $f;
        return (array)($cfg['system']['trusted_proxies'] ?? []);
    }

    private static function isMissingTable(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'rate_limits')
            && (str_contains($msg, "doesn't exist") || str_contains($msg, 'does not exist')
                || str_contains($msg, 'no such table') || str_contains($msg, '1146'));
    }
}
