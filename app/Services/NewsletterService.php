<?php
declare(strict_types=1);

namespace MiniCms\Services;

use MiniCms\Support\Validator;
use MiniCms\Security\RateLimit;

// Bülten: çekirdek yalnızca yerel izin kaydı tutar (double opt-in hazır).
// Gönderim entegrasyonla yapılır: mailchimp | brevo | custom (webhook URL).
final class NewsletterService
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function provider(): string
    {
        try {
            return trim((string)$this->pdo->query("SELECT v FROM settings WHERE k = 'newsletter_provider' LIMIT 1")->fetchColumn());
        } catch (\Throwable $e) {
            error_log('NewsletterService::provider: ' . $e->getMessage());
            return '';
        }
    }

    public function subscribe(string $email, string $source = 'site', string $name = 'Newsletter'): string
    {
        if (!Validator::email($email)) throw new \RuntimeException('email');
        $chk = $this->pdo->prepare('SELECT id, status FROM subscribers WHERE email = ? LIMIT 1');
        $chk->execute([$email]);
        $hit = $chk->fetch();
        // Gercek double opt-in: onay e-postasi gonderilmeden "Kaydoldun" denmez.
        // Su asamada yerel kayit + token uretilir; durum "Bekliyor" kalir.
        // PII (e-posta) 3. taraf saglayiciya yalniz onay sonrasi aktarilir.
        // Enumeration onlemi: mevcut kayit da ayni cevapla doner (durum sizdirilmaz).
        if ($hit) return 'Bekliyor';
        // Token: tahmin edilemez (32 hex) + SHA-256 hashli saklama + 7 gun sure.
        $token = bin2hex(random_bytes(16));
        $hash = hash('sha256', $token);
        $name = mb_substr(trim((string)$name), 0, 120);
        if ($name === '') $name = 'Newsletter';
        try {
            $this->pdo->prepare("INSERT INTO subscribers (name, email, status, consent_source, consent_at, unsubscribe_token, unsubscribe_token_hash, token_expires_at) VALUES (?, ?, 'Bekliyor', ?, NOW(), NULL, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))")
                ->execute([$name, $email, mb_substr($source, 0, 64), $hash]);
        } catch (\PDOException $e) {
            // Paralel cift tik: UNIQUE(email) ihlali idempotent 'Bekliyor' doner.
            if ((string)$e->getCode() === '23000') return 'Bekliyor';
            throw $e;
        }
        try {
            $this->sendConfirmMail($email, $token);
        } catch (\Throwable $e) {
            error_log('newsletter confirm mail: ' . $e->getMessage());
        }
        return 'Bekliyor';
    }

    public function confirm(string $token): bool
    {
        // Tek kullanimlik: onay basarili olunca hash temizlenir, confirmed_at islenir.
        $hash = hash('sha256', strtolower(trim($token)));
        $s = $this->pdo->prepare('SELECT id, token_expires_at, email FROM subscribers WHERE unsubscribe_token_hash = ? LIMIT 1');
        $s->execute([$hash]);
        $row = $s->fetch();
        if (!$row) {
            // Gecis: henuz donusmemis duz-token satiri (015 calismamissa).
            $s2 = $this->pdo->prepare('SELECT id, token_expires_at, email FROM subscribers WHERE unsubscribe_token = ? LIMIT 1');
            $s2->execute([strtolower(trim($token))]);
            $row = $s2->fetch();
            if (!$row) return false;
        }
        if (!empty($row['token_expires_at']) && strtotime((string)$row['token_expires_at']) < time()) {
            return false;
        }
        $this->pdo->prepare("UPDATE subscribers SET status = 'Aktif', confirmed_at = NOW(), unsubscribe_token = NULL, unsubscribe_token_hash = NULL, token_expires_at = NULL WHERE id = ?")->execute([(int)$row['id']]);
        // PII yalniz burada (onay sonrasi) 3. taraf saglayiciya aktarilir.
        if (is_string($row['email'] ?? null) && $row['email'] !== '') {
            $this->pushToProvider((string)$row['email']);
        }
        return true;
    }

    public function unsubscribe(string $token): bool
    {
        $hash = hash('sha256', strtolower(trim($token)));
        $s = $this->pdo->prepare('SELECT id, token_expires_at FROM subscribers WHERE unsubscribe_token_hash = ? LIMIT 1');
        $s->execute([$hash]);
        $row = $s->fetch();
        if (!$row) {
            $s2 = $this->pdo->prepare('SELECT id, token_expires_at FROM subscribers WHERE unsubscribe_token = ? LIMIT 1');
            $s2->execute([strtolower(trim($token))]);
            $row = $s2->fetch();
            if (!$row) return false;
        }
        if (!empty($row['token_expires_at']) && strtotime((string)$row['token_expires_at']) < time()) {
            return false;
        }
        $this->pdo->prepare("UPDATE subscribers SET status = 'Çıktı', unsubscribe_token = NULL, unsubscribe_token_hash = NULL, token_expires_at = NULL WHERE id = ?")->execute([(int)$row['id']]);
        return true;
    }

    private function pushToProvider(string $email): void
    {
        $provider = $this->provider();
        if ($provider === '') return;
        try {
            $url = trim((string)$this->pdo->query("SELECT v FROM settings WHERE k = 'newsletter_webhook' LIMIT 1")->fetchColumn());
            if ($url === '' || !str_starts_with(strtolower($url), 'https://')) return;
            if (self::isBlockedWebhookUrl($url)) {
                error_log('newsletter provider: blocked private/local URL');
                return;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'provider' => $provider]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $out = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($out === false) {
                error_log('newsletter provider: ' . (string)curl_error($ch));
            } elseif ($code < 200 || $code >= 300) {
                error_log('newsletter provider: unexpected HTTP ' . $code);
            }
            curl_close($ch);
        } catch (\Throwable $e) {
            error_log('newsletter provider: ' . $e->getMessage());
        }
    }

    public static function isBlockedWebhookUrl(string $url): bool
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($host === '') return true;
        if (in_array($host, ['localhost', 'localhost.localdomain'], true)) return true;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            // Ozel/loopback/link-local IP'ler yasak.
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
            return false;
        }
        // .local / .internal / tek etiketli hostlar yasak.
        if (!str_contains($host, '.') || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.lan')) return true;
        // IPv4 (gethostbyname) + IPv6 AAAA kayitlari birlikte denetlenir;
        // yalniz AAAA olan hostlar IPv6 uzerinden local/ULA'ya baglanmasin diye.
        $resolved = gethostbyname($host);
        $candidates = $resolved !== $host ? [$resolved] : [];
        foreach ((array)@dns_get_record($host, DNS_AAAA) as $record) {
            if (isset($record['ipv6'])) $candidates[] = (string)$record['ipv6'];
        }
        foreach ($candidates as $ip) {
            if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
        }
        return false;
    }

    // Double opt-in onay e-postasi. Saglayici yoksa PHP mail() denenir;
    // basarisizlik loglanir ve durum "Bekliyor" kalir (yanlis "Kaydoldun" yok).
    private function sendConfirmMail(string $email, string $token): void
    {
        // Açık abonelik ucu mail bomb'a karşı yerel fren: IP başına saatte
        // 10 onay maili. Aşılırsa gönderim atlanır; durum "Bekliyor" kalır
        // (token geçerli, gerçek kullanıcı sonraki saatte onaylayabilir).
        if (!RateLimit::hit($this->pdo, 'newsletter:confirm', 10, 3600, RateLimit::trustedProxies())) {
            error_log('newsletter confirm mail rate-limited, send skipped');
            return;
        }
        $domain = '';
        try {
            $domain = trim((string)$this->pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn());
        } catch (\Throwable $e) {
        }
        if ($domain === '') $domain = 'siteniz';
        if (!preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;
        $link = rtrim($domain, '/') . '/admin/api/newsletter.php?action=confirm&token=' . $token;
        $subject = 'Newsletter signup confirmation';
        $body = "Click the link to complete your signup:
$link

If you did not request this e-mail, ignore it.";
        // Giden e-posta tek kapidan: SMTP ayarlari varsa SMTP, yoksa mail().
        // Basarisizlikta RuntimeException('mail_failed') yukselir; cagiran durumu
        // "Bekliyor" birakir (yanlis "Kaydoldun" yok).
        \MiniCms\Services\Mailer::send($this->pdo, $email, $subject, $body);
    }
}
