<?php
// Lisans yoneticisi: Ed25519 imzali lisans anahtarlarini dogrular, sifreli
// saklar ve eklenti kurulumu icin lisans kosulunu uygular.
//
// Anahtar bicimi: HAYOS-LIC-v1.<base64url(payload JSON)>.<base64url(Ed25519 imza)>
// Imzalanan kanonik metin: LicenseManager::payloadString($payload)
// Imza acik anahtari: settings.store_public_key (base64 32 bayt)
// Anahtarlarin sifrelenmesi: IntegrationVault secretbox anahtari (storage/integrations/.key)
declare(strict_types=1);

require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/GscClient.php';

final class LicenseManager
{
    public const PREFIX = 'HAYOS-LIC-v1';
    public const STATUSES = ['unlicensed', 'active', 'expired', 'invalid'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS licenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plugin_slug VARCHAR(64) NOT NULL,
            license_key_enc LONGTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'unlicensed',
            plan VARCHAR(40) NULL,
            expires_at DATE NULL,
            domain VARCHAR(190) NULL,
            last_error TEXT NULL,
            last_validated_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_licenses_slug (plugin_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function setting(PDO $pdo, string $key): string
    {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            return trim((string)$st->fetchColumn());
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function saveSetting(PDO $pdo, string $key, string $value): void
    {
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$key, $value]);
    }

    public static function hostOf(string $domain): string
    {
        $d = trim($domain);
        if ($d === '') return '';
        $h = parse_url(str_contains($d, '://') ? $d : 'https://' . $d, PHP_URL_HOST);
        $h = strtolower(trim((string)$h, '/ '));
        if (str_starts_with($h, 'www.')) $h = substr($h, 4);
        return $h;
    }

    /**
     * Imzalanan kanonik metin. Alanlar bu sirayla degismemelidir.
     * @param array<string,mixed> $p
     */
    public static function payloadString(array $p): string
    {
        return self::PREFIX . "\n"
            . 'slug=' . (string)($p['slug'] ?? '') . "\n"
            . 'plan=' . (string)($p['plan'] ?? '') . "\n"
            . 'expires_at=' . (string)($p['expires_at'] ?? '') . "\n"
            . 'domain=' . strtolower((string)($p['domain'] ?? ''));
    }

    /** @param array<string,mixed> $payload */
    public static function sign(array $payload, string $secretKeyB64): string
    {
        if (!function_exists('sodium_crypto_sign_detached')) throw new RuntimeException('sodium_yok');
        $sk = base64_decode($secretKeyB64, true);
        if (!is_string($sk) || strlen($sk) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new RuntimeException('secret_key_invalid');
        return base64_encode(sodium_crypto_sign_detached(self::payloadString($payload), $sk));
    }

    /**
     * Lisans anahtari uretir (arac/test icin).
     * @param array<string,mixed> $payload slug, plan, expires_at, domain
     */
    public static function makeToken(array $payload, string $secretKeyB64): string
    {
        $clean = [
            'slug' => (string)($payload['slug'] ?? ''),
            'plan' => (string)($payload['plan'] ?? ''),
            'expires_at' => (string)($payload['expires_at'] ?? ''),
            'domain' => strtolower((string)($payload['domain'] ?? '')),
        ];
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sigRaw = base64_decode(self::sign($clean, $secretKeyB64), true);
        if (!is_string($sigRaw)) throw new RuntimeException('sign_failed');
        return self::PREFIX . '.' . self::b64url((string)$json) . '.' . self::b64url($sigRaw);
    }

    /** @return array<string,mixed>|null */
    public static function parseToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 4000) return null;
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) return null;
        $json = self::unb64url($parts[1]);
        $sig = self::unb64url($parts[2]);
        if ($json === null || $sig === null) return null;
        $data = json_decode($json, true);
        if (!is_array($data)) return null;
        foreach (['slug', 'plan', 'expires_at', 'domain'] as $k) if (!isset($data[$k]) || !is_string($data[$k])) return null;
        return ['payload' => $data, 'sig' => $sig];
    }

    /** @param array<string,mixed> $payload */
    public static function verify(array $payload, string $sigRaw, string $publicKeyB64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) return false;
        $pk = base64_decode($publicKeyB64, true);
        if (!is_string($pk) || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return false;
        if (strlen($sigRaw) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        try {
            return sodium_crypto_sign_verify_detached($sigRaw, self::payloadString($payload), $pk);
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64url(string $s): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $s)) return null;
        $pad = strlen($s) % 4;
        $raw = base64_decode(strtr($s, '-_', '+/') . ($pad ? str_repeat('=', 4 - $pad) : ''), true);
        return is_string($raw) ? $raw : null;
    }

    /**
     * Anahtari degerlendirir (kaydetmez). Gecerli ise status='active'.
     * @return array{status:string,plan:string,expires_at:string,domain:string,error:string}
     */
    public static function evaluate(PDO $pdo, string $token, string $expectedSlug, string $siteDomain): array
    {
        $fail = static fn(string $status, string $error): array => ['status' => $status, 'plan' => '', 'expires_at' => '', 'domain' => '', 'error' => $error];
        $token = trim($token);
        if ($token === '') return $fail('unlicensed', '');
        $parsed = self::parseToken($token);
        if ($parsed === null) return $fail('invalid', 'Licence key format is invalid.');
        $payload = $parsed['payload'];
        $pub = self::setting($pdo, 'store_public_key');
        if ($pub === '') return $fail('invalid', 'Store public key is not configured.');
        if (!self::verify($payload, $parsed['sig'], $pub)) return $fail('invalid', 'Licence signature could not be verified.');
        if ($payload['slug'] !== $expectedSlug) return $fail('invalid', 'The licence does not belong to this plugin.');
        $exp = trim($payload['expires_at']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) return $fail('invalid', 'Licence expiry date is invalid.');
        if ($exp < gmdate('Y-m-d')) return ['status' => 'expired', 'plan' => (string)$payload['plan'], 'expires_at' => $exp, 'domain' => (string)$payload['domain'], 'error' => 'The licence has expired.'];
        $licDomain = strtolower(trim((string)$payload['domain']));
        $siteHost = self::hostOf($siteDomain);
        if ($licDomain !== '' && $licDomain !== '*' && $licDomain !== $siteHost) {
            return ['status' => 'invalid', 'plan' => (string)$payload['plan'], 'expires_at' => $exp, 'domain' => $licDomain, 'error' => 'The licence is bound to a different domain.'];
        }
        return ['status' => 'active', 'plan' => (string)$payload['plan'], 'expires_at' => $exp, 'domain' => $licDomain, 'error' => ''];
    }

    /**
     * Lisansi kaydeder (anahtar sifreli). Degerlendirme sonucuyla durumu gunceller.
     * @return array<string,mixed> kayit (maskeli)
     */
    public static function save(PDO $pdo, string $storageDir, string $slug, string $token, string $siteDomain): array
    {
        self::ensure($pdo);
        $ev = self::evaluate($pdo, $token, $slug, $siteDomain);
        $vault = new IntegrationVault($pdo, $storageDir);
        $enc = $ev['status'] === 'unlicensed' ? null : $vault->encryptCredentials(['key' => trim($token)]);
        $st = $pdo->prepare('INSERT INTO licenses (plugin_slug, license_key_enc, status, plan, expires_at, domain, last_error, last_validated_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE license_key_enc=VALUES(license_key_enc), status=VALUES(status), plan=VALUES(plan), expires_at=VALUES(expires_at), domain=VALUES(domain), last_error=VALUES(last_error), last_validated_at=NOW(), updated_at=NOW()');
        $st->execute([$slug, $enc, $ev['status'], $ev['plan'] !== '' ? $ev['plan'] : null, preg_match('/^\d{4}-\d{2}-\d{2}$/', $ev['expires_at']) ? $ev['expires_at'] : null, $ev['domain'] !== '' ? $ev['domain'] : null, $ev['error'] !== '' ? $ev['error'] : null]);
        return self::get($pdo, $storageDir, $slug) ?? [];
    }

    public static function storedToken(PDO $pdo, string $storageDir, string $slug): string
    {
        try {
            $st = $pdo->prepare('SELECT license_key_enc FROM licenses WHERE plugin_slug = ? LIMIT 1');
            $st->execute([$slug]);
            $enc = (string)$st->fetchColumn();
            if ($enc === '') return '';
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->decryptCredentials($enc);
            return (string)($c['key'] ?? '');
        } catch (Throwable $e) {
            return '';
        }
    }

    public static function delete(PDO $pdo, string $slug): bool
    {
        self::ensure($pdo);
        $st = $pdo->prepare('DELETE FROM licenses WHERE plugin_slug = ?');
        $st->execute([$slug]);
        return $st->rowCount() > 0;
    }

    /**
     * Kayitli lisansi yeniden degerlendirir (suresi dolmus olabilir) ve gunceller.
     * @return array<string,mixed>
     */
    public static function revalidate(PDO $pdo, string $storageDir, string $slug, string $siteDomain): array
    {
        $token = self::storedToken($pdo, $storageDir, $slug);
        if ($token === '') return ['plugin_slug' => $slug, 'status' => 'unlicensed', 'error' => 'No licence key.'];
        return self::save($pdo, $storageDir, $slug, $token, $siteDomain);
    }

    public static function isActive(PDO $pdo, string $storageDir, string $slug, string $siteDomain): bool
    {
        $token = self::storedToken($pdo, $storageDir, $slug);
        if ($token === '') return false;
        $ev = self::evaluate($pdo, $token, $slug, $siteDomain);
        return $ev['status'] === 'active';
    }

    // --- Otomatik lisans uretimi (odeme sonrasi) icin imzalama gizli anahtari ---

    public static function saveSigningKey(PDO $pdo, string $storageDir, string $secretKeyB64): void
    {
        $secretKeyB64 = trim($secretKeyB64);
        $raw = base64_decode($secretKeyB64, true);
        if (!is_string($raw) || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Signing secret key must be base64 Ed25519 (64 bytes).');
        }
        $vault = new IntegrationVault($pdo, $storageDir);
        self::saveSetting($pdo, 'store_license_secret_enc', $vault->encryptCredentials(['key' => $secretKeyB64]));
    }

    public static function signingKey(PDO $pdo, string $storageDir): string
    {
        $enc = self::setting($pdo, 'store_license_secret_enc');
        if ($enc === '') return '';
        $vault = new IntegrationVault($pdo, $storageDir);
        $c = $vault->decryptCredentials($enc);
        return (string)($c['key'] ?? '');
    }

    public static function signingKeySet(PDO $pdo, string $storageDir): bool
    {
        $sk = self::signingKey($pdo, $storageDir);
        if ($sk === '') return false;
        $raw = base64_decode($sk, true);
        return is_string($raw) && strlen($raw) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES;
    }

    /**
     * Anahtar uretir + lisans kaydini olusturur (aktif). Imzalama gizli anahtari
     * tanimli degilse hata verir.
     * @return array{token:string,license:array<string,mixed>,expires_at:string}
     */
    public static function issue(PDO $pdo, string $storageDir, string $slug, string $siteDomain, string $plan = 'standard', int $days = 365): array
    {
        $secret = self::signingKey($pdo, $storageDir);
        if ($secret === '' || !self::signingKeySet($pdo, $storageDir)) {
            throw new RuntimeException('Signing secret key is not configured (Store settings).');
        }
        $days = max(1, $days);
        $expires = gmdate('Y-m-d', time() + $days * 86400);
        $domain = self::hostOf($siteDomain);
        $token = self::makeToken(['slug' => $slug, 'plan' => $plan, 'expires_at' => $expires, 'domain' => $domain !== '' ? $domain : '*'], $secret);
        $license = self::save($pdo, $storageDir, $slug, $token, $siteDomain);
        return ['token' => $token, 'license' => $license, 'expires_at' => $expires];
    }

    /** @return array<string,mixed> maskeli kayit */
    public static function get(PDO $pdo, string $storageDir, string $slug): array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM licenses WHERE plugin_slug = ? LIMIT 1');
            $st->execute([$slug]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $r = null;
        }
        if (!is_array($r)) return ['plugin_slug' => $slug, 'status' => 'unlicensed', 'plan' => '', 'expires_at' => '', 'domain' => '', 'error' => '', 'key_tail' => '', 'last_validated_at' => ''];
        $token = self::storedToken($pdo, $storageDir, $slug);
        return [
            'plugin_slug' => (string)$r['plugin_slug'],
            'status' => (string)$r['status'],
            'plan' => (string)($r['plan'] ?? ''),
            'expires_at' => (string)($r['expires_at'] ?? ''),
            'domain' => (string)($r['domain'] ?? ''),
            'error' => (string)($r['last_error'] ?? ''),
            'key_tail' => $token !== '' ? '…' . substr($token, -6) : '',
            'last_validated_at' => (string)($r['last_validated_at'] ?? ''),
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function all(PDO $pdo, string $storageDir): array
    {
        try {
            $rows = $pdo->query('SELECT plugin_slug FROM licenses ORDER BY plugin_slug ASC')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $slug) $out[] = self::get($pdo, $storageDir, (string)$slug);
        return $out;
    }
}
