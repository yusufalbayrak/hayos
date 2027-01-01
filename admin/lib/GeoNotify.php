<?php
/**
 * GeoNotify - haftalik GEO olcum ozetini Telegram ve/veya e-posta ile bildirir.
 *
 * Ayarlar: settings.geo_auto_notify = "telegram,email" (bos = kapali).
 * Telegram: entegrasyon kasasindaki `telegram` (bot_token, chat_id) ile
 *   Bot API sendMessage cagrisi (curl, 10 sn).
 * E-posta: settings.email -> yoksa admin rolu e-postasi; Mailer::send ile
 *   (SMTP/Resend yapilandirmasi kullanilir).
 * Hatalar akisi bozmaz; kanal -> sonuc ("ok" | kisa hata) haritasi doner.
 */
declare(strict_types=1);

final class GeoNotify
{
    public const CHANNELS = ['telegram' => 'Telegram', 'email' => 'E-posta'];

    /** @return array{telegram:bool,email:bool} */
    public static function channels(PDO $pdo): array
    {
        $raw = '';
        try {
            $st = $pdo->prepare("SELECT v FROM settings WHERE k = 'geo_auto_notify' LIMIT 1");
            $st->execute();
            $raw = (string)$st->fetchColumn();
        } catch (Throwable $e) {
            $raw = '';
        }
        $list = array_values(array_filter(array_map('trim', explode(',', $raw))));
        return [
            'telegram' => in_array('telegram', $list, true),
            'email' => in_array('email', $list, true),
        ];
    }

    /** @param array<string,mixed> $in @return array{telegram:bool,email:bool} */
    public static function saveChannels(PDO $pdo, array $in): array
    {
        $on = [];
        if (!empty($in['telegram'])) $on[] = 'telegram';
        if (!empty($in['email'])) $on[] = 'email';
        $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
            ->execute(['geo_auto_notify', implode(',', $on)]);
        return self::channels($pdo);
    }

    /**
     * Ozet metni (konu + govde).
     * @param array<string,mixed> $res GeoProbe::runDue sonucu
     * @return array{0:string,1:string}
     */
    public static function summaryText(array $res): array
    {
        $period = (string)($res['period'] ?? date('Y-m'));
        $asked = (int)($res['asked'] ?? 0);
        $mentioned = (int)($res['mentioned'] ?? 0);
        $errors = (int)($res['errors'] ?? 0);
        $subject = 'GEO weekly measurement: ' . $mentioned . '/' . $asked . 'brand mentioned';
        $body = "GEO weekly auto measurement ($period)

"
            . "Soru sorulan: $asked\n"
            . "Answers mentioning the brand: $mentioned" . ($asked > 0 ? ' (%' . (int)round(100 * $mentioned / $asked) . ')' : '') . "\n"
            . 'Hata: ' . $errors
            . (($res['engine'] ?? '') !== '' ? "\nMotor: " . (string)$res['engine'] : '');
        foreach ((array)($res['per_provider'] ?? []) as $pp) {
            if (!is_array($pp)) continue;
            $body .= "\n- " . (string)($pp['name'] ?? 'Profil') . ' (' . (string)($pp['engine'] ?? '') . '): '
                . (int)($pp['asked'] ?? 0) . ' soru, ' . (int)($pp['mentioned'] ?? 0) . ' marka';
        }
        if (empty($res['ok'])) $body .= "
Result: measurement could not be completed" . (($res['error'] ?? '') !== '' ? ' (' . (string)$res['error'] . ')' : '');
        return [$subject, $body];
    }

    /**
     * Secili kanallara gonderir.
     * @param array<string,mixed> $res GeoProbe::runDue sonucu
     * @return array<string,string> kanal => "ok" | kisa hata
     */
    public static function send(PDO $pdo, string $storageDir, array $res): array
    {
        $ch = self::channels($pdo);
        if (!$ch['telegram'] && !$ch['email']) return [];
        [$subject, $body] = self::summaryText($res);
        // Dusen sorular (onceki doneme gore kaybedilenler) ozete eklenir.
        try {
            require_once __DIR__ . '/GeoStore.php';
            $dr = GeoStore::dropped($pdo, 5);
            $items = (array)($dr['items'] ?? []);
            if ($items !== []) {
                $body .= "
Dropped questions (" . (string)$dr['prev'] . ' → ' . (string)$dr['latest'] . '): ' . count($items);
                foreach (array_slice($items, 0, 3) as $d) $body .= "\n- " . (string)$d['prompt'];
            }
        } catch (Throwable $e) {
        }
        $out = [];
        if ($ch['telegram']) $out['telegram'] = self::telegram($pdo, $storageDir, $subject . "\n\n" . $body);
        if ($ch['email']) $out['email'] = self::email($pdo, $subject, $body);
        return $out;
    }

    private static function telegram(PDO $pdo, string $storageDir, string $text): string
    {
        try {
            require_once __DIR__ . '/IntegrationVault.php';
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->getCredentials('telegram');
            $token = trim((string)($c['bot_token'] ?? ''));
            $chat = trim((string)($c['chat_id'] ?? ''));
            if ($token === '' || $chat === '') return 'undefined';
            if (!function_exists('curl_init')) return 'curl missing';
            $payload = json_encode(['chat_id' => $chat, 'text' => mb_substr($text, 0, 4000), 'disable_web_page_preview' => true], JSON_UNESCAPED_UNICODE);
            $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
            if ($ch === false) return 'hata';
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return (is_string($resp) && $code >= 200 && $code < 300) ? 'ok' : 'hata ' . $code;
        } catch (Throwable $e) {
            return 'hata';
        }
    }

    private static function email(PDO $pdo, string $subject, string $body): string
    {
        try {
            $to = '';
            foreach (['email', 'admin_email', 'contact_email'] as $k) {
                $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
                $st->execute([$k]);
                $to = trim((string)$st->fetchColumn());
                if ($to !== '') break;
            }
            if ($to === '') {
                $st = $pdo->query("SELECT email FROM admins WHERE role = 'admin' AND email IS NOT NULL AND email <> '' ORDER BY id LIMIT 1");
                $to = trim((string)($st ? $st->fetchColumn() : ''));
            }
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return 'no recipients';
            require_once dirname(__DIR__, 2) . '/app/Services/Mailer.php';
            \MiniCms\Services\Mailer::send($pdo, $to, $subject, $body);
            return 'ok';
        } catch (Throwable $e) {
            return 'hata';
        }
    }
}
