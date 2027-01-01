<?php
/**
 * GeoProbe — GEO otomatik ölçümü.
 *
 * Entegrasyon kasasındaki `ai_visibility` kimlik bilgileriyle (OpenAI uyumlu
 * /chat/completions uç noktası) aktif soru setini tek tek sorar; cevapta marka
 * adı ya da site alan adı geçiyorsa "mentioned", cevapta siteye ait bir URL
 * varsa "source_url" olarak dönem kaydına yazar (GeoStore::saveRun).
 *
 * Elle veri girmeye gerek kalmadan motor bazlı görünürlük skoru oluşur;
 * aynı soru+dönem+motor için tekrar çalıştırmak kaydı günceller (upsert).
 */
declare(strict_types=1);

final class GeoProbe
{
    public const TIMEOUT = 30;
    public const MAX_PER_RUN = 12;
    public const PROVIDER = 'ai_visibility';

    /**
     * Vault'taki AI görünürlük kimlik bilgileri; eksikse null.
     * @return array{base_url:string,api_key:string,model:string,engine:string}|null
     */
    public static function credentials(PDO $pdo, string $storageDir): ?array
    {
        try {
            require_once __DIR__ . '/IntegrationVault.php';
            require_once __DIR__ . '/GeoStore.php';
            $vault = new IntegrationVault($pdo, $storageDir);
            $c = $vault->getCredentials(self::PROVIDER);
        } catch (Throwable $e) {
            return null;
        }
        $base = rtrim(trim((string)($c['base_url'] ?? '')), '/');
        $key = trim((string)($c['api_key'] ?? ''));
        $model = trim((string)($c['model'] ?? ''));
        if ($base === '' || $key === '' || $model === '') return null;
        if (!preg_match('#^https://#i', $base)) return null;
        $engine = (string)($c['engine'] ?? 'other');
        if (!isset(GeoStore::ENGINES[$engine])) $engine = 'other';
        return ['base_url' => $base, 'api_key' => $key, 'model' => $model, 'engine' => $engine];
    }

    /**
     * Aktif sorular için ölçüm çalıştırır. Dönem varsayılan: bu ay.
     * Kaynak: geo_providers tablosundaki aktif profiller (her motora bir uc);
     * hiç profil yoksa eski tek-kayıt IntegrationVault 'ai_visibility' kullanılır.
     * Soru bütçesi (limit) profillere bölünür; her profil kendi kayıtlarına yazar.
     * @return array{ok:bool,error?:string,configured:bool,period:string,engine?:string,providers?:int,per_provider?:list<array<string,mixed>>,asked:int,mentioned:int,errors:int}
     */
    public static function runDue(PDO $pdo, string $storageDir, string $brand, string $siteHost = '', ?string $period = null, int $limit = self::MAX_PER_RUN): array
    {
        require_once __DIR__ . '/GeoStore.php';
        require_once __DIR__ . '/GeoProviders.php';
        GeoStore::ensure($pdo);
        $period = ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period)) ? $period : date('Y-m');
        $base = ['ok' => false, 'configured' => false, 'period' => $period, 'asked' => 0, 'mentioned' => 0, 'errors' => 0];
        $brand = trim($brand);
        if ($brand === '') return $base + ['error' => 'brand_missing'];

        // Aktif profiller; yoksa eski tek-kayit vault ayari (geriye uyum).
        $profiles = GeoProviders::active($pdo, $storageDir);
        if ($profiles === []) {
            $legacy = self::credentials($pdo, $storageDir);
            if ($legacy !== null) {
                $profiles = [[
                    'id' => 0,
                    'name' => 'Default',
                    'engine' => $legacy['engine'],
                    'base_url' => $legacy['base_url'],
                    'model' => $legacy['model'],
                    'api_key' => $legacy['api_key'],
                ]];
            }
        }
        if ($profiles === []) return $base + ['error' => 'not_configured'];

        // Kesif sorulari (marka adi icermez) otomatik eklenir; sektör ayari
        // doldurulmadiysa bu sorular uretilmez (bos soru sorulmaz).
        GeoStore::ensureOpenPrompts($pdo);
        $sector = '';
        try {
            $sector = trim((string)$pdo->query("SELECT v FROM settings WHERE k = 'geo_sector' LIMIT 1")->fetchColumn());
        } catch (Throwable $e) {
        }
        $prompts = array_values(array_filter(GeoStore::listPrompts($pdo), static fn(array $p): bool => !empty($p['active'])));
        if ($prompts === []) return $base + ['error' => 'no_prompts'];
        // Once kesif sorulari (gercek gorunurluk sinyali), sonra marka gecen
        // sorular haftalik donusumle: butce hep ayni ilk sorulara gitmez.
        $openList = [];
        $brandedList = [];
        foreach ($prompts as $pr) {
            if (str_contains((string)($pr['prompt'] ?? ''), '{marka}')) $brandedList[] = $pr;
            else $openList[] = $pr;
        }
        if ($brandedList !== []) {
            $off = ((int)date('W')) % count($brandedList);
            if ($off > 0) $brandedList = array_merge(array_slice($brandedList, $off), array_slice($brandedList, 0, $off));
        }
        $prompts = array_merge($openList, $brandedList);

        $limit = max(1, $limit);
        $perBudget = max(1, (int)floor($limit / count($profiles)));
        $asked = 0;
        $mentioned = 0;
        $errors = 0;
        $perProfile = [];
        foreach ($profiles as $pf) {
            if ($asked >= $limit) break;
            $pAsked = 0;
            $pMentioned = 0;
            $pErrors = 0;
            $pErrCodes = [];
            foreach ($prompts as $pr) {
                if ($asked >= $limit || $pAsked >= $perBudget) break;
                $question = GeoStore::renderText((string)($pr['prompt'] ?? ''), $brand, $sector);
                if ($question === '') continue;
                $err = null;
                $answer = self::ask($pf, $question, $err);
                if ($answer === null) {
                    $errors++;
                    $pErrors++;
                    $msg = trim((string)($err ?? ''));
                    if ($msg === '') $msg = 'bilinmiyor';
                    $pErrCodes[$msg] = ($pErrCodes[$msg] ?? 0) + 1;
                    continue;
                }
                $asked++;
                $pAsked++;
                $hit = self::mentioned($answer, $brand, $siteHost);
                $source = self::findSource($answer, $siteHost);
                GeoStore::saveRun($pdo, (int)$pr['id'], $period, $pf['engine'], $hit, $source, 'auto measurement' . ($pf['name'] !== '' ? ' (' . $pf['name'] . ')' : ''));
                if ($hit) {
                    $mentioned++;
                    $pMentioned++;
                }
            }
            if (($pf['id'] ?? 0) > 0) {
                $errTxt = '';
                if ($pErrors > 0) {
                    arsort($pErrCodes);
                    $top = (string)array_key_first($pErrCodes);
                    $errTxt = ', ' . $pErrors . ' hata' . ($top !== '' ? ' (' . $top . ')' : '');
                }
                GeoProviders::markRun($pdo, (int)$pf['id'], $pAsked . ' soru, ' . $pMentioned . ' marka' . $errTxt);
            }
            $perProfile[] = [
                'id' => (int)($pf['id'] ?? 0),
                'name' => (string)$pf['name'],
                'engine' => (string)$pf['engine'],
                'asked' => $pAsked,
                'mentioned' => $pMentioned,
                'errors' => $pErrors,
            ];
        }
        return [
            'ok' => true,
            'configured' => true,
            'period' => $period,
            'engine' => (string)$profiles[0]['engine'],
            'providers' => count($profiles),
            'per_provider' => $perProfile,
            'asked' => $asked,
            'mentioned' => $mentioned,
            'errors' => $errors,
        ];
    }

    /**
     * Tek profili tek soruyla dener; olcum kaydı yazmaz (panel test dugmesi).
     * @return array{ok:bool,answer?:string,model?:string,ms?:int,error?:string}
     */
    public static function test(PDO $pdo, string $storageDir, int $providerId): array
    {
        require_once __DIR__ . '/GeoProviders.php';
        $pf = GeoProviders::find($pdo, $storageDir, $providerId);
        if ($pf === null) return ['ok' => false, 'error' => 'profile not found'];
        $t0 = microtime(true);
        $err = null;
        $answer = self::ask($pf, 'Introduce yourself briefly (one sentence).', $err);
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if ($answer === null) return ['ok' => false, 'error' => (string)($err ?? 'no response received'), 'ms' => $ms];
        return ['ok' => true, 'answer' => mb_substr(trim($answer), 0, 200), 'model' => $pf['model'], 'ms' => $ms];
    }

    /** Cevapta marka adı ya da site alan adı geçiyor mu? */
    public static function mentioned(string $answer, string $brand, string $siteHost = ''): bool
    {
        $a = mb_strtolower($answer, 'UTF-8');
        if ($brand !== '' && mb_stripos($a, mb_strtolower($brand, 'UTF-8')) !== false) return true;
        $host = strtolower(trim($siteHost));
        $host = (string)preg_replace('#^www\.#', '', $host);
        return $host !== '' && str_contains($a, $host);
    }

    /** Cevapta site alan adına işaret eden ilk URL (kaynak alıntısı); yoksa ''. */
    public static function findSource(string $answer, string $siteHost): string
    {
        $host = strtolower(trim($siteHost));
        $host = (string)preg_replace('#^www\.#', '', $host);
        if ($host === '') return '';
        if (preg_match_all('#https?://[^\s)\]"\'<>]+#i', $answer, $m)) {
            foreach ($m[0] as $url) {
                $h = strtolower((string)parse_url($url, PHP_URL_HOST));
                $h = (string)preg_replace('#^www\.#', '', $h);
                if ($h === $host) return mb_substr($url, 0, 500);
            }
        }
        return '';
    }

    /** Gecici hata mi? (baglanti, bos yanit, 408/425/429/5xx tekrar denenir) */
    public static function isRetryableError(string $err): bool
    {
        if ($err === 'could not connect' || $err === 'empty response') return true;
        if (preg_match('/HTTP\s+(\d{3})/', $err, $m)) {
            return in_array((int)$m[1], [408, 425, 429, 500, 502, 503, 504], true);
        }
        return false;
    }

    /**
     * OpenAI uyumlu /chat/completions çağrısı; geçici hatalarda kısa bekleyip
     * en fazla 3 kez dener (baglanti hatasinda 2). Hata olursa null.
     * @param array{base_url:string,api_key:string,model:string,engine:string} $creds
     */
    private static function ask(array $creds, string $prompt, ?string &$err = null): ?string
    {
        if (!function_exists('curl_init')) {
            $err = 'curl missing';
            return null;
        }
        $payload = json_encode([
            'model' => $creds['model'],
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'temperature' => 0.2,
            // Dusunen (reasoning) modeller token butcesini once reasoning_content'e
            // harcar; 500'de gorsel yanit bos kalabiliyordu. 1500 hem normal hem
            // reasoning modellerde tam yanit icin yeterli (maliyet sadece uretilen
            // token kadardir, ust sinir ucretlendirilmez).
            'max_tokens' => 1500,
        ], JSON_UNESCAPED_UNICODE);
        $maxAttempts = 3;
        $lastErr = 'no response received';
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $err = null;
            $ch = curl_init($creds['base_url'] . '/chat/completions');
            if ($ch === false) {
                $err = 'could not connect';
            } else {
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $payload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => self::TIMEOUT,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $creds['api_key']],
                ]);
                $body = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if (!is_string($body) || $code < 200 || $code >= 300) {
                    if ($code === 0) {
                        $err = 'could not connect';
                    } elseif ($code === 401 || $code === 403) {
                        $err = 'key rejected (HTTP ' . $code . ')';
                    } else {
                        $err = 'HTTP ' . $code;
                    }
                    error_log('geo probe http: ' . $code);
                } else {
                    $dec = json_decode($body, true);
                    $text = $dec['choices'][0]['message']['content'] ?? null;
                    if (is_string($text) && trim($text) !== '') return $text;
                    $err = 'empty response';
                }
            }
            $lastErr = (string)($err ?? 'no response received');
            if (!self::isRetryableError($lastErr)) break;
            if ($lastErr === 'could not connect' && $attempt >= 2) break;
            if ($attempt >= $maxAttempts) break;
            $delayMs = $lastErr === 'could not connect' ? 250 : (600 * $attempt);
            usleep($delayMs * 1000);
        }
        $err = $lastErr;
        return null;
    }
}
