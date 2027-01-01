<?php
// Guncelleme kanali yoneticisi: feed ayarlari (URL, kanal, acik anahtar),
// imzali feed kontrolu, son kontrol onbellegi ve uygulama gecmisi.
// Feed semasi: docs/UPDATES.md. Imza dogrulamasi ZORUNLUDUR (acik anahtar yoksa
// kontrol reddedilir); imzalanan metin UpdateService::releasePayload().
declare(strict_types=1);

final class UpdateChannel
{
    public const SETTING_KEYS = [
        'feed_url' => 'update_feed_url',
        'channel' => 'update_channel',
        'public_key' => 'update_public_key',
    ];
    public const MAX_FEED_BYTES = 262144;

    private PDO $pdo;
    private string $dir; // storage/updates

    public function __construct(PDO $pdo, string $storageDir)
    {
        $this->pdo = $pdo;
        $this->dir = rtrim($storageDir, '/') . '/updates';
    }

    /** @return array{feed_url:string,channel:string,public_key:string} */
    public function config(): array
    {
        $cfg = ['feed_url' => '', 'channel' => 'stable', 'public_key' => ''];
        try {
            $in = implode(',', array_fill(0, count(self::SETTING_KEYS), '?'));
            $st = $this->pdo->prepare("SELECT k, v FROM settings WHERE k IN ($in)");
            $st->execute(array_values(self::SETTING_KEYS));
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
                foreach (self::SETTING_KEYS as $f => $key) if ($key === $k) $cfg[$f] = (string)$v;
            }
        } catch (Throwable $e) {
        }
        if (!in_array($cfg['channel'], MiniCms\Services\UpdateService::CHANNELS, true)) $cfg['channel'] = 'stable';
        return $cfg;
    }

    /**
     * @param array<string,mixed> $in
     * @return array{feed_url:string,channel:string,public_key:string}
     */
    public function saveConfig(array $in): array
    {
        $cur = $this->config();
        $feed = array_key_exists('feed_url', $in) ? trim((string)$in['feed_url']) : $cur['feed_url'];
        $channel = array_key_exists('channel', $in) ? trim((string)$in['channel']) : $cur['channel'];
        $pk = array_key_exists('public_key', $in) ? trim((string)$in['public_key']) : $cur['public_key'];
        if ($feed !== '' && !MiniCms\Services\UpdateService::urlAllowed($feed)) {
            throw new InvalidArgumentException('Feed adresi guvenli bir https URL olmali.');
        }
        if (!in_array($channel, MiniCms\Services\UpdateService::CHANNELS, true)) {
            throw new InvalidArgumentException('Kanal stable veya beta olmali.');
        }
        if ($pk !== '' && !MiniCms\Services\UpdateService::publicKeyValid($pk)) {
            throw new InvalidArgumentException('Acik anahtar base64 Ed25519 (32 bayt) biciminde olmali.');
        }
        $st = $this->pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        foreach (['feed_url' => $feed, 'channel' => $channel, 'public_key' => $pk] as $f => $val) {
            $st->execute([self::SETTING_KEYS[$f], $val]);
        }
        return $this->config();
    }

    /** Feed'i indirir (https, en fazla 256 KB, 15 sn). @return array<string,mixed> */
    public function fetchFeed(string $url): array
    {
        if (!MiniCms\Services\UpdateService::urlAllowed($url)) throw new RuntimeException('Feed adresi guvenli https URL olmali.');
        $raw = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 2,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_USERAGENT => 'HayOS-Updater/1.0',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if (!is_string($body) || $code < 200 || $code >= 300) throw new RuntimeException('Feed indirilemedi (HTTP ' . $code . ').');
            $raw = $body;
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 15, 'follow_location' => 1, 'max_redirects' => 2, 'user_agent' => 'HayOS-Updater/1.0']]);
            $body = @file_get_contents($url, false, $ctx, 0, self::MAX_FEED_BYTES + 1);
            if (!is_string($body)) throw new RuntimeException('Feed indirilemedi.');
            $raw = $body;
        }
        if (strlen($raw) > self::MAX_FEED_BYTES) throw new RuntimeException('Feed cok buyuk.');
        $feed = json_decode($raw, true);
        if (!is_array($feed)) throw new RuntimeException('Feed gecersiz JSON.');
        return $feed;
    }

    /**
     * Feed'i dogrular, kanala uygun surumu secer, imzayi dogrular ve sonucu
     * storage/updates/check-latest.json'a yazar.
     * @param array<string,mixed>|null $feedOverride test/CLI icin dogrudan feed
     * @return array<string,mixed>
     */
    public function check(string $currentVersion, ?array $feedOverride = null): array
    {
        $cfg = $this->config();
        if ($cfg['public_key'] === '') throw new RuntimeException('Imza dogrulamasi icin acik anahtar tanimli degil (ayarlardan girin).');
        if (!MiniCms\Services\UpdateService::publicKeyValid($cfg['public_key'])) throw new RuntimeException('Kayitli acik anahtar gecersiz.');
        $feed = $feedOverride ?? $this->fetchFeed($cfg['feed_url']);
        if ((int)($feed['schema_version'] ?? 1) !== 1) throw new RuntimeException('Feed schema_version desteklenmiyor.');
        if (isset($feed['releases']) && !is_array($feed['releases'])) throw new RuntimeException('Feed releases dizi olmali.');
        $release = MiniCms\Services\UpdateService::pickRelease($feed, $cfg['channel'], $currentVersion);
        if ($release !== null) {
            $relErr = MiniCms\Services\UpdateService::validateRelease($release);
            if ($relErr !== null) throw new RuntimeException('Release gecersiz: ' . $relErr);
            if (!MiniCms\Services\UpdateService::verifyRelease($release, $cfg['public_key'])) {
                throw new RuntimeException('Release imzasi dogrulanamadi (signature_invalid).');
            }
            $release['signed'] = true;
        }
        $result = [
            'ok' => true,
            'checked_at' => gmdate('c'),
            'current' => $currentVersion,
            'channel' => $cfg['channel'],
            'feed_url' => $cfg['feed_url'],
            'update_available' => $release !== null,
            'release' => $release === null ? null : [
                'version' => (string)$release['version'],
                'channel' => (string)$release['channel'],
                'released_at' => (string)($release['released_at'] ?? ''),
                'notes' => (string)($release['notes'] ?? ''),
                'zip_url' => (string)$release['zip_url'],
                'sha256' => strtolower((string)$release['sha256']),
                'size' => (int)($release['size'] ?? 0),
                'signature' => (string)$release['signature'],
                'signed' => true,
            ],
        ];
        $this->writeJson('check-latest.json', $result);
        return $result;
    }

    /** Son kontrol sonucunu okur (yoksa null). @return array<string,mixed>|null */
    public function lastCheck(): ?array
    {
        $f = $this->dir . '/check-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /**
     * Onbellekteki surumu UYGULAMA ONCESI yeniden dogrular: acik anahtar hala
     * ayni mi, imza gecerli mi, surum hala yeni mi, sha bicimi dogru mu.
     * @return array<string,mixed> guvenli release
     */
    public function verifiedCachedRelease(string $currentVersion): array
    {
        $cfg = $this->config();
        if ($cfg['public_key'] === '' || !MiniCms\Services\UpdateService::publicKeyValid($cfg['public_key'])) {
            throw new RuntimeException('Acik anahtar tanimli degil.');
        }
        $cache = $this->lastCheck();
        $rel = is_array($cache) ? ($cache['release'] ?? null) : null;
        if (!empty($cache['update_available']) && is_array($rel)) {
            // onbellekten gelen release'lerde signature dogrulamasi yapilir
            $relErr = MiniCms\Services\UpdateService::validateRelease($rel);
            if ($relErr !== null) throw new RuntimeException('Onbellekteki surum gecersiz: ' . $relErr);
            if (!MiniCms\Services\UpdateService::verifyRelease($rel, $cfg['public_key'])) {
                throw new RuntimeException('Onbellekteki surumun imzasi dogrulanamadi.');
            }
            if (!MiniCms\Services\UpdateService::isNewer($currentVersion, (string)$rel['version'])) {
                throw new RuntimeException('Bu surum zaten kurulu ya da daha eski.');
            }
            return $rel;
        }
        throw new RuntimeException('Uygulanacak guncelleme yok (once kontrol calistirin).');
    }

    /** @return list<array<string,mixed>> */
    public function history(): array
    {
        $f = $this->dir . '/history.json';
        if (!is_file($f)) return [];
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? array_values($j) : [];
    }

    /** @param array<string,mixed> $entry */
    public function appendHistory(array $entry): void
    {
        $list = $this->history();
        array_unshift($list, $entry);
        $this->writeJson('history.json', array_slice($list, 0, 20));
    }

    /** @param mixed $data */
    private function writeJson(string $name, $data): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) return;
        @file_put_contents($this->dir . '/' . $name, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }
}
