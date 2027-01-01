<?php
// Satici hakedis takibi: odenden siparislerden para birimi bazli bakiye,
// talep olusturma (siparisleri payout_id ile kilitler), odendi/reddet akisi.
declare(strict_types=1);

require_once __DIR__ . '/LicenseManager.php';
require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/SellerManager.php';

final class SellerPayouts
{
    public const STATUSES = ['requested', 'paid', 'rejected'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS seller_payouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payout_no VARCHAR(32) NOT NULL,
            seller_slug VARCHAR(64) NOT NULL,
            currency VARCHAR(3) NOT NULL DEFAULT 'TRY',
            gross_cents INT UNSIGNED NOT NULL DEFAULT 0,
            commission_cents INT UNSIGNED NOT NULL DEFAULT 0,
            amount_cents INT UNSIGNED NOT NULL DEFAULT 0,
            order_count INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'requested',
            payout_ref VARCHAR(120) NOT NULL DEFAULT '',
            admin_note TEXT NULL,
            requested_at DATETIME NULL,
            processed_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_payouts_no (payout_no),
            KEY idx_payouts_seller (seller_slug, status),
            KEY idx_payouts_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $cols = $pdo->query("SHOW COLUMNS FROM store_orders LIKE 'payout_id'")->fetchAll(PDO::FETCH_ASSOC);
        if ($cols === []) {
            $pdo->exec('ALTER TABLE store_orders ADD COLUMN payout_id INT NULL DEFAULT NULL, ADD KEY idx_orders_payout (payout_id)');
        }
    }

    /** @return array<string,mixed>|null */
    public static function get(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM seller_payouts WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $r = null;
        }
        return is_array($r) ? self::out($r) : null;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function out(array $r): array
    {
        foreach (['id' => 0, 'gross_cents' => 0, 'commission_cents' => 0, 'amount_cents' => 0, 'order_count' => 0] as $k => $d) $r[$k] = (int)($r[$k] ?? $d);
        return $r;
    }

    /**
     * Kilitlenmemiş ödenmiş siparişlerden para birimi bazlı kullanılabilir bakiye.
     * @return array<string,array{orders:int,gross_cents:int,commission_cents:int,net_cents:int}>
     */
    public static function availableByCurrency(PDO $pdo, string $sellerSlug, float $commissionRate): array
    {
        try {
            $st = $pdo->prepare("SELECT currency, amount_cents FROM store_orders WHERE seller_slug = ? AND status = 'paid' AND payout_id IS NULL");
            $st->execute([$sellerSlug]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $cur = strtoupper((string)($r['currency'] ?? 'TRY'));
            if (!isset($out[$cur])) $out[$cur] = ['orders' => 0, 'gross_cents' => 0, 'commission_cents' => 0, 'net_cents' => 0];
            $amount = (int)$r['amount_cents'];
            $comm = (int)round($amount * $commissionRate / 100);
            $out[$cur]['orders']++;
            $out[$cur]['gross_cents'] += $amount;
            $out[$cur]['commission_cents'] += $comm;
            $out[$cur]['net_cents'] += $amount - $comm;
        }
        ksort($out);
        return $out;
    }

    /**
     * Talep halindeki (henüz ödenmemiş) ve ödenmiş toplamlar, para birimine göre.
     * @return array{requested:array<string,int>,paid:array<string,int>}
     */
    public static function totalsByCurrency(PDO $pdo, string $sellerSlug): array
    {
        $res = ['requested' => [], 'paid' => []];
        try {
            $st = $pdo->prepare('SELECT status, currency, SUM(amount_cents) AS total FROM seller_payouts WHERE seller_slug = ? AND status IN (\'requested\',\'paid\') GROUP BY status, currency');
            $st->execute([$sellerSlug]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $status = (string)$r['status'];
                if (isset($res[$status])) $res[$status][strtoupper((string)$r['currency'])] = (int)$r['total'];
            }
        } catch (Throwable $e) {
        }
        foreach (['requested', 'paid'] as $status) ksort($res[$status]);
        return $res;
    }

    /** @return array{available:array<string,array<string,int>>,requested:array<string,int>,paid:array<string,int>} */
    public static function balances(PDO $pdo, string $sellerSlug, float $commissionRate): array
    {
        $totals = self::totalsByCurrency($pdo, $sellerSlug);
        return [
            'available' => self::availableByCurrency($pdo, $sellerSlug, $commissionRate),
            'requested' => $totals['requested'],
            'paid' => $totals['paid'],
        ];
    }

    /** @return array<int,array<string,mixed>> tüm satıcıların bakiyeleri (admin ekranı) */
    public static function sellerBalances(PDO $pdo): array
    {
        $out = [];
        foreach (SellerManager::all($pdo) as $s) {
            $b = self::balances($pdo, (string)$s['slug'], (float)$s['commission_rate']);
            $out[] = [
                'seller_slug' => (string)$s['slug'],
                'name' => (string)$s['name'],
                'email' => (string)$s['email'],
                'status' => (string)$s['status'],
                'commission_rate' => (float)$s['commission_rate'],
                'available' => $b['available'],
                'requested' => $b['requested'],
                'paid' => $b['paid'],
            ];
        }
        return $out;
    }

    /**
     * Satıcı adına para birimindeki tüm uygun siparişler için hakediş talebi
     * oluşturur; siparişleri payout_id ile kilitler (transaction + FOR UPDATE).
     * @return array<string,mixed>
     */
    public static function request(PDO $pdo, string $sellerSlug, string $currency): array
    {
        self::ensure($pdo);
        $currency = strtoupper(trim($currency));
        if (!in_array($currency, ['TRY', 'USD', 'EUR'], true)) throw new InvalidArgumentException('Currency must be TRY, USD or EUR.');
        $seller = null;
        foreach (SellerManager::all($pdo) as $s) if ((string)$s['slug'] === $sellerSlug) { $seller = $s; break; }
        if ($seller === null) throw new InvalidArgumentException('Seller not found.');
        $rate = (float)$seller['commission_rate'];
        $started = false;
        if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $started = true; }
        try {
            $st = $pdo->prepare("SELECT id, amount_cents FROM store_orders WHERE seller_slug = ? AND currency = ? AND status = 'paid' AND payout_id IS NULL FOR UPDATE");
            $st->execute([$sellerSlug, $currency]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === []) throw new InvalidArgumentException('No available payout balance in this currency.');
            $gross = 0;
            $commission = 0;
            $ids = [];
            foreach ($rows as $r) {
                $amount = (int)$r['amount_cents'];
                $gross += $amount;
                $commission += (int)round($amount * $rate / 100);
                $ids[] = (int)$r['id'];
            }
            $net = $gross - $commission;
            $no = 'HP' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $pdo->prepare("INSERT INTO seller_payouts (payout_no, seller_slug, currency, gross_cents, commission_cents, amount_cents, order_count, status, requested_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,'requested',NOW(),NOW(),NOW())")
                ->execute([$no, $sellerSlug, $currency, $gross, $commission, $net, count($ids)]);
            $id = (int)$pdo->lastInsertId();
            $in = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("UPDATE store_orders SET payout_id = ?, updated_at = NOW() WHERE id IN ($in)")->execute(array_merge([$id], $ids));
            if ($started) $pdo->commit();
            return self::get($pdo, $id) ?? [];
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public static function markPaid(PDO $pdo, int $id, string $note = '', string $ref = ''): array
    {
        $row = self::get($pdo, $id);
        if ($row === null) throw new InvalidArgumentException('Payout request not found.');
        if ((string)$row['status'] !== 'requested') throw new InvalidArgumentException('Only a pending payout request can be marked as paid.');
        $pdo->prepare("UPDATE seller_payouts SET status='paid', payout_ref=?, admin_note=?, processed_at=NOW(), updated_at=NOW() WHERE id=?")
            ->execute([mb_substr(trim($ref), 0, 120), mb_substr(trim($note), 0, 500), $id]);
        return self::get($pdo, $id) ?? [];
    }

    /** @return array<string,mixed> reddedilen talep; siparişler tekrar kullanılabilir olur */
    public static function reject(PDO $pdo, int $id, string $note): array
    {
        $row = self::get($pdo, $id);
        if ($row === null) throw new InvalidArgumentException('Payout request not found.');
        if ((string)$row['status'] !== 'requested') throw new InvalidArgumentException('Only a pending payout request can be rejected.');
        $note = trim($note);
        if (mb_strlen($note) < 2) throw new InvalidArgumentException('Rejection reason is required.');
        if (mb_strlen($note) > 500) $note = mb_substr($note, 0, 500);
        $started = false;
        if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $started = true; }
        try {
            $pdo->prepare("UPDATE seller_payouts SET status='rejected', admin_note=?, processed_at=NOW(), updated_at=NOW() WHERE id=?")->execute([$note, $id]);
            $pdo->prepare('UPDATE store_orders SET payout_id = NULL, updated_at = NOW() WHERE payout_id = ?')->execute([$id]);
            if ($started) $pdo->commit();
            return self::get($pdo, $id) ?? [];
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string,mixed>> admin listesi (satıcı adıyla) */
    public static function all(PDO $pdo, int $limit = 200): array
    {
        try {
            $st = $pdo->prepare("SELECT p.*, COALESCE(s.name, p.seller_slug) AS seller_name FROM seller_payouts p LEFT JOIN sellers s ON s.slug = p.seller_slug ORDER BY FIELD(p.status, 'requested', 'paid', 'rejected'), p.id DESC LIMIT " . max(1, min(500, $limit)));
            $st->execute();
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map([self::class, 'out'], $rows);
    }

    /** @return list<array<string,mixed>> */
    public static function forSeller(PDO $pdo, string $sellerSlug, int $limit = 100): array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM seller_payouts WHERE seller_slug = ? ORDER BY id DESC LIMIT ' . max(1, min(300, $limit)));
            $st->execute([$sellerSlug]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map([self::class, 'out'], $rows);
    }

    /** @return array<string,int> durum sayıları + bekleyen taleplerin para birimi toplamları */
    public static function stats(PDO $pdo): array
    {
        $out = ['requested' => 0, 'paid' => 0, 'rejected' => 0, 'requested_totals' => []];
        try {
            foreach ($pdo->query('SELECT status, COUNT(*) c FROM seller_payouts GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (isset($out[(string)$r['status']])) $out[(string)$r['status']] = (int)$r['c'];
            }
            foreach ($pdo->query("SELECT currency, SUM(amount_cents) t FROM seller_payouts WHERE status='requested' GROUP BY currency")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out['requested_totals'][strtoupper((string)$r['currency'])] = (int)$r['t'];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }
}
