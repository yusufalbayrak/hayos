<?php
// Eklenti yoneticisi: manifest dogrulama, kurulum (ZIP), etkinlestirme,
// ayarlar, kaldirma ve durum takibi. Yukleme app/Support/Plugins::boot()'da.
// Guven modeli: yuklenen eklenti PHP kodu yoneticinin onayladigi koddur;
// manifest 'capabilities' beyani bir sozlesmedir (hooks kapisi Hooks'ta zorlanir).
declare(strict_types=1);

final class PluginManager
{
    public const CAPABILITIES = ['hooks', 'content.read', 'content.write', 'settings', 'http', 'assets', 'admin'];
    public const SETTING_TYPES = ['text', 'textarea', 'toggle', 'number', 'select', 'url', 'email'];
    public const MANIFEST_FILE = 'plugin.json';
    public const MAX_ZIP_BYTES = 20971520;   // 20 MB
    public const MAX_UNZIPPED_BYTES = 52428800; // 50 MB
    public const MAX_ZIP_FILES = 2000;

    private PDO $pdo;
    private string $dir;

    public function __construct(PDO $pdo, string $pluginsDir)
    {
        $this->pdo = $pdo;
        $this->dir = rtrim($pluginsDir, '/');
        self::ensure($pdo);
    }

    /** Tablo yoksa olusturur (migration 063 + taze kurulum korumasi). */
    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS plugins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL DEFAULT '',
            version VARCHAR(32) NOT NULL DEFAULT '',
            author VARCHAR(120) NOT NULL DEFAULT '',
            description TEXT NULL,
            manifest_json LONGTEXT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'disabled',
            error_message TEXT NULL,
            settings_json LONGTEXT NULL,
            installed_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_plugins_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function slugValid(string $slug): bool
    {
        return (bool)preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug);
    }

    /**
     * Manifest normalizasyonu + dogrulama.
     * @param array<string,mixed> $raw
     * @param string|null $baseDir verilirse giris dosyasi varligi da kontrol edilir
     * @return array{ok:bool,error:string,manifest:array<string,mixed>}
     */
    public static function normalizeManifest(string $slug, array $raw, ?string $baseDir = null): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e, 'manifest' => []];
        if (!self::slugValid($slug)) return $fail('slug format is invalid');
        $mSlug = trim((string)($raw['slug'] ?? ''));
        if ($mSlug === '' || $mSlug !== $slug) return $fail('manifest slug klasor adiyla ayni degil');
        $name = trim((string)($raw['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) return $fail('name zorunlu (1-120 karakter)');
        $version = trim((string)($raw['version'] ?? ''));
        if (!preg_match('/^\d+\.\d+(?:\.\d+)?(?:[-.+][A-Za-z0-9.-]+)?$/', $version)) return $fail('version is invalid (e.g. 1.0.0)');
        $author = trim((string)($raw['author'] ?? ''));
        if (mb_strlen($author) > 120) $author = mb_substr($author, 0, 120);
        $description = trim((string)($raw['description'] ?? ''));
        if (mb_strlen($description) > 1000) $description = mb_substr($description, 0, 1000);
        $entry = trim((string)($raw['entry'] ?? 'plugin.php'));
        if (!preg_match('/^[a-z0-9][a-z0-9_.-]{0,64}\.php$/', $entry)) return $fail('entry format is invalid (.php, no subdirectory)');
        if ($baseDir !== null) {
            $realBase = realpath($baseDir);
            $realEntry = realpath($baseDir . '/' . $entry);
            if ($realBase === false || $realEntry === false || !str_starts_with($realEntry, $realBase . DIRECTORY_SEPARATOR) || !is_file($realEntry)) {
                return $fail('entry file not found: ' . $entry);
            }
        }
        $caps = [];
        foreach ((array)($raw['capabilities'] ?? []) as $c) {
            if (!is_string($c)) return $fail('capabilities must be an array');
            $c = trim($c);
            if ($c === '') continue;
            if (!in_array($c, self::CAPABILITIES, true)) return $fail('bilinmeyen yetenek: ' . $c);
            $caps[$c] = true;
        }
        $caps = array_keys($caps);
        sort($caps);
        $settings = [];
        $seen = [];
        $rawSettings = $raw['settings'] ?? [];
        if (!is_array($rawSettings)) return $fail('settings must be an array');
        if (count($rawSettings) > 20) return $fail('at most 20 setting fields');
        foreach ($rawSettings as $f) {
            if (!is_array($f)) return $fail('setting field must be an object');
            $key = trim((string)($f['key'] ?? ''));
            if (!preg_match('/^[a-z][a-z0-9_]{0,40}$/', $key)) return $fail('setting key is invalid: ' . $key);
            if (isset($seen[$key])) return $fail('duplicate setting key: ' . $key);
            $seen[$key] = true;
            $type = trim((string)($f['type'] ?? 'text'));
            if (!in_array($type, self::SETTING_TYPES, true)) return $fail('setting type is invalid: ' . $type);
            $label = trim((string)($f['label'] ?? $key));
            if (mb_strlen($label) > 120) $label = mb_substr($label, 0, 120);
            $def = $f['default'] ?? match ($type) {
                'toggle' => false,
                'number' => 0,
                default => '',
            };
            $err = '';
            $item = ['key' => $key, 'type' => $type, 'label' => $label, 'default' => self::castSetting($type, $def, null, $err)];
            if (isset($err) && $err !== '') return $fail("setting default is invalid ($key): $err");
            if ($type === 'select') {
                $opts = [];
                foreach ((array)($f['options'] ?? []) as $o) {
                    if (is_scalar($o)) $opts[] = (string)$o;
                }
                if ($opts === []) return $fail("select ayari secenek istiyor: $key");
                $item['options'] = array_slice($opts, 0, 50);
                if (!in_array((string)$item['default'], $item['options'], true)) $item['default'] = $item['options'][0];
            }
            if (isset($f['help']) && is_string($f['help'])) $item['help'] = mb_substr(trim($f['help']), 0, 240);
            if (isset($f['placeholder']) && is_string($f['placeholder'])) $item['placeholder'] = mb_substr(trim($f['placeholder']), 0, 120);
            $settings[] = $item;
        }
        $requires = [];
        foreach ((array)($raw['requires'] ?? []) as $k => $v) {
            if (is_string($k) && is_scalar($v)) $requires[$k] = (string)$v;
        }
        return ['ok' => true, 'error' => '', 'manifest' => [
            'schema_version' => (int)($raw['schema_version'] ?? 1),
            'slug' => $slug,
            'name' => $name,
            'version' => $version,
            'author' => $author,
            'description' => $description,
            'entry' => $entry,
            'capabilities' => $caps,
            'settings' => $settings,
            'requires' => $requires,
        ]];
    }

    /** @return mixed */
    private static function castSetting(string $type, mixed $v, ?array $field, string &$err = '')
    {
        $err = '';
        switch ($type) {
            case 'toggle':
                if (is_bool($v)) return $v;
                if (in_array($v, [1, '1', 'true', 'on', 'yes'], true)) return true;
                if (in_array($v, [0, '0', 'false', 'off', 'no', '', null], true)) return false;
                $err = '0/1 bekleniyor';
                return false;
            case 'number':
                if (is_int($v) || is_float($v)) return $v + 0;
                if (is_string($v) && preg_match('/^-?\d+(?:\.\d+)?$/', trim($v))) return str_contains($v, '.') ? (float)$v : (int)$v;
                if ($v === '' || $v === null) return 0;
                $err = 'sayi bekleniyor';
                return 0;
            case 'select':
                $opts = $field['options'] ?? [];
                $s = is_scalar($v) ? (string)$v : '';
                if ($opts !== [] && !in_array($s, $opts, true)) { $err = 'secenekler arasinda degil'; return (string)($opts[0] ?? ''); }
                return $s;
            case 'url':
                $s = trim((string)$v);
                if ($s !== '' && !filter_var($s, FILTER_VALIDATE_URL)) { $err = 'gecerli URL degil'; return ''; }
                return mb_substr($s, 0, 500);
            case 'email':
                $s = trim((string)$v);
                if ($s !== '' && !filter_var($s, FILTER_VALIDATE_EMAIL)) { $err = 'gecerli e-posta degil'; return ''; }
                return mb_substr($s, 0, 200);
            case 'textarea':
                return mb_substr(trim((string)$v), 0, 5000);
            default:
                return mb_substr(trim((string)$v), 0, 500);
        }
    }

    /**
     * Diskten klasor eklentilerini tarar (DB'ye yazmaz).
     * @return array<string,array{slug:string,path:string,manifest:array<string,mixed>,valid:bool,error:string}>
     */
    public function scan(): array
    {
        $out = [];
        if (!is_dir($this->dir)) return $out;
        foreach (scandir($this->dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_starts_with($name, '.')) continue;
            $path = $this->dir . '/' . $name;
            if (!is_dir($path) || !self::slugValid($name)) continue;
            $mf = $path . '/' . self::MANIFEST_FILE;
            if (!is_file($mf)) {
                $out[$name] = ['slug' => $name, 'path' => $path, 'manifest' => [], 'valid' => false, 'error' => self::MANIFEST_FILE . ' yok'];
                continue;
            }
            $raw = json_decode((string)@file_get_contents($mf), true);
            if (!is_array($raw)) {
                $out[$name] = ['slug' => $name, 'path' => $path, 'manifest' => [], 'valid' => false, 'error' => 'plugin.json is not valid JSON'];
                continue;
            }
            $n = self::normalizeManifest($name, $raw, $path);
            $out[$name] = ['slug' => $name, 'path' => $path, 'manifest' => $n['manifest'], 'valid' => $n['ok'], 'error' => $n['error']];
        }
        return $out;
    }

    /** Disk ile DB'yi eslestirir; yeni klasorleri kaydeder, kaybolanlari isaretler. */
    public function sync(): int
    {
        $found = $this->scan();
        $rows = [];
        foreach ($this->pdo->query('SELECT * FROM plugins')->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(string)$r['slug']] = $r;
        foreach ($found as $slug => $info) {
            $m = $info['manifest'];
            $mfJson = $m !== [] ? json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '{}';
            if (!$info['valid']) {
                $status = 'error';
                $err = mb_substr((string)$info['error'], 0, 500);
            } else {
                // Yukleme hatasi (status=error + mesaj) etkin eklenti icin korunur;
                // aksi halde her liste/sync hatayi sessizce 'active'e cevirir.
                $prev = $rows[$slug] ?? null;
                $keepRuntimeError = is_array($prev) && $prev['status'] === 'error' && trim((string)($prev['error_message'] ?? '')) !== '' && (int)($prev['enabled'] ?? 0) === 1;
                $status = $keepRuntimeError ? 'error' : (((int)($rows[$slug]['enabled'] ?? 0)) === 1 ? 'active' : 'disabled');
                $err = $keepRuntimeError ? (string)$prev['error_message'] : null;
            }
            if (!isset($rows[$slug])) {
                $st = $this->pdo->prepare('INSERT INTO plugins (slug, name, version, author, description, manifest_json, enabled, status, error_message, settings_json, installed_at, updated_at) VALUES (?,?,?,?,?,?,0,?,?,?,NOW(),NOW())');
                $st->execute([$slug, (string)($m['name'] ?? $slug), (string)($m['version'] ?? ''), (string)($m['author'] ?? ''), (string)($m['description'] ?? ''), $mfJson, $status, $err, '{}']);
            } else {
                $st = $this->pdo->prepare('UPDATE plugins SET name=?, version=?, author=?, description=?, manifest_json=?, status=?, error_message=?, updated_at=NOW() WHERE slug=?');
                $st->execute([(string)($m['name'] ?? $slug), (string)($m['version'] ?? ''), (string)($m['author'] ?? ''), (string)($m['description'] ?? ''), $mfJson, $status, $err, $slug]);
            }
        }
        foreach ($rows as $slug => $r) {
            if (isset($found[$slug])) continue;
            if ((string)$r['status'] === 'missing') continue;
            $this->pdo->prepare("UPDATE plugins SET status='missing', enabled=0, error_message='Klasor bulunamadi', updated_at=NOW() WHERE slug=?")->execute([$slug]);
        }
        return count($found);
    }

    /** @return list<array<string,mixed>> */
    public function listPlugins(): array
    {
        $this->sync();
        $out = [];
        foreach ($this->pdo->query('SELECT * FROM plugins ORDER BY name ASC, slug ASC')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $manifest = json_decode((string)($r['manifest_json'] ?? ''), true);
            if (!is_array($manifest)) $manifest = [];
            $out[] = [
                'slug' => (string)$r['slug'],
                'name' => (string)$r['name'],
                'version' => (string)$r['version'],
                'author' => (string)$r['author'],
                'description' => (string)($r['description'] ?? ''),
                'enabled' => (bool)(int)$r['enabled'],
                'status' => (string)$r['status'],
                'error_message' => (string)($r['error_message'] ?? ''),
                'manifest' => $manifest,
                'settings' => $this->mergeSettings($manifest, json_decode((string)($r['settings_json'] ?? ''), true)),
                'installed_at' => (string)($r['installed_at'] ?? ''),
                'updated_at' => (string)($r['updated_at'] ?? ''),
            ];
        }
        return $out;
    }

    public function get(string $slug): ?array
    {
        foreach ($this->listPlugins() as $p) if ($p['slug'] === $slug) return $p;
        return null;
    }

    public function enable(string $slug): void
    {
        $p = $this->get($slug);
        if ($p === null) throw new RuntimeException('Plugin not found: ' . $slug);
        if (($p['status'] ?? '') === 'missing' || empty($p['manifest']['slug'])) throw new RuntimeException('Eklenti dosyalari gecerli degil: ' . $slug);
        $this->pdo->prepare("UPDATE plugins SET enabled=1, status='active', error_message=NULL, updated_at=NOW() WHERE slug=?")->execute([$slug]);
    }

    public function disable(string $slug): void
    {
        $p = $this->get($slug);
        if ($p === null) throw new RuntimeException('Plugin not found: ' . $slug);
        $this->pdo->prepare("UPDATE plugins SET enabled=0, status=IF(status='missing','missing','disabled'), error_message=NULL, updated_at=NOW() WHERE slug=?")->execute([$slug]);
    }

    public function uninstall(string $slug): void
    {
        if (!self::slugValid($slug)) throw new InvalidArgumentException('slug is invalid');
        $p = $this->get($slug);
        $dir = $this->dir . '/' . $slug;
        $realBase = realpath($this->dir);
        $real = realpath($dir);
        if ($dir !== '' && is_dir($dir) && $realBase !== false && $real !== false && str_starts_with($real, $realBase . DIRECTORY_SEPARATOR)) {
            $this->rrmdir($dir);
        }
        if ($p !== null) $this->pdo->prepare('DELETE FROM plugins WHERE slug=?')->execute([$slug]);
    }

    /**
     * Manifest 'settings' alanina gore ayarlari dogrular, tipini cevirir ve kaydeder.
     * Bilinmeyen anahtarlar yok sayilir.
     * @param array<string,mixed> $values
     * @return array<string,mixed> kaydedilmis ayarlar
     */
    public function saveSettings(string $slug, array $values): array
    {
        $p = $this->get($slug);
        if ($p === null) throw new RuntimeException('Plugin not found: ' . $slug);
        $current = $this->mergeSettings($p['manifest'], $p['settings'] ?? []);
        $fields = $p['manifest']['settings'] ?? [];
        $saved = [];
        foreach ($fields as $f) {
            $key = (string)$f['key'];
            $raw = array_key_exists($key, $values) ? $values[$key] : ($current[$key] ?? $f['default'] ?? '');
            $err = '';
            $val = self::castSetting((string)$f['type'], $raw, $f, $err);
            if ($err !== '') throw new InvalidArgumentException("$key: $err");
            $saved[$key] = $val;
        }
        $this->pdo->prepare('UPDATE plugins SET settings_json=?, updated_at=NOW() WHERE slug=?')->execute([json_encode($saved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $slug]);
        return $saved;
    }

    /** @param array<string,mixed> $manifest @param mixed $stored @return array<string,mixed> */
    private function mergeSettings(array $manifest, $stored): array
    {
        $out = [];
        foreach (($manifest['settings'] ?? []) as $f) {
            if (is_array($f) && isset($f['key'])) $out[(string)$f['key']] = $f['default'] ?? '';
        }
        if (is_array($stored)) {
            foreach ($stored as $k => $v) if (array_key_exists((string)$k, $out)) $out[(string)$k] = $v;
        }
        return $out;
    }

    /**
     * ZIP paketinden eklenti kurar (durum: kurulu, pasif). Zip Slip ve boyut
     * siniri vardir; paket koku plugin.json ya da tek ust klasor icinde olmali.
     * @return array<string,mixed> kurulan eklenti kaydi
     */
    public function installZip(string $zipFile, ?string $originalName = null): array
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive extension missing');
        if (!is_file($zipFile)) throw new InvalidArgumentException('Uploaded file not found');
        $size = (int)filesize($zipFile);
        if ($size <= 0) throw new InvalidArgumentException('Empty file');
        if ($size > self::MAX_ZIP_BYTES) throw new InvalidArgumentException('ZIP cok buyuk (en fazla 20 MB)');
        if ($originalName !== null && $originalName !== '' && !preg_match('/\.zip$/i', $originalName)) throw new InvalidArgumentException('Yalniz .zip paketi kabul edilir');

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) throw new InvalidArgumentException('ZIP acilamadi');
        $tmp = $this->dir . '/.tmp-' . bin2hex(random_bytes(5));
        try {
            if ($zip->numFiles > self::MAX_ZIP_FILES) throw new InvalidArgumentException('ZIP contains too many files');
            $manifestName = null;
            $prefix = '';
            $total = 0;
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                $norm = str_replace('\\', '/', $name);
                if ($norm === '' || str_starts_with($norm, '/') || preg_match('#(^|/)\.\.(/|$)#', $norm)) throw new InvalidArgumentException('ZIP guvensiz yol iceriyor: ' . $name);
                if (preg_match('/^[A-Za-z]:/', $norm)) throw new InvalidArgumentException('ZIP guvensiz yol iceriyor');
                $stat = $zip->statIndex($i);
                $total += (int)($stat['size'] ?? 0);
                if ($total > self::MAX_UNZIPPED_BYTES) throw new InvalidArgumentException('ZIP acildiginda cok buyuk (en fazla 50 MB)');
                if (str_ends_with($norm, '/')) continue;
                $entries[] = $norm;
                if (preg_match('#^(?:([a-z0-9][a-z0-9_-]{0,63})/)?plugin\.json$#i', $norm, $mm)) {
                    if ($manifestName !== null) throw new InvalidArgumentException('The ZIP contains more than one plugin.json');
                    $manifestName = $norm;
                    $prefix = isset($mm[1]) && $mm[1] !== '' ? $mm[1] . '/' : '';
                }
            }
            if ($manifestName === null) throw new InvalidArgumentException('No plugin.json in the ZIP');
            if (!mkdir($tmp, 0755, true) && !is_dir($tmp)) throw new RuntimeException('Temporary folder could not be created');
            foreach ($entries as $norm) {
                if ($prefix !== '' && !str_starts_with($norm, $prefix)) continue;
                $rel = $prefix !== '' ? substr($norm, strlen($prefix)) : $norm;
                if ($rel === '') continue;
                $target = $tmp . '/' . $rel;
                $dir = dirname($target);
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Folder could not be created: ' . $rel);
                $data = $zip->getFromName($norm);
                if ($data === false) throw new RuntimeException('ZIP file could not be read: ' . $rel);
                file_put_contents($target, $data);
            }
            $raw = json_decode((string)@file_get_contents($tmp . '/plugin.json'), true);
            if (!is_array($raw)) throw new InvalidArgumentException('plugin.json is not valid JSON');
            $slug = $prefix !== '' ? rtrim($prefix, '/') : (string)($raw['slug'] ?? '');
            if (!self::slugValid($slug)) throw new InvalidArgumentException('slug is invalid');
            $n = self::normalizeManifest($slug, $raw, $tmp);
            if (!$n['ok']) throw new InvalidArgumentException((string)$n['error']);
            $dest = $this->dir . '/' . $slug;
            if (is_dir($dest)) throw new InvalidArgumentException('Bu eklenti zaten kurulu: ' . $slug);
            if (!@rename($tmp, $dest)) throw new RuntimeException('Plugin could not be moved to its folder');
            $this->chmodTree($dest);
            $this->sync();
            return $this->get($slug) ?? [];
        } finally {
            $zip->close();
            if (is_dir($tmp)) $this->rrmdir($tmp);
        }
    }

    /** @return list<string> */
    public static function installedGarbage(PDO $pdo): array
    {
        try {
            return $pdo->query("SELECT slug FROM plugins WHERE status='missing'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function chmodTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $dir . '/' . $f;
            if (is_dir($p)) { @chmod($p, 0755); $this->chmodTree($p); } else @chmod($p, 0644);
        }
        @chmod($dir, 0755);
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $dir . '/' . $f;
            if (is_dir($p) && !is_link($p)) $this->rrmdir($p); else @unlink($p);
        }
        @rmdir($dir);
    }
}
