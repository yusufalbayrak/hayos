<?php
// Migration: sayfalara `template` destegi (tema sayfalarinin CMS'e tasinmasi).
// NULL = standart page.html sablonu; 'document' = govde tam HTML belgedir,
// site verisiyle Mustache'tan gecirilip aynen yayinlanir (statik yayinla birebir).
declare(strict_types=1);

return static function (PDO $pdo): void {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute(['pages', 'template']);
    if ((int)$stmt->fetchColumn() === 0) {
        // Yarış koruması: eşzamanlı iki koşu da eksik görüp ALTER deneyebilir;
        // ikincinin "Duplicate column" hatası zararsızdır, yutulur.
        // Önce status yoksa ekle (eski kurumlarda pages tablosunda status olmayabilir)
        $hasStatus = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pages' AND COLUMN_NAME = 'status'")->fetchColumn();
        if ((int)$hasStatus === 0) {
            try { $pdo->exec("ALTER TABLE pages ADD COLUMN status ENUM('draft','scheduled','published','archived') NOT NULL DEFAULT 'published' AFTER body"); } catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
        }
        try {
            $pdo->exec('ALTER TABLE pages ADD COLUMN template VARCHAR(16) NULL DEFAULT NULL AFTER status');
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1060) throw $e;
        }
    }
};
