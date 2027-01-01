<?php
// 061: media.variants - responsive WebP varyantlari (600/900/1200) JSON listesi.
// Yukleme/degistirme sirasinda MediaService uretir; medialist/editor srcset
// kurmak icin kullanir. Idempotent.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $has = false;
    try {
        $q = $pdo->query("SHOW COLUMNS FROM media LIKE 'variants'");
        $has = $q ? (bool)$q->fetch() : false;
    } catch (Throwable $e) {
        $has = false;
    }
    if (!$has) {
        try {
            $pdo->exec('ALTER TABLE media ADD COLUMN variants TEXT NULL DEFAULT NULL AFTER height');
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    }
};
