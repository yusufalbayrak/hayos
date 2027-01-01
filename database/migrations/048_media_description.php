<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Medya uzun aciklama kolonu: media_save.php UPDATE'i bu kolonu yazar,
    // ancak hicbir kurulum adimi eklemiyordu (taze kurulumda 500 verirdi).
    // Idempotent: kolon varsa atlanir.
    try {
        $cols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM media') as $r) $cols[(string)$r['Field']] = true;
    } catch (Throwable $e) {
        return;
    }
    if (isset($cols['description'])) return;
    try {
        $pdo->exec('ALTER TABLE media ADD COLUMN description TEXT NOT NULL DEFAULT (\'\') AFTER caption');
    } catch (Throwable $e) {
        // Kolon baska islemde acildi; yok say.
    }
};
