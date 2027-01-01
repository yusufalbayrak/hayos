<?php
declare(strict_types=1);

namespace MiniCms\Services;

// Giden webhook dagitimi: olay -> aktif URL'lere HMAC imzali JSON POST.
// Best-effort: hata firlatmaz, loglar. 8sn tavan, yalniz https + herkese acik host.
final class WebhookService
{
    /** @var list<string> */
    public const EVENTS = ['post.published', 'contact.received', 'comment.received', 'form.submitted'];

    /** @param array<string,mixed> $payload */
    public static function dispatch(\PDO $pdo, string $event, array $payload): int
    {
        if (!in_array($event, self::EVENTS, true)) return 0;
        try {
            $st = $pdo->prepare("SELECT id, url, secret FROM webhooks WHERE event = ? AND active = 1 LIMIT 20");
            $st->execute([$event]);
            $hooks = $st->fetchAll();
        } catch (\Throwable $e) {
            return 0;
        }
        $sent = 0;
        foreach ((array)$hooks as $h) {
            if (self::post((string)$h['url'], (string)$h['secret'], $event, $payload)) $sent++;
        }
        return $sent;
    }

    /** @param array<string,mixed> $payload */
    public static function sign(string $secret, string $body): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    /** @param array<string,mixed> $payload */
    private static function post(string $url, string $secret, string $event, array $payload): bool
    {
        if (!str_starts_with(strtolower($url), 'https://') || NewsletterService::isBlockedWebhookUrl($url)) return false;
        $body = json_encode(['event' => $event, 'at' => date('c'), 'data' => $payload], JSON_UNESCAPED_UNICODE);
        if (!is_string($body) || !function_exists('curl_init')) return false;
        $ch = curl_init($url);
        if (!$ch) return false;
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Hayos-Event: ' . $event,
                'X-Hayos-Signature: ' . self::sign($secret, $body),
            ],
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'HayOS-Webhook/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $out = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($out === false || $code < 200 || $code >= 300) {
            error_log('webhook FAILED event=' . $event . ' code=' . $code . ' err=' . mb_substr($err, 0, 120));
            return false;
        }
        return true;
    }
}
