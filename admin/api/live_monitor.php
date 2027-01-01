<?php
/**
 * GET  /admin/api/live_monitor.php        son canli tarama raporu + domain
 * POST /admin/api/live_monitor.php        canli siteyi tara (sitemap + HTTP)
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/LiveMonitor.php';

requireRole('admin');
global $pdo, $config;
$root = (string)($config['paths']['root'] ?? dirname(__DIR__, 2));

$domain = '';
try {
    $domain = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn());
} catch (Throwable $e) {
    $domain = '';
}
$base = LiveMonitor::normalizeBaseUrl($domain) ?? $domain;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    out(['ok' => true, 'domain' => $base, 'latest' => LiveMonitor::latest($root)]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
\MiniCms\Security\RateLimit::check($pdo, 'live_monitor', 10, 60);
$input = body();
$target = trim((string)($input['url'] ?? ''));
if ($target === '') $target = $base;
$normalized = LiveMonitor::normalizeBaseUrl($target);
if ($normalized === null) fail('invalid_url', 422);
$maxUrls = max(1, min(50, (int)($input['max_urls'] ?? 20)));
$report = LiveMonitor::run($normalized, $maxUrls);
LiveMonitor::save($report, $root);
audit('live_monitor', $normalized . ' ok=' . (!empty($report['ok']) ? '1' : '0') . ' broken=' . (int)($report['broken_count'] ?? 0));
out(['ok' => true, 'report' => $report]);
