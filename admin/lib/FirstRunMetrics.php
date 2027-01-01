<?php
declare(strict_types=1);

/**
 * Ilk yayin suresi olcumu: kurulum ani -> ilk basarili yayin.
 * Degerler settings tablosunda saklanir; ilk yayin zamani bir kez yazilir.
 */
final class FirstRunMetrics
{
    public const START_KEY = 'first_run_started_at';
    public const PUBLISH_KEY = 'first_publish_at';

    private static function get(\PDO $pdo, string $key): ?string
    {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return ($v === false || $v === null || trim((string)$v) === '') ? null : trim((string)$v);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function put(\PDO $pdo, string $key, string $value): void
    {
        try {
            $st = $pdo->prepare('SELECT 1 FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            if ($st->fetchColumn()) {
                $pdo->prepare('UPDATE settings SET v = ? WHERE k = ?')->execute([$value, $key]);
            } else {
                $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$key, $value]);
            }
        } catch (\Throwable $e) {
            // Olcum ikincil bir sinyaldir; ayar yazilamazsa akis bozulmaz.
        }
    }

    /** Kurulum ani yoksa ilk admin hesabinin olusturulma zamanini kullanir. */
    public static function startedAt(\PDO $pdo): ?string
    {
        $setting = self::get($pdo, self::START_KEY);
        if ($setting !== null) return $setting;
        try {
            $created = $pdo->query('SELECT MIN(created_at) FROM admins')->fetchColumn();
            if ($created !== false && $created !== null && trim((string)$created) !== '') {
                $ts = strtotime((string)$created);
                if ($ts !== false) return gmdate('c', $ts);
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    public static function ensureStarted(\PDO $pdo, ?string $at = null): string
    {
        $existing = self::get($pdo, self::START_KEY);
        if ($existing !== null) return $existing;
        $start = $at ?? self::startedAt($pdo) ?? gmdate('c');
        self::put($pdo, self::START_KEY, $start);
        return $start;
    }

    /** @return array{started_at:?string,published_at:?string,published:bool,seconds:?int,formatted:?string} */
    public static function markPublished(\PDO $pdo, ?string $at = null): array
    {
        $existing = self::get($pdo, self::PUBLISH_KEY);
        if ($existing === null) {
            self::ensureStarted($pdo);
            self::put($pdo, self::PUBLISH_KEY, $at ?? gmdate('c'));
        }
        return self::report($pdo);
    }

    /**
     * @return array{started_at:?string,published_at:?string,published:bool,seconds:?int,formatted:?string}
     */
    public static function report(\PDO $pdo, bool $publishedFallback = false, ?string $publishedFallbackAt = null): array
    {
        $started = self::startedAt($pdo);
        $publishedAt = self::get($pdo, self::PUBLISH_KEY);
        if ($publishedAt === null && $publishedFallback && $publishedFallbackAt !== null && trim($publishedFallbackAt) !== '') {
            $publishedAt = $publishedFallbackAt;
        }
        $published = $publishedAt !== null;
        $seconds = null;
        if ($published && $started !== null) {
            $s = strtotime($started);
            $p = strtotime($publishedAt);
            if ($s !== false && $p !== false && $p >= $s) $seconds = (int)($p - $s);
        }
        return [
            'started_at' => $started,
            'published_at' => $publishedAt,
            'published' => $published,
            'seconds' => $seconds,
            'formatted' => $seconds !== null ? self::formatDuration($seconds) : null,
        ];
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 60) return $seconds . ' sn';
        if ($seconds < 3600) {
            $m = intdiv($seconds, 60);
            $s = $seconds % 60;
            return $m . ' dk' . ($s > 0 ? ' ' . $s . ' sn' : '');
        }
        if ($seconds < 86400) {
            $h = intdiv($seconds, 3600);
            $m = intdiv($seconds % 3600, 60);
            return $h . ' sa' . ($m > 0 ? ' ' . $m . ' dk' : '');
        }
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        return $d . ' gün' . ($h > 0 ? ' ' . $h . ' sa' : '');
    }
}
