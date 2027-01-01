<?php
// Satici urun basvurulari: ZIP paketini guvenle inceler (yol guvenligi,
// boyut sinirlari, manifest), bekleyen basvuru olarak saklar; admin onay/red
// akisi ve onayli urunlerin yerel kataloga senkronu.
declare(strict_types=1);

require_once __DIR__ . '/PluginManager.php';
require_once __DIR__ . '/PluginStore.php';
require_once __DIR__ . '/LicenseManager.php';
require_once __DIR__ . '/IntegrationVault.php';

final class StoreSubmissions
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS store_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            seller_slug VARCHAR(64) NOT NULL,
            slug VARCHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL,
            version VARCHAR(40) NOT NULL,
            description TEXT NULL,
            author VARCHAR(120) NOT NULL DEFAULT '',
            type VARCHAR(8) NOT NULL DEFAULT 'paid',
            license_required TINYINT(1) NOT NULL DEFAULT 1,
            price_cents INT UNSIGNED NOT NULL DEFAULT 0,
            currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
            zip_file VARCHAR(190) NOT NULL,
            zip_sha256 CHAR(64) NOT NULL,
            zip_size INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            review_note TEXT NULL,
            submitted_at DATETIME NULL,
            reviewed_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_submissions_slug (slug),
            KEY idx_submissions_seller (seller_slug, status),
            KEY idx_submissions_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function uploadsDir(string $storageDir): string
    {
        return rtrim($storageDir, '/') . '/store/uploads';
    }

    /**
     * ZIP paketini guvenle inceler ve manifest alanlarini dondurur. PHP calistirmaz.
     * @return array{ok:bool,error:string,slug?:string,manifest?:array<string,mixed>,size?:int}
     */
    public static function inspectZip(string $zipFile): array
    {
        $fail = static fn(string $e): array => ['ok' => false, 'error' => $e];
        if (!class_exists('ZipArchive')) return $fail('ZipArchive extension is missing.');
        if (!is_file($zipFile)) return $fail('Package file not found.');
        $size = (int)filesize($zipFile);
        if ($size <= 0) return $fail('Package file is empty.');
        if ($size > PluginManager::MAX_ZIP_BYTES) return $fail('Package is too large (max 20 MB).');
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) return $fail('ZIP package could not be extracted.');
        $tmp = rtrim(sys_get_temp_dir(), '/') . '/hayos-sub-' . bin2hex(random_bytes(5));
        try {
            if ($zip->numFiles > PluginManager::MAX_ZIP_FILES) return $fail('ZIP contains too many files (max ' . PluginManager::MAX_ZIP_FILES . ').');
            $total = 0;
            $entries = [];
            $manifestName = null;
            $prefix = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                $norm = str_replace('\\', '/', $name);
                if ($norm === '' || str_starts_with($norm, '/') || preg_match('#(^|/)\.\.(/|$)#', $norm) || preg_match('/^[A-Za-z]:/', $norm)) {
                    return $fail('Package contains an unsafe file path: ' . $name);
                }
                $stat = $zip->statIndex($i);
                $total += (int)($stat['size'] ?? 0);
                if ($total > PluginManager::MAX_UNZIPPED_BYTES) return $fail('Package is too large when extracted (max 50 MB).');
                if (str_ends_with($norm, '/')) continue;
                $entries[] = $norm;
                if (preg_match('#^(?:([a-z0-9][a-z0-9_-]{0,63})/)?plugin\.json$#', $norm, $mm)) {
                    if ($manifestName !== null) return $fail('The package contains more than one plugin.json.');
                    $manifestName = $norm;
                    $prefix = isset($mm[1]) && $mm[1] !== '' ? $mm[1] . '/' : '';
                }
            }
            if ($manifestName === null) return $fail('plugin.json not found in the package.');
            if (!mkdir($tmp, 0755, true) && !is_dir($tmp)) return $fail('Temporary folder could not be created.');
            foreach ($entries as $norm) {
                if ($prefix !== '' && !str_starts_with($norm, $prefix)) continue;
                $rel = $prefix !== '' ? substr($norm, strlen($prefix)) : $norm;
                if ($rel === '') continue;
                $target = $tmp . '/' . $rel;
                $dir = dirname($target);
                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) return $fail('Package could not be opened: ' . $rel);
                $data = $zip->getFromName($norm);
                if ($data === false) return $fail('Package file could not be read: ' . $rel);
                if (file_put_contents($target, $data) === false) return $fail('Package file could not be written: ' . $rel);
            }
            $raw = json_decode((string)@file_get_contents($tmp . '/plugin.json'), true);
            if (!is_array($raw)) return $fail('plugin.json is not valid JSON.');
            $slug = $prefix !== '' ? rtrim($prefix, '/') : (string)($raw['slug'] ?? '');
            $norm = PluginManager::normalizeManifest($slug, $raw, $tmp);
            if (empty($norm['ok'])) return $fail('Manifest invalid: ' . (string)($norm['error'] ?? 'unknown error'));
            return ['ok' => true, 'error' => '', 'slug' => $slug, 'manifest' => $norm['manifest'] ?? $raw, 'size' => $size];
        } finally {
            $zip->close();
            self::rmdir($tmp);
        }
    }

    private static function rmdir(string $d): void
    {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $d . '/' . $f;
            is_dir($p) ? self::rmdir($p) : @unlink($p);
        }
        @rmdir($d);
    }

    /** @return array<string,mixed>|null */
    public static function get(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM store_submissions WHERE id = ? LIMIT 1');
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
        $r['id'] = (int)$r['id'];
        $r['license_required'] = (bool)$r['license_required'];
        $r['price_cents'] = (int)$r['price_cents'];
        $r['zip_size'] = (int)$r['zip_size'];
        return $r;
    }

    /** @return array<string,mixed> */
    private static function raw(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT * FROM store_submissions WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) throw new InvalidArgumentException('Application not found.');
        return $r;
    }

    /** @return list<array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        try {
            $rows = $pdo->query("SELECT * FROM store_submissions ORDER BY FIELD(status, 'pending', 'rejected', 'approved'), id DESC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map([self::class, 'out'], $rows);
    }

    /** @return list<array<string,mixed>> */
    public static function forSeller(PDO $pdo, string $sellerSlug): array
    {
        $st = $pdo->prepare('SELECT * FROM store_submissions WHERE seller_slug = ? ORDER BY id DESC');
        $st->execute([$sellerSlug]);
        return array_map([self::class, 'out'], $st->fetchAll(PDO::FETCH_ASSOC));
    }

    private static function filePath(string $storageDir, string $zipFile): string
    {
        $base = realpath(self::uploadsDir($storageDir));
        $path = rtrim($storageDir, '/') . '/store/' . $zipFile;
        $real = realpath($path);
        if ($base === false || $real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) return '';
        return $real;
    }

    private static function unlinkFile(string $storageDir, string $zipFile): void
    {
        $p = self::filePath($storageDir, $zipFile);
        if ($p !== '') @unlink($p);
    }

    /**
     * Yuklenen ZIP'i dogrular, saklar ve bekleyen basvuru olusturur/gunceller.
     * Meta: type (free|paid), price_cents, currency, license_required, description?
     * @param array<string,mixed> $seller slug + name iceren satici satiri
     * @return array<string,mixed> basvuru
     */
    public static function submitFile(PDO $pdo, string $storageDir, array $seller, string $tmpPath, string $originalName, array $meta): array
    {
        self::ensure($pdo);
        $sellerSlug = trim((string)($seller['slug'] ?? ''));
        if (!PluginManager::slugValid($sellerSlug)) throw new InvalidArgumentException('Seller session is invalid.');
        if (!preg_match('/\.zip$/i', $originalName)) throw new InvalidArgumentException('You can only upload a .zip package.');
        $info = self::inspectZip($tmpPath);
        if (empty($info['ok'])) throw new InvalidArgumentException((string)($info['error'] ?? 'Package is invalid.'));
        $slug = (string)$info['slug'];
        $manifest = (array)$info['manifest'];
        $type = ($meta['type'] ?? 'paid') === 'free' ? 'free' : 'paid';
        $currency = strtoupper(trim((string)($meta['currency'] ?? 'TRY')));
        if (!in_array($currency, ['TRY', 'USD', 'EUR'], true)) throw new InvalidArgumentException('Currency must be TRY, USD or EUR.');
        $priceCents = isset($meta['price_cents']) && is_numeric($meta['price_cents']) ? max(0, (int)$meta['price_cents']) : 0;
        if ($type === 'free') {
            $priceCents = 0;
            $licenseRequired = false;
        } else {
            if ($priceCents <= 0) throw new InvalidArgumentException('Enter a price greater than zero for a paid product.');
            $licenseRequired = !isset($meta['license_required']) || (bool)$meta['license_required'];
        }
        $descOverride = trim((string)($meta['description'] ?? ''));
        $description = $descOverride !== '' ? mb_substr($descOverride, 0, 1000) : (string)($manifest['description'] ?? '');
        $name = (string)($manifest['name'] ?? '');
        $version = (string)($manifest['version'] ?? '');
        $author = mb_substr(trim((string)($seller['name'] ?? '')), 0, 120);

        $existing = null;
        $st = $pdo->prepare('SELECT * FROM store_submissions WHERE slug = ? LIMIT 1');
        $st->execute([$slug]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($r)) {
            if ((string)$r['seller_slug'] !== $sellerSlug) throw new InvalidArgumentException('This plugin name belongs to another seller.');
            if ((string)$r['status'] !== 'rejected') throw new InvalidArgumentException('There is already a pending or live application for this plugin.');
            $existing = $r;
        }

        $dir = self::uploadsDir($storageDir);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Upload folder could not be created.');
        $stored = 'uploads/' . bin2hex(random_bytes(8)) . '.zip';
        $target = rtrim($storageDir, '/') . '/store/' . $stored;
        $ok = is_uploaded_file($tmpPath) ? move_uploaded_file($tmpPath, $target) : copy($tmpPath, $target);
        if (!$ok) throw new RuntimeException('Paket kaydedilemedi.');
        $sha = (string)hash_file('sha256', $target);
        $size = (int)filesize($target);

        if ($existing !== null) {
            $oldFile = (string)$existing['zip_file'];
            $pdo->prepare("UPDATE store_submissions SET name=?, version=?, description=?, author=?, type=?, license_required=?, price_cents=?, currency=?, zip_file=?, zip_sha256=?, zip_size=?, status='pending', review_note=NULL, reviewed_at=NULL, submitted_at=NOW(), updated_at=NOW() WHERE id=?")
                ->execute([$name, $version, $description, $author, $type, $licenseRequired ? 1 : 0, $priceCents, $currency, $stored, $sha, $size, (int)$existing['id']]);
            self::unlinkFile($storageDir, $oldFile);
            return self::get($pdo, (int)$existing['id']) ?? [];
        }
        $pdo->prepare("INSERT INTO store_submissions (seller_slug, slug, name, version, description, author, type, license_required, price_cents, currency, zip_file, zip_sha256, zip_size, status, submitted_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'pending',NOW(),NOW())")
            ->execute([$sellerSlug, $slug, $name, $version, $description, $author, $type, $licenseRequired ? 1 : 0, $priceCents, $currency, $stored, $sha, $size]);
        return self::get($pdo, (int)$pdo->lastInsertId()) ?? [];
    }

    /**
     * Basvuruyu onaylar; istege bagli fiyat/tur/para birimi/lisans/aciklama
     * duzeltmelerini uygular ve yerel katalogu senkronlar.
     * @param array<string,mixed> $overrides
     * @return array<string,mixed>
     */
    public static function approve(PDO $pdo, string $storageDir, int $id, array $overrides = []): array
    {
        $row = self::raw($pdo, $id);
        if ((string)$row['status'] !== 'pending') throw new InvalidArgumentException('Only a pending application can be approved.');
        if (array_key_exists('type', $overrides)) {
            $type = $overrides['type'] === 'free' ? 'free' : ($overrides['type'] === 'paid' ? 'paid' : null);
            if ($type === null) throw new InvalidArgumentException('Type must be free or paid.');
        } else {
            $type = (string)$row['type'] === 'free' ? 'free' : 'paid';
        }
        $currency = array_key_exists('currency', $overrides) ? strtoupper(trim((string)$overrides['currency'])) : (string)$row['currency'];
        if (!in_array($currency, ['TRY', 'USD', 'EUR'], true)) throw new InvalidArgumentException('Currency must be TRY, USD or EUR.');
        $priceCents = array_key_exists('price_cents', $overrides) && is_numeric($overrides['price_cents']) ? max(0, (int)$overrides['price_cents']) : (int)$row['price_cents'];
        if ($type === 'free') {
            $priceCents = 0;
            $licenseRequired = false;
        } else {
            if ($priceCents <= 0) throw new InvalidArgumentException('Price must be greater than zero for a paid product.');
            $licenseRequired = array_key_exists('license_required', $overrides) ? (bool)$overrides['license_required'] : (bool)$row['license_required'];
        }
        $desc = array_key_exists('description', $overrides) ? mb_substr(trim((string)$overrides['description']), 0, 1000) : (string)($row['description'] ?? '');
        $pdo->prepare("UPDATE store_submissions SET type=?, license_required=?, price_cents=?, currency=?, description=?, status='approved', review_note=NULL, reviewed_at=NOW(), updated_at=NOW() WHERE id=?")
            ->execute([$type, $licenseRequired ? 1 : 0, $priceCents, $currency, $desc, $id]);
        PluginStore::syncLocal($pdo, $storageDir);
        return self::get($pdo, $id) ?? [];
    }

    /** @return array<string,mixed> */
    public static function reject(PDO $pdo, string $storageDir, int $id, string $note): array
    {
        $row = self::raw($pdo, $id);
        $note = trim($note);
        if (mb_strlen($note) < 2) throw new InvalidArgumentException('Rejection reason is required.');
        if (mb_strlen($note) > 500) $note = mb_substr($note, 0, 500);
        $pdo->prepare("UPDATE store_submissions SET status='rejected', review_note=?, reviewed_at=NOW(), updated_at=NOW() WHERE id=?")->execute([$note, $id]);
        if ((string)$row['status'] === 'approved') PluginStore::syncLocal($pdo, $storageDir);
        return self::get($pdo, $id) ?? [];
    }

    public static function delete(PDO $pdo, string $storageDir, int $id): bool
    {
        $row = self::raw($pdo, $id);
        $pdo->prepare('DELETE FROM store_submissions WHERE id = ?')->execute([$id]);
        self::unlinkFile($storageDir, (string)$row['zip_file']);
        if ((string)$row['status'] === 'approved') PluginStore::syncLocal($pdo, $storageDir);
        return true;
    }

    /** Satici yalniz bekleyen/reddedilen basvurusunu geri cekebilir. */
    public static function withdraw(PDO $pdo, string $storageDir, int $id, string $sellerSlug): bool
    {
        $row = self::raw($pdo, $id);
        if ((string)$row['seller_slug'] !== $sellerSlug) throw new InvalidArgumentException('This application does not belong to you.');
        if ((string)$row['status'] === 'approved') throw new InvalidArgumentException('Contact an admin to remove a live product.');
        $pdo->prepare('DELETE FROM store_submissions WHERE id = ?')->execute([$id]);
        self::unlinkFile($storageDir, (string)$row['zip_file']);
        return true;
    }

    /** Herkese acik indirme: yalniz onayli basvuru. */
    public static function downloadPath(PDO $pdo, string $storageDir, string $slug): ?string
    {
        if (!PluginManager::slugValid($slug)) return null;
        $st = $pdo->prepare("SELECT zip_file FROM store_submissions WHERE slug = ? AND status = 'approved' LIMIT 1");
        $st->execute([$slug]);
        $file = (string)$st->fetchColumn();
        if ($file === '') return null;
        $path = self::filePath($storageDir, $file);
        return $path !== '' ? $path : null;
    }

    /** Admin incelemesi icin dosya yolu (her durumda). */
    public static function fileForId(PDO $pdo, string $storageDir, int $id): ?string
    {
        try {
            $row = self::raw($pdo, $id);
        } catch (Throwable $e) {
            return null;
        }
        $path = self::filePath($storageDir, (string)$row['zip_file']);
        return $path !== '' ? $path : null;
    }
}
