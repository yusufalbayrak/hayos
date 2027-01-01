<?php
// Kanitlanmis log dizini cozumleyicisi (TEK KAYNAK).
//
// Neden ayri dosya: `MINICMS_STORAGE` verildiginde storage/ altindaki her sey
// oraya tasinir (config/defaults.php -> system.storage_path). Once birden fazla
// nokta SABIT `<root>/storage/logs` yaziyordu ve bu kurulumlarda yanlis yere
// yaziyordu:
//
//   app/bootstrap.php   -> publish-due.last kilidi  (yayin kilidi tutmuyor)
//   admin/lib/publish-due.php -> ayni kilit          (cron yolu)
//   public/router.php   -> 404.log                   (ziyaretci trafigi)
//   admin/api/logs.php  -> Sistem Durumu loglari     (bos gorunuyor)
//   admin/api/health.php-> writable kontrolu         (yanlis dizini olcuyor)
//
// Bu dosya bootstrap'a BAGIMLI DEGIL: public/router.php ve health.php
// bootstrap yuklemeden calisir, publish-due.php cron'dan dogrudan gelir.
// Bu yuzden cozum burada durur ve app/bootstrap.php `hayos_log_dir()`
// sarmalayicisiyla ayni sonucu dondurur.
declare(strict_types=1);

if (!function_exists('hayos_log_dir')) {
    /**
     * @return string log dizini (sonunda slash YOK)
     */
    function hayos_log_dir(): string
    {
        $storage = (string)(getenv('MINICMS_STORAGE') ?: '');
        if ($storage !== '') return rtrim($storage, '/') . '/logs';
        return dirname(__DIR__, 2) . '/storage/logs';
    }
}

if (!function_exists('hayos_storage_dir')) {
    /**
     * `MINICMS_STORAGE` yoksa depo icindeki `storage/`.
     * @return string (sonunda slash YOK)
     */
    function hayos_storage_dir(): string
    {
        $storage = (string)(getenv('MINICMS_STORAGE') ?: '');
        if ($storage !== '') return rtrim($storage, '/');
        return dirname(__DIR__, 2) . '/storage';
    }
}
