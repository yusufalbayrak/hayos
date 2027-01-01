<?php
// HayOS magaza lisans anahtari araci.
//   php scripts/store-license-sign.php --gen
//       -> {public_key, secret_key} (secret_key gizli tutulur)
//   php scripts/store-license-sign.php --key=SECRET --slug=eklenti --plan=pro \
//       --expires=2027-12-31 [--domain=ornek.com | '*']
//       -> HAYOS-LIC-v1.<payload>.<imza>
declare(strict_types=1);

require dirname(__DIR__) . '/admin/lib/LicenseManager.php';

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $a, $m)) $args[$m[1]] = $m[2] ?? true;
}
if (isset($args['gen'])) {
    if (!function_exists('sodium_crypto_sign_keypair')) { fwrite(STDERR, "sodium gerekli\n"); exit(1); }
    $kp = sodium_crypto_sign_keypair();
    echo json_encode([
        'public_key' => base64_encode(sodium_crypto_sign_publickey($kp)),
        'secret_key' => base64_encode(sodium_crypto_sign_secretkey($kp)),
    ], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}
$key = isset($args['key']) && is_string($args['key']) ? trim($args['key']) : '';
$slug = isset($args['slug']) && is_string($args['slug']) ? trim($args['slug']) : '';
$plan = isset($args['plan']) && is_string($args['plan']) ? trim($args['plan']) : 'standard';
$expires = isset($args['expires']) && is_string($args['expires']) ? trim($args['expires']) : '';
$domain = isset($args['domain']) && is_string($args['domain']) ? trim($args['domain']) : '*';
if ($key === '' || $slug === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires)) {
    fwrite(STDERR, "Kullanim: --gen | --key=SECRET --slug=eklenti --plan=pro --expires=YYYY-MM-DD [--domain=ornek.com|*]\n");
    exit(1);
}
echo LicenseManager::makeToken(['slug' => $slug, 'plan' => $plan, 'expires_at' => $expires, 'domain' => strtolower($domain)], $key) . "\n";
