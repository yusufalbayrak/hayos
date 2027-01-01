<?php
// Fleet zamanlanmis toplu islem planlari: tek seferlik / aralikli / gunluk /
// haftalik tekrar, site secimi, duraklat/etkinlestir, elle calistirma ve
// vadesi gelenleri isleyen runDue (cron: admin/lib/publish-due.php veya
// admin/lib/fleet-due.php).
declare(strict_types=1);

require_once __DIR__ . '/FleetManager.php';

final class FleetSchedules
{
    public const FREQUENCIES = ['once', 'interval', 'daily', 'weekly'];
    public const STATUSES = ['active', 'paused', 'done'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS fleet_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            action VARCHAR(20) NOT NULL,
            site_ids_json TEXT NOT NULL,
            frequency VARCHAR(12) NOT NULL DEFAULT 'once',
            run_at DATETIME NULL,
            time_of_day VARCHAR(5) NULL,
            weekday TINYINT NULL,
            interval_minutes INT NULL,
            next_run_at DATETIME NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'active',
            last_run_at DATETIME NULL,
            last_status VARCHAR(12) NULL,
            last_summary_json TEXT NULL,
            last_results_json MEDIUMTEXT NULL,
            run_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            KEY idx_fleet_sched_due (status, next_run_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** @return array<string,mixed>|null */
    public static function get(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM fleet_schedules WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $r = null;
        }
        return is_array($r) ? self::out($r) : null;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function out(array $r): array
    {
        $ids = json_decode((string)($r['site_ids_json'] ?? ''), true);
        $sum = json_decode((string)($r['last_summary_json'] ?? ''), true);
        $res = json_decode((string)($r['last_results_json'] ?? ''), true);
        return [
            'id' => (int)$r['id'],
            'name' => (string)$r['name'],
            'action' => (string)$r['action'],
            'site_ids' => is_array($ids) ? array_values(array_map('intval', $ids)) : [],
            'frequency' => (string)$r['frequency'],
            'run_at' => (string)($r['run_at'] ?? ''),
            'time_of_day' => (string)($r['time_of_day'] ?? ''),
            'weekday' => $r['weekday'] !== null ? (int)$r['weekday'] : null,
            'interval_minutes' => $r['interval_minutes'] !== null ? (int)$r['interval_minutes'] : null,
            'next_run_at' => (string)($r['next_run_at'] ?? ''),
            'status' => (string)$r['status'],
            'last_run_at' => (string)($r['last_run_at'] ?? ''),
            'last_status' => (string)($r['last_status'] ?? ''),
            'last_summary' => is_array($sum) ? $sum : null,
            'last_results' => is_array($res) ? $res : [],
            'run_count' => (int)$r['run_count'],
            'created_at' => (string)($r['created_at'] ?? ''),
            'updated_at' => (string)($r['updated_at'] ?? ''),
        ];
    }

    private static function timeSeconds(string $time): ?int
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m)) return null;
        return ((int)$m[1]) * 3600 + ((int)$m[2]) * 60;
    }

    /** @param array<string,mixed> $row */
    public static function nextAfterRow(array $row, int $nowTs): ?string
    {
        $freq = (string)($row['frequency'] ?? '');
        if ($freq === 'once') return null;
        if ($freq === 'interval') {
            $min = max(15, (int)($row['interval_minutes'] ?? 60));
            return date('Y-m-d H:i:s', $nowTs + $min * 60);
        }
        $sec = self::timeSeconds((string)($row['time_of_day'] ?? ''));
        if ($sec === null) return null;
        if ($freq === 'daily') {
            $todayMid = strtotime(date('Y-m-d', $nowTs) . ' 00:00:00');
            $ts = $todayMid + $sec;
            if ($ts <= $nowTs) $ts += 86400;
            return date('Y-m-d H:i:s', $ts);
        }
        if ($freq === 'weekly') {
            $target = (int)($row['weekday'] ?? 0);
            if ($target < 1 || $target > 7) return null;
            $todayMid = strtotime(date('Y-m-d', $nowTs) . ' 00:00:00');
            $daysAhead = ($target - (int)date('N', $nowTs) + 7) % 7;
            $ts = $todayMid + $daysAhead * 86400 + $sec;
            if ($ts <= $nowTs) $ts += 7 * 86400;
            return date('Y-m-d H:i:s', $ts);
        }
        return null;
    }

    /**
     * Plan olusturur. site_ids mevcut Fleet siteleri olmalidir.
     * @param array<string,mixed> $in name, action, site_ids[], frequency, run_at?, time_of_day?, weekday?, interval_minutes?
     * @return array<string,mixed>
     */
    public static function create(PDO $pdo, array $in): array
    {
        self::ensure($pdo);
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) throw new InvalidArgumentException('Plan name is required (1-120 characters).');
        $action = trim((string)($in['action'] ?? ''));
        if (!isset(FleetManager::ACTIONS[$action])) throw new InvalidArgumentException('Bilinmeyen Fleet aksiyonu.');
        $rawIds = is_array($in['site_ids'] ?? null) ? $in['site_ids'] : [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0)));
        if ($ids === []) throw new InvalidArgumentException('Select at least one site.');
        if (count($ids) > 50) throw new InvalidArgumentException('At most 50 sites can be selected per plan.');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id FROM fleet_sites WHERE id IN ($ph)");
        $st->execute($ids);
        $found = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        if (count($found) !== count($ids)) throw new InvalidArgumentException('Some of the selected sites are not in the Fleet list.');

        $freq = trim((string)($in['frequency'] ?? ''));
        if (!in_array($freq, self::FREQUENCIES, true)) throw new InvalidArgumentException('Frequency must be once, interval, daily or weekly.');
        $row = ['frequency' => $freq, 'time_of_day' => '', 'weekday' => null, 'interval_minutes' => null];
        $runAt = null;
        $nowTs = time();
        if ($freq === 'once') {
            $raw = trim((string)($in['run_at'] ?? ''));
            if ($raw === '') throw new InvalidArgumentException('Enter a date/time for a one-off plan.');
            $raw = str_replace('T', ' ', $raw);
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(?::\d{2})?$/', $raw)) throw new InvalidArgumentException('Date/time format is invalid (YYYY-MM-DD HH:MM).');
            $ts = strtotime($raw);
            if ($ts === false) throw new InvalidArgumentException('Date/time could not be parsed.');
            if ($ts <= $nowTs) throw new InvalidArgumentException('Pick a future date for a one-off plan.');
            $runAt = date('Y-m-d H:i:s', $ts);
            $row['run_at'] = $runAt;
            $row['next_run_at'] = $runAt;
        } elseif ($freq === 'interval') {
            $min = (int)($in['interval_minutes'] ?? 0);
            if ($min < 15 || $min > 10080) throw new InvalidArgumentException('The interval must be between 15 and 10080 minutes.');
            $row['interval_minutes'] = $min;
        } else {
            $tod = trim((string)($in['time_of_day'] ?? ''));
            if (self::timeSeconds($tod) === null) throw new InvalidArgumentException('Time format must be HH:MM.');
            $row['time_of_day'] = $tod;
            if ($freq === 'weekly') {
                $wd = (int)($in['weekday'] ?? 0);
                if ($wd < 1 || $wd > 7) throw new InvalidArgumentException('Day of week must be 1 (Monday) - 7 (Sunday).');
                $row['weekday'] = $wd;
            }
        }
        $next = $freq === 'once' ? $runAt : self::nextAfterRow($row, $nowTs);
        if ($next === null) throw new InvalidArgumentException('Next run time could not be calculated.');
        $pdo->prepare("INSERT INTO fleet_schedules (name, action, site_ids_json, frequency, run_at, time_of_day, weekday, interval_minutes, next_run_at, status, run_count, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,'active',0,NOW(),NOW())")
            ->execute([$name, $action, json_encode($ids), $freq, $runAt, $row['time_of_day'] !== '' ? $row['time_of_day'] : null, $row['weekday'], $row['interval_minutes'], $next]);
        return self::get($pdo, (int)$pdo->lastInsertId()) ?? [];
    }

    /** @return list<array<string,mixed>> */
    public static function listAll(PDO $pdo): array
    {
        return self::all($pdo);
    }

    /** @return list<array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        try {
            $rows = $pdo->query("SELECT * FROM fleet_schedules ORDER BY FIELD(status,'active','paused','done'), (next_run_at IS NULL), next_run_at ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map([self::class, 'out'], $rows);
    }

    /** @param array<string,mixed> $summary @return string */
    private static function statusFromSummary(array $summary): string
    {
        $total = (int)($summary['total'] ?? 0);
        $success = (int)($summary['success'] ?? 0);
        $failed = (int)($summary['failed'] ?? 0);
        $skipped = (int)($summary['skipped'] ?? 0);
        if ($total === 0) return 'skipped';
        if ($failed > 0) return $success > 0 ? 'partial' : 'failed';
        if ($skipped === $total) return 'skipped';
        return 'success';
    }

    /**
     * Vadesi gelen etkin planlari calistirir. Plan satiri transaction icinde
     * kilitlenir, sonraki calisma zamani onceden yazilir (cift calisma korumasi).
     * @return array{due:int,ran:int,items:list<array<string,mixed>>,summary:array<string,int>}
     */
    public static function runDue(PDO $pdo, string $storageDir, ?callable $http = null, ?int $nowTs = null): array
    {
        self::ensure($pdo);
        $nowTs = $nowTs ?? time();
        $nowStr = date('Y-m-d H:i:s', $nowTs);
        $st = $pdo->prepare("SELECT id FROM fleet_schedules WHERE status = 'active' AND next_run_at IS NOT NULL AND next_run_at <= ? ORDER BY next_run_at ASC, id ASC");
        $st->execute([$nowStr]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        $items = [];
        $allResults = [];
        foreach ($ids as $id) {
            $row = null;
            $started = false;
            if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $started = true; }
            try {
                $rSt = $pdo->prepare("SELECT * FROM fleet_schedules WHERE id = ? AND status = 'active' AND next_run_at IS NOT NULL AND next_run_at <= ? LIMIT 1 FOR UPDATE");
                $rSt->execute([$id, $nowStr]);
                $r = $rSt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($r)) {
                    if ($started) $pdo->commit();
                    continue;
                }
                $row = $r;
                $next = (string)$r['frequency'] === 'once' ? null : self::nextAfterRow($r, $nowTs);
                $newStatus = (string)$r['frequency'] === 'once' ? 'done' : 'active';
                $pdo->prepare('UPDATE fleet_schedules SET next_run_at = ?, status = ?, last_run_at = ?, run_count = run_count + 1, updated_at = NOW() WHERE id = ?')
                    ->execute([$next, $newStatus, $nowStr, $id]);
                if ($started) $pdo->commit();
            } catch (Throwable $e) {
                if ($started && $pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            $siteIds = json_decode((string)$row['site_ids_json'], true);
            $siteIds = is_array($siteIds) ? array_values(array_map('intval', $siteIds)) : [];
            $results = FleetManager::runActionAll($pdo, $storageDir, $siteIds, (string)$row['action'], $http);
            $summary = FleetManager::summarizeResults($results);
            $lastStatus = self::statusFromSummary($summary);
            $pdo->prepare('UPDATE fleet_schedules SET last_status = ?, last_summary_json = ?, last_results_json = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$lastStatus, json_encode($summary), json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
            $items[] = ['schedule_id' => $id, 'name' => (string)$row['name'], 'action' => (string)$row['action'], 'status' => $lastStatus, 'summary' => $summary, 'results' => $results];
            $allResults = array_merge($allResults, $results);
        }
        return ['due' => count($ids), 'ran' => count($items), 'items' => $items, 'summary' => FleetManager::summarizeResults($allResults)];
    }

    /**
     * Plani vadesini beklemeden hemen calistirir; aktif tekrarli planin
     * sonraki calisma zamani simdiden ileri alinir.
     * @return array<string,mixed>
     */
    public static function runNow(PDO $pdo, string $storageDir, int $id, ?callable $http = null): array
    {
        $raw = null;
        try {
            $st = $pdo->prepare('SELECT * FROM fleet_schedules WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($r)) $raw = $r;
        } catch (Throwable $e) {
        }
        if ($raw === null) throw new InvalidArgumentException('Scheduled plan not found.');
        $siteIds = json_decode((string)$raw['site_ids_json'], true);
        $siteIds = is_array($siteIds) ? array_values(array_map('intval', $siteIds)) : [];
        $results = FleetManager::runActionAll($pdo, $storageDir, $siteIds, (string)$raw['action'], $http);
        $summary = FleetManager::summarizeResults($results);
        $lastStatus = self::statusFromSummary($summary);
        $nowTs = time();
        $next = $raw['next_run_at'];
        $status = (string)$raw['status'];
        if ($status === 'active') {
            if ((string)$raw['frequency'] === 'once') {
                $next = null;
                $status = 'done';
            } else {
                $next = self::nextAfterRow($raw, $nowTs);
            }
        }
        $pdo->prepare('UPDATE fleet_schedules SET next_run_at = ?, status = ?, last_run_at = ?, last_status = ?, last_summary_json = ?, last_results_json = ?, run_count = run_count + 1, updated_at = NOW() WHERE id = ?')
            ->execute([$next, $status, date('Y-m-d H:i:s', $nowTs), $lastStatus, json_encode($summary), json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
        return ['schedule' => self::get($pdo, $id), 'results' => $results, 'summary' => $summary, 'last_status' => $lastStatus];
    }

    /** @return array<string,mixed> guncel plan */
    public static function toggle(PDO $pdo, int $id): array
    {
        $raw = null;
        try {
            $st = $pdo->prepare('SELECT * FROM fleet_schedules WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($r)) $raw = $r;
        } catch (Throwable $e) {
        }
        if ($raw === null) throw new InvalidArgumentException('Scheduled plan not found.');
        $status = (string)$raw['status'];
        if ($status === 'done') throw new InvalidArgumentException('A completed plan cannot be re-enabled.');
        if ($status === 'active') {
            $pdo->prepare("UPDATE fleet_schedules SET status = 'paused', updated_at = NOW() WHERE id = ?")->execute([$id]);
        } else {
            $next = $raw['next_run_at'];
            $nowTs = time();
            if ((string)$raw['frequency'] !== 'once' && ($next === null || $next === '' || $next <= date('Y-m-d H:i:s', $nowTs))) {
                $next = self::nextAfterRow($raw, $nowTs);
            }
            $pdo->prepare("UPDATE fleet_schedules SET status = 'active', next_run_at = ?, updated_at = NOW() WHERE id = ?")->execute([$next, $id]);
        }
        return self::get($pdo, $id) ?? [];
    }

    public static function delete(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('DELETE FROM fleet_schedules WHERE id = ?');
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }
}
