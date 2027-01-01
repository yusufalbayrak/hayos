<?php
// Site ayarlari: okuma herkese kapali degil, yazma auth'lu (panel ici kullanim).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
$rows = $pdo->query('SELECT k, v FROM settings')->fetchAll();
$out = [];
foreach ($rows as $r) {
    if ($r['k'] === 'smtp_pass') continue;
    $out[$r['k']] = $r['v'];
}
$out['smtp_pass_set'] = \MiniCms\Services\Mailer::hasStoredPass($pdo) ? '1' : '';
if (!isset($out['panel_edition']) || !in_array((string)$out['panel_edition'], ['core', 'pro', 'commerce'], true)) {
    $out['panel_edition'] = 'commerce';
}

// Sabit sayfalar: home/posts ayar anahtarindan, checkout/privacy/terms/
// distance sayfa amaci'ndan (pages.purpose) turetilir. Yayinci checkout
// amacini okur; ayar ekrani bu dortluyu amaca yazar (tek kaynak).
$staticPages = [];
$purposes = ['home', 'posts', 'checkout', 'privacy', 'terms', 'distance'];
$purposeSources = ['checkout' => 'checkout', 'privacy' => 'privacy', 'terms' => 'terms', 'distance' => 'distance'];
$purposeIds = [];
try {
    foreach ($purposeSources as $p => $purpose) {
        $st = $pdo->prepare("SELECT id FROM pages WHERE purpose = ? AND status <> 'archived' LIMIT 1");
        $st->execute([$purpose]);
        $found = $st->fetchColumn();
        if ($found) $purposeIds[$p] = (int)$found;
    }
} catch (Throwable $e) {
}
foreach ($purposes as $p) {
    $pageId = isset($purposeIds[$p]) ? $purposeIds[$p] : (isset($out['static_page_' . $p]) && is_numeric($out['static_page_' . $p]) ? (int)$out['static_page_' . $p] : 0);
    if ($pageId > 0) {
        $stmt = $pdo->prepare('SELECT id, title, slug, status FROM pages WHERE id = ? LIMIT 1');
        $stmt->execute([$pageId]);
        $page = $stmt->fetch();
        $staticPages[$p] = $page ? [
            'id' => (int)$page['id'],
            'title' => $page['title'],
            'slug' => $page['slug'],
            'status' => $page['status'],
        ] : null;
    } else {
        $staticPages[$p] = null;
    }
}
$out['static_pages'] = $staticPages;
// Form anahtarlari da amactan beslenir (secim ekranda kalici gorunur).
foreach ($purposeIds as $p => $id) {
    $out['static_page_' . $p] = (string)$id;
}

// Tüm sayfalar (atama dropdown icin)
$allPages = $pdo->query("SELECT id, title, slug, purpose FROM pages WHERE status <> 'archived' ORDER BY title")->fetchAll();
$out['all_pages'] = array_map(fn($p) => [
    'id' => (int)$p['id'],
    'title' => $p['title'],
    'slug' => $p['slug'],
    'purpose' => $p['purpose'],
], $allPages);

// Saat dilimleri (secim listesi icin)
$out['timezones'] = timezone_identifiers_list();

out(['ok' => true, 'settings' => $out]);
