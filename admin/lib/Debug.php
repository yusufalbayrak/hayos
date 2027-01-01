<?php
/**
 * Debug - Tanilama kaydi (HAYOS_DEBUG=1 ile acilir).
 *
 * Amac: "Islem tamamlanamadi" gibi jenerik hatalarin GERCEK sebebini
 * ureticide iz birakmadan bulmak. Acikken tum API fail() yanitlari
 * storage/logs/debug.log dosyasina JSONL satiri olarak yazilir
 * (yontem, yol, hata kodu + ek alanlar; parola/gizli deger yazilmaz).
 * Kapaliyken hicbir sey yazilmaz, performans etkisi sifirdir.
 *
 * Acmak: ortama HAYOS_DEBUG=1 ver (or. .env / systemd / vhost).
 */
declare(strict_types=1);

final class Debug
{
    const MAX_BYTES = 2 * 1024 * 1024; // 2 MB: asilinca .1'e dondur.
    const MAX_TAIL = 300;

    private static ?string $logDirOverride = null;

    public static function enabled(): bool
    {
        $v = getenv('HAYOS_DEBUG');
        if ($v === false || $v === '') $v = $_SERVER['HAYOS_DEBUG'] ?? '';
        return $v === '1' || strtolower((string)$v) === 'true';
    }

    public static function setLogDir(?string $dir): void
    {
        self::$logDirOverride = ($dir === null || $dir === '') ? null : rtrim($dir, '/');
    }

    public static function logDir(): string
    {
        if (self::$logDirOverride !== null) return self::$logDirOverride;
        require_once dirname(__DIR__, 2) . '/app/Support/LogDir.php';
        return hayos_log_dir();
    }

    public static function path(): string
    {
        return self::logDir() . '/debug.log';
    }

    /** @param array<string,mixed> $context */
    public static function log(string $channel, string $message, array $context = []): void
    {
        if (!self::enabled()) return;
        try {
            $dir = self::logDir();
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $path = self::path();
            if (is_file($path) && filesize($path) > self::MAX_BYTES) {
                @rename($path, $dir . '/debug.log.1');
            }
            $row = [
                'ts' => date('Y-m-d H:i:s'),
                'channel' => substr($channel, 0, 32),
                'message' => mb_substr($message, 0, 500),
                'context' => self::scrub($context),
            ];
            @file_put_contents($path, json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // Tanilama kendisi asla istek patlatmaz.
        }
    }

    /** API fail() kancasi: yontem + yol + hata kodu. */
    public static function logApiFail(string $error, int $code, array $extra = []): void
    {
        if (!self::enabled()) return;
        $keys = array_keys($extra);
        sort($keys);
        self::log('api', $error, [
            'http' => $code,
            'method' => strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')),
            'path' => (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? ''),
            'extra' => implode(',', array_slice($keys, 0, 10)),
            'message' => isset($extra['message']) ? mb_substr((string)$extra['message'], 0, 200) : '',
        ]);
    }

    /** @return list<string> en yeni N satir (ham JSONL). */
    public static function tail(int $n = 200): array
    {
        $path = self::path();
        if (!is_file($path)) return [];
        $n = max(1, min(self::MAX_TAIL, $n));
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) return [];
        return array_slice($lines, -$n);
    }

    public static function clear(): bool
    {
        $path = self::path();
        if (!is_file($path)) return true;
        return @unlink($path);
    }

    /** @return array{enabled:bool,path:string,bytes:int,lines:int} */
    public static function status(): array
    {
        $path = self::path();
        $lines = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        return [
            'enabled' => self::enabled(),
            'path' => 'storage/logs/debug.log', // goreli gorunenim (repoda gorunen yol)
            'bytes' => is_file($path) ? (int)@filesize($path) : 0,
            'lines' => is_array($lines) ? count($lines) : 0,
        ];
    }

    /** @param array<string,mixed> $context @return array<string,mixed> */
    private static function scrub(array $context): array
    {
        $out = [];
        foreach ($context as $k => $v) {
            $lk = strtolower((string)$k);
            if (str_contains($lk, 'pass') || str_contains($lk, 'secret') || str_contains($lk, 'token') || str_contains($lk, 'csrf')) {
                $out[$k] = '***';
                continue;
            }
            if (is_scalar($v) || $v === null) $out[$k] = $v;
            elseif (is_array($v)) $out[$k] = 'array(' . count($v) . ')';
            else $out[$k] = get_debug_type($v);
        }
        return $out;
    }
}
