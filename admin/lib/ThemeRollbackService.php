<?php
/**
 * ThemeRollbackService - Tek tikla onceki temaya donus (Faz 8).
 * Gercek slug/version/release dondurur; public/ switch atomik; DB switch sonrasi.
 */
declare(strict_types=1);

class ThemeRollbackService
{
    private PDO $pdo;
    private string $publicDir;
    private string $releasesDir;
    private ThemeRepository $repo;

    public function __construct(
        PDO $pdo,
        string $publicDir,
        string $releasesDir,
        ThemeRepository $repo
    ) {
        $this->pdo = $pdo;
        $this->publicDir = rtrim($publicDir, '/');
        $this->releasesDir = rtrim($releasesDir, '/');
        $this->repo = $repo;
    }

    /** @return array{ok:bool,slug?:string,version?:string,release?:string,error?:string,message:string} */
    public function rollback(): array
    {
        $previous = $this->repo->getPreviousActive();
        if (!$previous || empty($previous['slug']) || empty($previous['version'])) {
            return ['ok' => false, 'error' => 'NO_PREVIOUS', 'message' => 'No previous theme to roll back to'];
        }
        $slug = (string)$previous['slug'];
        $version = (string)$previous['version'];
        $release = isset($previous['release']) ? (string)$previous['release'] : '';

        // Onceki release klasoru varsa dogrudan uret; yoksa temayi yeniden build et.
        if ($release !== '') {
            $path = $this->releasesDir . '/' . $release;
            if (is_dir($path)) {
                // Publish ile yarismamak icin ayni kilidi al.
                if (!is_dir($this->releasesDir)) mkdir($this->releasesDir, 0755, true);
                $lock = fopen($this->releasesDir . '/.publish.lock', 'c');
                if ($lock !== false) {
                    try {
                        if (!flock($lock, LOCK_EX | LOCK_NB)) {
                            fclose($lock);
                            return ['ok' => false, 'error' => 'PUBLISH_LOCKED', 'message' => 'Another publish is in progress, try again later'];
                        }
                        $sw = $this->switchPublic($path);
                        if (!$sw['ok']) {
                            flock($lock, LOCK_UN);
                            fclose($lock);
                            return $sw;
                        }
                        $this->markActive($slug, $version, $release);
                        // DB commit basarili: switch oncesi yedek artik supurulebilir
                        // (commit oncesi asla silinmez; crash kurtarma icin tutulur).
                        if (!empty($sw['backup']) && is_dir($sw['backup'])) $this->rrmdir($sw['backup']);
                        flock($lock, LOCK_UN);
                        fclose($lock);
                    } catch (Throwable $e) {
                        if (is_resource($lock)) {
                            flock($lock, LOCK_UN);
                            fclose($lock);
                        }
                        throw $e;
                    }
                    return ['ok' => true, 'slug' => $slug, 'version' => $version, 'release' => $release, 'message' => 'Theme rolled back: ' . $slug . ' v' . $version];
                }
                $sw = $this->switchPublic($path);
                if (!$sw['ok']) return $sw;
                $this->markActive($slug, $version, $release);
                if (!empty($sw['backup']) && is_dir($sw['backup'])) $this->rrmdir($sw['backup']);
                return ['ok' => true, 'slug' => $slug, 'version' => $version, 'release' => $release, 'message' => 'Theme rolled back: ' . $slug . ' v' . $version];
            }
        }
        // Release kaybi: publisher ile yeniden build (eski aktif korunur, hata canliyi degistirmez).
        require_once __DIR__ . '/ThemePublisher.php';
        require_once __DIR__ . '/ThemeRenderer.php';
        $theme = $this->repo->getBySlugAndVersion($slug, $version);
        if (!$theme || !is_dir((string)$theme['storage_path'])) {
            return ['ok' => false, 'error' => 'RELEASE_NOT_FOUND', 'message' => 'Previous theme files missing: ' . $slug . ' ' . $version];
        }
        $pub = new ThemePublisher($this->pdo, $this->publicDir, $this->releasesDir, new ThemeRenderer((string)$theme['storage_path']), $this->repo);
        $res = $pub->publish($slug, $version);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'ROLLBACK_FAILED', 'message' => $res['message'] ?? 'Rollback failed'];
        }
        return ['ok' => true, 'slug' => $slug, 'version' => $version, 'release' => $res['release'] ?? '', 'message' => 'Theme rolled back: ' . $slug . ' v' . $version];
    }

    /** @return array{ok:bool,error?:string,message:string,backup?:string,slug?:string,version?:string,release?:string} */
    private function switchPublic(string $releasePath): array
    {
        // Yayin yalnizca public/site/ alanina yazar; public/admin korunur.
        $siteDir = $this->publicDir . '/site';
        if (!is_dir($siteDir)) mkdir($siteDir, 0755, true);
        $staging = $this->releasesDir . '/.staging_' . bin2hex(random_bytes(4));
        $this->copyDir($releasePath, $staging);
        $backup = $this->releasesDir . '/.site_backup_' . bin2hex(random_bytes(4));
        $moved = false;
        try {
            if (is_dir($siteDir)) {
                rename($siteDir, $backup);
                $moved = true;
            }
            rename($staging, $siteDir);
            // NOT: yedek burada SILINMEZ; DB commit'i sonrasinda (markActive)
            // supurulur. Commit oncesi crash olursa yedek kurtarma icin durur;
            // ThemePublisher::switchPublic deseniyle aynidir.
        } catch (Throwable $e) {
            if (is_dir($staging)) $this->rrmdir($staging);
            if ($moved && !is_dir($siteDir) && is_dir($backup)) rename($backup, $siteDir);
            return ['ok' => false, 'error' => 'SWITCH_FAILED', 'message' => 'Site switch failed: ' . $e->getMessage()];
        }
        return ['ok' => true, 'message' => 'ok', 'backup' => $moved ? $backup : ''];
    }

    private function markActive(string $slug, string $version, string $release): void
    {
        $current = $this->repo->getActive();
        if ($current && ((string)$current['slug'] !== $slug || (string)$current['version'] !== $version)) {
            // Simdiki aktif, bir sonraki rollback'in hedefi olur.
            $this->repo->setPreviousActive(['slug' => (string)$current['slug'], 'version' => (string)$current['version'], 'release' => $this->currentReleaseName() ?? '']);
        }
        $this->pdo->beginTransaction();
        try {
            $row = $this->repo->getBySlugAndVersion($slug, $version);
            if ($row) $this->repo->updateStatus((int)$row['id'], 'active');
            $this->pdo->prepare("UPDATE theme_releases SET status = 'archived' WHERE status = 'active'")->execute();
            $this->pdo->prepare("UPDATE theme_releases SET status = 'active', activated_at = NOW() WHERE release_name = ?")->execute([$release]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            // Davranis: DB basarisizsa dosya sistemi de switch oncesi release'e
            // dondurulur (yarim switch birakilmaz; ThemePublisher::restorePrevious deseni).
            try {
                $prev = $this->currentReleaseName();
                if ($prev !== null && $prev !== '' && $prev !== $release) {
                    $prevPath = $this->releasesDir . '/' . $prev;
                    if (is_dir($prevPath)) {
                        $sw = $this->switchPublic($prevPath);
                        if (!$sw['ok']) error_log('theme rollback restore: ' . ($sw['message'] ?? 'switch failed'));
                    }
                }
            } catch (Throwable $ignored) {
                error_log('theme rollback restore: ' . $ignored->getMessage());
            }
            throw $e;
        }
    }

    private function currentReleaseName(): ?string
    {
        try {
            $row = $this->pdo->query("SELECT release_name FROM theme_releases WHERE status = 'active' ORDER BY activated_at DESC, id DESC LIMIT 1")->fetch();
            return $row ? (string)$row['release_name'] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getRollbackInfo(): array
    {
        $previous = $this->repo->getPreviousActive();
        if (!$previous || empty($previous['slug'])) {
            return ['available' => false];
        }
        return [
            'available' => true,
            'slug' => $previous['slug'],
            'version' => $previous['version'],
            'release' => $previous['release'] ?? null,
        ];
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) return;
        foreach (array_diff((array)scandir($dir), ['.', '..']) as $item) {
            $path = $dir . '/' . $item;
            if (is_link($path)) unlink($path);
            elseif (is_dir($path)) $this->rrmdir($path);
            else unlink($path);
        }
        rmdir($dir);
    }

    private function copyDir(string $src, string $dst): void
    {
        if (!is_dir($dst)) mkdir($dst, 0755, true);
        foreach ((array)scandir($src) as $item) {
            if ($item === '.' || $item === '..') continue;
            $s = $src . '/' . $item;
            $d = $dst . '/' . $item;
            if (is_link($s)) continue;
            if (is_dir($s)) $this->copyDir($s, $d);
            else copy($s, $d);
        }
    }
}
