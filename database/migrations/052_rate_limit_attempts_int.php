<?php
declare(strict_types=1);

// rate_limits.attempts: TINYINT (255) -> INT UNSIGNED. TINYINT'te max>255 olan
// kovalar (ör. live_frame=900/3600) 256. istekte 1264 out-of-range'e düşüp
// fail closed 429 üretiyordu; genişlik bunu kökten çözer.
return static function (PDO $pdo): void {
    try {
        $pdo->exec('ALTER TABLE rate_limits MODIFY attempts INT UNSIGNED NOT NULL DEFAULT 0');
    } catch (Throwable $e) {
        // Tablo yoksa (taze kurulum + 012 henüz koşmadı) sessiz geç.
        if (!str_contains(strtolower($e->getMessage()), 'doesn\'t exist')) throw $e;
    }
};