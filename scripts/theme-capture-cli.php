<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/autoload.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("cli only\n"); }

$opts = getopt('', ['url:', 'slug:', 'out:', 'json']);
$url = trim((string)($opts['url'] ?? ''));
$slug = trim((string)($opts['slug'] ?? 'captured'));
$out = trim((string)($opts['out'] ?? ''));
$asJson = array_key_exists('json', $opts);
if ($url === '' || $out === '') {
    fwrite(STDERR, "Kullanim: php scripts/theme-capture-cli.php --url=https://ornek.com --slug=ornek --out=/tema/dizini [--json]\n");
    exit(2);
}

try {
    $service = new \MiniCms\Services\ThemeCapture();
    $res = $service->capture($url, $slug, $out);
} catch (Throwable $e) {
    if ($asJson) echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE), "\n";
    else fwrite(STDERR, 'tema yakalama hatasi: ' . $e->getMessage() . "\n");
    exit(1);
}
if ($asJson) echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
else echo "tema yakalandi: {$res['theme_dir']} (css {$res['css_bytes']} B, {$res['assets']} varlik)\n";
