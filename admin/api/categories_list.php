<?php
// Kategori listesi
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'categories_list', 30, 60);

// Self-healing: migration koşmamış kurulumda categories / posts.category_id eksik olabilir.
$ensureCategoriesSchema = static function () use ($pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        slug VARCHAR(64) NOT NULL,
        name VARCHAR(64) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug)
    ) ENGINE=InnoDB");
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM posts LIKE 'category_id'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec('ALTER TABLE posts ADD COLUMN category_id INT UNSIGNED NULL DEFAULT NULL AFTER descr');
            try {
                $pdo->exec('ALTER TABLE posts ADD INDEX idx_category_id (category_id)');
            } catch (Throwable $ignored) {
            }
        }
    } catch (Throwable $ignored) {
        // posts tablosu yoksa sessiz geç; aşağıdaki fallback devreye girer.
    }
};

try {
    try {
        $stmt = $pdo->query("
  SELECT c.id, c.slug, c.name,
         (SELECT COUNT(*) FROM posts p
            WHERE (p.category_id = c.id OR p.category = c.name)
              AND p.status <> 'archived') AS post_count
  FROM categories c
  ORDER BY c.name
");

        $categories = $stmt->fetchAll();
    } catch (Throwable $first) {
        $ensureCategoriesSchema();
        try {
            $stmt = $pdo->query("
  SELECT c.id, c.slug, c.name,
         (SELECT COUNT(*) FROM posts p
            WHERE (p.category_id = c.id OR p.category = c.name)
              AND p.status <> 'archived') AS post_count
  FROM categories c
  ORDER BY c.name
");
            $categories = $stmt->fetchAll();
        } catch (Throwable $second) {
            // posts.category_id hâlâ yoksa (eski şema) sayısız fallback.
            error_log('categories_list fallback: ' . $second->getMessage());
            $stmt = $pdo->query("SELECT id, slug, name, 0 as post_count FROM categories ORDER BY name");
            $categories = $stmt->fetchAll();
        }
    }
} catch (Throwable $e) {
    error_log('categories_list: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Categories could not be read (database error).']);
}
out(['ok' => true, 'categories' => $categories ?? []]);
