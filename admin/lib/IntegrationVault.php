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
                'description' => 'Bing, Yandex ve diger IndexNow katilimcilarina aninda URL bildirimi; anahtar dosyasi site kokune yayinlanir.',
                'docs' => 'https://www.indexnow.org/',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API anahtari', 'type' => 'secret', 'required' => true, 'help' => '8-128 karakter: harf, rakam, tire. Site ayarlarindaki IndexNow anahtariyla ayni olabilir.'],
                ],
            ],
            'google_search_console' => [
                'name' => 'Google Search Console', 'category' => 'SEO',
                'description' => 'Arama performansi ve indeks durumu icin servis hesabi ile GSC erisimi.',
                'docs' => 'https://developers.google.com/webmaster-tools',
                'fields' => [
                    ['key' => 'service_account_json', 'label' => 'Servis hesabi JSON', 'type' => 'textarea', 'secret' => true, 'required' => true, 'help' => 'GCP servis hesabi anahtar JSON dosyasinin icerigi.'],
                    ['key' => 'property', 'label' => 'Property', 'type' => 'text', 'required' => true, 'placeholder' => 'sc-domain:ornek.com veya https://ornek.com/'],
                ],
            ],
            'bing_webmaster' => [
                'name' => 'Bing Webmaster', 'category' => 'SEO',
                'description' => 'Bing Webmaster Tools API anahtari ve site adresi.',
                'docs' => 'https://www.bing.com/webmasters',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API anahtari', 'type' => 'secret', 'required' => true],
                    ['key' => 'site_url', 'label' => 'Site adresi', 'type' => 'url', 'required' => true, 'placeholder' => 'https://ornek.com/'],
                ],
            ],
            'google_analytics' => [
                'name' => 'Google Analytics 4', 'category' => 'Analitik',
                'description' => 'Olcum kimligi ve Measurement Protocol API sirri ile sunucu tarafli olay gonderimi.',
                'docs' => 'https://developers.google.com/analytics/devguides/collection/protocol/ga4',
                'fields' => [
                    ['key' => 'measurement_id', 'label' => 'Olcum kimligi', 'type' => 'text', 'required' => true, 'placeholder' => 'G-XXXXXXXXXX'],
                    ['key' => 'api_secret', 'label' => 'API sirri', 'type' => 'secret', 'required' => true],
                    ['key' => 'property_id', 'label' => 'GA4 Property ID (istege bagli)', 'type' => 'text', 'required' => false, 'placeholder' => '392817537', 'help' => 'Data API raporu icin sayisal GA4 property kimligi; GSC servis hesabi Viewer olarak eklenmis olmali.'],
                ],
            ],
            'cloudflare' => [
                'name' => 'Cloudflare', 'category' => 'Altyapi',
                'description' => 'Cache temizleme ve zone ayarlari icin API tokeni.',
                'docs' => 'https://developers.cloudflare.com/api/',
                'fields' => [
                    ['key' => 'api_token', 'label' => 'API tokeni', 'type' => 'secret', 'required' => true],
                    ['key' => 'zone_id', 'label' => 'Zone ID', 'type' => 'text', 'required' => true, 'help' => '32 haneli hex zone kimligi.'],
                ],
            ],
            'smtp' => [
                'name' => 'SMTP / E-posta', 'category' => 'Iletisim',
                'description' => 'Form ve sistem e-postalari icin SMTP sunucusu.',
                'docs' => '',
                'fields' => [
                    ['key' => 'host', 'label' => 'SMTP sunucusu', 'type' => 'text', 'required' => true, 'placeholder' => 'smtp.ornek.com'],
                    ['key' => 'port', 'label' => 'Port', 'type' => 'text', 'required' => true, 'placeholder' => '587'],
                    ['key' => 'encryption', 'label' => 'Sifreleme', 'type' => 'select', 'options' => ['tls', 'ssl', 'none'], 'required' => true],
                    ['key' => 'username', 'label' => 'Kullanici adi', 'type' => 'text', 'required' => true],
                    ['key' => 'password', 'label' => 'Sifre', 'type' => 'secret', 'required' => true],
                    ['key' => 'from_email', 'label' => 'Gonderen e-posta', 'type' => 'email', 'required' => true, 'placeholder' => 'no-reply@ornek.com'],
                    ['key' => 'from_name', 'label' => 'Gonderen adi', 'type' => 'text', 'required' => false],
                ],
            ],
            'resend' => [
                'name' => 'Resend', 'category' => 'Iletisim',
                'description' => 'Resend API ile islemsel e-posta gonderimi.',
                'docs' => 'https://resend.com/docs',
                'fields' => [
                    ['key' => 'api_key', 'label' => 'API anahtari', 'type' => 'secret', 'required' => true, 'placeholder' => 're_...'],
                    ['key' => 'from_email', 'label' => 'Gonderen e-posta', 'type' => 'email', 'required' => true],
                ],
            ],
            'telegram' => [
                'name' => 'Telegram', 'category' => 'Bildirim',
                'description' => 'Yayin, form ve SEO uyarilarini Telegram sohbetine gonderir.',
                'docs' => 'https://core.telegram.org/bots/api',
                'fields' => [
                    ['key' => 'bot_token', 'label' => 'Bot tokeni', 'type' => 'secret', 'required' => true, 'placeholder' => '123456:ABC...'],
                    ['key' => 'chat_id', 'label' => 'Chat ID', 'type' => 'text', 'required' => true],
                ],
            ],
            'yandex_webmaster' => [
                'name' => 'Yandex Webmaster', 'category' => 'SEO',
                'description' => 'Yandex Webmaster API (OAuth): aramadaki sayfa sayisi ve indeksleme gecmisi.',
                'docs' => 'https://yandex.com/dev/webmaster/doc/en/',
                'fields' => [
                    ['key' => 'token', 'label' => 'OAuth tokeni', 'type' => 'secret', 'required' => true, 'help' => 'Yandex OAuth belirteci (Authorization: OAuth ...).'],
                    ['key' => 'user_id', 'label' => 'Kullanici ID (istege bagli)', 'type' => 'text', 'required' => false, 'help' => 'Bos birakilirsa /user ucuyla bulunur.'],
                    ['key' => 'host_id', 'label' => 'Host ID (istege bagli)', 'type' => 'text', 'required' => false, 'placeholder' => 'https:ornek.com:443', 'help' => 'Bos birakilirsa alan adindan bulunmaya calisilir.'],
                ],
            ],
            'stripe' => [
                'name' => 'Stripe', 'category' => 'Ödeme',
                'description' => 'Stripe Checkout ile eklenti satışı ve webhook ile otomatik lisans üretimi.',
                'docs' => 'https://docs.stripe.com/api/checkout/sessions',
                'fields' => [
                    ['key' => 'secret_key', 'label' => 'Gizli anahtar (secret key)', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_... veya sk_test_...'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook imzalama anahtarı', 'type' => 'secret', 'required' => false, 'placeholder' => 'whsec_...', 'help' => 'İmza doğrulaması için store_webhook.php ucunda kullanılır.'],
                ],
            ],
            'whatsapp' => [
                'name' => 'WhatsApp Business', 'category' => 'Iletisim',
                'description' => 'WhatsApp Cloud API ile siparis ve form bildirimleri.',
                'docs' => 'https://developers.facebook.com/docs/whatsapp/cloud-api',
                'fields' => [
                    ['key' => 'access_token', 'label' => 'Erisim tokeni', 'type' => 'secret', 'required' => true],
                    ['key' => 'phone_number_id', 'label' => 'Telefon numarasi ID', 'type' => 'text', 'required' => true],
                ],
            ],
            'ai_visibility' => [
                'name' => 'AI Görünürlük (GEO)', 'category' => 'SEO',
                'description' => 'GEO otomatik ölçümü: OpenAI uyumlu bir sohbet API uç noktasına soru setini sorar, marka geçti mi diye kaydeder.',
                'docs' => '',
                'fields' => [
                    ['key' => 'base_url', 'label' => 'API adresi', 'type' => 'url', 'required' => true, 'placeholder' => 'https://api.openai.com/v1', 'help' => '/chat/completions ucu bu adrese eklenir.'],
                    ['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk-...'],
                    ['key' => 'model', 'label' => 'Model', 'type' => 'text', 'required' => true, 'placeholder' => 'gpt-4o-mini'],
                    ['key' => 'engine', 'label' => 'Kayıt motoru', 'type' => 'select', 'required' => true, 'options' => ['chatgpt', 'gemini', 'perplexity', 'copilot', 'other'], 'help' => 'Sonuçlar GEO tablosunda bu motor sütununa yazılır.'],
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
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Kasa klasoru olusturulamadi');
        $key = random_bytes(32);
        if (@file_put_contents($path, base64_encode($key), LOCK_EX) === false) throw new RuntimeException('Kasa anahtari yazilamadi');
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
            if ($cipher === false) throw new RuntimeException('Kasa sifrelemesi basarisiz');
            return base64_encode('HS2' . $iv . $tag . $cipher);
        }
        if (!function_exists('sodium_crypto_secretbox')) throw new RuntimeException('Kasa sifrelemesi icin uzanti yok');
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
        if (!isset($providers[$provider])) throw new InvalidArgumentException('Bilinmeyen saglayici.');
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
        throw new RuntimeException('Kayit okunamadi');
    }

    /** @param array<string,mixed> $f */
    private static function validateField(array $f, string $val): ?string
    {
        if (!empty($f['required']) && $val === '') return 'zorunlu';
        if ($val === '') return null;
        switch ((string)$f['type']) {
            case 'email':
                return filter_var($val, FILTER_VALIDATE_EMAIL) ? null : 'gecerli e-posta degil';
            case 'url':
                return filter_var($val, FILTER_VALIDATE_URL) ? null : 'gecerli URL degil';
            case 'select':
                return in_array($val, (array)($f['options'] ?? []), true) ? null : 'secenekler arasinda degil';
            default:
                if (mb_strlen($val) > 8000) return 'cok uzun';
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
        if (!isset($providers[$provider])) throw new InvalidArgumentException('Bilinmeyen saglayici.');
        $row = $this->providerRow($provider);
        if ($row === null) throw new RuntimeException('Once bilgileri kaydedin.');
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
                    ? [true, 'Anahtar bicimi gecerli; yayin sirasinda IndexNow bildirimi gonderilir.']
                    : [false, 'IndexNow anahtari 8-128 karakter olmali (harf, rakam, tire).'];
            case 'google_search_console':
                require_once __DIR__ . '/GscClient.php';
                $cred = GscClient::validateServiceAccount($s('service_account_json'));
                if ($cred === null) return [false, 'Servis hesabi JSON gecersiz (type=service_account, client_email, private_key gerekli).'];
                $prop = $s('property');
                if (!preg_match('#^(https?://|sc-domain:)#', $prop)) return [false, 'Property https://... veya sc-domain:... biciminde olmali.'];
                return [true, 'Servis hesabi gecerli: ' . (string)$cred['client_email']];
            case 'bing_webmaster':
                if (mb_strlen($s('api_key')) < 16) return [false, 'Bing API anahtari kisa gorunuyor.'];
                if (!filter_var($s('site_url'), FILTER_VALIDATE_URL)) return [false, 'Site adresi gecerli URL degil.'];
                return [true, 'Bing Webmaster bilgileri bicim olarak gecerli.'];
            case 'google_analytics':
                if (!preg_match('/^G-[A-Z0-9]{4,}$/', $s('measurement_id'))) return [false, 'Olcum kimligi G-XXXXXXXXXX biciminde olmali.'];
                if (mb_strlen($s('api_secret')) < 8) return [false, 'Measurement Protocol API sirri kisa.'];
                if ($s('property_id') !== '' && !preg_match('/^\d{3,}$/', $s('property_id'))) return [false, 'GA4 Property ID sayisal olmali (or. 392817537).'];
                return [true, 'GA4 olcum kimligi ve sirri gecerli bicimde.'];
            case 'cloudflare':
                if (!preg_match('/^[a-f0-9]{32}$/i', $s('zone_id'))) return [false, 'Zone ID 32 haneli hex olmali.'];
                if (mb_strlen($s('api_token')) < 20) return [false, 'Cloudflare API tokeni kisa.'];
                return [true, 'Cloudflare token ve zone bicimi gecerli.'];
            case 'smtp':
                $port = $s('port');
                if ($s('host') === '' || !preg_match('/^\d+$/', $port) || (int)$port < 1 || (int)$port > 65535) return [false, 'SMTP sunucusu ve gecerli port gerekli.'];
                if (!in_array($s('encryption'), ['tls', 'ssl', 'none'], true)) return [false, 'Sifreleme tls/ssl/none olmali.'];
                if (!filter_var($s('from_email'), FILTER_VALIDATE_EMAIL)) return [false, 'Gonderen e-posta gecersiz.'];
                return [true, 'SMTP ayarlari bicim olarak gecerli (' . $s('host') . ':' . $port . ').'];
            case 'resend':
                if (!str_starts_with($s('api_key'), 're_') || mb_strlen($s('api_key')) < 12) return [false, 'Resend anahtari re_ ile baslamali.'];
                if (!filter_var($s('from_email'), FILTER_VALIDATE_EMAIL)) return [false, 'Gonderen e-posta gecersiz.'];
                return [true, 'Resend bilgileri bicim olarak gecerli.'];
            case 'telegram':
                if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $s('bot_token'))) return [false, 'Bot tokeni 123456:ABC... biciminde olmali.'];
                if (!preg_match('/^-?\d+$/', $s('chat_id'))) return [false, 'Chat ID sayisal olmali.'];
                return [true, 'Telegram bot tokeni ve chat ID gecerli bicimde.'];
            case 'stripe':
                if (mb_strlen($s('secret_key')) < 20) return [false, 'Stripe gizli anahtarı çok kısa.'];
                if ($s('webhook_secret') !== '' && strlen($s('webhook_secret')) < 10) return [false, 'Webhook anahtarı çok kısa.'];
                return [true, 'Stripe bilgileri biçim olarak geçerli.'];
            case 'yandex_webmaster':
                if (strlen($s('token')) < 20) return [false, 'Yandex OAuth tokeni cok kisa.'];
                if ($s('user_id') !== '' && !preg_match('/^\d+$/', $s('user_id'))) return [false, 'Kullanici ID sayisal olmali.'];
                if ($s('host_id') !== '' && !preg_match('/^https?:[^\s]+$/i', $s('host_id'))) return [false, 'Host ID https:ornek.com:443 biciminde olmali.'];
                return [true, 'Yandex Webmaster bilgileri bicim olarak gecerli.'];
            case 'whatsapp':
                if (mb_strlen($s('access_token')) < 20) return [false, 'Erisim tokeni kisa.'];
                if (!preg_match('/^\d{5,}$/', $s('phone_number_id'))) return [false, 'Telefon numarasi ID sayisal olmali.'];
                return [true, 'WhatsApp bilgileri bicim olarak gecerli.'];
        }
        return [false, 'Bu saglayici icin test tanimli degil.'];
    }

    public function delete(string $provider): bool
    {
        if (!isset(self::providers()[$provider])) throw new InvalidArgumentException('Bilinmeyen saglayici.');
        $st = $this->pdo->prepare('DELETE FROM integrations WHERE provider = ?');
        $st->execute([$provider]);
        return $st->rowCount() > 0;
    }
}
