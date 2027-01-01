<?php
// Canonical CLI site rebuild command.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('cli only');
}
require __DIR__ . '/../api/bootstrap.php';
$result = site_rebuild();
if (!$result['ok']) {
    fwrite(STDERR, 'publish error: ' . ($result['message'] ?? 'unknown error') . "\n");
    exit(1);
}
$count = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
echo 'publish ok: ' . $count . 'post, release=' . ($result['release'] ?? '-') . "\n";
