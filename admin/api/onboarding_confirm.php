<?php
/**
 * POST /admin/api/onboarding_confirm.php
 * Mevcut aktif temayla devam etmeyi onaylar; yalnizca tema adimini isaretler.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireRole('admin');
global $pdo;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$step = (string)(body()['step'] ?? '');
if ($step !== 'theme') fail('invalid_step', 422);

$active = $pdo->query("SELECT 1 FROM themes WHERE status = 'active' LIMIT 1")->fetchColumn();
if (!$active) fail('no_active_theme', 409);

require_once __DIR__ . '/../lib/Onboarding.php';
\Onboarding::mark($pdo, 'theme');
audit('onboarding.theme_confirm');
out(['ok' => true]);
