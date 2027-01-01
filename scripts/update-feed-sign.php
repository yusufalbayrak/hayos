<?php
// HayOS guncelleme feed imzalama araci.
//   php scripts/update-feed-sign.php --gen
//       -> {public_key, secret_key} base64 (secret_key'i gizli tutun!)
//   php scripts/update-feed-sign.php --key=SECRET_B64 --in=feed.json --out=feed.signed.json
//       -> feed'deki her release'i dogrular ve Ed25519 imzasi ekler
declare(strict_types=1);

require dirname(__DIR__) . '/app/autoload.php';

use MiniCms\Services\UpdateService;

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $a, $m)) $args[$m[1]] = $m[2] ?? true;
}

if (isset($args['gen'])) {
    if (!function_exists('sodium_crypto_sign_keypair')) { fwrite(STDERR, "sodium uzantisi gerekli\n"); exit(1); }
    $kp = sodium_crypto_sign_keypair();
    echo json_encode([
        'public_key' => base64_encode(sodium_crypto_sign_publickey($kp)),
        'secret_key' => base64_encode(sodium_crypto_sign_secretkey($kp)),
    ], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

$key = isset($args['key']) && is_string($args['key']) ? trim($args['key']) : '';
$in = isset($args['in']) && is_string($args['in']) ? $args['in'] : '';
$out = isset($args['out']) && is_string($args['out']) ? $args['out'] : $in;
if ($key === '' || $in === '') {
    fwrite(STDERR, "Kullanim: --gen | --key=SECRET --in=feed.json [--out=feed.signed.json]\n");
    exit(1);
}
if (!is_file($in)) { fwrite(STDERR, "Feed bulunamadi: $in\n"); exit(1); }
$feed = json_decode((string)file_get_contents($in), true);
if (!is_array($feed) || !isset($feed['releases']) || !is_array($feed['releases'])) {
    fwrite(STDERR, "Feed gecersiz: releases dizisi gerekli\n");
    exit(1);
}
$feed['schema_version'] = (int)($feed['schema_version'] ?? 1);
$n = 0;
foreach ($feed['releases'] as $i => $r) {
    if (!is_array($r)) { fwrite(STDERR, "releases[$i] nesne olmali\n"); exit(1); }
    $err = UpdateService::validateRelease($r);
    if ($err !== null) { fwrite(STDERR, "releases[$i] gecersiz: $err\n"); exit(1); }
    $feed['releases'][$i]['signature'] = UpdateService::signRelease($r, $key);
    $n++;
}
$json = json_encode($feed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if (file_put_contents($out, $json . "\n") === false) { fwrite(STDERR, "Yazilamadi: $out\n"); exit(1); }
echo "imzalandi: $n release -> $out\n";
