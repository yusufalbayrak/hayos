<?php
declare(strict_types=1);

// Tema medyasini kutuphaneye entegre eder: gorsel/ses/video/belge kopyalanir,
// tema dizini degismez. Daha once aktarilanlar (theme_path eslesmesi) atlanir;
// kutuphanedeki kopyalar kullanicinin duzenine birakilir. Baslik yalnizca
// dosya adidir (`icon-512.png`); kaynak yolu degismez theme_path alanindadir.
// Yukleme ve etkinlestirme akislarinin ortak adimidir; asla hata firlatmaz.
final class ThemeMediaSync
{
    /** @return array{imported:int,skipped:int} */
    public static function sync(PDO $pdo, string $uploadsDir, string $themeDir, string $slug): array
    {
        $imported = 0;
        $skipped = 0;
        try {
            if ($uploadsDir === '' || !is_dir($uploadsDir) || !is_dir($themeDir)) return ['imported' => 0, 'skipped' => 0];
            $mediaSvc = new MiniCms\Services\MediaService($uploadsDir);
            $pdo->prepare('INSERT IGNORE INTO media_folders (name) VALUES (?)')->execute([$slug]);
            $mediaExts = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'mp3', 'm4a', 'ogg', 'wav', 'mp4', 'webm', 'ogv', 'mov', 'pdf'];
            $scan = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($themeDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            $seenStmt = $pdo->prepare('SELECT id FROM media WHERE theme_path = ? LIMIT 1');
            $insStmt = $pdo->prepare('INSERT INTO media (filename, orig_name, folder, theme_path, mime, size_kb, width, height) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($scan as $file) {
                if (!$file->isFile() || $file->isLink()) continue;
                $rel = substr($file->getPathname(), strlen($themeDir) + 1);
                if ($rel === false || $rel === '') continue;
                if (!in_array(strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)), $mediaExts, true)) continue;
                $seenStmt->execute([$rel]);
                if ($seenStmt->fetch()) { $skipped++; continue; }
                try {
                    $stem = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string)pathinfo($rel, PATHINFO_FILENAME)));
                    $stem = trim((string)preg_replace('/-+/', '-', (string)$stem), '-') ?: 'tema';
                    $stored = $mediaSvc->import($file->getPathname(), mb_substr($stem, 0, 80));
                    $insStmt->execute([$stored['filename'], basename($rel), $slug, $rel, $stored['mime'], $stored['size_kb'], $stored['width'], $stored['height']]);
                    $imported++;
                } catch (Throwable $e) {
                    error_log('theme media import: ' . $rel . ': ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            error_log('theme media import: ' . $e->getMessage());
        }
        return ['imported' => $imported, 'skipped' => $skipped];
    }
}
