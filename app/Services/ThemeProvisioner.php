<?php
declare(strict_types=1);

namespace MiniCms\Services;

final class ThemeProvisioner
{
    /** @param array<string,mixed> $paths */
    public function __construct(private \PDO $pdo, private array $paths)
    {
    }

    /** @return array{ok:bool,message:string,release?:string,error?:string} */
    public function ensure(): array
    {
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRepository.php';
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRenderer.php';
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';

        $themesDir = rtrim((string)($this->paths['themes_dir'] ?? ''), '/');
        $releasesDir = rtrim((string)($this->paths['releases_dir'] ?? ''), '/');
        $publicDir = rtrim((string)($this->paths['public'] ?? ''), '/');
        if ($themesDir === '' || $releasesDir === '' || $publicDir === '') {
            return ['ok' => false, 'error' => 'INVALID_PATHS', 'message' => 'Theme directories are not configured.'];
        }

        $repo = new \ThemeRepository($this->pdo, $themesDir);
        $active = $repo->getActive();
        $source = dirname(__DIR__, 2) . '/examples/minimal-theme';
        $manifest = $this->manifest($source . '/theme.json');
        $slug = (string)$manifest['slug'];
        $version = (string)$manifest['version'];
        $bundledUpgrade = is_array($active)
            && ($active['slug'] ?? '') === $slug
            && version_compare((string)($active['version'] ?? '0'), $version, '<');
        if ($this->isUsable($active) && !$bundledUpgrade) {
            $this->cleanupObsoleteStarters($repo, $themesDir, $version);
            return ['ok' => true, 'message' => 'Active theme is ready.'];
        }
        $destination = $themesDir . '/' . $slug . '_' . $version;

        if (!is_dir($themesDir) && !mkdir($themesDir, 0755, true) && !is_dir($themesDir)) {
            return ['ok' => false, 'error' => 'THEME_DIR_FAILED', 'message' => 'Theme directory could not be created.'];
        }
        $staging = $themesDir . '/.starter_' . bin2hex(random_bytes(6));
        try {
            $this->copyTree($source, $staging);
            if (is_dir($destination)) $this->removeTree($destination);
            if (!rename($staging, $destination)) throw new \RuntimeException('The starter theme could not be moved.');

            $checksum = $this->checksum($destination);
            $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $stmt = $this->pdo->prepare(
                "INSERT INTO themes (slug,name,version,author,description,manifest_json,storage_path,checksum,status,installed_at)
                 VALUES (?,?,?,?,?,?,?,?, 'installed', NOW())
                 ON DUPLICATE KEY UPDATE name=VALUES(name),author=VALUES(author),description=VALUES(description),
                   manifest_json=VALUES(manifest_json),storage_path=VALUES(storage_path),checksum=VALUES(checksum),
                   status='installed',error_code=NULL,error_message=''"
            );
            $stmt->execute([
                $slug,
                (string)$manifest['name'],
                $version,
                (string)($manifest['author'] ?? ''),
                (string)($manifest['description'] ?? ''),
                $json,
                $destination,
                $checksum,
            ]);

            $publisher = new \ThemePublisher(
                $this->pdo,
                $publicDir,
                $releasesDir,
                new \ThemeRenderer($destination),
                $repo,
                $this->buildPublisherConfig()
            );
            $result = $publisher->publish($slug, $version);
            if (!$result['ok']) throw new \RuntimeException((string)$result['message']);

            $this->cleanupObsoleteStarters($repo, $themesDir, $version);
            $this->pdo->prepare("INSERT INTO settings (k,v) VALUES ('active_theme', ?) ON DUPLICATE KEY UPDATE v=VALUES(v)")
                ->execute([json_encode(['slug' => $slug, 'version' => $version], JSON_UNESCAPED_SLASHES)]);
            return $result;
        } catch (\Throwable $e) {
            if (is_dir($staging)) $this->removeTree($staging);
            return ['ok' => false, 'error' => 'STARTER_THEME_FAILED', 'message' => $e->getMessage()];
        }
    }

    private function buildPublisherConfig(): array
    {
        $configPath = dirname(__DIR__, 2) . '/config/defaults.php';
        $defaults = is_file($configPath) ? require $configPath : [];
        $secretsPath = (string)($this->paths['secrets_dir'] ?? '');
        $secrets = ($secretsPath !== '' && is_file($secretsPath . '/config.php')) ? require $secretsPath . '/config.php' : [];
        $features = array_merge(
            $defaults['features'] ?? [],
            $secrets['features'] ?? []
        );
        return ['features' => $features];
    }

    /** @param array<string,mixed>|null $theme */
    private function isUsable(?array $theme): bool
    {
        if (!$theme) return false;
        $path = (string)($theme['storage_path'] ?? '');
        if ($path === '' || !is_dir($path) || !is_file($path . '/theme.json')) return false;
        $manifest = json_decode((string)($theme['manifest_json'] ?? ''), true);
        return is_array($manifest) && isset($manifest['templates']['home'], $manifest['templates']['post']);
    }

    /** @return array<string,mixed> */
    private function manifest(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) throw new \RuntimeException('Packaged starter theme not found.');
        $manifest = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !empty($manifest['scripts_enabled'])) {
            throw new \RuntimeException('Packaged starter theme is not safe.');
        }
        return $manifest;
    }

    private function copyTree(string $source, string $destination): void
    {
        if (!is_dir($source)) throw new \RuntimeException('Packaged starter theme not found.');
        if (!mkdir($destination, 0755, true) && !is_dir($destination)) throw new \RuntimeException('Temporary theme directory could not be created.');
        foreach ((array)scandir($source) as $item) {
            if ($item === '.' || $item === '..') continue;
            $from = $source . '/' . $item;
            $to = $destination . '/' . $item;
            if (is_link($from)) throw new \RuntimeException('Packaged theme cannot contain links.');
            if (is_dir($from)) $this->copyTree($from, $to);
            elseif (!copy($from, $to)) throw new \RuntimeException('Theme file could not be copied: ' . $item);
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) return;
        foreach (array_diff((array)scandir($dir), ['.', '..']) as $item) {
            $path = $dir . '/' . $item;
            if (is_link($path) || is_file($path)) unlink($path);
            elseif (is_dir($path)) $this->removeTree($path);
        }
        rmdir($dir);
    }

    private function cleanupObsoleteStarters(\ThemeRepository $repo, string $themesDir, string $currentVersion): void
    {
        $previous = $repo->getPreviousActive();
        $previousIsObsolete = ($previous['slug'] ?? '') === 'default'
            || (($previous['slug'] ?? '') === 'minimal-theme'
                && version_compare((string)($previous['version'] ?? '0'), $currentVersion, '<'));
        if ($previousIsObsolete) $repo->setPreviousActive(null);

        $this->pdo->exec("DELETE FROM themes WHERE slug='default' AND version='1.0.0' AND storage_path='' AND status<>'active'");
        $stmt = $this->pdo->query("SELECT id,version,storage_path FROM themes WHERE slug='minimal-theme' AND author='HayOS Core' AND status<>'active'");
        foreach ($stmt->fetchAll() as $old) {
            if (!version_compare((string)$old['version'], $currentVersion, '<')) continue;
            $path = (string)$old['storage_path'];
            $realRoot = realpath($themesDir);
            $realPath = realpath($path);
            if ($realRoot !== false && $realPath !== false && str_starts_with($realPath, $realRoot . DIRECTORY_SEPARATOR)) {
                $this->removeTree($realPath);
            }
            $delete = $this->pdo->prepare("DELETE FROM themes WHERE id=? AND status<>'active'");
            $delete->execute([(int)$old['id']]);
        }
    }

    private function checksum(string $dir): string
    {
        $hashes = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && !$file->isLink()) $hashes[] = hash_file('sha256', $file->getPathname());
        }
        sort($hashes);
        return hash('sha256', implode('', $hashes));
    }
}
