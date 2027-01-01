<?php
declare(strict_types=1);

/**
 * Tema yazarları için indirilebilir örnek tema paketi.
 *
 * Kaynak: examples/theme-author-starter/ (sözleşmeye uyumlu, bloklu ve page.html'li
 * başlangıç teması). ZIP her istekte geçici bir dosyaya kurulur, gönderilir ve silinir;
 * repoda ikili ZIP tutulmaz.
 */
final class ThemeExample
{
    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/examples/theme-author-starter';
    }

    /** @return list<string> pakete giren göreli dosya yolları */
    public static function files(): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) return [];
        $out = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) continue;
            $abs = $file->getPathname();
            $rel = str_replace('\\', '/', substr($abs, strlen($dir) + 1));
            if ($rel === '' || str_starts_with($rel, '.') || str_contains($rel, '/.')) continue;
            $out[] = $rel;
        }
        sort($out, SORT_STRING);
        return $out;
    }

    /** Geçici ZIP dosyasının yolunu döndürür. Çağıran @unlink etmelidir. */
    public static function createZip(): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZipArchive eklentisi yok.');
        }
        $dir = self::dir();
        $files = self::files();
        if ($files === []) {
            throw new RuntimeException('Örnek tema dosyaları bulunamadı.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'hayos-theme-example-');
        if ($tmp === false) {
            throw new RuntimeException('Geçici dosya oluşturulamadı.');
        }
        @unlink($tmp);
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Örnek ZIP açılamadı.');
        }
        foreach ($files as $rel) {
            $zip->addFile($dir . '/' . $rel, $rel);
        }
        $zip->close();
        return $tmp;
    }
}
