<?php
declare(strict_types=1);

namespace MiniCms\Services;

use MiniCms\DB\Migrations;

// Tek tik guncelleme: release ZIP indir -> sha dogrula -> kod yedegi al ->
// ac (cekirdek disindakiler korunur) -> migrate -> site uret -> saglik kontrolu.
// Her adimda hata = dosya geri yukleme + acik rapor. ZIP kaynagi yonetici
// tarafindan verilir (or. GitHub releases sayfasindaki hayos-vX.Y.Z.zip).
final class UpdateService
{
    /** @var list<string> acma disinda tutulan goreli yollar (prefix eslesme) */
    public const KEEP = ['storage/', 'public/site/', '.git/', 'node_modules/', '.hermes/'];

    /** Desteklenen guncelleme kanallari. */
    public const CHANNELS = ['stable', 'beta'];

    /** Imza sozlesmesi surumu; payload degisirse bu numara artar. */
    public const SIGN_PREFIX = 'hayos-update-v1';

    /** hayos-v1.2.3.zip -> 1.2.3; hayos-v1.2.3-beta.1.zip -> 1.2.3-beta.1 (eslesmezse null) */
    public static function parseVersion(string $filename): ?string
    {
        $base = basename($filename);
        if (!preg_match('/^hayos-v(\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?)\.zip$/', $base, $m)) return null;
        return $m[1];
    }

    public static function isNewer(string $have, string $want): bool
    {
        return version_compare($want, $have, '>');
    }

    public static function excluded(string $rel): bool
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        foreach (self::KEEP as $k) {
            if ($rel === rtrim($k, '/') || str_starts_with($rel, $k)) return true;
        }
        return false;
    }

    /** Yonetici saglayan URL guvenli mi (https + herkese acik host). */
    public static function urlAllowed(string $url): bool
    {
        if (!str_starts_with(strtolower($url), 'https://')) return false;
        if (mb_strlen($url) > 500) return false;
        return !NewsletterService::isBlockedWebhookUrl($url);
    }

    /** URL'den gecici dosyaya indir (100MB tavan). @return dosya yolu */
    public static function downloadToTemp(string $url): string
    {
        if (!self::urlAllowed($url)) throw new \RuntimeException('bad_url');
        $tmp = tempnam(sys_get_temp_dir(), 'hayos-upd-');
        if ($tmp === false) throw new \RuntimeException('tmp');
        $fp = fopen($tmp, 'wb');
        if (!$fp) throw new \RuntimeException('tmp');
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_FILE => $fp,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_TIMEOUT => 120,
                    CURLOPT_CONNECTTIMEOUT => 15,
                    CURLOPT_USERAGENT => 'HayOS-Updater/1.0',
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                ]);
                // Asiri buyuk yanitlari erken kes.
                curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, static function ($ch, $dlTotal) use ($tmp): int {
                    if ($dlTotal > 100 * 1024 * 1024) return 1;
                    return 0;
                });
                curl_setopt($ch, CURLOPT_NOPROGRESS, false);
                $ok = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                if (!$ok || $code < 200 || $code >= 300) throw new \RuntimeException('download');
            } else {
                $ctx = stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 1, 'max_redirects' => 3, 'user_agent' => 'HayOS-Updater/1.0']]);
                $data = @file_get_contents($url, false, $ctx, 0, 100 * 1024 * 1024 + 1);
                if (!is_string($data) || strlen($data) > 100 * 1024 * 1024) throw new \RuntimeException('download');
                fwrite($fp, $data);
            }
        } finally {
            fclose($fp);
        }
        if (filesize($tmp) < 1024) { @unlink($tmp); throw new \RuntimeException('download'); }
        return $tmp;
    }

    /**
     * Indirilmis ZIP'i kok dizine uygula.
     *
     * $declaredVersion: URL'den ayristirilan surum (update_apply.php gecirir).
     * Zorunlu cunku indirilen dosya gecici ada sahiptir (`tempnam` -> hayos-upd-XXXX)
     * ve dosya adindan surum okunamaz; once sadece $zipPath'e bakildigi icin
     * surum kontrolu (`isNewer`) HICCALISMIYORDU: eski surum geri yuklenebiliyor
     * ve "basarili" raporlaniyordu. Surum bildirilmezse guncelleme durdurulur
     * (fail closed) - geri yukleme korumasi olmadan yazmak daha kotudur.
     *
     * @return array{version:string,steps:list<string>}
     * @throws \RuntimeException adım adiyla (downloaded, verified, backed_up, extracted, migrated, published)
     */
    public static function applyFromFile(\PDO $pdo, string $root, string $zipPath, ?string $sha256, bool $rebuild = true, string $currentVersion = '0.0.0', ?string $declaredVersion = null): array
    {
        $steps = [];
        if (!is_file($zipPath)) throw new \RuntimeException('missing_zip');
        // Oncelik gecirilen surum, yoksa dosya adi (yerel dosya ile calisma).
        $ver = $declaredVersion ?? self::parseVersion($zipPath);
        if ($ver === null) {
            throw new \RuntimeException('version_unknown');
        }
        if ($currentVersion !== '' && $currentVersion !== '0.0.0' && !self::isNewer($currentVersion, $ver)) {
            throw new \RuntimeException('not_newer');
        }
        $steps[] = 'downloaded';
        if ($sha256 !== null && $sha256 !== '') {
            $actual = hash_file('sha256', $zipPath);
            if (!is_string($actual) || !hash_equals(strtolower($sha256), strtolower($actual))) {
                throw new \RuntimeException('checksum');
            }
        }
        $steps[] = 'verified';
        $codeBackup = $root . '/storage/backups/code-' . date('Ymd-His') . '.tgz';
        self::backupCode($root, $codeBackup);
        $steps[] = 'backed_up';
        try {
            self::extractFiltered($zipPath, $root);
            $steps[] = 'extracted';
            $done = (new Migrations($pdo, $root . '/database/migrations'))->run();
            $steps[] = 'migrated:' . count($done);
            if ($rebuild) {
                $pub = (new PublicationService($pdo, self::pubConfig($root)))->rebuild();
                if (empty($pub['ok'])) throw new \RuntimeException('publish_failed');
                $steps[] = 'published';
            }
        } catch (\Throwable $e) {
            self::restoreCode($root, $codeBackup);
            $prev = $e instanceof \RuntimeException ? $e->getMessage() : 'failed';
            throw new \RuntimeException('rolled_back:' . $prev);
        }
        return ['version' => $ver, 'steps' => $steps];
    }

    /**
     * Istemci kanali bu surumu kabul eder mi?
     * stable yalniz stable; beta stable + beta.
     */
    public static function channelAllows(string $clientChannel, string $releaseChannel): bool
    {
        if (!in_array($clientChannel, self::CHANNELS, true)) return false;
        if (!in_array($releaseChannel, self::CHANNELS, true)) return false;
        if ($clientChannel === 'beta') return true;
        return $releaseChannel === 'stable';
    }

    /**
     * Imzalanan kanonik metin (yeni satir = \n). Imza Ed25519 ile bu metin
     * uzerine atilir; feed'deki alanlar bu sirayla degismemelidir.
     * @param array<string,mixed> $r
     */
    public static function releasePayload(array $r): string
    {
        return self::SIGN_PREFIX . "\n"
            . 'version=' . (string)($r['version'] ?? '') . "\n"
            . 'channel=' . (string)($r['channel'] ?? '') . "\n"
            . 'sha256=' . strtolower((string)($r['sha256'] ?? '')) . "\n"
            . 'zip_url=' . (string)($r['zip_url'] ?? '');
    }

    /** 32 bayt ham Ed25519 acik anahtarinin base64 karsiligi mi? */
    public static function publicKeyValid(string $b64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) return false;
        $raw = base64_decode($b64, true);
        return is_string($raw) && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
    }

    /**
     * Release'i Ed25519 gizli anahtarla imzalar (base64 imza dondurur).
     * Surum yayinlama araci (scripts/update-feed-sign.php) ve testler kullanir.
     * @param array<string,mixed> $r
     */
    public static function signRelease(array $r, string $secretKeyB64): string
    {
        if (!function_exists('sodium_crypto_sign_detached')) throw new \RuntimeException('sodium_yok');
        $sk = base64_decode($secretKeyB64, true);
        if (!is_string($sk) || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new \RuntimeException('secret_key_invalid');
        return base64_encode(sodium_crypto_sign_detached(self::releasePayload($r), $sk));
    }

    /**
     * Feed release imzasini acik anahtarla dogrular. Acik anahtar gecersizse
     * veya imza yoksa false (fail closed).
     * @param array<string,mixed> $r
     */
    public static function verifyRelease(array $r, string $publicKeyB64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) return false;
        $pk = base64_decode($publicKeyB64, true);
        if (!is_string($pk) || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return false;
        $sig = base64_decode((string)($r['signature'] ?? ''), true);
        if (!is_string($sig) || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        try {
            return sodium_crypto_sign_verify_detached($sig, self::releasePayload($r), $pk);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Release alanlarini dogrular; hata varsa Turkce mesaj, yoksa null.
     * @param array<string,mixed> $r
     */
    public static function validateRelease(array $r): ?string
    {
        $v = trim((string)($r['version'] ?? ''));
        if (!preg_match('/^\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?$/', $v)) return 'version is invalid';
        $ch = (string)($r['channel'] ?? '');
        if (!in_array($ch, self::CHANNELS, true)) return 'channel is invalid (stable|beta)';
        $url = trim((string)($r['zip_url'] ?? ''));
        if (!self::urlAllowed($url)) return 'zip_url must be a secure https address';
        $fileVer = self::parseVersion(rawurldecode((string)(parse_url($url, PHP_URL_PATH) ?: '')));
        if ($fileVer === null || $fileVer !== $v) return 'zip_url file name does not match the version (hayos-vX.Y.Z.zip)';
        if (!preg_match('/^[a-f0-9]{64}$/i', (string)($r['sha256'] ?? ''))) return 'sha256 must be 64 hex characters';
        if (isset($r['notes']) && !is_string($r['notes'])) return 'notes must be text';
        if (is_string($r['notes'] ?? null) && mb_strlen($r['notes']) > 4000) return 'notes en fazla 4000 karakter';
        if (isset($r['size']) && (!is_int($r['size']) || $r['size'] < 0)) return 'size must be a non-negative integer';
        if (isset($r['released_at']) && !is_string($r['released_at'])) return 'released_at must be text';
        return null;
    }

    /**
     * Feed'den istemcinin kanalina uygun, mevcut surumden yeni en yuksek
     * surumu secer. Gecersiz release'ler atlanir.
     * @param array<string,mixed> $feed
     * @return array<string,mixed>|null
     */
    public static function pickRelease(array $feed, string $channel, string $currentVersion): ?array
    {
        $releases = $feed['releases'] ?? null;
        if (!is_array($releases)) return null;
        $best = null;
        foreach ($releases as $r) {
            if (!is_array($r)) continue;
            if (self::validateRelease($r) !== null) continue;
            if (!self::channelAllows($channel, (string)$r['channel'])) continue;
            if (!self::isNewer($currentVersion, (string)$r['version'])) continue;
            if ($best === null || version_compare((string)$r['version'], (string)$best['version'], '>')) $best = $r;
        }
        return $best;
    }

    private static function backupCode(string $root, string $out): void
    {
        $dir = dirname($out);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $ex = '';
        foreach (self::KEEP as $k) $ex .= ' --exclude=' . escapeshellarg(rtrim($k, '/'));
        exec('tar -czf ' . escapeshellarg($out) . $ex . ' -C ' . escapeshellarg($root) . ' . 2>/dev/null', $o, $code);
        if ($code !== 0 || !is_file($out)) throw new \RuntimeException('backup_failed');
    }

    private static function extractFiltered(string $zipPath, string $root): void
    {
        $z = new \ZipArchive();
        if ($z->open($zipPath) !== true) throw new \RuntimeException('bad_zip');
        try {
            for ($i = 0; $i < $z->numFiles; $i++) {
                $name = (string)$z->getNameIndex($i);
                if ($name === '' || str_contains($name, '..')) throw new \RuntimeException('bad_zip');
            }
            // Guvenli acim: tek tek, KEEP disi.
            for ($i = 0; $i < $z->numFiles; $i++) {
                $name = (string)$z->getNameIndex($i);
                if (str_ends_with($name, '/')) continue;
                if (self::excluded($name)) continue;
                $dest = $root . '/' . $name;
                $dir = dirname($dest);
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $stream = $z->getStream($name);
                if (!$stream) throw new \RuntimeException('bad_zip');
                $out = fopen($dest, 'wb');
                if (!$out) { fclose($stream); throw new \RuntimeException('write_failed'); }
                stream_copy_to_stream($stream, $out);
                fclose($stream);
                fclose($out);
            }
        } finally {
            $z->close();
        }
    }

    private static function restoreCode(string $root, string $backup): void
    {
        if (!is_file($backup)) return;
        exec('tar -xzf ' . escapeshellarg($backup) . ' -C ' . escapeshellarg($root) . ' 2>/dev/null');
    }

    /** @return array<string,mixed> */
    private static function pubConfig(string $root): array
    {
        return [
            'paths' => [
                'root' => $root, 'storage' => $root . '/storage', 'public' => $root . '/public',
                'themes_dir' => $root . '/storage/themes', 'releases_dir' => $root . '/storage/releases',
            ],
        ];
    }
}
