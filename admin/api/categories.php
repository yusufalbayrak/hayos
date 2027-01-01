<?php
// Kategori yönetimi (ekle, düzenle, sil)
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Http\Request;
use MiniCms\Security\RateLimit;

if (!function_exists('hayos_ensure_categories_schema')) {
  function hayos_ensure_categories_schema(PDO $pdo): void
  {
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
    }
    // 056: SEO kolonlari (duzenleme sayfasi verisi). Gec kurulumda eksik olabilir.
    try {
      $catCols = $pdo->query("SHOW COLUMNS FROM categories")->fetchAll(PDO::FETCH_COLUMN);
      foreach ([
        'descr' => "ADD COLUMN descr VARCHAR(255) NOT NULL DEFAULT '' AFTER name",
        'meta_title' => "ADD COLUMN meta_title VARCHAR(160) NOT NULL DEFAULT '' AFTER descr",
        'meta_description' => "ADD COLUMN meta_description VARCHAR(300) NOT NULL DEFAULT '' AFTER meta_title",
        'og_image' => "ADD COLUMN og_image VARCHAR(255) NOT NULL DEFAULT '' AFTER meta_description",
        'no_index' => "ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image",
      ] as $col => $ddl) {
        if (!in_array($col, $catCols, true)) $pdo->exec("ALTER TABLE categories $ddl");
      }
    } catch (Throwable $ignored) {
    }
  }
}

if (!function_exists('hayos_slugify_tr')) {
  function hayos_slugify_tr(string $name): string
  {
    $tr = ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u'];
    $name = strtr($name, $tr);
    $slug = mb_strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $name), 'UTF-8');
    $slug = trim($slug, '-');
    if ($slug === '') $slug = 'kategori-' . substr((string)time(), -6);
    return mb_substr($slug, 0, 64);
  }
}

$method = Request::method();

if ($method === 'GET') {
  // Tek kategori detayi (duzenleme sayfasi)
  RateLimit::check($pdo, 'categories_get', 60, 60);
  $id = (int)($_GET['id'] ?? 0);
  if ($id <= 0) fail('invalid_id', 422);

  try {
    try {
      $stmt = $pdo->prepare("
        SELECT c.id, c.slug, c.name, c.descr, c.meta_title, c.meta_description, c.og_image, c.no_index,
               (SELECT COUNT(*) FROM posts p
                  WHERE (p.category_id = c.id OR p.category = c.name)
                    AND p.status <> 'archived') AS post_count
        FROM categories c WHERE c.id = ?");
      $stmt->execute([$id]);
    } catch (Throwable $first) {
      hayos_ensure_categories_schema($pdo);
      $stmt = $pdo->prepare("SELECT id, slug, name, '' AS descr, '' AS meta_title, '' AS meta_description, '' AS og_image, 0 AS no_index,
             (SELECT COUNT(*) FROM posts p
                WHERE (p.category_id = c.id OR p.category = c.name)
                  AND p.status <> 'archived') AS post_count
        FROM categories c WHERE c.id = ?");
      $stmt->execute([$id]);
    }
    $category = $stmt->fetch();
  } catch (Throwable $e) {
    error_log('categories get: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Kategori okunamadı (veritabanı hatası).']);
  }
  if (!$category) fail('not_found', 404);
  out(['ok' => true, 'category' => $category]);
}

if ($method === 'POST') {
  // Kategori oluştur
  RateLimit::check($pdo, 'categories_create', 20, 60);
  $b = body();
  $name = trim(strip_tags((string)($b['name'] ?? '')));
  if ($name === '' || mb_strlen($name) > 64) fail('invalid_name', 422);

  $slug = hayos_slugify_tr($name);

  try {
    try {
      $check = $pdo->prepare("SELECT id FROM categories WHERE slug = ?");
      $check->execute([$slug]);
    } catch (Throwable $first) {
      hayos_ensure_categories_schema($pdo);
      $check = $pdo->prepare("SELECT id FROM categories WHERE slug = ?");
      $check->execute([$slug]);
    }
    if ($check->fetch()) {
      // Varsa sonuna numara ekle
      $base = $slug;
      $i = 2;
      do {
        $slug = $base . '-' . $i;
        $check->execute([$slug]);
        $i++;
      } while ($check->fetch());
    }

    // descr TEXT (074): varsayilan degeri yok, bos deger acikca yazilir.
    $insert = $pdo->prepare("INSERT INTO categories (slug, name, descr) VALUES (?, ?, '')");
    $insert->execute([$slug, $name]);
    $newId = (int)$pdo->lastInsertId();
    audit('categories.create', $slug);
  } catch (Throwable $e) {
    error_log('categories create: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Kategori oluşturulamadı (veritabanı hatası).']);
  }

  out_with_publication(['ok' => true, 'id' => $newId, 'slug' => $slug, 'name' => $name], site_rebuild());
}

if ($method === 'PUT') {
  // Kategori düzenle
  RateLimit::check($pdo, 'categories_update', 20, 60);
  $b = body();
  $id = (int)($b['id'] ?? 0);
  if ($id <= 0) fail('invalid_id', 422);

  $fields = [];
  $params = [];

  if (isset($b['name'])) {
    $name = trim(strip_tags((string)$b['name']));
    if ($name === '' || mb_strlen($name) > 64) fail('invalid_name', 422);
    $fields[] = "name = ?";
    $params[] = $name;
  }
  if (isset($b['slug'])) {
    $slug = trim((string)$b['slug']);
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) fail('invalid_slug', 422);
    $fields[] = "slug = ?";
    $params[] = $slug;
  }
  if (isset($b['descr'])) {
    $descr = trim(strip_tags((string)$b['descr']));
    if (mb_strlen($descr) > 4000) fail('invalid_field', 422, ['field' => 'descr']);
    $fields[] = "descr = ?";
    $params[] = $descr;
  }
  if (isset($b['meta_title'])) {
    $metaTitle = trim(strip_tags((string)$b['meta_title']));
    if (mb_strlen($metaTitle) > 160) fail('invalid_field', 422, ['field' => 'meta_title']);
    $fields[] = "meta_title = ?";
    $params[] = $metaTitle;
  }
  if (isset($b['meta_description'])) {
    $metaDescription = trim(strip_tags((string)$b['meta_description']));
    if (mb_strlen($metaDescription) > 300) fail('invalid_field', 422, ['field' => 'meta_description']);
    $fields[] = "meta_description = ?";
    $params[] = $metaDescription;
  }
  if (isset($b['og_image'])) {
    $ogImage = trim((string)$b['og_image']);
    $ogImageOk = $ogImage === '' || str_starts_with($ogImage, '/') || str_starts_with($ogImage, 'http://') || str_starts_with($ogImage, 'https://');
    if (!$ogImageOk) fail('invalid_field', 422, ['field' => 'og_image']);
    $fields[] = "og_image = ?";
    $params[] = $ogImage;
  }
  if (isset($b['no_index'])) {
    $noIndex = (string)$b['no_index'] === '1' || $b['no_index'] === true || $b['no_index'] === 1 ? 1 : 0;
    $fields[] = "no_index = ?";
    $params[] = $noIndex;
  }

  if (empty($fields)) fail('nothing_to_update', 422);

  try {
    $params[] = $id;
    try {
      $stmt = $pdo->prepare("UPDATE categories SET " . implode(', ', $fields) . " WHERE id = ?");
      $stmt->execute($params);
    } catch (Throwable $first) {
      hayos_ensure_categories_schema($pdo);
      $stmt = $pdo->prepare("UPDATE categories SET " . implode(', ', $fields) . " WHERE id = ?");
      $stmt->execute($params);
    }

    if ($stmt->rowCount() === 0) fail('not_found', 404);
  } catch (Throwable $e) {
    error_log('categories update: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Kategori güncellenemedi (veritabanı hatası).']);
  }
  audit('categories.update', '#' . $id);
  out_with_publication(['ok' => true, 'message' => 'Kategori güncellendi.'], site_rebuild());
}

if ($method === 'DELETE') {
  // Kategori sil
  RateLimit::check($pdo, 'categories_delete', 20, 60);
  $b = body();
  $id = (int)($b['id'] ?? 0);
  if ($id <= 0) fail('invalid_id', 422);

  try {
    hayos_ensure_categories_schema($pdo);
    // Bu kategorideki yazıların kategorisini NULL yap (eski şemada kolon yoksa atla)
    try {
      $update = $pdo->prepare("UPDATE posts SET category_id = NULL, category = '' WHERE category_id = ?");
      $update->execute([$id]);
    } catch (Throwable $ignored) {
    }

    $delete = $pdo->prepare("DELETE FROM categories WHERE id = ?");
    $delete->execute([$id]);
  } catch (Throwable $e) {
    error_log('categories delete: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Kategori silinemedi (veritabanı hatası).']);
  }

  audit('categories.delete', '#' . $id);
  out_with_publication(['ok' => true, 'message' => 'Kategori silindi.'], site_rebuild());
}

fail('method', 405);
