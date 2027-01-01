<?php
// Test e-postasi: ayarlardaki SMTP/Mailer yapilandirmasi ile gonderim dener (admin only).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
requireRole('admin');
\MiniCms\Security\RateLimit::check($pdo, 'mail_test', 10, 60);
$b = body();
$to = trim((string)($b['to'] ?? ''));
if (!\MiniCms\Support\Validator::email($to)) fail('email', 422);
$subject = trim((string)($b['subject'] ?? ''));
if ($subject === '') $subject = 'HayOS test e-mail';
if (mb_strlen($subject) > 200) fail('too_long', 422, ['field' => 'subject']);
try {
    \MiniCms\Services\Mailer::send($pdo, $to, $subject, "Test e-mail sent from the HayOS panel.

Your e-mail settings work over SMTP.");
} catch (\InvalidArgumentException $e) {
    fail('email', 422);
} catch (\Throwable $e) {
    error_log('mail_test send FAILED to=' . substr($to, 0, 3) . '***');
    fail('send', 422);
}
audit('mail_test', $to);
out(['ok' => true]);