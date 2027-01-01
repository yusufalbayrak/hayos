<?php
// Sidebar kullanım bayrakları: Mağaza & Fleet grubu, bu sitede hiç kullanım
// verisi yokken menüyü kalabalık etmesin diye modules_list.php tarafından okunur.
// Tablo yoksa (eski şema) veya sorgu hata verirse sessizce false döner.
declare(strict_types=1);

final class NavUsage
{
    private static function settingNonEmpty(PDO $pdo, string $key): bool
    {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v !== false && trim((string)$v) !== '';
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function hasRow(PDO $pdo, string $table): bool
    {
        $safe = preg_replace('/[^a-z0-9_]/', '', strtolower($table));
        if ($safe === '') return false;
        try {
            $r = $pdo->query('SELECT 1 FROM `' . $safe . '` LIMIT 1');
            return $r !== false && (bool)$r->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @return array{store:bool,fleet:bool} */
    public static function flags(PDO $pdo, string $storageDir): array
    {
        $store = false;
        foreach (['store_catalog_url', 'store_public_key', 'store_license_secret_enc'] as $key) {
            if (self::settingNonEmpty($pdo, $key)) {
                $store = true;
                break;
            }
        }
        if (!$store && is_file(rtrim($storageDir, '/') . '/store/catalog-latest.json')) {
            $store = true;
        }
        foreach (['store_submissions', 'store_orders', 'sellers', 'seller_payouts', 'licenses'] as $table) {
            if (!$store && self::hasRow($pdo, $table)) {
                $store = true;
                break;
            }
        }

        $fleet = self::settingNonEmpty($pdo, 'fleet_key');
        foreach (['fleet_sites', 'fleet_schedules'] as $table) {
            if (!$fleet && self::hasRow($pdo, $table)) {
                $fleet = true;
                break;
            }
        }
        return ['store' => $store, 'fleet' => $fleet];
    }
}
