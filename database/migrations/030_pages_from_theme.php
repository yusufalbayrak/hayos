<?php
// Migration: aktif temadaki HTML sayfa dosyalarını pages tablosuna migrate et.
// Çalışma zamanı: migrate.php, install.php veya check.php ile tetiklenir.
// Tema dosyaları pages tablosuna eklenir; tema aktivasyonunda kullanılır.
declare(strict_types=1);

return static function (PDO $pdo): void {
    // Aktif temayı bul
    $activeStmt = $pdo->query("SELECT slug, version, storage_path, manifest_json FROM themes WHERE status = 'active' LIMIT 1");
    $active = $activeStmt->fetch();
    if (!$active || empty($active['storage_path'])) {
        return;
    }

    $root = realpath((string)$active['storage_path']);
    if ($root === false || !is_dir($root)) {
        return;
    }

    $manifest = json_decode((string)$active['manifest_json'], true);
    if (!is_array($manifest)) $manifest = [];

    // Şablon dosyalarını hariç tut (home, posts, post, page, not_found vb.)
    $templateFiles = array_map('strval', array_values($manifest['templates'] ?? []));
    $skipFiles = array_merge($templateFiles, ['theme.json', 'preview.png', 'images.xml', 'sitemap.xml', '.DS_Store']);

    // Sadece .html uzantılı dosyaları işle (dizinleri atla, assets/ hariç)
    $htmlFiles = [];
    foreach (glob($root . '/*.html') as $file) {
        $base = basename($file);
        if (in_array($base, $skipFiles, true)) continue;
        if (is_dir($file)) continue;
        $htmlFiles[] = $base;
    }

    if (empty($htmlFiles)) {
        return;
    }

    // Her dosyayı pages tablosuna ekle (slug çakışması varsa atla)
    $slugCounts = [];
    foreach ($htmlFiles as $file) {
        $slug = preg_replace('/\.html$/', '', $file);

        // Aynı slug varsa atla
        $check = $pdo->prepare('SELECT COUNT(*) FROM pages WHERE slug = ?');
        $check->execute([$slug]);
        if ((int)$check->fetchColumn() > 0) continue;

        $slugCounts[$slug] = ($slugCounts[$slug] ?? 0) + 1;
        if ($slugCounts[$slug] > 1) continue;

        $filePath = $root . '/' . $file;
        $body = is_file($filePath) ? file_get_contents($filePath) : '';

        // Başlık çıkar: h1 veya title tag'inden
        $title = $slug;
        if (preg_match('/<h1[^>]*>(.+?)<\/h1>/is', $body, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        }
        if ($title === '' && preg_match('/<title>(.+?)<\/title>/is', $body, $m)) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        }
        // Dosya adından başlık tahmini
        if ($title === $slug) {
            $title = ucwords(str_replace(['-', '_'], ' ', $slug));
        }

        $stmt = $pdo->prepare(
            "INSERT INTO pages (slug, title, body, status, template) VALUES (?, ?, ?, 'published', 'document')"
        );
        $stmt->execute([$slug, $title, $body]);
    }
};
