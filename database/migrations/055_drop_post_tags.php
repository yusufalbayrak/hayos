<?php
// 055: Yazı etiketleri (post_tags) tamamen kaldırıldı - etiket girişi hiçbir
// panel yüzeyinde sunulmadığı için yetim bir özellikti; şema, API ve modül
// silindi. Veritabanındaki kalıntı yazı etiketi satırları da bırakılmaz.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec('DROP TABLE IF EXISTS `post_tags`');
};