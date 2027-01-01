<?php
/**
 * VerificationFiles - arama motoru dogrulama dosyalari (GSC / Bing Webmaster).
 *
 * Google Search Console HTML dosyasi (google<hex>.html) ve Bing
 * BingSiteAuth.xml site KOKUNDE sunulmak zorundadir. Panelden yuklenen
 * dosyalar storage/verification altinda tutulur; yayin sirasinda release
 * kokune kopyalanir (syncToRelease). Ad ve icerik deseni zorunlu:
 * baska dosya koke yazilamaz (istemci koke dosya yukleme kanali olmaz).
 */
declare(strict_types=1);

final class VerificationFiles
{
    public const MAX_BYTES = 65536;
    public const GOOGLE_PATTERN = '/^google[0-9a-f]{8,64}\.html$/i';
    public const YANDEX_PATTERN = '/^yandex_[0-9a-f]{8,64}\.html$/i';
    public const BING_NAME = 'BingSiteAuth.xml';

    /** Dosya hangi arama motoruna ait: 'google' | 'bing' | '' */
    public static function engine(string $name): string
    {
        $name = basename(trim($name));
        if (preg_match(self::GOOGLE_PATTERN, $name)) return 'google';
        if (preg_match(self::YANDEX_PATTERN, $name)) return 'yandex';
        if (strcasecmp($name, self::BING_NAME) === 0) return 'bing';
        return '';
    }

    public static function isAllowedName(string $name): bool
    {
        return self::engine($name) !== '';
    }

    /** Yayın koku içindeki göreli yol bir arama motoru doğrulama dosyası mı? */
    public static function isVerificationPath(string $relPath): bool
    {
        $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
        return !str_contains($relPath, '/') && self::engine($relPath) !== '';
    }

    /** Kayitli dosya adini kanonik bicime getirir (Bing adi birebir). */
    public static function canonicalName(string $name): string
    {
        $name = basename(trim($name));
        return self::engine($name) === 'bing' ? self::BING_NAME : $name;
    }

    /**
     * Ad + icerik dogrulamasi.
     * @return string '' = gecerli; 'name' | 'size' | 'content' = hata kodu
     */
    public static function validate(string $name, string $content): string
    {
        if (!self::isAllowedName($name)) return 'name';
        if (strlen($content) > self::MAX_BYTES) return 'size';
        if (trim($content) === '') return 'content';
        $engine = self::engine($name);
        if ($engine === 'google') {
            // GSC dosyasinin icerigi: "google-site-verification: google<hex>.html"
            $name = basename(trim($name));
            if (!preg_match('/google-site-verification\s*:\s*' . preg_quote($name, '/') . '\s*/i', $content)) return 'content';
            return '';
        }
        if ($engine === 'yandex') {
            // Yandex Webmaster dosyasi: adi yandex_<kod>.html, icerigi "Verification: <kod>"
            $name = basename(trim($name));
            if (!preg_match('/^yandex_([0-9a-f]{8,64})\.html$/i', $name, $m)) return 'name';
            if (!preg_match('/Verification\s*:\s*' . preg_quote($m[1], '/') . '\b/i', $content)) return 'content';
            return '';
        }
        if ($engine === 'bing') {
            // BingSiteAuth.xml: <users><user>...</user></users>
            $prev = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($content);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            if ($xml === false) return 'content';
            $user = trim((string)($xml->user ?? ''));
            if ($user === '') return 'content';
            return '';
        }
        return 'name';
    }

    /**
     * storage/verification icindeki gecerli dosyalar.
     * @return list<array{name:string,size:int,modified:int,engine:string}>
     */
    public static function listFiles(string $dir): array
    {
        $dir = rtrim($dir, '/');
        if (!is_dir($dir)) return [];
        $out = [];
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..' || !self::isAllowedName($name)) continue;
            $path = $dir . '/' . $name;
            if (!is_file($path)) continue;
            $out[] = [
                'name' => $name,
                'size' => (int)filesize($path),
                'modified' => (int)filemtime($path),
                'engine' => self::engine($name),
            ];
        }
        usort($out, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $out;
    }

    /** Dogrulanmis dosyayi kaydeder. @return bool basarili mi */
    public static function save(string $dir, string $name, string $content): bool
    {
        if (self::validate($name, $content) !== '') return false;
        $dir = rtrim($dir, '/');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return false;
        $target = $dir . '/' . self::canonicalName($name);
        return @file_put_contents($target, $content, LOCK_EX) !== false;
    }

    public static function delete(string $dir, string $name): bool
    {
        if (!self::isAllowedName($name)) return false;
        $path = rtrim($dir, '/') . '/' . self::canonicalName($name);
        if (!is_file($path)) return false;
        return @unlink($path);
    }

    /**
     * storage/verification icindeki dosyalari yayin koku (release) altina
     * kopyalar; yalniz desene uyanlar. @return int Kopyalanan dosya sayisi
     */
    public static function syncToRelease(string $dir, string $releasePath): int
    {
        $dir = rtrim($dir, '/');
        $releasePath = rtrim($releasePath, '/');
        if (!is_dir($dir) || !is_dir($releasePath)) return 0;
        $count = 0;
        foreach (self::listFiles($dir) as $f) {
            $src = $dir . '/' . $f['name'];
            $content = (string)@file_get_contents($src);
            if (self::validate($f['name'], $content) !== '') continue;
            if (@file_put_contents($releasePath . '/' . $f['name'], $content, LOCK_EX) !== false) $count++;
        }
        return $count;
    }
}
