<?php
/**
 * ThemeRepository - Tema veritabanı işlemleri
 */
declare(strict_types=1);

class ThemeRepository
{
    private PDO $pdo;
    private string $themesDir;
    
    public function __construct(PDO $pdo, string $themesDir)
    {
        $this->pdo = $pdo;
        $this->themesDir = rtrim($themesDir, '/');
    }
    
    public function getActive(): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM themes WHERE status = 'active' LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ? $this->resolvePath($row) : null;
    }

    /**
     * `themes.storage_path` kurulum anında yazilan MUTLAK yoldur; host ve
     * container farkli on ekleri kullandigi icin (ornegin
     * /Users/... vs /var/www/html/...) biri digerinde var olmaz ve temayi
     * bulamayiz. Kayitli yol diskte yoksa yapilandirilmis themes_dir +
     * slug + version dizinine dusuyoruz. Boylece ayni veritabani hem
     * host CLI'da hem container'da calisir ve hicbir kayit yazilmaz.
     */
    private function resolvePath(array $theme): array
    {
        $stored = (string)($theme['storage_path'] ?? '');
        if ($stored !== '' && is_dir($stored)) {
            return $theme;
        }
        $slug = (string)($theme['slug'] ?? '');
        $version = (string)($theme['version'] ?? '');
        if ($slug !== '' && $version !== '') {
            $candidate = $this->themesDir . '/' . $slug . '_' . $version;
            if (is_dir($candidate)) {
                $theme['storage_path'] = $candidate;
            }
        }
        return $theme;
    }
    
    public function getAll(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM themes ORDER BY installed_at DESC");
        return array_map([$this, 'resolvePath'], $stmt->fetchAll());
    }
    
    public function getBySlugAndVersion(string $slug, string $version): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM themes WHERE slug = ? AND version = ? LIMIT 1");
        $stmt->execute([$slug, $version]);
        $row = $stmt->fetch();
        return $row ? $this->resolvePath($row) : null;
    }
    
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO themes (slug, name, version, author, description, manifest_json, blocks_json, engine, storage_path, checksum, status, installed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $data['slug'],
            $data['name'],
            $data['version'],
            $data['author'] ?? '',
            $data['description'] ?? '',
            json_encode($data['manifest']),
            json_encode($data['manifest']['blocks'] ?? []),
            $data['manifest']['engine'] ?? 'mustache',
            $data['storage_path'],
            $data['checksum'],
            $data['status'] ?? 'installed'
        ]);
        return (int)$this->pdo->lastInsertId();
    }
    
    public function updateStatus(int $id, string $status, ?string $activatedAt = null): bool
    {
        $allowed = ['installed', 'validating', 'ready', 'building', 'active', 'failed', 'invalid'];
        if (!in_array($status, $allowed, true)) return false;
        if ($status === 'active') {
            // Diger aktif temalari installed yap
            $this->pdo->exec("UPDATE themes SET status = 'installed' WHERE status = 'active'");
            $stmt = $this->pdo->prepare("UPDATE themes SET status = 'active', activated_at = NOW(), error_code = NULL, error_message = '' WHERE id = ?");
            $stmt->execute([$id]);
        } else {
            $stmt = $this->pdo->prepare("UPDATE themes SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);
        }
        return $stmt->rowCount() > 0;
    }

    public function updateStatusBySlug(string $slug, string $version, string $status): bool
    {
        $row = $this->getBySlugAndVersion($slug, $version);
        if (!$row) return false;
        return $this->updateStatus((int)$row['id'], $status);
    }

    /**
     * Ayni slug+version yeniden yuklemesi. Onceki surum DB'de kalsin diye
     * satir guncellenir (yeni INSERT degil): aktif temanin id'si korunur, yoksa
     * tema_blocks / theme_edits / theme_rerels yabancilasmasi olur.
     * blocks_json manifest'e gore tazelenir; etiket/ozellik sutunlari ayni kalir.
     */
    public function replace(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE themes
               SET name = ?, author = ?, description = ?, manifest_json = ?, blocks_json = ?,
                   engine = ?, storage_path = ?, checksum = ?, installed_at = NOW(),
                   error_code = NULL, error_message = NULL
             WHERE id = ?
        ");
        return $stmt->execute([
            $data['name'],
            $data['author'] ?? '',
            $data['description'] ?? '',
            json_encode($data['manifest']),
            json_encode($data['manifest']['blocks'] ?? []),
            $data['manifest']['engine'] ?? 'mustache',
            $data['storage_path'],
            $data['checksum'],
            $id,
        ]);
    }

    public function setError(int $id, string $code, string $message, bool $preserveStatus = false): void
    {
        $sql = $preserveStatus
            ? 'UPDATE themes SET error_code = ?, error_message = ? WHERE id = ?'
            : "UPDATE themes SET status = 'failed', error_code = ?, error_message = ? WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([mb_substr($code, 0, 64), mb_substr($message, 0, 255), $id]);
    }

    /**
     * Yayin sirasinda gecici statuye (validating/building) dusmus aktif temayi,
     * hata bilgisini silmeden 'active' geri getir. Basarisiz yeniden yayin siteyi
     * aktiflikten dusurmemeli.
     */
    public function restoreActive(int $id): void
    {
        $this->pdo->prepare("UPDATE themes SET status = 'active' WHERE id = ? AND status <> 'active'")
            ->execute([$id]);
    }
    
    public function delete(int $id): bool
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("DELETE FROM themes WHERE id = ? AND status != 'active'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) {
                $this->pdo->rollBack();
                return false;
            }
            // Yetim birakma: duzenleme gecmisi + release kayitlari.
            try {
                $this->pdo->prepare('DELETE FROM theme_edits WHERE theme_id = ?')->execute([$id]);
            } catch (\Throwable $e) {
            }
            try {
                $this->pdo->prepare('DELETE FROM theme_releases WHERE theme_id = ?')->execute([$id]);
            } catch (\Throwable $e) {
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
    
    public function getActiveThemeInfo(): array
    {
        $active = $this->getActive();
        if (!$active) {
            return ['slug' => '', 'version' => '', 'path' => ''];
        }
        
        return [
            'slug' => $active['slug'],
            'version' => $active['version'],
            'path' => $active['storage_path'],
            'manifest' => json_decode($active['manifest_json'], true)
        ];
    }
    
    public function getPreviousActive(): ?array
    {
        // settings tablosunda previous_theme saklı
        try {
            $stmt = $this->pdo->prepare("SELECT v FROM settings WHERE k = 'previous_theme' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val) {
                return json_decode($val, true);
            }
        } catch (Throwable $e) {}
        return null;
    }
    
    public function setPreviousActive(?array $theme): void
    {
        $v = $theme ? json_encode($theme) : '';
        $stmt = $this->pdo->prepare("INSERT INTO settings (k, v) VALUES ('previous_theme', ?) ON DUPLICATE KEY UPDATE v = ?");
        $stmt->execute([$v, $v]);
    }
}
