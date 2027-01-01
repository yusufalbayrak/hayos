<?php
declare(strict_types=1);

/** ThemeValidator concern: Path methods. */
trait ThemeValidatorPathTrait
{
    private function hasPathTraversal(string $path): bool
    {
        return !$this->isSafeEntryName($path);
    }

    private function hasForbiddenExtension(string $path): bool
    {
        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::FORBIDDEN_EXTENSIONS, true);
    }

    private function hasForbiddenBasename(string $path): bool
    {
        $base = strtolower(basename(str_replace('\\', '/', $path)));
        if (in_array($base, self::FORBIDDEN_BASENAMES, true)) return true;
        if (str_starts_with($base, '.htaccess') || str_starts_with($base, '.user.ini')) return true;
        return false;
    }

    private function hasDoubleExtension(string $path): bool
    {
        // ornek: tema.jpg.php, style.css.htaccess -> reddet.
        $parts = explode('.', strtolower(basename($path)));
        if (count($parts) < 3) return false;
        $risky = array_merge(self::FORBIDDEN_EXTENSIONS, self::PHP_EXTENSIONS, ['htaccess', 'user.ini', 'env']);
        foreach (array_slice($parts, 1, -1) as $mid) {
            if (in_array($mid, $risky, true)) return true;
        }
        return false;
    }

    private function hasAllowedExtension(string $path): bool
    {
        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::ALLOWED_EXTENSIONS, true);
    }

    private function isDirectory(string $path): bool
    {
        return substr($path, -1) === '/';
    }

    /**
     * OS gezgin artıkları (macOS __MACOSX/._*, .DS_Store; Windows Thumbs.db,
     * desktop.ini): tema içeriği değildir, doğrulamayı kirletmemesi için
     * listeleme aşamasında sessizce atlanır. Güvenlik etkisi yoktur çünkü
     * bu girdiler hiçbir zaman diske çıkarılmaz ve sayılmaz.
     */
    private static function isOsJunkEntry(string $name): bool
    {
        $norm = str_replace('\\', '/', $name);
        if ($norm === '' || $norm === '__MACOSX' || $norm === '__MACOSX/' || str_starts_with($norm, '__MACOSX/')) return true;
        $base = strtolower(basename($norm));
        if ($base === '.ds_store' || $base === 'thumbs.db' || $base === 'desktop.ini') return true;
        if (str_starts_with($base, '._')) return true;
        return false;
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) return;
        $items = array_diff((array)scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            if (is_link($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                $this->rrmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }

    private function result(): array
    {
        return [
            'ok' => empty($this->errors),
            'errors' => $this->errors,
            'warnings' => $this->warnings,
        ];
    }
}
