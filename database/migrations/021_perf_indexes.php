<?php
// Migration: eksik indexler (tekrar calistirilabilir). Publish/teklif akislarinda full scan onler.
declare(strict_types=1);

return static function (PDO $pdo): void {
    $add = static function (string $table, string $index, string $cols) use ($pdo): void {
        try {
            $exists = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1");
            $exists->execute([$table, $index]);
            if ($exists->fetchColumn()) return;
            $pdo->exec("CREATE INDEX `$index` ON `$table` ($cols)");
        } catch (Throwable $e) {
            error_log('migration 021: ' . $e->getMessage());
        }
    };
    $add('post_translations', 'idx_ptrans_status', '`status`');
    $add('mails', 'idx_mails_status', '`status`, `archived`');
    $add('posts', 'idx_posts_status_pub', '`status`, `published_at`');
    $add('audit_log', 'idx_audit_action_admin', '`action`, `admin_id`');
};
