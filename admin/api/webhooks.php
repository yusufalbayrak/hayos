<?php
// Giden webhooklar: liste / kaydet / sil / test (admin only). Gizli anahtar TEK sefer doner.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');

use MiniCms\Security\RateLimit;
use MiniCms\Services\NewsletterService;
use MiniCms\Services\WebhookService;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $rows = $pdo->query('SELECT id, event, url, active, created_at FROM webhooks ORDER BY id DESC LIMIT 100')->fetchAll();
    out(['ok' => true, 'webhooks' => $rows, 'events' => WebhookService::EVENTS]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'webhooks:write', 20, 600);
$b = body();
$action = (string)($b['action'] ?? '');
if ($action === 'save') {
    $id = (int)($b['id'] ?? 0);
    $event = (string)($b['event'] ?? '');
    $url = trim((string)($b['url'] ?? ''));
    $active = !empty($b['active']) ? 1 : 0;
    if (!in_array($event, WebhookService::EVENTS, true)) fail('event', 422);
    if (!str_starts_with(strtolower($url), 'https://') || mb_strlen($url) > 500 || NewsletterService::isBlockedWebhookUrl($url)) {
        fail('url', 422);
    }
    if ($id > 0) {
        $pdo->prepare('UPDATE webhooks SET event = ?, url = ?, active = ? WHERE id = ?')->execute([$event, $url, $active, $id]);
        audit('webhook_update', $event);
        out(['ok' => true, 'updated' => true]);
    }
    $secret = bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO webhooks (event, url, secret, active) VALUES (?, ?, ?, ?)')->execute([$event, $url, $secret, $active]);
    audit('webhook_create', $event);
    out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'secret' => $secret], 201);
}
if ($action === 'delete') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $pdo->prepare('DELETE FROM webhooks WHERE id = ?')->execute([$id]);
    audit('webhook_delete', 'id=' . $id);
    out(['ok' => true]);
}
if ($action === 'test') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('required', 422);
    $st = $pdo->prepare('SELECT event, url, secret FROM webhooks WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $h = $st->fetch();
    if (!$h) fail('notfound', 404);
    $n = WebhookService::dispatch($pdo, (string)$h['event'], ['ping' => true, 'webhook_id' => $id]);
    out(['ok' => true, 'delivered' => $n]);
}
fail('action', 400);
