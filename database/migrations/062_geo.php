<?php
// 062: GEO takibi - sabit soru seti (geo_prompts) + aylik kayit tablosu
// (geo_runs: motor, marka gecti mi, kaynak URL, not). Varsayilan 20 soruluk
// Turkce set tablo bosken eklenir. Idempotent.
declare(strict_types=1);

return static function (PDO $pdo): void {
    require_once dirname(__DIR__, 2) . '/admin/lib/GeoStore.php';
    GeoStore::ensure($pdo);
    GeoStore::seedDefaults($pdo);
};
