<?php
// Fresh schema + migrations + bundled starter theme, against a disposable DB.
declare(strict_types=1);

require dirname(__DIR__) . '/app/autoload.php';
require dirname(__DIR__) . '/app/Support/Content.php';

$host = getenv('PANEL_DB_HOST') ?: '127.0.0.1';
$name = getenv('PANEL_DB_NAME') ?: '';
$user = getenv('PANEL_DB_USER') ?: 'root';
$pass = getenv('PANEL_DB_PASS') !== false ? (string)getenv('PANEL_DB_PASS') : '';
if ($name === '' || !preg_match('/(?:smoke|_ci)$/', $name)) {
    fwrite(STDERR, "Refusing non disposable database: {$name}\n");
    exit(2);
}
$pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$schema = (string)file_get_contents(dirname(__DIR__) . '/database/schema-1.0.0.sql');
foreach (preg_split('/;\s*\n/', $schema) as $sql) {
    $sql = trim((string)$sql);
    if ($sql !== '') $pdo->exec($sql);
}
$migrations = new MiniCms\DB\Migrations($pdo);
$applied = $migrations->run();
if ($migrations->pending() !== []) throw new RuntimeException('Pending migration kaldı.');
foreach (['trash', 'audit_log', 'post_revisions', 'rate_limits', 'themes', 'theme_releases', 'media_folders', 'theme_edits', 'post_translations', 'media', 'subscribers', 'mails', 'events', 'pageviews', 'settings', 'admins'] as $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    $stmt->execute([$name, $table]);
    if (!(int)$stmt->fetchColumn()) throw new RuntimeException('Eksik tablo: ' . $table);
}
// 021 indexleri de kurulmus olmali.
foreach (['idx_ptrans_status', 'idx_mails_status', 'idx_posts_status_pub', 'idx_audit_action_admin'] as $index) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND INDEX_NAME=?');
    $stmt->execute([$name, $index]);
    if (!(int)$stmt->fetchColumn()) throw new RuntimeException('Eksik index: ' . $index);
}
$settings = $pdo->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
foreach (['domain' => 'smoke.example.com', 'site_name' => 'Smoke', 'author_name' => 'Tester'] as $key => $value) $settings->execute([$key, $value]);

$base = sys_get_temp_dir() . '/hayos-fresh-' . bin2hex(random_bytes(6));
$paths = ['themes_dir' => $base . '/themes', 'releases_dir' => $base . '/releases', 'public' => $base . '/public'];
$result = (new MiniCms\Services\ThemeProvisioner($pdo, $paths))->ensure();
if (!$result['ok']) throw new RuntimeException('Starter theme: ' . $result['message']);
$active = $pdo->query("SELECT slug,storage_path FROM themes WHERE status='active'")->fetch();
if (!$active || $active['slug'] !== 'minimal-theme' || !is_dir((string)$active['storage_path'])) throw new RuntimeException('Starter theme aktif değil.');
$previous = $pdo->query("SELECT v FROM settings WHERE k='previous_theme'")->fetchColumn();
if (is_string($previous) && trim($previous) !== '') throw new RuntimeException('Temiz kurulumda sahte rollback hedefi oluştu.');
foreach (['index.html', 'notlar.html', '404.html', 'sitemap.xml', 'robots.txt'] as $file) {
    if (!is_file($paths['public'] . '/site/' . $file)) throw new RuntimeException('Eksik yayın dosyası: ' . $file);
}
// Kalite tabani: taze kurulumun yayini SEO kapisindan hatasiz ve performans butcesinden uyarisiz gecmeli.
$gateFile = $base . '/seo/gate-latest.json';
if (!is_file($gateFile)) throw new RuntimeException('SEO kapi raporu yazilmamis.');
$gate = json_decode((string)file_get_contents($gateFile), true);
if (!is_array($gate) || empty($gate['ok']) || (int)($gate['summary']['errors'] ?? -1) !== 0) {
    throw new RuntimeException('SEO kapisi hatali: ' . json_encode($gate['summary'] ?? []));
}
$perfFile = $base . '/seo/perf-latest.json';
if (!is_file($perfFile)) throw new RuntimeException('Performans raporu yazilmamis.');
$perf = json_decode((string)file_get_contents($perfFile), true);
if (!is_array($perf) || (int)($perf['summary']['warnings'] ?? -1) !== 0) {
    throw new RuntimeException('Performans butcesi uyarili: ' . json_encode($perf['summary'] ?? []));
}
echo 'fresh install ok; migrations=' . count($applied) . '; starter=minimal-theme; seo_gate=0 hata; perf=0 uyari' . "\n";
