<?php
// 065: pageviews - AI yonlendirme kaynagi (referrer host + siniflandirilmis kaynak).
// Mevcut kurulumlarda kolonlar yoksa eklenir; taze kurulumda da guvenli.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $cols = $pdo->query('SHOW COLUMNS FROM pageviews')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('referrer_host', $cols, true)) {
        $pdo->exec('ALTER TABLE pageviews ADD COLUMN referrer_host VARCHAR(120) NULL AFTER path');
    }
    if (!in_array('ai_source', $cols, true)) {
        $pdo->exec('ALTER TABLE pageviews ADD COLUMN ai_source VARCHAR(32) NULL AFTER referrer_host');
    }
    $idx = $pdo->query("SHOW INDEX FROM pageviews WHERE Key_name = 'idx_pageviews_ai'")->fetchAll();
    if ($idx === []) {
        $pdo->exec('ALTER TABLE pageviews ADD KEY idx_pageviews_ai (ai_source, viewed_at)');
    }
};
