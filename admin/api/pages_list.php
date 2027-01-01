<?php
// Sayfa listesi + tek sayfa. Arama/durum/siralama/sayfalama posts_list ile ayni sozlesmede.
// ?id=N -> yalniz o sayfa (editor icin); aksi halde sayfali liste.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'pages_list', 30, 60);

const PAGE_STATUSES = ['draft', 'scheduled', 'published', 'archived'];

// Self-healing: migration koşmamış kurulumda pages tablosu/kolonu eksik olabilir.
// Her istekte DDL değil; sadece hata durumunda bir kez kurup tekrar dene.
$ensurePagesTable = static function () use ($pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS pages (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        slug VARCHAR(64) NOT NULL,
        title VARCHAR(200) NOT NULL,
        body MEDIUMTEXT NOT NULL,
        status ENUM('draft','scheduled','published','archived') NOT NULL DEFAULT 'published',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug)
    ) ENGINE=InnoDB");
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN status ENUM('draft','scheduled','published','archived') NOT NULL DEFAULT 'published' AFTER body");
    } catch (Throwable $e) {
        // Kolon zaten var; yok say.
    }
    try {
        $pdo->exec("ALTER TABLE pages ADD COLUMN template VARCHAR(16) NULL DEFAULT NULL AFTER status");
    } catch (Throwable $e) {
        // Kolon zaten var; yok say.
    }
    foreach ([
        "ALTER TABLE pages ADD COLUMN cover_image VARCHAR(200) NULL DEFAULT NULL AFTER template",
        "ALTER TABLE pages ADD COLUMN cover_alt VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_image",
        "ALTER TABLE pages ADD COLUMN descr VARCHAR(200) NOT NULL DEFAULT '' AFTER cover_alt",
        'ALTER TABLE pages ADD COLUMN parent_id INT UNSIGNED NULL DEFAULT NULL AFTER descr',
        'ALTER TABLE pages ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER parent_id',
        'ALTER TABLE pages ADD COLUMN ozet MEDIUMTEXT NULL DEFAULT NULL AFTER descr',
        'ALTER TABLE pages ADD COLUMN faq MEDIUMTEXT NULL DEFAULT NULL AFTER ozet',
        'ALTER TABLE pages ADD COLUMN seo_score TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER faq',
        'ALTER TABLE pages ADD COLUMN scheduled_at DATETIME NULL DEFAULT NULL AFTER status',
        "ALTER TABLE pages ADD COLUMN short VARCHAR(120) NOT NULL DEFAULT '' AFTER title",
        "ALTER TABLE pages ADD COLUMN category VARCHAR(64) NOT NULL DEFAULT '' AFTER short",
        'ALTER TABLE pages ADD COLUMN category_id INT UNSIGNED NULL DEFAULT NULL AFTER category',
        "ALTER TABLE pages ADD COLUMN purpose VARCHAR(24) NOT NULL DEFAULT 'normal' AFTER template",
        'ALTER TABLE pages ADD COLUMN meta_title VARCHAR(200) NULL DEFAULT NULL AFTER seo_score',
        'ALTER TABLE pages ADD COLUMN meta_description VARCHAR(200) NULL DEFAULT NULL AFTER meta_title',
        'ALTER TABLE pages ADD COLUMN og_image VARCHAR(200) NULL DEFAULT NULL AFTER meta_description',
        'ALTER TABLE pages ADD COLUMN no_index TINYINT(1) NOT NULL DEFAULT 0 AFTER og_image',
        'ALTER TABLE pages ADD COLUMN cta_show TINYINT(1) NOT NULL DEFAULT 1 AFTER no_index',
        "ALTER TABLE pages ADD COLUMN cta_title VARCHAR(200) NOT NULL DEFAULT '' AFTER cta_show",
        "ALTER TABLE pages ADD COLUMN cta_text VARCHAR(300) NOT NULL DEFAULT '' AFTER cta_title",
        "ALTER TABLE pages ADD COLUMN cta_button VARCHAR(80) NOT NULL DEFAULT '' AFTER cta_text",
        "ALTER TABLE pages ADD COLUMN cta_link VARCHAR(255) NOT NULL DEFAULT '' AFTER cta_button",
        'ALTER TABLE pages ADD COLUMN path VARCHAR(255) NULL DEFAULT NULL AFTER slug',
        // hero_* kolonlari migration'da var; bu liste kendi DDL'i oldugu icin
        // ayrica burada bulunmali (yoksa yeni kurulumda list okumasi patlar).
        "ALTER TABLE pages ADD COLUMN hero_title VARCHAR(200) NOT NULL DEFAULT '' AFTER short",
        "ALTER TABLE pages ADD COLUMN hero_subtitle VARCHAR(300) NOT NULL DEFAULT '' AFTER hero_title",
    ] as $ddl) {
        try {
            $pdo->exec($ddl);
        } catch (Throwable $e) {
            // Kolon zaten var; yok say.
        }
    }
};

$query = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? 'all');
$category = trim((string)($_GET['category'] ?? ''));
$purpose = strtolower(trim((string)($_GET['purpose'] ?? 'all')));
$sort = (string)($_GET['sort'] ?? 'updated_at');
$direction = strtolower((string)($_GET['direction'] ?? 'desc'));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = (int)($_GET['per_page'] ?? 25);
$singleId = (int)($_GET['id'] ?? 0);
$allowedSort = ['title', 'slug', 'updated_at', 'status', 'sort_order'];
if (!in_array($sort, $allowedSort, true)) fail('sort', 400);
if (!in_array($direction, ['asc', 'desc'], true)) fail('direction', 400);
if (!in_array($perPage, [10, 25, 50, 100], true)) fail('per_page', 400);
if ($status !== 'all' && !in_array($status, PAGE_STATUSES, true)) fail('status', 400);
if ($purpose !== 'all' && !in_array($purpose, ['normal', 'home', 'posts', 'checkout', 'privacy', 'terms', 'distance'], true)) fail('purpose', 400);
if (mb_strlen($query) > 100 || mb_strlen($category) > 64) fail('filter', 400);

$run = static function () use ($pdo, $singleId, $query, $status, $category, $purpose, $sort, $direction, $page, $perPage): array {
    if ($singleId > 0) {
        // Govde okuma yazma yetkisi ister: yazar tek sayfa govdesini acamaz.
        if (!\MiniCms\Http\Access::allows(currentRole(), 'editor')) fail('forbidden', 403);
        try {
            $stmt = $pdo->prepare('SELECT id, slug, title, short, hero_title, hero_subtitle, body, status, template, purpose, category, category_id, cover_image, cover_alt, descr, ozet, faq, seo_score, scheduled_at, meta_title, meta_description, og_image, no_index, cta_show, cta_title, cta_text, cta_button, cta_link, parent_id, sort_order, updated_at FROM pages WHERE id = ? LIMIT 1');
            $stmt->execute([$singleId]);
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'purpose')) {
                $stmt = $pdo->prepare('SELECT id, slug, title, short, hero_title, hero_subtitle, body, status, template, category, category_id, cover_image, cover_alt, descr, ozet, faq, seo_score, scheduled_at, meta_title, meta_description, og_image, no_index, cta_show, cta_title, cta_text, cta_button, cta_link, parent_id, sort_order, updated_at FROM pages WHERE id = ? LIMIT 1');
                $stmt->execute([$singleId]);
            } else throw $e;
        }
        $row = $stmt->fetch();
        if ($row) {
            $dec = json_decode((string)($row['faq'] ?? '[]'), true);
            $row['faq'] = is_array($dec) ? array_values(array_filter($dec, static fn($f) => is_array($f))) : [];
            $row['seo_score'] = (int)($row['seo_score'] ?? 50);
        }
        return ['ok' => true, 'pages' => $row ? [$row] : []];
    }
    $where = [];
    $params = [];
    if ($query !== '') {
        $where[] = "(title LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!')";
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        array_push($params, $like, $like);
    }
    if ($status !== 'all') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    if ($category !== '') {
        $where[] = 'category = ?';
        $params[] = $category;
    }
    if ($purpose !== 'all') {
        $where[] = 'purpose = ?';
        $params[] = $purpose;
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare('SELECT COUNT(*) FROM pages' . $whereSql);
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pagesTotal = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pagesTotal);
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare('SELECT id, slug, title, status, template, purpose, category, seo_score, parent_id, sort_order, updated_at FROM pages' . $whereSql
        . " ORDER BY $sort " . strtoupper($direction) . ', id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    // Hiyerarsik yol (ebeveyn/cocuk): panel listesi ve Goruntule baglantisi icin.
    try {
        $all = $pdo->query('SELECT id, slug, parent_id FROM pages')->fetchAll();
        $byId = [];
        foreach ($all as $r) $byId[(int)$r['id']] = $r;
        foreach ($rows as &$row) {
            $chain = [(string)$row['slug']];
            $up = (int)($row['parent_id'] ?? 0);
            $seen = [(int)$row['id'] => true];
            $depth = 0;
            while ($up > 0 && $depth < 5 && isset($byId[$up]) && !isset($seen[$up])) {
                $seen[$up] = true;
                array_unshift($chain, (string)$byId[$up]['slug']);
                $up = (int)($byId[$up]['parent_id'] ?? 0);
                $depth++;
            }
            $row['path'] = implode('/', $chain);
        }
        unset($row);
    } catch (Throwable $e) {
        foreach ($rows as &$row) $row['path'] = (string)$row['slug'];
        unset($row);
    }
    return ['ok' => true, 'pages' => $rows, 'pagination' => [
        'page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => $pagesTotal,
    ]];
};

try {
    try {
        out($run());
    } catch (Throwable $first) {
        if (!str_contains(strtolower($first->getMessage()), 'pages')
            || (!str_contains(strtolower($first->getMessage()), "doesn't exist")
                && !str_contains(strtolower($first->getMessage()), 'no such table')
                && !str_contains(strtolower($first->getMessage()), 'unknown column')
                && !str_contains(strtolower($first->getMessage()), '1146')
                && !str_contains(strtolower($first->getMessage()), '1054'))) {
            throw $first;
        }
        $ensurePagesTable();
        out($run());
    }
} catch (Throwable $e) {
    error_log('pages_list: ' . $e->getMessage());
    fail('store', 500, ['message' => 'Pages could not be read (database error).']);
}
