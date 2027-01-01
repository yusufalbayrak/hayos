<?php
// AI yonlendirme trafigi ozeti (ChatGPT, Perplexity, Gemini, Copilot, Claude...).
// GET ?days=30 -> toplam ziyaret, AI ziyaretleri, kaynak dagilimi, en cok inilen
// sayfalar, gunluk seri ve son yonlendirmeler. Kimliksiz veri; yalnizca host.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/AiReferral.php';

header('Content-Type: application/json; charset=utf-8');
global $pdo;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') fail('method', 405);

$days = (int)($_GET['days'] ?? 30);
$days = max(1, min(365, $days));
AiReferral::ensure($pdo);
out(['ok' => true, 'summary' => AiReferral::summary($pdo, $days), 'sources' => AiReferral::SOURCES]);
