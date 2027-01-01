<?php
// Migration: bulten token guvenligi (A11).
// - subscribers.unsubscribe_token_hash (SHA-256) eklenir; mevcut duz tokenlar
//   tek seferlik donusumle hashe cevrilir, duz kolon NULL'lanir (veri korunur).
// - subscribers.token_expires_at eklenir (yeni tokenlar 7 gun gecerli).
// - subscribers.confirmed_at eklenir (cift kayit + denetim).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $has = function (string $col) use ($pdo): bool {
        $c = $pdo->query("SHOW COLUMNS FROM subscribers LIKE '$col'")->fetch();
        return (bool)$c;
    };
    if (!$has('unsubscribe_token_hash')) {
        $pdo->exec('ALTER TABLE subscribers ADD COLUMN unsubscribe_token_hash CHAR(64) NULL DEFAULT NULL AFTER unsubscribe_token');
    }
    if (!$has('token_expires_at')) {
        $pdo->exec('ALTER TABLE subscribers ADD COLUMN token_expires_at DATETIME NULL DEFAULT NULL AFTER unsubscribe_token_hash');
    }
    if (!$has('confirmed_at')) {
        $pdo->exec('ALTER TABLE subscribers ADD COLUMN confirmed_at DATETIME NULL DEFAULT NULL AFTER token_expires_at');
    }
    // Tek seferlik donusum: duz token -> hash (7 gun sure), duz kolon temizlenir.
    try {
        $rows = $pdo->query("SELECT id, unsubscribe_token, status FROM subscribers WHERE unsubscribe_token IS NOT NULL AND unsubscribe_token <> '' AND (unsubscribe_token_hash IS NULL OR unsubscribe_token_hash = '')")->fetchAll();
        $upd = $pdo->prepare('UPDATE subscribers SET unsubscribe_token_hash = ?, token_expires_at = DATE_ADD(NOW(), INTERVAL 7 DAY), unsubscribe_token = NULL WHERE id = ?');
        foreach ($rows as $r) {
            $tok = (string)$r['unsubscribe_token'];
            if (!preg_match('/^[a-f0-9]{32,128}$/', $tok)) continue;
            $upd->execute([hash('sha256', strtolower($tok)), (int)$r['id']]);
        }
    } catch (Throwable $e) {
    }
    try { $pdo->exec('CREATE INDEX idx_sub_token_hash ON subscribers (unsubscribe_token_hash)'); } catch (Throwable $e) {}
};
