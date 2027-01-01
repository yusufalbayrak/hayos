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

        $checks[] = ['key' => 'php', 'label' => 'PHP version', 'label_code' => 'pf_lbl_php', 'ok' => PHP_VERSION_ID >= 80100, 'detail' => PHP_VERSION, 'detail_code' => PHP_VERSION_ID >= 80100 ? 'pf_php_ok' : 'pf_php_low'];
        foreach (['pdo_mysql' => 'PDO MySQL', 'mbstring' => 'MBString', 'dom' => 'DOM', 'curl' => 'cURL', 'fileinfo' => 'Fileinfo', 'gd' => 'GD', 'zip' => 'Zip'] as $ext => $label) {
            $on = extension_loaded($ext);
            $checks[] = ['key' => 'ext_' . $ext, 'label' => $label, 'ok' => $on, 'detail' => $on ? 'installed' : 'eksik', 'detail_code' => $on ? 'pf_ext_on' : 'pf_ext_off'];
        }

        $exec = self::hasExec();
        $tar = self::which('tar');
        $zip = class_exists('ZipArchive');
        $checks[] = ['key' => 'exec', 'label' => 'Server commands', 'label_code' => 'pf_lbl_exec', 'ok' => $exec || $zip, 'detail' => $exec ? 'exec enabled' : ($zip ? 'exec off · PHP/ZIP fallback active' : 'exec off and no ZIP fallback'), 'detail_code' => $exec ? 'pf_exec_on' : ($zip ? 'pf_exec_off_zip' : 'pf_exec_off_nozip')];
        $checks[] = ['key' => 'tar', 'label' => 'Archiving', 'label_code' => 'pf_lbl_tar', 'ok' => $tar || $zip, 'detail' => $tar ? 'tar ready' : ($zip ? 'no tar · ZipArchive fallback ready' : 'no tar and no ZipArchive'), 'detail_code' => $tar ? 'pf_tar_on' : ($zip ? 'pf_tar_zip' : 'pf_tar_off')];
        $mysqlDump = self::which('mysqldump');
        $checks[] = ['key' => 'mysqldump', 'label' => 'Database backup', 'label_code' => 'pf_lbl_mysqldump', 'ok' => true, 'detail' => $mysqlDump ? 'mysqldump ready' : 'no mysqldump · PHP table dump is used', 'detail_code' => $mysqlDump ? 'pf_mysqldump_on' : 'pf_mysqldump_php'];

        $storageOk = is_dir($storage) && is_writable($storage);
        $backupOk = (is_dir($backups) && is_writable($backups)) || (!is_dir($backups) && is_writable($storage));
        $checks[] = ['key' => 'storage', 'label' => 'Depolama yazma izni', 'label_code' => 'pf_lbl_storage', 'ok' => $storageOk, 'detail' => $storageOk ? 'storage is writable' : 'storage is not writable', 'detail_code' => $storageOk ? 'pf_storage_ok' : 'pf_storage_no'];
        $checks[] = ['key' => 'backups', 'label' => 'Backups folder', 'label_code' => 'pf_lbl_backups', 'ok' => $backupOk, 'detail' => $backupOk ? 'backups are writable' : 'storage/backups is not writable', 'detail_code' => $backupOk ? 'pf_backups_ok' : 'pf_backups_no'];
        $checks[] = ['key' => 'disk', 'label' => 'Free disk space', 'label_code' => 'pf_lbl_disk', 'ok' => !function_exists('disk_free_space') || (float)@disk_free_space($root) > 524288000, 'detail' => function_exists('disk_free_space') ? round((float)@disk_free_space($root) / 1073741824, 1) . ' GB' : 'not measurable', 'detail_code' => function_exists('disk_free_space') ? 'pf_disk_free' : 'pf_disk_na'];

        $ok = true;
        foreach ($checks as $check) if (!$check['ok']) $ok = false;
        return ['ok' => $ok, 'checks' => $checks];
    }
}
