<?php
/**
 * GeoProviders - GEO coklu AI saglayici profilleri (geo_providers tablosu).
 *
 * Her profil bir motor icin OpenAI uyumlu /chat/completions ucu tanimlar:
 * name, engine (GeoStore::ENGINES anahtari), base_url (https), model, api_key.
 * API anahtari IntegrationVault sifrelemesiyle (storage/.vault-key) saklanir;
 * list() cikisinda asla anahtar donmez (yalniz has_key bayragi).
 * Aktif profiller arasinda ayni motor iki kez olamaz (geo_runs tekil anahtari
 * prompt_id+period+engine oldugu icin kayitlar cakismasin).
 */
declare(strict_types=1);

final class GeoProviders
{
    public const MAX = 6;

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS geo_providers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            engine VARCHAR(24) NOT NULL DEFAULT 'other',
            base_url VARCHAR(255) NOT NULL,
            model VARCHAR(80) NOT NULL,
            api_key_enc TEXT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            last_run DATETIME NULL,
            last_result VARCHAR(500) NOT NULL DEFAULT '',
            last_test VARCHAR(200) NOT NULL DEFAULT '',
            last_test_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_geo_provider_engine (engine)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Eski kurulumlar icin test kolonlari (idempotent).
        try {
            if (!$pdo->query("SHOW COLUMNS FROM geo_providers LIKE 'last_test'")->fetch()) {
                $pdo->exec("ALTER TABLE geo_providers ADD COLUMN last_test VARCHAR(200) NOT NULL DEFAULT '' AFTER last_result, ADD COLUMN last_test_at DATETIME NULL AFTER last_test");
            }
        } catch (Throwable $e) {
        }
    }

    private static function vault(PDO $pdo, string $storageDir): IntegrationVault
    {
        require_once __DIR__ . '/IntegrationVault.php';
        return new IntegrationVault($pdo, $storageDir);
    }

    /** Panel listesi: anahtar donmez, has_key bayragi verir. @return list<array<string,mixed>> */
    public static function list(PDO $pdo): array
    {
        self::ensure($pdo);
        $rows = $pdo->query('SELECT id, name, engine, base_url, model, active, last_run, last_result, last_test, last_test_at, created_at, (api_key_enc IS NOT NULL AND api_key_enc <> \'\') AS has_key FROM geo_providers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'engine' => (string)$r['engine'],
                'base_url' => (string)$r['base_url'],
                'model' => (string)$r['model'],
                'active' => !empty($r['active']),
                'has_key' => !empty($r['has_key']),
                'last_run' => $r['last_run'] !== null ? (string)$r['last_run'] : null,
                'last_result' => (string)($r['last_result'] ?? ''),
                'last_test' => (string)($r['last_test'] ?? ''),
                'last_test_at' => $r['last_test_at'] !== null ? (string)$r['last_test_at'] : null,
            ];
        }
        return $out;
    }

    /**
     * Yeni profil ekler veya mevcut profili gunceller (api_key bos gelirse
     * eskisi korunur). Hata durumunda ['ok'=>false,'error'=>mesaj] doner.
     * @param array<string,mixed> $in
     * @return array{ok:bool,error?:string,id?:int}
     */
    public static function save(PDO $pdo, array $in, string $storageDir): array
    {
        self::ensure($pdo);
        $id = (int)($in['id'] ?? 0);
        $name = trim((string)($in['name'] ?? ''));
        $engine = trim((string)($in['engine'] ?? 'other'));
        $base = rtrim(trim((string)($in['base_url'] ?? '')), '/');
        $model = trim((string)($in['model'] ?? ''));
        $apiKey = trim((string)($in['api_key'] ?? ''));
        $active = !empty($in['active']) || $id === 0;

        if ($name === '' || mb_strlen($name) > 80) return ['ok' => false, 'error' => 'Profile name is required (max 80 characters)'];
        if (!isset(GeoStore::ENGINES[$engine])) return ['ok' => false, 'error' => 'Invalid engine'];
        if ($base === '' || !preg_match('#^https://[^\s/]+#i', $base)) return ['ok' => false, 'error' => 'API URL must start with https://'];
        if ($model === '' || mb_strlen($model) > 80) return ['ok' => false, 'error' => 'Model is required'];
        if ($apiKey !== '' && mb_strlen($apiKey) > 400) return ['ok' => false, 'error' => 'API key is too long'];

        if ($id <= 0) {
            $count = (int)$pdo->query('SELECT COUNT(*) FROM geo_providers')->fetchColumn();
            if ($count >= self::MAX) return ['ok' => false, 'error' => 'En fazla ' . self::MAX . 'profile can be defined'];
            if ($apiKey === '') return ['ok' => false, 'error' => 'An API key is required for a new profile'];
        } else {
            $st = $pdo->prepare('SELECT id FROM geo_providers WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            if ((int)$st->fetchColumn() !== $id) return ['ok' => false, 'error' => 'Profile not found'];
        }
        if ($active) {
            $dup = $pdo->prepare('SELECT id FROM geo_providers WHERE engine = ? AND active = 1 AND id <> ? LIMIT 1');
            $dup->execute([$engine, $id]);
            if ((int)$dup->fetchColumn() > 0) return ['ok' => false, 'error' => 'An active profile already exists for this engine (close it first)'];
        }

        $enc = null;
        if ($apiKey !== '') {
            $enc = self::vault($pdo, $storageDir)->encryptCredentials(['api_key' => $apiKey]);
        }
        if ($id <= 0) {
            $pdo->prepare('INSERT INTO geo_providers (name, engine, base_url, model, api_key_enc, active) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$name, $engine, $base, $model, $enc, $active ? 1 : 0]);
            return ['ok' => true, 'id' => (int)$pdo->lastInsertId()];
        }
        if ($enc !== null) {
            $pdo->prepare('UPDATE geo_providers SET name = ?, engine = ?, base_url = ?, model = ?, api_key_enc = ?, active = ? WHERE id = ?')
                ->execute([$name, $engine, $base, $model, $enc, $active ? 1 : 0, $id]);
        } else {
            $pdo->prepare('UPDATE geo_providers SET name = ?, engine = ?, base_url = ?, model = ?, active = ? WHERE id = ?')
                ->execute([$name, $engine, $base, $model, $active ? 1 : 0, $id]);
        }
        return ['ok' => true, 'id' => $id];
    }

    public static function toggle(PDO $pdo, int $id, bool $active): bool
    {
        self::ensure($pdo);
        if ($active) {
            $st = $pdo->prepare('SELECT engine FROM geo_providers WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $engine = (string)$st->fetchColumn();
            if ($engine === '') return false;
            $dup = $pdo->prepare('SELECT id FROM geo_providers WHERE engine = ? AND active = 1 AND id <> ? LIMIT 1');
            $dup->execute([$engine, $id]);
            if ((int)$dup->fetchColumn() > 0) return false;
        }
        $pdo->prepare('UPDATE geo_providers SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
        return true;
    }

    public static function delete(PDO $pdo, int $id): void
    {
        self::ensure($pdo);
        $pdo->prepare('DELETE FROM geo_providers WHERE id = ?')->execute([$id]);
    }

    /**
     * Tek profil, anahtar cozulmus halde (panel "Baglantiyi test et" icin).
     * @return array{id:int,name:string,engine:string,base_url:string,model:string,api_key:string}|null
     */
    public static function find(PDO $pdo, string $storageDir, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, name, engine, base_url, model, api_key_enc FROM geo_providers WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $key = '';
        if (!empty($r['api_key_enc'])) {
            try {
                $c = self::vault($pdo, $storageDir)->decryptCredentials((string)$r['api_key_enc']);
                $key = trim((string)($c['api_key'] ?? ''));
            } catch (Throwable $e) {
                $key = '';
            }
        }
        return [
            'id' => (int)$r['id'],
            'name' => (string)$r['name'],
            'engine' => (string)$r['engine'],
            'base_url' => rtrim(trim((string)$r['base_url']), '/'),
            'model' => trim((string)$r['model']),
            'api_key' => $key,
        ];
    }

    /**
     * Olcum icin aktif profiller (anahtar cozulmus halde).
     * @return list<array{id:int,name:string,engine:string,base_url:string,model:string,api_key:string}>
     */
    public static function active(PDO $pdo, string $storageDir): array
    {
        self::ensure($pdo);
        $rows = $pdo->query('SELECT id, name, engine, base_url, model, api_key_enc FROM geo_providers WHERE active = 1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) return [];
        $vault = self::vault($pdo, $storageDir);
        $out = [];
        foreach ($rows as $r) {
            $key = '';
            if (!empty($r['api_key_enc'])) {
                try {
                    $c = $vault->decryptCredentials((string)$r['api_key_enc']);
                    $key = trim((string)($c['api_key'] ?? ''));
                } catch (Throwable $e) {
                    $key = '';
                }
            }
            $base = rtrim(trim((string)$r['base_url']), '/');
            if ($base === '' || $key === '' || trim((string)$r['model']) === '') continue;
            if (!preg_match('#^https://#i', $base)) continue;
            $engine = (string)$r['engine'];
            if (!isset(GeoStore::ENGINES[$engine])) $engine = 'other';
            $out[] = [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'engine' => $engine,
                'base_url' => $base,
                'model' => trim((string)$r['model']),
                'api_key' => $key,
            ];
        }
        return $out;
    }

    /** Profil baglanti testi sonucunu kaydeder (olcum alanlarina dokunmaz). */
    public static function markTest(PDO $pdo, int $id, array $res): void
    {
        if ($id <= 0) return;
        $txt = !empty($res['ok'])
            ? 'test ok' . (isset($res['ms']) ? ' · ' . (int)$res['ms'] . ' ms' : '') . (($res['model'] ?? '') !== '' ? ' · ' . (string)$res['model'] : '')
            : 'test error: ' . (string)($res['error'] ?? 'bilinmiyor');
        $pdo->prepare('UPDATE geo_providers SET last_test = ?, last_test_at = NOW() WHERE id = ?')
            ->execute([mb_substr($txt, 0, 200), $id]);
    }

    /** Profilin son calisma bilgisini gunceller. */
    public static function markRun(PDO $pdo, int $id, string $summary): void
    {
        $pdo->prepare('UPDATE geo_providers SET last_run = NOW(), last_result = ? WHERE id = ?')
            ->execute([mb_substr($summary, 0, 500), $id]);
    }
}
