<?php
// Edge onbellek temizligi: entegrasyon kasasindaki Cloudflare bilgileriyle
// zone purge (purge_everything). Yayin sonrasi otomatik ve panelden elle.
declare(strict_types=1);

require_once __DIR__ . '/IntegrationVault.php';
require_once __DIR__ . '/GscClient.php';

final class CachePurge
{
    /** @return array{configured:bool,zone_id:string} */
    public static function status(PDO $pdo, string $storageDir): array
    {
        $vault = new IntegrationVault($pdo, $storageDir);
        $c = $vault->getCredentials('cloudflare');
        $token = trim((string)($c['api_token'] ?? ''));
        $zone = trim((string)($c['zone_id'] ?? ''));
        return ['configured' => strlen($token) >= 20 && (bool)preg_match('/^[a-f0-9]{32}$/i', $zone), 'zone_id' => $zone];
    }

    /**
     * Cloudflare cache purge (purge_everything). Tanimli degilse skipped=true.
     * @return array<string,mixed>
     */
    public static function purge(PDO $pdo, string $storageDir, ?callable $http = null): array
    {
        $vault = new IntegrationVault($pdo, $storageDir);
        $c = $vault->getCredentials('cloudflare');
        $token = trim((string)($c['api_token'] ?? ''));
        $zone = trim((string)($c['zone_id'] ?? ''));
        if ($token === '' || $zone === '') {
            return ['ok' => false, 'skipped' => true, 'error' => 'not_configured', 'message' => 'Cloudflare entegrasyonu tanımlı değil.'];
        }
        if (!preg_match('/^[a-f0-9]{32}$/i', $zone) || strlen($token) < 20) {
            return ['ok' => false, 'skipped' => false, 'error' => 'bad_credentials', 'message' => 'Cloudflare token/zone bilgileri geçersiz.'];
        }
        $http = $http ?? [GscClient::class, 'http'];
        $url = 'https://api.cloudflare.com/client/v4/zones/' . rawurlencode($zone) . '/purge_cache';
        $res = $http('POST', $url, ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], json_encode(['purge_everything' => true]));
        $status = (int)($res['status'] ?? 0);
        $json = json_decode((string)($res['body'] ?? ''), true);
        $ok = $status === 200 && is_array($json) && !empty($json['success']);
        $out = [
            'ok' => $ok,
            'skipped' => false,
            'http' => $status,
            'error' => $ok ? '' : ('http_' . $status),
            'message' => $ok ? 'Cloudflare önbelleği temizlendi.' : ('Cloudflare purge başarısız (HTTP ' . $status . ').'),
            'at' => date('c'),
        ];
        $dir = rtrim($storageDir, '/') . '/cache';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/purge-latest.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function last(string $storageDir): ?array
    {
        $f = rtrim($storageDir, '/') . '/cache/purge-latest.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)@file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }
}
