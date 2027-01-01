<?php
// Eski kurulumlarda onboarding isaretleri yoktu; aktif temasi olan mevcut
// siteler tamamlanmis sayilir. Temiz kurulumda bu migration tema
// provizyonundan once calisir, aktif tema yoktur ve isaret koymaz.
declare(strict_types=1);

return static function (PDO $pdo): void {
    try {
        $active = $pdo->query("SELECT 1 FROM themes WHERE status = 'active' LIMIT 1")->fetchColumn();
        if (!$active) return;
        $now = gmdate('c');
        $ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)');
        foreach (['site', 'theme', 'content', 'publish'] as $step) {
            $ins->execute(['onboarding_' . $step . '_done', $now]);
        }
    } catch (Throwable $e) {
        error_log('onboarding backfill: ' . $e->getMessage());
    }
};
