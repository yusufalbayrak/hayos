<?php
declare(strict_types=1);

/**
 * E2E test verisi: gecici admin + yazar hesaplari.
 * Kullanim: php e2e/seed.php seed|cleanup
 */
require_once dirname(__DIR__) . '/admin/lib/config-loader.php';

$config = panel_config();
if (!$config) {
    fwrite(STDERR, "panel_config bulunamadi\n");
    exit(1);
}
$pdo = new PDO(
    'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
    $config['db_user'],
    $config['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$action = $argv[1] ?? 'seed';
$adminUser = getenv('E2E_USER') ?: 'e2e_admin';
$adminPass = getenv('E2E_PASS') ?: 'e2e-pass-12345';
$authorUser = getenv('E2E_AUTHOR_USER') ?: 'e2e_author';
$authorPass = getenv('E2E_AUTHOR_PASS') ?: 'e2e-author-12345';
$users = [$adminUser, $authorUser];

if ($action === 'cleanup') {
    $in = implode(',', array_fill(0, count($users), '?'));
    $pdo->prepare("DELETE FROM admins WHERE username IN ($in)")->execute($users);
    $pdo->prepare("DELETE FROM login_attempts WHERE username IN ($in)")->execute($users);
    echo "e2e cleanup ok\n";
    exit(0);
}

if ($action !== 'seed') {
    fwrite(STDERR, "bilinmeyen komut: $action\n");
    exit(1);
}

try {
    $pdo->exec('DELETE FROM admins WHERE username IN ("' . implode('","', array_map(static fn($u) => str_replace('"', '""', $u), $users)) . '")');
    $pdo->exec('DELETE FROM login_attempts WHERE username IN ("' . implode('","', array_map(static fn($u) => str_replace('"', '""', $u), $users)) . '")');
    $insert = $pdo->prepare('INSERT INTO admins (username, email, pass_hash, role, status) VALUES (?, ?, ?, ?, ?)');
    $insert->execute([$adminUser, $adminUser . '@example.test', password_hash($adminPass, PASSWORD_DEFAULT), 'admin', 'active']);
    $insert->execute([$authorUser, $authorUser . '@example.test', password_hash($authorPass, PASSWORD_DEFAULT), 'author', 'active']);
    $settings = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ([
        'site_name' => 'HayOS E2E',
        'author_name' => 'HayOS E2E',
        'domain' => 'example.com',
        'panel_edition' => 'commerce',
    ] as $k => $v) {
        $settings->execute([$k, $v]);
    }
    echo "e2e seed ok\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'e2e seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}
