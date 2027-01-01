<?php
// Odeme gecitleri: manual (havale/manuel onay), test (simulasyon) ve
// stripe (Checkout Session + webhook imza dogrulama). Stripe bilgileri
// entegrasyon kasasindan ('stripe') okunur; HTTP katmani enjekte edilebilir.
declare(strict_types=1);

require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/GscClient.php';

final class PaymentGateway
{
    public const PROVIDERS = ['manual' => 'Manuel / Havale', 'test' => 'Test (simulation)', 'stripe' => 'Stripe Checkout'];

    private static function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' ' . $currency;
    }

    /**
     * @param array<string,mixed> $order order_no, plugin_name, buyer_email, amount_cents, currency, provider
     * @return array{ok:bool,status:string,provider_ref:string,redirect_url:string,message:string}
     */
    public static function start(PDO $pdo, string $storageDir, array $order, string $baseUrl, ?callable $http = null): array
    {
        $provider = (string)($order['provider'] ?? 'manual');
        if (!isset(self::PROVIDERS[$provider])) {
            return ['ok' => false, 'status' => 'failed', 'provider_ref' => '', 'redirect_url' => '', 'message' => 'Unknown payment provider.'];
        }
        if ($provider === 'manual') {
            return [
                'ok' => true, 'status' => 'pending', 'provider_ref' => '', 'redirect_url' => '',
                'message' => 'Manual payment: ' . self::money((int)$order['amount_cents'], (string)$order['currency']) . ' via wire/EFT transfer; write ' . $order['order_no'] . ' in the description. The licence is created once an admin confirms the payment.',
            ];
        }
        if ($provider === 'test') {
            return ['ok' => true, 'status' => 'paid', 'provider_ref' => 'test_' . $order['order_no'], 'redirect_url' => '', 'message' => 'Test payment succeeded.'];
        }

        // Stripe Checkout
        $vault = new IntegrationVault($pdo, $storageDir);
        $creds = $vault->getCredentials('stripe');
        $secret = trim((string)($creds['secret_key'] ?? ''));
        if ($secret === '') {
            return ['ok' => false, 'status' => 'failed', 'provider_ref' => '', 'redirect_url' => '', 'message' => 'Stripe integration is not configured (Integrations).'];
        }
        $http = $http ?? [GscClient::class, 'http'];
        $base = rtrim(trim($baseUrl), '/');
        if ($base === '') $base = rtrim(trim(LicenseManager::setting($pdo, 'domain')), '/');
        if ($base !== '' && !preg_match('#^https?://#i', $base)) $base = 'https://' . $base;
        $params = [
            'mode' => 'payment',
            'client_reference_id' => (string)$order['order_no'],
            'customer_email' => (string)$order['buyer_email'],
            'success_url' => $base . '/?odeme=basarili&siparis=' . rawurlencode((string)$order['order_no']),
            'cancel_url' => $base . '/?odeme=iptal&siparis=' . rawurlencode((string)$order['order_no']),
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => strtolower((string)$order['currency']),
            'line_items[0][price_data][unit_amount]' => (int)$order['amount_cents'],
            'line_items[0][price_data][product_data][name]' => (string)$order['plugin_name'],
            'metadata[plugin_slug]' => (string)$order['plugin_slug'],
        ];
        $res = $http('POST', 'https://api.stripe.com/v1/checkout/sessions', [
            'Authorization: Bearer ' . $secret,
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query($params));
        $status = (int)($res['status'] ?? 0);
        $json = json_decode((string)($res['body'] ?? ''), true);
        if ($status !== 200 || !is_array($json) || empty($json['id']) || empty($json['url'])) {
            return ['ok' => false, 'status' => 'failed', 'provider_ref' => '', 'redirect_url' => '', 'message' => 'Stripe session could not be created (HTTP ' . $status . ').'];
        }
        return ['ok' => true, 'status' => 'pending', 'provider_ref' => (string)$json['id'], 'redirect_url' => (string)$json['url'], 'message' => 'Redirecting to the Stripe payment page.'];
    }

    /**
     * Stripe webhook imzasini dogrular: header "t=...,v1=..." ve
     * HMAC-SHA256("{t}.{rawBody}", webhook_secret).
     */
    public static function verifyStripeSignature(string $rawBody, string $sigHeader, string $secret, int $tolerance = 300, ?int $now = null): bool
    {
        if ($secret === '' || $sigHeader === '') return false;
        $t = null;
        $v1 = [];
        foreach (explode(',', $sigHeader) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) continue;
            if ($kv[0] === 't') $t = (int)$kv[1];
            elseif ($kv[0] === 'v1') $v1[] = trim($kv[1]);
        }
        if ($t === null || $v1 === []) return false;
        $now = $now ?? time();
        if ($tolerance > 0 && abs($now - $t) > $tolerance) return false;
        $expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
        foreach ($v1 as $sig) if (hash_equals($expected, $sig)) return true;
        return false;
    }
}
