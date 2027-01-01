<?php
// Magaza siparisleri: checkout olusturma, manuel/test/stripe odeme, webhook ile
// odeme onayi, otomatik lisans uretimi ve satici bazli gelir ozeti.
declare(strict_types=1);

require_once __DIR__ . '/PaymentGateway.php';
require_once __DIR__ . '/LicenseManager.php';
require_once __DIR__ . '/SellerManager.php';

final class StoreOrders
{
    public const STATUSES = ['pending', 'paid', 'failed', 'cancelled', 'refunded'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS store_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(32) NOT NULL,
            plugin_slug VARCHAR(64) NOT NULL,
            plugin_name VARCHAR(120) NOT NULL DEFAULT '',
            seller_slug VARCHAR(64) NULL,
            buyer_email VARCHAR(190) NOT NULL,
            buyer_name VARCHAR(120) NOT NULL DEFAULT '',
            amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
            currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
            provider VARCHAR(20) NOT NULL DEFAULT 'manual',
            provider_ref VARCHAR(160) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            license_key_enc LONGTEXT NULL,
            license_plan VARCHAR(40) NULL,
            license_expires_at DATE NULL,
            created_at DATETIME NULL,
            paid_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_orders_no (order_no),
            KEY idx_orders_seller (seller_slug, status),
            KEY idx_orders_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        SellerManager::ensure($pdo);
        LicenseManager::ensure($pdo);
    }

    public static function maskEmail(string $email): string
    {
        $email = trim($email);
        $at = strpos($email, '@');
        if ($at === false) return '***';
        $local = substr($email, 0, $at);
        $domain = substr($email, $at);
        return (mb_substr($local, 0, 1) ?: '*') . '***' . $domain;
    }

    /** @return array<string,mixed>|null */
    public static function get(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM store_orders WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $r = null;
        }
        return is_array($r) ? $r : null;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function out(array $row, bool $maskBuyer = false, PDO $pdo = null, string $storageDir = ''): array
    {
        $tail = '';
        if (!empty($row['license_key_enc']) && $pdo !== null) {
            try {
                $vault = new IntegrationVault($pdo, $storageDir);
                $c = $vault->decryptCredentials((string)$row['license_key_enc']);
                $tok = (string)($c['key'] ?? '');
                if ($tok !== '') $tail = '…' . substr($tok, -6);
            } catch (Throwable $e) {
            }
        }
        return [
            'id' => (int)$row['id'],
            'order_no' => (string)$row['order_no'],
            'plugin_slug' => (string)$row['plugin_slug'],
            'plugin_name' => (string)$row['plugin_name'],
            'seller_slug' => (string)($row['seller_slug'] ?? ''),
            'buyer_email' => $maskBuyer ? self::maskEmail((string)$row['buyer_email']) : (string)$row['buyer_email'],
            'buyer_name' => (string)($row['buyer_name'] ?? ''),
            'amount_cents' => (int)$row['amount_cents'],
            'currency' => (string)$row['currency'],
            'provider' => (string)$row['provider'],
            'provider_ref' => (string)($row['provider_ref'] ?? ''),
            'status' => (string)$row['status'],
            'license_issued' => $tail !== '',
            'license_tail' => $tail,
            'license_plan' => (string)($row['license_plan'] ?? ''),
            'license_expires_at' => (string)($row['license_expires_at'] ?? ''),
            'created_at' => (string)($row['created_at'] ?? ''),
            'paid_at' => (string)($row['paid_at'] ?? ''),
        ];
    }

    /**
     * Katalogdan paid paket icin siparis acar, odeme saglayicisini baslatir.
     * test saglayicisi aninda odemeyi tamamlar; stripe Checkout URL dondurur.
     * @param array<string,mixed> $catalog PluginStore::load cikitisi
     * @return array<string,mixed> siparis (out) + redirect_url + message
     */
    public static function createOrder(PDO $pdo, string $storageDir, array $catalog, string $slug, string $buyerEmail, string $buyerName, string $provider, string $siteDomain, string $baseUrl = '', ?callable $http = null): array
    {
        self::ensure($pdo);
        $item = null;
        foreach ((array)($catalog['items'] ?? []) as $it) if (($it['slug'] ?? '') === $slug) { $item = $it; break; }
        if ($item === null) throw new InvalidArgumentException('Package not found in the catalog: ' . $slug);
        $buyerEmail = strtolower(trim($buyerEmail));
        if (!filter_var($buyerEmail, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid recipient e-mail.');
        if (!isset(PaymentGateway::PROVIDERS[$provider])) throw new InvalidArgumentException('Payment provider is invalid.');
        if (empty($item['license_required']) && ($item['type'] ?? 'free') !== 'paid') throw new InvalidArgumentException('This package is free; no licence order is needed.');
        $amount = (int)($item['price_cents'] ?? 0);
        if ($amount <= 0) throw new InvalidArgumentException('price_cents is not defined for the package (required for paid packages).');
        $orderNo = 'HS' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('INSERT INTO store_orders (order_no, plugin_slug, plugin_name, seller_slug, buyer_email, buyer_name, amount_cents, currency, provider, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())')
            ->execute([$orderNo, $slug, (string)$item['name'], (string)($item['seller_slug'] ?? '') ?: null, $buyerEmail, mb_substr(trim($buyerName), 0, 120), $amount, (string)($item['currency'] ?? 'TRY'), $provider, 'pending']);
        $id = (int)$pdo->lastInsertId();
        $row = self::get($pdo, $id);
        if ($row === null) throw new RuntimeException('Order record could not be created.');
        $start = PaymentGateway::start($pdo, $storageDir, $row, $baseUrl, $http);
        $ref = (string)($start['provider_ref'] ?? '');
        $status = (string)($start['status'] ?? 'failed');
        if ($status === 'failed') {
            $pdo->prepare("UPDATE store_orders SET status='failed', provider_ref=?, updated_at=NOW() WHERE id=?")->execute([$ref, $id]);
            return self::out(self::get($pdo, $id) ?? $row, false, $pdo, $storageDir) + ['redirect_url' => '', 'message' => (string)($start['message'] ?? 'Payment could not be started.')];
        }
        $pdo->prepare('UPDATE store_orders SET provider_ref=?, updated_at=NOW() WHERE id=?')->execute([$ref, $id]);
        if ($status === 'paid') {
            $paid = self::markPaid($pdo, $storageDir, $id, $ref, $siteDomain);
            return $paid + ['redirect_url' => '', 'message' => (string)($start['message'] ?? '')];
        }
        return self::out(self::get($pdo, $id) ?? $row, false, $pdo, $storageDir) + ['redirect_url' => (string)($start['redirect_url'] ?? ''), 'message' => (string)($start['message'] ?? '')];
    }

    /**
     * Siparisi odendi yapar (idempotent) ve imzalama anahtari varsa lisans uretir.
     * @return array<string,mixed> guncel siparis (out) + message
     */
    public static function markPaid(PDO $pdo, string $storageDir, int $orderId, string $providerRef = '', string $siteDomain = ''): array
    {
        self::ensure($pdo);
        $row = self::get($pdo, $orderId);
        if ($row === null) throw new InvalidArgumentException('Order not found.');
        if (($row['status'] ?? '') === 'paid') {
            return self::out($row, false, $pdo, $storageDir) + ['message' => 'The order is already paid.'];
        }
        $pdo->prepare("UPDATE store_orders SET status='paid', paid_at=COALESCE(paid_at, NOW()), provider_ref=CASE WHEN ?<>'' THEN ? ELSE provider_ref END, updated_at=NOW() WHERE id=?")
            ->execute([$providerRef, $providerRef, $orderId]);
        if (empty($row['license_key_enc'])) {
            $domain = $siteDomain !== '' ? $siteDomain : LicenseManager::setting($pdo, 'domain');
            try {
                $issued = LicenseManager::issue($pdo, $storageDir, (string)$row['plugin_slug'], $domain, 'standard', 365);
                $vault = new IntegrationVault($pdo, $storageDir);
                $enc = $vault->encryptCredentials(['key' => $issued['token']]);
                $pdo->prepare('UPDATE store_orders SET license_key_enc=?, license_plan=?, license_expires_at=?, updated_at=NOW() WHERE id=?')
                    ->execute([$enc, 'standard', $issued['expires_at'], $orderId]);
            } catch (Throwable $e) {
                error_log('order license issue failed: ' . $e->getMessage());
            }
        }
        $fresh = self::get($pdo, $orderId) ?? $row;
        return self::out($fresh, false, $pdo, $storageDir) + ['message' => 'Payment confirmed.'];
    }

    /**
     * Stripe webhook: imzayi dogrular, checkout.session.completed olayinda
     * ilgili siparisi bulup markPaid cagirir.
     * @return array<string,mixed>
     */
    public static function handleStripeWebhook(PDO $pdo, string $storageDir, string $rawBody, string $sigHeader, ?callable $http = null): array
    {
        self::ensure($pdo);
        $vault = new IntegrationVault($pdo, $storageDir);
        $creds = $vault->getCredentials('stripe');
        $secret = trim((string)($creds['webhook_secret'] ?? ''));
        if ($secret === '') return ['ok' => false, 'error' => 'webhook_secret_missing', 'message' => 'Stripe webhook secret is not configured.'];
        if (!PaymentGateway::verifyStripeSignature($rawBody, $sigHeader, $secret)) {
            return ['ok' => false, 'error' => 'signature', 'message' => 'Webhook signature could not be verified.'];
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) return ['ok' => false, 'error' => 'bad_json', 'message' => 'Webhook body is invalid.'];
        $type = (string)($event['type'] ?? '');
        if ($type !== 'checkout.session.completed') return ['ok' => true, 'handled' => false, 'event' => $type, 'message' => 'Event ignored.'];
        $session = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $ref = trim((string)($session['id'] ?? ''));
        $orderNo = trim((string)($session['client_reference_id'] ?? ''));
        $row = null;
        if ($ref !== '') {
            $st = $pdo->prepare('SELECT * FROM store_orders WHERE provider_ref = ? LIMIT 1');
            $st->execute([$ref]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($r)) $row = $r;
        }
        if ($row === null && $orderNo !== '') {
            $st = $pdo->prepare('SELECT * FROM store_orders WHERE order_no = ? LIMIT 1');
            $st->execute([$orderNo]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($r)) $row = $r;
        }
        if ($row === null) return ['ok' => false, 'error' => 'order_not_found', 'message' => 'Order not found.'];
        $paid = self::markPaid($pdo, $storageDir, (int)$row['id'], $ref, LicenseManager::setting($pdo, 'domain'));
        return ['ok' => true, 'handled' => true, 'event' => $type, 'order' => $paid];
    }

    /** @return list<array<string,mixed>> */
    public static function listAll(PDO $pdo, string $storageDir, int $limit = 200): array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM store_orders ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
            $st->execute();
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map(static fn(array $r): array => self::out($r, false, $pdo, $storageDir), $rows);
    }

    /** @return list<array<string,mixed>> satici gorunumu (alici e-postasi maskeli) */
    public static function listForSeller(PDO $pdo, string $storageDir, string $sellerSlug, int $limit = 100): array
    {
        $st = $pdo->prepare('SELECT * FROM store_orders WHERE seller_slug = ? ORDER BY id DESC LIMIT ' . max(1, min(300, $limit)));
        $st->execute([$sellerSlug]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn(array $r): array => self::out($r, true, $pdo, $storageDir), $rows);
    }

    /**
     * Gelir ozeti. $sellerSlug verilirse yalniz o saticinin siparisleri ve
     * komisyon sonrasi hak edisi hesaplanir.
     * @return array<string,mixed>
     */
    public static function summary(PDO $pdo, ?string $sellerSlug = null): array
    {
        $where = $sellerSlug !== null ? ' WHERE seller_slug = ?' : '';
        $params = $sellerSlug !== null ? [$sellerSlug] : [];
        $st = $pdo->prepare('SELECT status, amount_cents, seller_slug FROM store_orders' . $where);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $rates = [];
        try {
            foreach ($pdo->query('SELECT slug, commission_rate FROM sellers')->fetchAll(PDO::FETCH_ASSOC) as $s) $rates[(string)$s['slug']] = (float)$s['commission_rate'];
        } catch (Throwable $e) {
        }
        $paidCount = 0;
        $pendingCount = 0;
        $revenue = 0;
        $commission = 0;
        foreach ($rows as $r) {
            (string)$r['status'] === 'paid' ? $paidCount++ : ((string)$r['status'] === 'pending' ? $pendingCount++ : null);
            if ((string)$r['status'] !== 'paid') continue;
            $amount = (int)$r['amount_cents'];
            $revenue += $amount;
            $slug = (string)($r['seller_slug'] ?? '');
            $rate = $slug !== '' && isset($rates[$slug]) ? $rates[$slug] : 0.0;
            $commission += (int)round($amount * $rate / 100);
        }
        return [
            'orders_total' => count($rows),
            'orders_paid' => $paidCount,
            'orders_pending' => $pendingCount,
            'revenue_cents' => $revenue,
            'commission_cents' => $commission,
            'earnings_cents' => $revenue - $commission,
        ];
    }
}
