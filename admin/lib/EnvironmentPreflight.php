<?php
declare(strict_types=1);

/**
 * Operasyon ortami on kontrolu: PHP, eklentiler, komut/arsiv fallback'leri ve
 * yazilabilir dizinler. Panelde "Sistem Durumu" karti bu sonucu gosterir.
 */
final class EnvironmentPreflight
{
    /** @return list<string> */
    public static function disabledFunctions(): array
    {
        $raw = (string)ini_get('disable_functions');
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function hasExec(): bool
    {
        return function_exists('exec') && !in_array('exec', self::disabledFunctions(), true);
    }

    public static function which(string $bin): bool
    {
        if (!self::hasExec() || !preg_match('/^[a-zA-Z0-9._-]+$/', $bin)) return false;
        $out = [];
        $code = 1;
        @exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $out, $code);
        return $code === 0 && $out !== [];
    }

    /** @return array{ok:bool, checks:list<array{key:string,label:string,ok:bool,detail:string}>} */
    public static function check(?string $root = null): array
    {
        $root = $root !== null ? rtrim($root, '/') : dirname(__DIR__, 2);
        $storage = $root . '/storage';
        $backups = $storage . '/backups';
        $checks = [];

        $checks[] = ['key' => 'php', 'label' => 'PHP sürümü', 'ok' => PHP_VERSION_ID >= 80100, 'detail' => PHP_VERSION . (PHP_VERSION_ID >= 80100 ? ' · uygun' : ' · en az 8.1 gerekli')];
        foreach (['pdo_mysql' => 'PDO MySQL', 'mbstring' => 'MBString', 'dom' => 'DOM', 'curl' => 'cURL', 'fileinfo' => 'Fileinfo', 'gd' => 'GD', 'zip' => 'Zip'] as $ext => $label) {
            $on = extension_loaded($ext);
            $checks[] = ['key' => 'ext_' . $ext, 'label' => $label, 'ok' => $on, 'detail' => $on ? 'yüklü' : 'eksik'];
        }

        $exec = self::hasExec();
        $tar = self::which('tar');
        $zip = class_exists('ZipArchive');
        $checks[] = ['key' => 'exec', 'label' => 'Sunucu komutları', 'ok' => $exec || $zip, 'detail' => $exec ? 'exec açık' : ($zip ? 'exec kapalı · PHP/ZIP fallback aktif' : 'exec kapalı ve ZIP fallback yok')];
        $checks[] = ['key' => 'tar', 'label' => 'Arşivleme', 'ok' => $tar || $zip, 'detail' => $tar ? 'tar hazır' : ($zip ? 'tar yok · ZipArchive fallback hazır' : 'tar yok ve ZipArchive yok')];
        $mysqlDump = self::which('mysqldump');
        $checks[] = ['key' => 'mysqldump', 'label' => 'Veritabanı yedeği', 'ok' => true, 'detail' => $mysqlDump ? 'mysqldump hazır' : 'mysqldump yok · PHP tablo dökümü kullanılır'];

        $storageOk = is_dir($storage) && is_writable($storage);
        $backupOk = (is_dir($backups) && is_writable($backups)) || (!is_dir($backups) && is_writable($storage));
        $checks[] = ['key' => 'storage', 'label' => 'Depolama yazma izni', 'ok' => $storageOk, 'detail' => $storageOk ? 'storage yazılabilir' : 'storage yazılamıyor'];
        $checks[] = ['key' => 'backups', 'label' => 'Yedek klasörü', 'ok' => $backupOk, 'detail' => $backupOk ? 'yedekler yazılabilir' : 'storage/backups yazılamıyor'];
        $checks[] = ['key' => 'disk', 'label' => 'Boş disk alanı', 'ok' => !function_exists('disk_free_space') || (float)@disk_free_space($root) > 524288000, 'detail' => function_exists('disk_free_space') ? round((float)@disk_free_space($root) / 1073741824, 1) . ' GB' : 'ölçülemiyor'];

        $ok = true;
        foreach ($checks as $check) if (!$check['ok']) $ok = false;
        return ['ok' => $ok, 'checks' => $checks];
    }
}
