<?php
// Yayın öncesi önizleme: kaydedilmemiş içeriği geçici HTML olarak üretir (oturum bazlı, 15 dk).
// POST {title, body, ...} -> {preview: "preview-abc123.html"}. GET ?p=preview-xxx gösterir.
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
requireAuth();

use MiniCms\Config\Settings;
use MiniCms\Security\RateLimit;

require_once __DIR__ . '/../lib/ThemeEditor.php';

// TTL 15dk her ikisinde (themes_live_frame.php ile esit; bootstrap.php'ye
// global sabit konmaz, degerler yorumla esit tutulur).
$root = dirname(__DIR__, 2);
$dir = $root . '/storage/cache/previews';
if (!is_dir($dir)) mkdir($dir, 0755, true);
// Suresi gecmis onizlemeleri temizle (TTL 15dk + tampon).
foreach (glob($dir . '/*.json') ?: [] as $file) {
    if (is_file($file) && filemtime($file) < time() - 15 * 60) @unlink($file);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Davranis: onizleme uretimi hiz sinirlidir (kotuye kullanim onlenir).
    RateLimit::check($pdo, 'preview', 60, 3600, RateLimit::trustedProxies());
    $b = body();
    $token = bin2hex(random_bytes(12));
    // Kapak: yalnizca guvenli yerel yollar (ortak ThemeEditor::safeAssetPath).
    $cover = ThemeEditor::safeAssetPath(trim((string)($b['cover_image'] ?? '')));
    // Tur: post (varsayilan) | page. Sayfa onizlemede sablon da tasinir.
    $kind = strtolower(trim((string)($b['kind'] ?? 'post')));
    if (!in_array($kind, ['post', 'page'], true)) $kind = 'post';
    $templateRaw = strtolower(trim((string)($b['template'] ?? '')));
    $template = $templateRaw === 'document' ? 'document' : 'standard';
    $data = [
        'kind' => $kind,
        'template' => $template,
        'slug' => mb_substr(trim((string)($b['slug'] ?? '')), 0, 64),
        'title' => mb_substr(trim((string)($b['title'] ?? 'Taslak önizleme')), 0, 200),
        'descr' => mb_substr(trim((string)($b['descr'] ?? '')), 0, 200),
        'ozet' => trim((string)($b['ozet'] ?? '')),
        'body' => clean_body((string)($b['body'] ?? '')),
        'faq' => $b['faq'] ?? [],
        'category' => mb_substr(trim((string)($b['category'] ?? '')), 0, 64),
        'cover_alt' => mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200),
        'cover_image' => $cover,
    ];
    file_put_contents($dir . '/' . $token . '.json', json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    out(['ok' => true, 'preview' => 'preview-' . $token . '.html'], 201);
}
fail('method', 405);
