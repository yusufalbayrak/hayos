<?php
/**
 * MissingUrls - kayip URL (404) izleme.
 *
 * Yayindaki 404 sayfasindaki beacon, bulunamayan yolu `event=404` ile
 * track.php'ye bildirir; burada yol bazinda sayilir. Panelde (SEO Denetimi)
 * en cok istenen kayip adresler listelenir; tek tikla:
 *   - yonlendirme eklenir (settings.redirects_json + site_rebuild) ya da
 *   - "yoksay" isaretlenir (bilerek 404 donen adresler listeyi kalabalik
 *     etmesin).
 * Kimliksizdir: yalnizca yol, hit sayisi ve referrer host adi tutulur.
 */
declare(strict_types=1);

final class MissingUrls
{
    public const MAX_ROWS = 200;

    /** Yolu normalize eder: bosluk/kontrol karakteri ya da '..' varsa ''. */
    public static function normalize(string $path): string
    {
        $path = trim($path);
        if ($path === '') return '';
        $path = (string)preg_split('/[?#]/', $path)[0];
        if ($path === '' || $path[0] !== '/') $path = '/' . $path;
        if (str_contains($path, '..') || preg_match('/[\x00-\x1F\x7F\s]/', $path)) return '';
        $path = (string)preg_replace('#/+#', '/', $path);
        if ($path !== '/' && str_ends_with($path, '/')) $path = rtrim($path, '/');
        if (mb_strlen($path) > 190) $path = mb_substr($path, 0, 190);
        return $path === '/' ? '' : $path;
    }

    /** 404 bildirimini kaydeder (varsa hit artirir, yoksayilan durumu korunur). */
    public static function record(PDO $pdo, string $path, string $refHost = ''): bool
    {
        $path = self::normalize($path);
        if ($path === '') return false;
        $refHost = trim($refHost);
        if (mb_strlen($refHost) > 120) $refHost = mb_substr($refHost, 0, 120);
        try {
            $st = $pdo->prepare(
                'INSERT INTO missing_urls (path, hits, referrer_host) VALUES (?, 1, ?) '
                . 'ON DUPLICATE KEY UPDATE hits = hits + 1, '
                . 'referrer_host = IF(VALUES(referrer_host) IS NOT NULL AND VALUES(referrer_host) <> \'\', VALUES(referrer_host), referrer_host), '
                . 'status = IF(status = \'redirected\', status, IF(status = \'ignored\', \'ignored\', \'open\'))'
            );
            $st->execute([$path, $refHost !== '' ? $refHost : null]);
            return true;
        } catch (Throwable $e) {
            error_log('missing urls record: ' . $e->getMessage());
            return false;
        }
    }

    /** @return list<array<string,mixed>> en cok istenenler once */
    public static function listOpen(PDO $pdo, int $limit = self::MAX_ROWS): array
    {
        $limit = max(1, min(self::MAX_ROWS, $limit));
        try {
            $rows = $pdo->query(
                'SELECT id, path, hits, referrer_host, status, first_seen, last_seen FROM missing_urls '
                . "ORDER BY FIELD(status, 'open', 'redirected', 'ignored'), hits DESC, last_seen DESC LIMIT {$limit}"
            )->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array{open:int,ignored:int,redirected:int,total:int} */
    public static function counts(PDO $pdo): array
    {
        $out = ['open' => 0, 'ignored' => 0, 'redirected' => 0, 'total' => 0];
        try {
            foreach ($pdo->query('SELECT status, COUNT(*) c FROM missing_urls GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['status'] ?? '');
                if (isset($out[$k])) $out[$k] = (int)$r['c'];
                $out['total'] += (int)$r['c'];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /** Durumu gunceller (ignored | open). */
    public static function setStatus(PDO $pdo, int $id, string $status): bool
    {
        if (!in_array($status, ['open', 'ignored', 'redirected'], true)) return false;
        try {
            $st = $pdo->prepare('UPDATE missing_urls SET status = ? WHERE id = ?');
            $st->execute([$status, $id]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Yonlendirme kuralini kaydeder (varsa ayni kaynak guncellenir). @return bool basarili mi */
    public static function addRedirect(PDO $pdo, string $from, string $to): bool
    {
        $from = self::normalize($from);
        $to = trim($to);
        $toLocal = preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $to) === 1;
        $toRemote = preg_match('#^https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+$#i', $to) === 1;
        if ($from === '' || $from === '/' || (!$toLocal && !$toRemote) || $from === $to) return false;
        try {
            $st = $pdo->prepare("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1");
            $st->execute();
            $list = json_decode((string)$st->fetchColumn(), true);
            if (!is_array($list)) $list = [];
            $changed = false;
            foreach ($list as &$row) {
                if (is_array($row) && strtolower(trim((string)($row['from'] ?? ''))) === strtolower($from)) {
                    $row['to'] = $to;
                    $changed = true;
                    break;
                }
            }
            unset($row);
            if (!$changed) $list[] = ['from' => $from, 'to' => $to];
            if (count($list) > 2000) return false;
            $up = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
            $up->execute(['redirects_json', json_encode(array_values($list), JSON_UNESCAPED_SLASHES)]);
            return true;
        } catch (Throwable $e) {
            error_log('missing urls redirect: ' . $e->getMessage());
            return false;
        }
    }
}
