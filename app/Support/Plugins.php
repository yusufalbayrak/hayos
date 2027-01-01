<?php
declare(strict_types=1);

namespace MiniCms\Support;

// Eklenti yukleyici.
// - Yeni bicim: storage/plugins/<slug>/plugin.json + entry (or. plugin.php).
//   PDO'ya baglanildiktan sonra Plugins::boot() cagrilir; yalniz DB'de
//   enabled=1 olan eklentiler yuklenir (PluginManager yonetir).
// - Eski bicim: storage/plugins/*.php tek dosyalar; features.plugins bayragi
//   acikken yuklenir (geriye uyumluluk).
final class Plugins
{
    /** @var array<string,bool> ayni surec icinde tekrar yuklemeyi onler */
    private static array $booted = [];

    public static function enabled(array $config): bool
    {
        return !empty($config['features']['plugins']);
    }

    public static function load(array $config, string $storageDir): int
    {
        if (!self::enabled($config)) return 0;
        if (!is_dir($storageDir)) return 0;
        $n = 0;
        foreach (glob($storageDir . '/plugins/*.php') ?: [] as $f) {
            $base = basename((string)$f);
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,64}\.php$/', $base)) continue;
            if (!is_file((string)$f)) continue;
            try {
                require_once (string)$f;
                $n++;
            } catch (\Throwable $e) {
                error_log('plugin failed ' . $base . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    /**
     * DB'de etkin eklentileri yukler. Hata veren eklenti atlanir ve durumu
     * 'error' olarak isaretlenir (panelde gorunur). Donen: yuklenen sayisi.
     */
    public static function boot(\PDO $pdo, string $storageDir): int
    {
        try {
            $rows = $pdo->query('SELECT slug FROM plugins WHERE enabled = 1')->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable $e) {
            return 0; // plugins tablosu yok (kurulum oncesi / eski sema)
        }
        if (!$rows) return 0;
        $dir = rtrim($storageDir, '/') . '/plugins';
        $n = 0;
        foreach ($rows as $slug) {
            $slug = (string)$slug;
            if (isset(self::$booted[$slug])) continue;
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug)) continue;
            $p = $dir . '/' . $slug;
            $markError = static function (string $msg) use ($pdo, $slug): void {
                try {
                    $pdo->prepare("UPDATE plugins SET status = 'error', error_message = ?, updated_at = NOW() WHERE slug = ?")
                        ->execute([mb_substr($msg, 0, 500), $slug]);
                } catch (\Throwable $e) {
                }
            };
            $mf = $p . '/plugin.json';
            if (!is_file($mf)) { $markError('plugin.json not found'); continue; }
            $raw = json_decode((string)@file_get_contents($mf), true);
            if (!is_array($raw)) { $markError('plugin.json is not valid JSON'); continue; }
            // Manifest dogrulamasi PluginManager ile ayni kuralda; burada hafif
            // kontrol (admin/lib sinifina bagimli olmamak icin) yapilir.
            $entry = (string)($raw['entry'] ?? 'plugin.php');
            if (!preg_match('/^[a-z0-9][a-z0-9_.-]{0,64}\.php$/', $entry) || !is_file($p . '/' . $entry)) {
                $markError('entry file missing: ' . $entry);
                continue;
            }
            $caps = [];
            foreach ((array)($raw['capabilities'] ?? []) as $c) if (is_string($c)) $caps[] = $c;
            Hooks::setContext($slug, $caps);
            self::$booted[$slug] = true;
            try {
                require $p . '/' . $entry;
                $n++;
                $pdo->prepare("UPDATE plugins SET status = 'active', error_message = NULL, updated_at = NOW() WHERE slug = ? AND (status <> 'active' OR error_message IS NOT NULL)")
                    ->execute([$slug]);
            } catch (\Throwable $e) {
                $markError($e->getMessage());
                error_log('plugin load failed ' . $slug . ': ' . $e->getMessage());
            } finally {
                Hooks::setContext(null, null);
            }
        }
        return $n;
    }

    /** Test izolasyonu: yuklenmis eklenti onbellegini sifirlar. */
    public static function resetBootCache(): void
    {
        self::$booted = [];
    }
}
