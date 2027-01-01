<?php
// AI tema uretim promptlari: panelden duzenlenebilir. Varsayilanlar istemci
// tarafindaki sabitlerdir; bu kapasite yalniz "ozerlestirme" (override) degerleri
// settings'te saklar. Bos deger override'i temizler (varsayilana donulur).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');

use MiniCms\Security\RateLimit;

RateLimit::check($pdo, 'prompts', 30, 60);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $get = static function (string $key) use ($pdo): ?string {
        $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return is_string($v) && $v !== '' ? $v : null;
    };
    out(['ok' => true, 'prompts' => [
        'roadmap' => $get('prompt_roadmap'),
        'migration' => $get('prompt_migration'),
    ]]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);

$body = body();
$persist = [];
foreach (['roadmap' => 'prompt_roadmap', 'migration' => 'prompt_migration'] as $field => $key) {
    if (!array_key_exists($field, $body)) continue;
    $value = trim((string)$body[$field]);
    if (preg_match('/[\x00-\x08\x0A\x0B\x0C\x0D\x0E-\x1F\x7F]/', $value)) fail('invalid_value', 422, ['field' => $field]);
    if (mb_strlen($value) > 20000) fail('too_long', 422, ['field' => $field]);
    $persist[] = [$key, $value];
}

try {
    $del = $pdo->prepare('DELETE FROM settings WHERE k = ?');
    $set = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($persist as [$key, $value]) {
        if ($value === '') {
            $del->execute([$key]);
        } else {
            $set->execute([$key, $value]);
        }
    }
} catch (Throwable $e) {
    error_log('prompts_save: ' . $e->getMessage());
    fail('store', 500);
}
audit('prompts_save');
out(['ok' => true]);