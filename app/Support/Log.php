<?php
declare(strict_types=1);

namespace MiniCms\Support;

// Yapılandırılmış dosya logu: storage/logs/app.log, 2 MB üstünde döndürür.
final class Log
{
    /** @var array<string,mixed>|null */
    private static ?array $cfgCache = null;

    public static function write(string $level, string $msg, array $ctx = []): void
    {
        try {
            $root = dirname(__DIR__, 2);
            if (self::$cfgCache === null) {
                self::$cfgCache = [];
                $f = $root . '/config/defaults.php';
                if (is_file($f)) self::$cfgCache = (array)(require $f);
            }
            $dir = (string)(self::$cfgCache['system']['storage_path'] ?? '');
            $logDir = $dir !== '' ? rtrim($dir, '/') . '/logs' : $root . '/storage/logs';
            if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
            $path = $logDir . '/app.log';
            if (is_file($path) && filesize($path) > 2 * 1024 * 1024) {
                self::rotate($logDir, $path);
            }
            // Kişisel veri loga yazılmaz: e-posta ve parolaları maskele.
            $line = date('c') . ' [' . $level . '] ' . self::scrub($msg);
            if ($ctx) $line .= ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            @file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
        }
    }

    public static function scrub(string $s): string
    {
        $s = (string)preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[email]', $s);
        $s = (string)preg_replace('/("pass[^"]*"\s*:\s*")[^"]+(")/i', '$1[redacted]$2', $s);
        return mb_substr($s, 0, 1000);
    }

    private static function rotate(string $logDir, string $path): void
    {
        $lock = @fopen($logDir . '/.rotate.lock', 'c');
        if ($lock === false) return;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return;
            clearstatcache(true, $path);
            if (!is_file($path) || filesize($path) <= 2 * 1024 * 1024) return;
            @rename($path, $logDir . '/app-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.log');
            $files = glob($logDir . '/app-*.log') ?: [];
            // En yeniden en eskiye: en eski 10'dan fazlasi silinir.
            usort($files, static fn($a, $b) => filemtime($b) <=> filemtime($a));
            foreach (array_slice($files, 10) as $old) @unlink($old);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
