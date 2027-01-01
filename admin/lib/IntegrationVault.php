<?php
// Entegrasyon kasasi: saglayici kayit defteri, kimlik bilgilerinin sifreli
// saklanmasi (libsodium secretbox, dosya tabanli anahtar) ve saglik testleri.
// Kimlik bilgileri panele GERI DONDURULMEZ; yalnizca "kayitli mi" bilgisi ve
// sir olmayan alanlarin degerleri gosterilir.
declare(strict_types=1);

final class IntegrationVault
{
    public const STATUSES = ['not_connected', 'configured', 'verified', 'error'];
    private PDO $pdo;
    private string $storageDir;

    public function __construct(PDO $pdo, string $storageDir)
    {
        $this->pdo = $pdo;
        $this->storageDir = rtrim($storageDir, '/');
        self::ensure($pdo);
    }

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS integrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            provider VARCHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL DEFAULT '',
            category VARCHAR(40) NOT NULL DEFAULT '',
            credentials_enc LONGTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'configured',
            last_error TEXT NULL,
            last_checked_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_integrations_provider (provider)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * Kayitli saglayicilar. Alan tipleri: text, textarea, secret, url, email, select.
     * @return array<string,array<string,mixed>>
     */
    public static function providers(): array
    {
        return [
            'indexnow' => [
                'name' => 'IndexNow', 'category' => 'SEO',
                'description' => 'Instant URL notification to Bing, Yandex and other IndexNow participants; the key file is published to the site root.',
                'docs' => 'https://www.indexnow.org/',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true, 'help' => '8-128 characters: letters, digits, hyphen. May match the IndexNow key in site settings.'],
                ],
            ],
            'google_search_console' => [
                'name' => 'Google Search Console', 'category' => 'SEO',
                'description' => 'GSC access via a service account for search performance and index status.',
                'docs' => 'https://developers.google.com/webmaster-tools',
                'fields' => [
                    ['key' => 'service_account_json', 'label' => 'Service account JSON', 'type' => 'textarea', 'secret' => true, 'required' => true, 'help' => 'Contents of the GCP service account key JSON file.'],
                    ['key' => 'property', 'label' => 'Property', 'type' => 'text', 'required' => true, 'placeholder' => 'sc-domain:example.com or https://example.com/'],
                ],
            ],
            'bing_webmaster' => [
                'name' => 'Bing Webmaster', 'category' => 'SEO',
                'description' => 'Bing Webmaster Tools API key and site URL.',
                'docs' => 'https://www.bing.com/webmasters',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true],
                    ['key' => 'site_url', 'label' => 'Site URL', 'type' => 'url', 'required' => true, 'placeholder' => 'https://example.com/'],
                ],
            ],
            'google_analytics' => [
                'name' => 'Google Analytics 4', 'category' => 'Analytics',
                'description' => 'Server-side event delivery with Measurement ID and Measurement Protocol API secret.',
                'docs' => 'https://developers.google.com/analytics/devguides/collection/protocol/ga4',
                'fields' => [
                    ['key' => 'measurement_id', 'label' => 'Measurement ID', 'type' => 'text', 'required' => true, 'placeholder' => 'G-XXXXXXXXXX'],
                    ['key' => 'api_secret', 'label' => 'API secret', 'type' => 'secret', 'required' => true],
                    ['key' => 'property_id', 'label' => 'GA4 Property ID (optional)', 'type' => 'text', 'required' => false, 'placeholder' => '392817537', 'help' => 'Numeric GA4 property ID for the Data API report; the GSC service account must be added as Viewer.'],
                ],
            ],
            'cloudflare' => [
                'name' => 'Cloudflare', 'category' => 'Infrastructure',
                'description' => 'API token for cache purge and zone settings.',
                'docs' => 'https://developers.cloudflare.com/api/',
                'fields' => [
                    ['key' => 'api_token', 'label' => 'API token', 'type' => 'secret', 'required' => true],
                    ['key' => 'zone_id', 'label' => 'Zone ID', 'type' => 'text', 'required' => true, 'help' => '32-character hex zone ID.'],
                ],
            ],
            'smtp' => [
                'name' => 'SMTP / E-mail', 'category' => 'Communication',
                'description' => 'SMTP server for form and system e-mails.',
                'docs' => '',
                'fields' => [
                    ['key' => 'host', 'label' => 'SMTP host', 'type' => 'text', 'required' => true, 'placeholder' => 'smtp.example.com'],
                    ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'required' => true, 'placeholder' => '587'],
                    ['key' => 'encryption', 'label' => 'Encryption', 'type' => 'select', 'options' => ['tls', 'ssl', 'none'], 'required' => true],
                    ['key' => 'username', 'label' => 'Username', 'type' => 'text', 'required' => true],
                    ['key' => 'password', 'label' => 'Password', 'type' => 'secret', 'required' => true],
                    ['key' => 'from_email', 'label' => 'Sender e-mail', 'type' => 'email', 'required' => true, 'placeholder' => 'no-reply@example.com'],
                    ['key' => 'from_name', 'label' => 'Sender name', 'type' => 'text', 'required' => false],
                ],
            ],
            'resend' => [
                'name' => 'Resend', 'category' => 'Communication',
                'description' => 'Transactional e-mail delivery via the Resend API.',
                'docs' => 'https://resend.com/docs',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true, 'placeholder' => 're_...'],
                    ['key' => 'from_email', 'label' => 'Sender e-mail', 'type' => 'email', 'required' => true],
                ],
            ],
            'telegram' => [
                'name' => 'Telegram', 'category' => 'Notification',
                'description' => 'Sends publish, form and SEO alerts to a Telegram chat.',
                'docs' => 'https://core.telegram.org/bots/api',
                'fields' => [
                    ['key' => 'bot_token', 'label' => 'Bot token', 'type' => 'secret', 'required' => true, 'placeholder' => '123456:ABC...'],
                    ['key' => 'chat_id', 'label' => 'Chat ID', 'type' => 'text', 'required' => true],
                ],
            ],
            'yandex_webmaster' => [
                'name' => 'Yandex Webmaster', 'category' => 'SEO',
                'description' => 'Yandex Webmaster API (OAuth): page count in search and indexing history.',
                'docs' => 'https://yandex.com/dev/webmaster/doc/en/',
                'fields' => [
                    ['key' => 'token', 'label' => 'OAuth token', 'type' => 'secret', 'required' => true, 'help' => 'Yandex OAuth token (Authorization: OAuth ***'],
                    ['key' => 'user_id', 'label' => 'User ID (optional)', 'type' => 'text', 'required' => false, 'help' => 'If empty, resolved via the /user endpoint.'],
                    ['key' => 'host_id', 'label' => 'Host ID (optional)', 'type' => 'text', 'required' => false, 'placeholder' => 'https:example.com:443', 'help' => 'If empty, resolved from the domain.'],
                ],
            ],
            'stripe' => [
                'name' => 'Stripe', 'category' => 'Payment',
                'description' => 'Plugin sales via Stripe Checkout and automatic licence generation via webhook.',
                'docs' => 'https://docs.stripe.com/api/checkout/sessions',
                'fields' => [
                    ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_... or sk_test_...'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'required' => false, 'placeholder' => 'whsec_...', 'help' => 'Used in the store_webhook.php endpoint for signature verification.'],
                ],
            ],
            'whatsapp' => [
                'name' => 'WhatsApp Business', 'category' => 'Communication',
                'description' => 'Order and form notifications via the WhatsApp Cloud API.',
                'docs' => 'https://developers.facebook.com/docs/whatsapp/cloud-api',
                'fields' => [
                    ['key' => 'access_token', 'label' => 'Access token', 'type' => 'secret', 'required' => true],
                    ['key' => 'phone_number_id', 'label' => 'Phone number ID', 'type' => 'text', 'required' => true],
                ],
            ],
            'ai_visibility' => [
                'name' => 'AI Visibility (GEO)', 'category' => 'SEO',
                'description' => 'GEO auto-measurement: asks the question set to an OpenAI-compatible chat API endpoint and records whether the brand appeared.',
                'docs' => '',
                'fields' => [
                    ['key' => 'base_url', 'label' => 'API URL', 'type' => 'url', 'required' => true, 'placeholder' => 'https://api.openai.com/v1', 'help' => '/chat/completions is appended to this address.'],
                    ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk-...'],
                    ['key' => 'model', 'label' => 'Model', 'type' => 'text', 'required' => true, 'placeholder' => 'gpt-4o-mini'],
                    ['key' => 'engine', 'label' => 'Record engine', 'type' => 'select', 'required' => true, 'options' => ['chatgpt', 'gemini', 'perplexity', 'copilot', 'other'], 'help' => 'Results are written to this engine column in the GEO table.'],
                ],
            ],
        ];
    }

    /** @return string sifreleme anahtari (base64, 32 bayt) */
    private static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private function keyPath(): string
    {
        return $this->storageDir . '/integrations/.key';
    }

    private function key(): string
    {
        $path = $this->keyPath();
        if (is_file($path)) {
            $raw = base64_decode(trim((string)@file_get_contents($path)), true);
            if (is_string($raw) && strlen($raw) === 32) return $raw;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Vault folder could not be created');
        $key = random_bytes(32);
        if (@file_put_contents($path, base64_encode($key), LOCK_EX) === false) throw new RuntimeException('Vault key could not be written');
        @chmod($path, 0600);
        return $key;
    }

    /**
     * Kimlik bilgilerini sifreler. OpenSSL AES-256-GCM kullanir (sodium
     * uzantisi uretim PHP'sinde kapali olabildigi icin); eski libsodium
     * secretbox sifreli kayitlar okunabilir kalir.
     * @param array<string,mixed> $creds
     */
    public function encryptCredentials(array $creds): string
    {
        $plain = (string)json_encode($creds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (function_exists('openssl_encrypt')) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, 'hayos-vault', 16);
            if ($cipher === false) throw new RuntimeException('Vault encryption failed');
            return base64_encode('HS2' . $iv . $tag . $cipher);
        }
        if (!function_exists('sodium_crypto_secretbox')) throw new RuntimeException('No extension available for vault encryption');
        $nonce = random_bytes(24);
        $cipher = sodium_crypto_secretbox($plain, $nonce, $this->key());
        return base64_encode($nonce . $cipher);
    }

    /** @return array<string,mixed> bozuk/degistirilmis veride bos dizi */
    public function decryptCredentials(?string $enc): array
    {
        if ($enc === null || $enc === '') return [];
        $raw = base64_decode($enc, true);
        if (!is_string($raw)) return [];
        $plain = null;
        if (str_starts_with($raw, 'HS2')) {
            if (strlen($raw) <= 3 + 12 + 16 || !function_exists('openssl_decrypt')) return [];
            $iv = substr($raw, 3, 12);
            $tag = substr($raw, 15, 16);
            $cipher = substr($raw, 31);
            try {
                $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, 'hayos-vault');
            } catch (Throwable $e) {
                return [];
            }
        } elseif (function_exists('sodium_crypto_secretbox_open') && strlen($raw) > 24) {
            // Eski kayitlar: libsodium secretbox (nonce 24 bayt + cipher).
            $nonce = substr($raw, 0, 24);
            $cipher = substr($raw, 24);
            try {
                $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key());
            } catch (Throwable $e) {
                return [];
            }
        }
        if (!is_string($plain)) return [];
        $j = json_decode($plain, true);
        return is_array($j) ? $j : [];
    }

    /** @return array<string,array<string,mixed>> satirlar (provider => row) */
    private function rows(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT * FROM integrations')->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string)$r['provider']] = $r;
        return $out;
    }

    /**
     * Panel listesi: sir alanlarin degeri asla donmez; 'set' bayragi doner.
     * @return list<array<string,mixed>>
     */
    public function listProviders(): array
    {
        $rows = $this->rows();
        $out = [];
        foreach (self::providers() as $key => $p) {
            $row = $rows[$key] ?? null;
            $creds = $row ? $this->decryptCredentials((string)$row['credentials_enc']) : [];
            $fields = [];
            foreach ($p['fields'] as $f) {
                $isSecret = ($f['type'] === 'secret') || !empty($f['secret']);
                $item = $f;
                $item['set'] = isset($creds[$f['key']]) && trim((string)$creds[$f['key']]) !== '';
                $item['value'] = $isSecret ? '' : (string)($creds[$f['key']] ?? '');
                $fields[] = $item;
            }
            $out[] = [
                'provider' => $key,
                'name' => $p['name'],
                'category' => $p['category'],
                'description' => $p['description'],
                'docs' => $p['docs'],
                'fields' => $fields,
                'configured' => $row !== null,
                'status' => $row ? (string)$row['status'] : 'not_connected',
                'last_error' => $row ? (string)($row['last_error'] ?? '') : '',
                'last_checked_at' => $row ? (string)($row['last_checked_at'] ?? '') : '',
                'updated_at' => $row ? (string)($row['updated_at'] ?? '') : '',
            ];
        }
        return $out;
    }

    public function providerRow(string $provider): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM integrations WHERE provider = ?');
        $st->execute([$provider]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }

    /** @return array<string,mixed> cozulmus kimlik bilgileri (API'den disari verilmez) */
    public function getCredentials(string $provider): array
    {
        $r = $this->providerRow($provider);
        return $r ? $this->decryptCredentials((string)$r['credentials_enc']) : [];
    }

    /**
     * Bilgileri dogrular ve sifreli saklar. Sir alanlarda bos gonderim
     * (veya hic gonderilmeme) mevcut degeri korur.
     * @param array<string,mixed> $input
     * @return array<string,mixed> listProviders satiri
     */
    public function save(string $provider, array $input): array
    {
        $providers = self::providers();
        if (!isset($providers[$provider])) throw new InvalidArgumentException('Unknown provider.');
        $p = $providers[$provider];
        $existing = $this->getCredentials($provider);
        $creds = [];
        foreach ($p['fields'] as $f) {
            $k = (string)$f['key'];
            $isSecret = ($f['type'] === 'secret') || !empty($f['secret']);
            $hasInput = array_key_exists($k, $input);
            $val = $hasInput && is_scalar($input[$k]) ? trim((string)$input[$k]) : '';
            if ($isSecret && $val === '' && isset($existing[$k])) {
                $val = (string)$existing[$k]; // bos birakinca mevcut sir korunur
            }
            $err = self::validateField($f, $val);
            if ($err !== null) throw new InvalidArgumentException($f['label'] . ': ' . $err);
            if ($val !== '') $creds[$k] = $val;
        }
        $enc = $this->encryptCredentials($creds);
        $st = $this->pdo->prepare('INSERT INTO integrations (provider, name, category, credentials_enc, status, last_error, created_at, updated_at) VALUES (?,?,?,?,?,NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name), category=VALUES(category), credentials_enc=VALUES(credentials_enc), status=VALUES(status), last_error=NULL, updated_at=NOW()');
        $st->execute([$provider, (string)$p['name'], (string)$p['category'], $enc, 'configured']);
        foreach ($this->listProviders() as $item) if ($item['provider'] === $provider) return $item;
        throw new RuntimeException('Could not read the record');
    }

    /** @param array<string,mixed> $f */
    private static function validateField(array $f, string $val): ?string
    {
        if (!empty($f['required']) && $val === '') return 'required';
        if ($val === '') return null;
        switch ((string)$f['type']) {
            case 'email':
                return filter_var($val, FILTER_VALIDATE_EMAIL) ? null : 'not a valid e-mail';
            case 'url':
                return filter_var($val, FILTER_VALIDATE_URL) ? null : 'not a valid URL';
            case 'select':
                return in_array($val, (array)($f['options'] ?? []), true) ? null : 'not one of the options';
            default:
                if (mb_strlen($val) > 8000) return 'too long';
                return null;
        }
    }

    /**
     * Saglayici kimlik bilgilerini dogrular, durumu gunceller (verified|error).
     * Ag cagrisi YAPMAZ; bicim/icerik dogrulamasidir (gercek API testleri
     * ilgili entegrasyonlarin kendi uclarinda yapilir).
     * @return array{ok:bool,message:string,provider:string,status:string}
     */
    public function test(string $provider): array
    {
        $providers = self::providers();
        if (!isset($providers[$provider])) throw new InvalidArgumentException('Unknown provider.');
        $row = $this->providerRow($provider);
        if ($row === null) throw new RuntimeException('Save the details first.');
        $creds = $this->decryptCredentials((string)$row['credentials_enc']);
        [$ok, $message] = $this->runTest($provider, $creds);
        $status = $ok ? 'verified' : 'error';
        $st = $this->pdo->prepare('UPDATE integrations SET status = ?, last_error = ?, last_checked_at = NOW(), updated_at = NOW() WHERE provider = ?');
        $st->execute([$status, $ok ? null : mb_substr($message, 0, 500), $provider]);
        return ['ok' => $ok, 'message' => $message, 'provider' => $provider, 'status' => $status];
    }

    /** @param array<string,mixed> $c @return array{0:bool,1:string} */
    private function runTest(string $provider, array $c): array
    {
        $s = static fn(string $k): string => trim((string)($c[$k] ?? ''));
        switch ($provider) {
            case 'indexnow':
                require_once __DIR__ . '/IndexNow.php';
                return IndexNow::isValidKey($s('api_key'))
                    ? [true, 'Key format is valid; IndexNow notification is sent during publish.']
                    : [false, 'IndexNow key must be 8-128 characters (letters, digits, hyphen).'];
            case 'google_search_console':
                require_once __DIR__ . '/GscClient.php';
                $cred = GscClient::validateServiceAccount($s('service_account_json'));
                if ($cred === null) return [false, 'Invalid service account JSON (type=service_account, client_email, private_key required).'];
                $prop = $s('property');
                if (!preg_match('#^(https?://|sc-domain:)#', $prop)) return [false, 'Property must be in https://... or sc-domain:... form.'];
                return [true, 'Service account valid: ' . (string)$cred['client_email']];
            case 'bing_webmaster':
                if (mb_strlen($s('api_key')) < 16) return [false, 'Bing API key looks short.'];
                if (!filter_var($s('site_url'), FILTER_VALIDATE_URL)) return [false, 'Site URL is not a valid URL.'];
                return [true, 'Bing Webmaster details are valid in format.'];
            case 'google_analytics':
                if (!preg_match('/^G-[A-Z0-9]{4,}$/', $s('measurement_id'))) return [false, 'Measurement ID must look like G-XXXXXXXXXX.'];
                if (mb_strlen($s('api_secret')) < 8) return [false, 'Measurement Protocol API secret is too short.'];
                if ($s('property_id') !== '' && !preg_match('/^\d{3,}$/', $s('property_id'))) return [false, 'GA4 Property ID must be numeric (e.g. 392817537).'];
                return [true, 'GA4 measurement ID and secret are valid in format.'];
            case 'cloudflare':
                if (!preg_match('/^[a-f0-9]{32}$/i', $s('zone_id'))) return [false, 'Zone ID must be 32 hex characters.'];
                if (mb_strlen($s('api_token')) < 20) return [false, 'Cloudflare API token is too short.'];
                return [true, 'Cloudflare token and zone format are valid.'];
            case 'smtp':
                $port = $s('port');
                if ($s('host') === '' || !preg_match('/^\d+$/', $port) || (int)$port < 1 || (int)$port > 65535) return [false, 'SMTP host and a valid port are required.'];
                if (!in_array($s('encryption'), ['tls', 'ssl', 'none'], true)) return [false, 'Encryption must be tls/ssl/none.'];
                if (!filter_var($s('from_email'), FILTER_VALIDATE_EMAIL)) return [false, 'Sender e-mail is invalid.'];
                return [true, 'SMTP settings are valid in format (' . $s('host') . ':' . $port . ').'];
            case 'resend':
                if (!str_starts_with($s('api_key'), 're_') || mb_strlen($s('api_key')) < 12) return [false, 'Resend key must start with re_.'];
                if (!filter_var($s('from_email'), FILTER_VALIDATE_EMAIL)) return [false, 'Sender e-mail is invalid.'];
                return [true, 'Resend details are valid in format.'];
            case 'telegram':
                if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $s('bot_token'))) return [false, 'Bot token must look like 123456:ABC...'];
                if (!preg_match('/^-?\d+$/', $s('chat_id'))) return [false, 'Chat ID must be numeric.'];
                return [true, 'Telegram bot token and chat ID are valid in format.'];
            case 'stripe':
                if (mb_strlen($s('secret_key')) < 20) return [false, 'Stripe secret key is too short.'];
                if ($s('webhook_secret') !== '' && strlen($s('webhook_secret')) < 10) return [false, 'Webhook signing secret is too short.'];
                return [true, 'Stripe details are valid in format.'];
            case 'yandex_webmaster':
                if (strlen($s('token')) < 20) return [false, 'Yandex OAuth token is too short.'];
                if ($s('user_id') !== '' && !preg_match('/^\d+$/', $s('user_id'))) return [false, 'User ID must be numeric.'];
                if ($s('host_id') !== '' && !preg_match('/^https?:[^\s]+$/i', $s('host_id'))) return [false, 'Host ID must look like https:example.com:443.'];
                return [true, 'Yandex Webmaster details are valid in format.'];
            case 'whatsapp':
                if (mb_strlen($s('access_token')) < 20) return [false, 'Access token is too short.'];
                if (!preg_match('/^\d{5,}$/', $s('phone_number_id'))) return [false, 'Phone number ID must be numeric.'];
                return [true, 'WhatsApp details are valid in format.'];
        }
        return [false, 'No test defined for this provider.'];
    }

    public function delete(string $provider): bool
    {
        if (!isset(self::providers()[$provider])) throw new InvalidArgumentException('Unknown provider.');
        $st = $this->pdo->prepare('DELETE FROM integrations WHERE provider = ?');
        $st->execute([$provider]);
        return $st->rowCount() > 0;
    }
}
