<?php
// MiniCms PSR-4 otomatik yükleyici (composer yoksa da çalışır).
declare(strict_types=1);
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'MiniCms\\')) return;
    $rel = str_replace('\\', '/', substr($class, strlen('MiniCms\\'))) . '.php';
    $path = dirname(__DIR__) . '/app/' . $rel;
    if (is_file($path)) require $path;
});
