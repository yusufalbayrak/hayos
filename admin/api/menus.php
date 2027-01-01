<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
requireAuth();

use MiniCms\Controllers\MenuController;

$action = (string)($_GET['action'] ?? 'list');

if ($action === 'list') {
    MenuController::list($pdo);
} elseif ($action === 'save') {
    requireRole('admin');
    MenuController::save($pdo);
} elseif ($action === 'create') {
    requireRole('admin');
    MenuController::create($pdo);
} elseif ($action === 'available-links') {
    // Menü item'ı olarak kullanılabilir linkler
    $pages = $pdo->query("SELECT id, title, slug FROM pages WHERE status = 'published' ORDER BY title")->fetchAll();
    $posts = $pdo->query("SELECT id, title, slug FROM posts WHERE status = 'published' ORDER BY title LIMIT 50")->fetchAll();
    // Kategori: yalnizca yayinlanmis yazisi olanlar -> yayin çiktisindaki gerçek
    // arşiv olan kategori/<slug>.html'e baglanir (notes.html?cat= diye bir
    // statik filtre yoktur, o URL tüm yazilari gösterir).
    $categories = $pdo->query("SELECT c.id, c.name, c.slug FROM categories c WHERE EXISTS (SELECT 1 FROM posts p WHERE p.category = c.name AND p.status = 'published') ORDER BY c.name")->fetchAll();
    
    $links = [
        ['label' => 'Ana Sayfa', 'url' => '/', 'type' => 'home'],
        ['label' => 'Blog', 'url' => '/notes.html', 'type' => 'posts_list'],
    ];
    foreach ($pages as $p) {
        $links[] = ['label' => $p['title'], 'url' => '/' . $p['slug'], 'type' => 'page', 'id' => (int)$p['id']];
    }
    foreach ($categories as $c) {
        $cSlug = trim((string)($c['slug'] ?? ''));
        if ($cSlug === '') $cSlug = (string)slugify((string)$c['name']);
        $links[] = ['label' => $c['name'], 'url' => '/kategori/' . $cSlug . '.html', 'type' => 'category', 'id' => (int)$c['id']];
    }
    out(['ok' => true, 'links' => $links]);
} else {
    fail('action', 400);
}
