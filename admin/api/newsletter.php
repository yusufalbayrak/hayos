<?php
// Bülten: yerel izin kaydı + sağlayıcı entegrasyonu (mailchimp/brevo/custom).
// Seçenekler: GET ?action=options. Kayıt: POST action=subscribe (herkese açık, hızlı).
// Onay/çıkış: GET ?action=confirm|unsubscribe&token=...
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

use MiniCms\Security\RateLimit;
use MiniCms\Services\NewsletterService;
use MiniCms\Support\Validator;

$action = (string)($_GET['action'] ?? 'subscribe');
$svc = new NewsletterService($pdo);
if ($action === 'options') {
    requireRole('admin');
    $rows = $pdo->query("SELECT k, v FROM settings WHERE k IN ('newsletter_provider','newsletter_webhook')")->fetchAll();
    $o = [];
    foreach ($rows as $r) $o[$r['k']] = $r['v'];
    out(['ok' => true, 'options' => $o]);
}
if ($action === 'save-options') {
    requireRole('admin');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    $b = body();
    $prov = trim((string)($b['newsletter_provider'] ?? ''));
    if ($prov !== '' && !in_array($prov, ['mailchimp', 'brevo', 'custom'], true)) fail('provider', 422);
    $hook = trim((string)($b['newsletter_webhook'] ?? ''));
    if ($hook !== '' && (!preg_match('#^https://#i', $hook) || !filter_var($hook, FILTER_VALIDATE_URL))) fail('url', 422);
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $stmt->execute(['newsletter_provider', mb_substr($prov, 0, 32)]);
    $stmt->execute(['newsletter_webhook', mb_substr($hook, 0, 255)]);
    audit('newsletter_options');
    out(['ok' => true]);
}
if ($action === 'subscribe') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
    // Bulten kapaliysa (ayar) kayit kabul edilmez.
    if (function_exists('feature_enabled') && !feature_enabled($pdo, 'feature_newsletter', true)) fail('disabled', 403, ['message' => 'Newsletter signup is closed.']);
    RateLimit::check($pdo, 'newsletter', 10, 3600, RateLimit::trustedProxies());
    $b = body();
    if (trim((string)($b['website'] ?? '')) !== '') fail('spam', 422);
    try {
        $state = $svc->subscribe(trim((string)($b['email'] ?? '')), 'site');
    } catch (RuntimeException $e) {
        fail($e->getMessage() === 'email' ? 'email' : 'store', $e->getMessage() === 'email' ? 422 : 500);
    }
    // Onay gonderilmeden "Kaydoldun" denmez; dogru durum her zaman doner.
    out(['ok' => true, 'state' => $state, 'message' => 'Confirmation e-mail sent. Please verify your e-mail.'], 201);
}
if ($action === 'confirm' || $action === 'unsubscribe') {
    $token = (string)($_GET['token'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) fail('token', 422);
    $ok = $action === 'confirm' ? $svc->confirm($token) : $svc->unsubscribe($token);
    if (!$ok) fail('token', 404);
    out(['ok' => true, 'state' => $action]);
}
fail('action', 400);
