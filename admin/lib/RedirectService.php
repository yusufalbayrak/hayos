<?php
/**
 * RedirectService - 301 yonlendirme kurallarinin tek kaynagi.
 *
 * Iki kaynak birlestirilir:
 *  - `redirects` tablosu: otomatik kayitlar (slug degisikliginde yazilir;
 *    kaynak = 'slug-change' gibi).
 *  - settings.redirects_json: panelden elle girilen liste (mevcut davranis).
 * Ayni kaynak (from) iki yerde varsa ELLE girilen kural kazanir; boylece
 * panelden bir otomatik kurali ezmek mümkün olur.
 *
 * Tüketiciler: ThemePublisher::exportRedirects() (.redirects.json),
 * ThemePublisher::apacheRedirects() (.htaccess) ve sitemap dislama.
 * Router DB'siz calistigi icin yayin cikitisindaki .redirects.json okunur.
 */
declare(strict_types=1);

class RedirectService
{
    /** Yol eslestirme karsilastirmasi icin normalize bicim: /kucuk-harf, sonda / yok, .html yok. */
    public static function normalizePath(string $pathOrUrl): string
    {
        $p = trim($pathOrUrl);
        if ($p === '') return '';
        if (preg_match('#^https?://#i', $p)) {
            $p = (string)(parse_url($p, PHP_URL_PATH) ?? '');
        }
        $qs = strpos($p, '?');
        if ($qs !== false) $p = substr($p, 0, $qs);
        $hash = strpos($p, '#');
        if ($hash !== false) $p = substr($p, 0, $hash);
        $p = '/' . ltrim($p, '/');
        $p = (string)preg_replace('#/+#', '/', $p);
        if ($p !== '/') $p = rtrim($p, '/');
        if (str_ends_with(strtolower($p), '.html')) $p = substr($p, 0, -5);
        if ($p === '' || $p === '/index') $p = '/';
        return strtolower($p);
    }

    /**
     * Slug degisikligini 301 kurali olarak kaydeder (idempotent upsert).
     * from == to, kok yolu veya gecersiz deger sessizce atlanir.
     */
    public static function recordSlugChange(PDO $pdo, string $oldPathOrUrl, string $newPathOrUrl, string $source = 'slug-change'): bool
    {
        $from = self::normalizePath($oldPathOrUrl);
        $to = self::normalizePath($newPathOrUrl);
        if ($from === '' || $to === '' || $from === '/' || $from === $to) return false;
        if (!preg_match('#^/[a-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $from)) return false;
        if (!preg_match('#^/[a-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $to)) return false;
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO redirects (from_path, to_path, source) VALUES (?, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE to_path = VALUES(to_path), source = VALUES(source)'
            );
            $stmt->execute([$from, $to, mb_substr($source, 0, 32)]);
            return true;
        } catch (Throwable $e) {
            error_log('RedirectService: ' . $e->getMessage());
            return false;
        }
    }

    /** @return list<array{from:string,to:string,source:string}> */
    public static function tableRules(PDO $pdo): array
    {
        $out = [];
        try {
            foreach ($pdo->query('SELECT from_path, to_path, source FROM redirects ORDER BY id') as $r) {
                $from = trim((string)($r['from_path'] ?? ''));
                $to = trim((string)($r['to_path'] ?? ''));
                if ($from === '' || $to === '') continue;
                if (!self::validFrom($from) || !self::validTo($to)) continue;
                $out[] = ['from' => $from, 'to' => $to, 'source' => (string)($r['source'] ?? 'auto')];
            }
        } catch (Throwable $e) {
            // tablo yoksa (eski kurulum) bos liste
        }
        return $out;
    }

    /** @return list<array{from:string,to:string}> */
    public static function settingsRules(PDO $pdo): array
    {
        $out = [];
        try {
            $raw = (string)$pdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
            $list = $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($list)) return [];
            foreach ($list as $r) {
                if (!is_array($r)) continue;
                $from = trim((string)($r['from'] ?? ''));
                $to = trim((string)($r['to'] ?? ''));
                if ($from === '' || $to === '' || $from === $to) continue;
                if (!str_starts_with($from, '/')) continue;
                if (!str_starts_with($to, '/') && !str_starts_with(strtolower($to), 'https://')) continue;
                $out[] = ['from' => $from, 'to' => $to];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /**
     * Birlesik kural listesi (tablo + elle). Anahtar: normalize edilmis from.
     * Elle girilen kural ayni kaynak icin tablo kuralini ezer.
     *
     * @return list<array{from:string,to:string,source:string}>
     */
    public static function allRules(PDO $pdo, int $limit = 2000): array
    {
        $byKey = [];
        foreach (self::tableRules($pdo) as $r) {
            $key = self::normalizePath($r['from']);
            $byKey[$key] = ['from' => $r['from'], 'to' => $r['to'], 'source' => $r['source']];
        }
        foreach (self::settingsRules($pdo) as $r) {
            $key = self::normalizePath($r['from']);
            $byKey[$key] = ['from' => $r['from'], 'to' => $r['to'], 'source' => 'manual'];
        }
        $out = [];
        foreach ($byKey as $key => $r) {
            if ($r['from'] === $r['to']) continue;
            // .html -> uzantisiz ayni yol kendine yonlendirmedir; .htaccess
            // zaten temiz URL kuralini uygular. Bu kayitlar sitemap'te sayfayi
            // yanlislikla "yonlendirme kaynagi" sayip disarida birakiyordu.
            if ($key !== '' && $key === self::normalizePath((string)$r['to'])) continue;
            $out[] = $r;
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /**
     * Yayin koku icindeki .redirects.json dosyasindan yonlendirme kaynagi kumesi.
     * @return array<string,bool>
     */
    public static function releaseRedirectSources(string $releasePath): array
    {
        $file = rtrim($releasePath, '/') . '/.redirects.json';
        if (!is_file($file)) return [];
        $dec = json_decode((string)@file_get_contents($file), true);
        if (!is_array($dec)) return [];
        $rules = [];
        foreach ($dec as $r) {
            if (!is_array($r)) continue;
            $from = trim((string)($r['from'] ?? ''));
            $to = trim((string)($r['to'] ?? ''));
            if ($from === '' || $to === '') continue;
            if (self::normalizePath($from) === self::normalizePath($to)) continue;
            $rules[] = ['from' => $from, 'to' => $to];
        }
        return self::sourceSet($rules);
    }

    /** Goreli yayin dosyasi (/kategori/hizmet.html gibi) yonlendirme kaynagi mi? */
    public static function isRedirectRelPath(string $relPath, array $sourceSet): bool
    {
        $rel = '/' . ltrim(str_replace('\\', '/', $relPath), '/');
        if (self::isRedirectSource($rel, $sourceSet)) return true;
        $clean = '/' . ltrim((string)preg_replace('/\.html?$/i', '', $rel), '/');
        return self::isRedirectSource($clean, $sourceSet);
    }

    /**
     * Verilen URL/yol yonlendirme kaynagi mi? (Sitemap dislama icin.)
     * @param array<string,bool> $sourceSet normalize edilmis yollar (onbellek)
     */
    public static function isRedirectSource(string $urlOrPath, array $sourceSet): bool
    {
        $n = self::normalizePath($urlOrPath);
        return $n !== '/' && isset($sourceSet[$n]);
    }

    /**
     * Kural listesinden normalize kaynak kumesi uretir (sitemap dislama icin).
     * @param list<array{from?:string,to?:string}> $rules
     * @return array<string,bool>
     */
    public static function sourceSet(array $rules): array
    {
        $set = [];
        foreach ($rules as $r) {
            if (!is_array($r)) continue;
            $n = self::normalizePath((string)($r['from'] ?? ''));
            if ($n !== '' && $n !== '/') $set[$n] = true;
        }
        return $set;
    }

    private static function validFrom(string $from): bool
    {
        $n = '/' . ltrim($from, '/');
        return $n !== '/' && (bool)preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $n);
    }

    private static function validTo(string $to): bool
    {
        if (str_starts_with($to, '/')) return str_starts_with($to, '/') && (bool)preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $to);
        return (bool)preg_match('#^https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+$#i', $to);
    }
}
