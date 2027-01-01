<?php
// Fleet yoneticisi: bir HayOS sitesinin kendi Fleet anahtarini uretir ve
// durum ozetini yayinlar; merkezi panel diger siteleri ekler, anahtari sifreli
// saklar ve /api/fleet/agent ucundan saglik + magaza/SEO/GEO ozeti toplar.
declare(strict_types=1);

require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/GscClient.php';
require_once __DIR__ . '/LicenseManager.php';

final class FleetManager
{
    public const STATUSES = ['pending', 'online', 'offline'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS fleet_sites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            url VARCHAR(190) NOT NULL,
            panel_url VARCHAR(255) NULL,
            key_enc LONGTEXT NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            last_seen_at DATETIME NULL,
            last_error TEXT NULL,
            meta_json MEDIUMTEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_fleet_url (url),
            KEY idx_fleet_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function setting(PDO $pdo, string $key): string
    {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            return trim((string)$st->fetchColumn());
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function saveSetting(PDO $pdo, string $key, string $value): void
    {
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$key, $value]);
    }

    // --- Bu sitenin Fleet anahtari (agent tarafi) ---

    public static function siteKey(PDO $pdo): string
    {
        return self::setting($pdo, 'fleet_key');
    }

    /** Yeni anahtar uretir ve kaydeder (eski anahtar gecersiz olur). */
    public static function rotateKey(PDO $pdo): string
    {
        $key = 'hf_' . bin2hex(random_bytes(24));
        self::saveSetting($pdo, 'fleet_key', $key);
        return $key;
    }

    public static function verifyKey(PDO $pdo, string $provided): bool
    {
        $expected = self::siteKey($pdo);
        return $expected !== '' && $provided !== '' && hash_equals($expected, trim($provided));
    }

    /**
     * Sitenin kendi durum ozeti (agent yaniti). Tablolar yoksa sifir/null.
     * @return array<string,mixed>
     */
    public static function agentPayload(PDO $pdo, string $storageDir, ?array $config = null): array
    {
        if ($config === null) {
            $f = dirname(__DIR__, 2) . '/config/defaults.php';
            $config = is_file($f) ? (array)require $f : [];
        }
        $site = [];
        try {
            $st = $pdo->query("SELECT k, v FROM settings WHERE k IN ('site_name','domain','active_theme')");
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $site[(string)$k] = (string)$v;
        } catch (Throwable $e) {
        }
        if (trim((string)($site['active_theme'] ?? '')) === '') {
            try {
                $theme = (string)$pdo->query("SELECT slug FROM themes WHERE status = 'active' ORDER BY id DESC LIMIT 1")->fetchColumn();
                if ($theme !== '') $site['active_theme'] = $theme;
            } catch (Throwable $e) {
            }
        }
        $release = null;
        $releaseAt = null;
        $relRoot = rtrim($storageDir, '/') . '/releases';
        if (is_dir($relRoot)) {
            $dirs = [];
            foreach (scandir($relRoot) ?: [] as $d) {
                if ($d === '.' || $d === '..') continue;
                $p = $relRoot . '/' . $d;
                if (is_dir($p)) $dirs[$d] = (int)@filemtime($p);
            }
            if ($dirs !== []) {
                arsort($dirs);
                $release = (string)array_key_first($dirs);
                $releaseAt = date('c', (int)reset($dirs));
            }
        }
        $count = static function (PDO $pdo, string $sql): int {
            try {
                return (int)$pdo->query($sql)->fetchColumn();
            } catch (Throwable $e) {
                return 0;
            }
        };
        $readScore = static function (string $file): ?int {
            if (!is_file($file)) return null;
            $j = json_decode((string)@file_get_contents($file), true);
            $s = is_array($j) ? ($j['summary']['score'] ?? null) : null;
            return is_numeric($s) ? (int)$s : null;
        };
        $seoDir = rtrim($storageDir, '/') . '/seo';
        return [
            'site_name' => (string)($site['site_name'] ?? ''),
            'domain' => (string)($site['domain'] ?? ''),
            'version' => (string)($config['product']['version'] ?? '0.1.0'),
            'theme' => (string)($site['active_theme'] ?? ''),
            'release' => $release,
            'release_at' => $releaseAt,
            'plugins_enabled' => $count($pdo, 'SELECT COUNT(*) FROM plugins WHERE enabled = 1'),
            'seo_score' => $readScore($seoDir . '/audit-latest.json'),
            'geo_score' => $readScore($seoDir . '/geo-audit-latest.json'),
            'orders_paid' => $count($pdo, "SELECT COUNT(*) FROM store_orders WHERE status = 'paid'"),
            'pending_submissions' => $count($pdo, "SELECT COUNT(*) FROM store_submissions WHERE status = 'pending'"),
            'pending_payouts' => $count($pdo, "SELECT COUNT(*) FROM seller_payouts WHERE status = 'requested'"),
            'time' => date('c'),
        ];
    }

    // --- Hub tarafi: bagli siteler ---

    /**
     * Site adresini normalize eder: https her yerde, http yalnizca loopback
     * (yerel gelistirme) icin kabul edilir. Sema yoksa https eklenir.
     */
    public static function normalizeUrl(string $url, int $max = 255, bool $allowPath = true): ?string
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > $max) return null;
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) $url = 'https://' . $url;
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host'])) return null;
        if (isset($p['user']) || isset($p['pass'])) return null;
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $host = strtolower((string)$p['host']);
        $loop = $host === 'localhost' || str_ends_with($host, '.localhost') || in_array($host, ['127.0.0.1', '[::1]', '::1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $loop)) return null;
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host)) return null;
        $port = isset($p['port']) ? ':' . (int)$p['port'] : '';
        $path = $allowPath && !empty($p['path']) ? rtrim((string)$p['path'], '/') : '';
        $out = $scheme . '://' . $host . $port . $path;
        return $out;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> maskeli */
    private static function out(PDO $pdo, string $storageDir, array $row): array
    {
        $tail = '';
        try {
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->decryptCredentials((string)($row['key_enc'] ?? ''));
            $k = (string)($c['key'] ?? '');
            if ($k !== '') $tail = '…' . substr($k, -6);
        } catch (Throwable $e) {
        }
        $meta = json_decode((string)($row['meta_json'] ?? ''), true);
        return [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'url' => (string)$row['url'],
            'panel_url' => (string)($row['panel_url'] ?? ''),
            'status' => (string)$row['status'],
            'last_seen_at' => (string)($row['last_seen_at'] ?? ''),
            'last_error' => (string)($row['last_error'] ?? ''),
            'meta' => is_array($meta) ? $meta : [],
            'key_tail' => $tail,
            'created_at' => (string)($row['created_at'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
        ];
    }

    /** @return array<string,mixed> normalize edilmis agent meta */
    private static function parseMeta(array $data): array
    {
        return [
            'site_name' => mb_substr(trim((string)($data['site_name'] ?? '')), 0, 120),
            'domain' => mb_substr(trim((string)($data['domain'] ?? '')), 0, 190),
            'version' => mb_substr(trim((string)($data['version'] ?? '')), 0, 40),
            'theme' => mb_substr(trim((string)($data['theme'] ?? '')), 0, 80),
            'release' => ($data['release'] ?? null) !== null && ($data['release'] ?? '') !== '' ? mb_substr((string)$data['release'], 0, 120) : null,
            'release_at' => ($data['release_at'] ?? null) !== null && ($data['release_at'] ?? '') !== '' ? mb_substr((string)$data['release_at'], 0, 40) : null,
            'plugins_enabled' => max(0, (int)($data['plugins_enabled'] ?? 0)),
            'seo_score' => is_numeric($data['seo_score'] ?? null) ? (int)$data['seo_score'] : null,
            'geo_score' => is_numeric($data['geo_score'] ?? null) ? (int)$data['geo_score'] : null,
            'orders_paid' => max(0, (int)($data['orders_paid'] ?? 0)),
            'pending_submissions' => max(0, (int)($data['pending_submissions'] ?? 0)),
            'pending_payouts' => max(0, (int)($data['pending_payouts'] ?? 0)),
            'time' => mb_substr((string)($data['time'] ?? ''), 0, 40),
        ];
    }

    /** @return array<string,mixed>|null ham satir */
    private static function raw(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM fleet_sites WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /** @return list<array<string,mixed>> */
    public static function listSites(PDO $pdo, string $storageDir): array
    {
        try {
            $rows = $pdo->query('SELECT * FROM fleet_sites ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map(static fn(array $r): array => self::out($pdo, $storageDir, $r), $rows);
    }

    /** @return array<string,mixed>|null */
    public static function getSite(PDO $pdo, string $storageDir, int $id): ?array
    {
        $row = self::raw($pdo, $id);
        return $row !== null ? self::out($pdo, $storageDir, $row) : null;
    }

    /**
     * Siteyi ekler (durum: pending). Anahtar sifreli saklanir.
     * @param array<string,mixed> $in name, url, panel_url?, key
     * @return array<string,mixed>
     */
    public static function addSite(PDO $pdo, string $storageDir, array $in): array
    {
        self::ensure($pdo);
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) throw new InvalidArgumentException('Site name is required (1-120 characters).');
        $url = self::normalizeUrl((string)($in['url'] ?? ''), 190);
        if ($url === null) throw new InvalidArgumentException('Site URL must be a secure https address (http://127.0.0.1 or http://localhost accepted for local development).');
        $panelRaw = trim((string)($in['panel_url'] ?? ''));
        $panelUrl = $panelRaw === '' ? '' : (self::normalizeUrl($panelRaw, 255) ?? '');
        if ($panelRaw !== '' && $panelUrl === '') throw new InvalidArgumentException('Panel URL is invalid.');
        $key = trim((string)($in['key'] ?? ''));
        if (strlen($key) < 16 || strlen($key) > 200) throw new InvalidArgumentException('Fleet key must be 16-200 characters.');
        $vault = new IntegrationVault($pdo, $storageDir);
        $enc = $vault->encryptCredentials(['key' => $key]);
        try {
            $pdo->prepare("INSERT INTO fleet_sites (name, url, panel_url, key_enc, status, created_at, updated_at) VALUES (?,?,?,?,'pending',NOW(),NOW())")
                ->execute([$name, $url, $panelUrl !== '' ? $panelUrl : null, $enc]);
        } catch (PDOException $e) {
            if (str_contains(strtolower($e->getMessage()), 'duplicate')) throw new InvalidArgumentException('Bu adres zaten Fleet listesinde.');
            throw $e;
        }
        $row = self::raw($pdo, (int)$pdo->lastInsertId());
        return self::out($pdo, $storageDir, $row ?? []);
    }

    public static function deleteSite(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('DELETE FROM fleet_sites WHERE id = ?');
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    /**
     * Bir siteyi /api/fleet/agent ucundan yoklar; sonucu kaydeder.
     * @return array<string,mixed> guncel site kaydi
     */
    public static function pingSite(PDO $pdo, string $storageDir, int $id, ?callable $http = null, ?string $endpoint = null): array
    {
        $row = self::raw($pdo, $id);
        if ($row === null) throw new InvalidArgumentException('Fleet site not found.');
        $key = '';
        try {
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->decryptCredentials((string)$row['key_enc']);
            $key = (string)($c['key'] ?? '');
        } catch (Throwable $e) {
        }
        $endpoint = $endpoint ?? (rtrim((string)$row['url'], '/') . '/api/fleet/agent');
        $http = $http ?? [GscClient::class, 'http'];
        $status = 'offline';
        $error = '';
        $meta = [];
        try {
            if ($key === '') throw new RuntimeException('Fleet key could not be decrypted.');
            $res = $http('GET', $endpoint, ['Accept: application/json', 'X-Fleet-Key: ' . $key], '', 10);
            $code = (int)($res['status'] ?? 0);
            $json = json_decode((string)($res['body'] ?? ''), true);
            if ($code !== 200) {
                $error = 'HTTP ' . $code;
                $serverMsg = is_array($json) ? (string)($json['message'] ?? $json['error'] ?? '') : '';
                if ($serverMsg !== '') $error .= ' (' . mb_substr($serverMsg, 0, 120) . ')';
            } elseif (!is_array($json) || empty($json['ok']) || !is_array($json['data'] ?? null)) {
                $error = 'Agent response is invalid.';
            } else {
                $meta = self::parseMeta((array)$json['data']);
                $status = 'online';
            }
        } catch (Throwable $e) {
            $error = 'Connection error: ' . mb_substr($e->getMessage(), 0, 160);
        }
        if ($status === 'online') {
            $pdo->prepare("UPDATE fleet_sites SET status='online', last_seen_at=NOW(), last_error=NULL, meta_json=?, updated_at=NOW() WHERE id=?")
                ->execute([json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
        } else {
            $pdo->prepare("UPDATE fleet_sites SET status='offline', last_error=?, updated_at=NOW() WHERE id=?")
                ->execute([$error !== '' ? $error : 'Could not connect.', $id]);
        }
        return self::getSite($pdo, $storageDir, $id) ?? [];
    }

    public const ACTIONS = ['rebuild' => 'Republish', 'cache_purge' => 'Purge Cloudflare cache'];

    /**
     * Secili bir sitede izinli bir Fleet aksiyonu calistirir (POST /api/fleet/agent).
     * Agent yaniti: {ok:true, data:{...}, action:{action, ok, skipped, message, result}}
     * @return array{site_id:int,site_name:string,action:string,status:string,message:string,release:?string}
     */
    public static function runAction(PDO $pdo, string $storageDir, int $id, string $action, ?callable $http = null, ?string $endpoint = null): array
    {
        if (!isset(self::ACTIONS[$action])) throw new InvalidArgumentException('Bilinmeyen Fleet aksiyonu.');
        $row = self::raw($pdo, $id);
        if ($row === null) throw new InvalidArgumentException('Fleet site not found.');
        $key = '';
        try {
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->decryptCredentials((string)$row['key_enc']);
            $key = (string)($c['key'] ?? '');
        } catch (Throwable $e) {
        }
        $endpoint = $endpoint ?? (rtrim((string)$row['url'], '/') . '/api/fleet/agent');
        $http = $http ?? [GscClient::class, 'http'];
        $result = ['site_id' => (int)$row['id'], 'site_name' => (string)$row['name'], 'action' => $action, 'status' => 'failed', 'message' => '', 'release' => null];
        try {
            if ($key === '') throw new RuntimeException('Fleet key could not be decrypted.');
            $res = $http('POST', $endpoint, [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-Fleet-Key: ' . $key,
            ], json_encode(['action' => $action]), 60);
            $code = (int)($res['status'] ?? 0);
            $json = json_decode((string)($res['body'] ?? ''), true);
            if ($code !== 200) {
                $serverMsg = is_array($json) ? (string)($json['message'] ?? $json['error'] ?? '') : '';
                $result['message'] = 'HTTP ' . $code . ($serverMsg !== '' ? ' (' . mb_substr($serverMsg, 0, 140) . ')' : '');
                return $result;
            }
            if (!is_array($json) || empty($json['ok']) || !is_array($json['action'] ?? null)) {
                $result['message'] = 'Agent action response is invalid.';
                return $result;
            }
            $act = $json['action'];
            $ok = !empty($act['ok']);
            $skipped = !empty($act['skipped']);
            $result['status'] = $ok ? 'success' : ($skipped ? 'skipped' : 'failed');
            $result['message'] = mb_substr(trim((string)($act['message'] ?? ($ok ? 'Completed.' : 'Action failed.'))), 0, 300);
            if (isset($act['result']['release']) && $act['result']['release'] !== '') $result['release'] = mb_substr((string)$act['result']['release'], 0, 120);
            if (is_array($json['data'] ?? null)) {
                $pdo->prepare("UPDATE fleet_sites SET status='online', last_seen_at=NOW(), last_error=NULL, meta_json=?, updated_at=NOW() WHERE id=?")
                    ->execute([json_encode(self::parseMeta($json['data']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
            }
        } catch (Throwable $e) {
            $result['message'] = 'Connection error: ' . mb_substr($e->getMessage(), 0, 160);
            try {
                $pdo->prepare("UPDATE fleet_sites SET status='offline', last_error=?, updated_at=NOW() WHERE id=?")->execute([$result['message'], $id]);
            } catch (Throwable $ignored) {
            }
        }
        return $result;
    }

    /**
     * Birden cok sitede ayni aksiyonu sirayla calistirir.
     * @param list<int> $ids
     * @return list<array<string,mixed>> sonuc listesi
     */
    public static function runActionAll(PDO $pdo, string $storageDir, array $ids, string $action, ?callable $http = null): array
    {
        if (!isset(self::ACTIONS[$action])) throw new InvalidArgumentException('Bilinmeyen Fleet aksiyonu.');
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
        if ($ids === []) throw new InvalidArgumentException('Select at least one site.');
        if (count($ids) > 50) throw new InvalidArgumentException('At most 50 sites can be selected at once.');
        $out = [];
        foreach ($ids as $id) {
            try {
                $out[] = self::runAction($pdo, $storageDir, $id, $action, $http);
            } catch (Throwable $e) {
                $out[] = ['site_id' => $id, 'site_name' => '#' . $id, 'action' => $action, 'status' => 'failed', 'message' => $e->getMessage(), 'release' => null];
            }
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $results @return array{total:int,success:int,skipped:int,failed:int} */
    public static function summarizeResults(array $results): array
    {
        $s = ['total' => count($results), 'success' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($results as $r) {
            $st = (string)($r['status'] ?? 'failed');
            if (isset($s[$st]) && $st !== 'total') $s[$st]++;
        }
        return $s;
    }

    /** @return list<array<string,mixed>> */
    public static function pingAll(PDO $pdo, string $storageDir, ?callable $http = null): array
    {
        self::ensure($pdo);
        try {
            $ids = $pdo->query('SELECT id FROM fleet_sites ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            try {
                $out[] = self::pingSite($pdo, $storageDir, (int)$id, $http);
            } catch (Throwable $e) {
                $out[] = ['id' => (int)$id, 'status' => 'offline', 'last_error' => $e->getMessage()];
            }
        }
        return $out;
    }
}
