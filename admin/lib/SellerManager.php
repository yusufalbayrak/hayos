<?php
// Satici hesaplari: admin tarafindan olusturulur; satici portalinda e-posta +
// sifre ile giris yapar. Komisyon orani siparis basina varsayilan gelir
// paylasimini belirler.
declare(strict_types=1);

final class SellerManager
{
    public const STATUSES = ['active', 'suspended'];

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sellers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            commission_rate DECIMAL(5,2) NOT NULL DEFAULT 20.00,
            payout_note TEXT NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_sellers_slug (slug),
            UNIQUE KEY uq_sellers_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** @return list<array<string,mixed>> */
    public static function all(PDO $pdo): array
    {
        try {
            $rows = $pdo->query('SELECT * FROM sellers ORDER BY name ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
        return array_map([self::class, 'mask'], $rows);
    }

    /** @return array<string,mixed>|null */
    public static function get(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare('SELECT * FROM sellers WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $r = null;
        }
        return is_array($r) ? $r : null;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function mask(array $r): array
    {
        unset($r['password_hash']);
        $r['commission_rate'] = (float)($r['commission_rate'] ?? 0);
        return $r;
    }

    /**
     * @param array<string,mixed> $in name, email, password, slug?, commission_rate?, payout_note?
     * @return array<string,mixed> maskeli satici
     */
    public static function create(PDO $pdo, array $in): array
    {
        self::ensure($pdo);
        $name = trim((string)($in['name'] ?? ''));
        $email = strtolower(trim((string)($in['email'] ?? '')));
        $password = (string)($in['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 120) throw new InvalidArgumentException('Seller name is required (max 120 characters).');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid e-mail.');
        if (strlen($password) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
        $slug = trim((string)($in['slug'] ?? ''));
        if ($slug === '') {
            $base = strtolower((string)preg_replace('/[^a-z0-9]+/', '-', self::ascii($name)));
            $slug = trim($base, '-');
            if ($slug === '') $slug = 'satici';
            $slug = substr($slug, 0, 56);
        }
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug)) throw new InvalidArgumentException('Seller slug format is invalid (lowercase letters, digits, hyphen).');
        $rate = isset($in['commission_rate']) && $in['commission_rate'] !== '' ? (float)$in['commission_rate'] : 20.0;
        if ($rate < 0 || $rate > 100) throw new InvalidArgumentException('Commission rate must be between 0 and 100.');
        try {
            $st = $pdo->prepare('INSERT INTO sellers (slug, name, email, password_hash, status, commission_rate, payout_note, created_at, updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())');
            $st->execute([$slug, $name, $email, password_hash($password, PASSWORD_DEFAULT), 'active', $rate, mb_substr(trim((string)($in['payout_note'] ?? '')), 0, 1000)]);
            return self::mask(self::get($pdo, (int)$pdo->lastInsertId()) ?? []);
        } catch (PDOException $e) {
            if (str_contains(strtolower($e->getMessage()), 'duplicate')) throw new InvalidArgumentException('A seller already exists with this slug or e-mail.');
            throw $e;
        }
    }

    private static function ascii(string $s): string
    {
        $tr = ['ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g', 'ü' => 'u', 'Ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c'];
        return strtr($s, $tr);
    }

    /** @param array<string,mixed> $in name?, email?, password?, status?, commission_rate?, payout_note? @return array<string,mixed> */
    public static function update(PDO $pdo, int $id, array $in): array
    {
        $row = self::get($pdo, $id);
        if ($row === null) throw new InvalidArgumentException('Seller not found.');
        $name = array_key_exists('name', $in) ? trim((string)$in['name']) : (string)$row['name'];
        $email = array_key_exists('email', $in) ? strtolower(trim((string)$in['email'])) : (string)$row['email'];
        $status = array_key_exists('status', $in) ? (string)$in['status'] : (string)$row['status'];
        $rate = array_key_exists('commission_rate', $in) && $in['commission_rate'] !== '' ? (float)$in['commission_rate'] : (float)$row['commission_rate'];
        $payout = array_key_exists('payout_note', $in) ? mb_substr(trim((string)$in['payout_note']), 0, 1000) : (string)($row['payout_note'] ?? '');
        if ($name === '' || mb_strlen($name) > 120) throw new InvalidArgumentException('Seller name is invalid.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid e-mail.');
        if (!in_array($status, self::STATUSES, true)) throw new InvalidArgumentException('Status must be active or suspended.');
        if ($rate < 0 || $rate > 100) throw new InvalidArgumentException('Commission rate must be between 0 and 100.');
        $sql = 'UPDATE sellers SET name=?, email=?, status=?, commission_rate=?, payout_note=?, updated_at=NOW()';
        $params = [$name, $email, $status, $rate, $payout];
        $password = (string)($in['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
            $sql .= ', password_hash=?';
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id=?';
        $params[] = $id;
        $pdo->prepare($sql)->execute($params);
        return self::mask(self::get($pdo, $id) ?? []);
    }

    public static function delete(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('DELETE FROM sellers WHERE id = ?');
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    /** @return array<string,mixed>|null sifre dogruysa satir (maskeli degil, hash'siz) */
    public static function authenticate(PDO $pdo, string $email, string $password): ?array
    {
        $email = strtolower(trim($email));
        try {
            $st = $pdo->prepare("SELECT * FROM sellers WHERE email = ? AND status = 'active' LIMIT 1");
            $st->execute([$email]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_array($r) || !password_verify($password, (string)$r['password_hash'])) return null;
        return $r;
    }

    public static function login(int $id): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) @session_regenerate_id(true);
        $_SESSION['seller_id'] = $id;
    }

    public static function logout(): void
    {
        unset($_SESSION['seller_id']);
    }

    /** @return array<string,mixed>|null */
    public static function current(PDO $pdo): ?array
    {
        $id = (int)($_SESSION['seller_id'] ?? 0);
        if ($id <= 0) return null;
        $row = self::get($pdo, $id);
        if ($row === null || ($row['status'] ?? '') !== 'active') return null;
        return $row;
    }
}
