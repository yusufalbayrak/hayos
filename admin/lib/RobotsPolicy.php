<?php
/**
 * RobotsPolicy - robots.txt AI tarayici politikasi (Faz 3, GEO altyapisi).
 *
 * Bilinen AI tarayicilari robots.txt'te ACIKCA yazilir: engellenmeyenler
 * `Allow: /`, engellenenler `Disallow: /` grubunda listelenir (izin varsayilan
 * olsa da gorunur olmasi denetlenebilirlik saglar). Ayar tek bir CSV anahtar
 * (`seo_ai_disallow`) olarak settings tablosunda saklanir; panelde bot basina
 * anahtar (Switch) ile degistirilir.
 */
declare(strict_types=1);

final class RobotsPolicy
{
    /** Panel anahtari => robots.txt User-agent adi (sira burada belirlenir). */
    public const BOTS = [
        'gptbot' => 'GPTBot',
        'oaisearchbot' => 'OAI-SearchBot',
        'chatgptuser' => 'ChatGPT-User',
        'claudebot' => 'ClaudeBot',
        'perplexitybot' => 'PerplexityBot',
        'googleextended' => 'Google-Extended',
        'ccbot' => 'CCBot',
        'bytespider' => 'Bytespider',
    ];

    /**
     * CSV'yi gecerli bot anahtarlarina indirger (bilinmeyenler atilir,
     * BOTS sirasina gore tekilleştirilir).
     * @return list<string>
     */
    public static function parseDisallow(string $csv): array
    {
        $given = [];
        foreach (explode(',', $csv) as $tok) {
            $tok = strtolower(trim($tok));
            if ($tok !== '') $given[$tok] = true;
        }
        $out = [];
        foreach (array_keys(self::BOTS) as $key) {
            if (isset($given[$key])) $out[] = $key;
        }
        return $out;
    }

    /** @param list<string> $keys */
    public static function toCsv(array $keys): string
    {
        $valid = [];
        foreach (self::parseDisallow(implode(',', $keys)) as $k) $valid[] = $k;
        return implode(',', $valid);
    }

    /** Girdi yalniz gecerli bot anahtarlarindan mi olusuyor? (bos gecerli) */
    public static function isValidDisallow(string $csv): bool
    {
        foreach (explode(',', $csv) as $tok) {
            $tok = strtolower(trim($tok));
            if ($tok === '') continue;
            if (!isset(self::BOTS[$tok])) return false;
        }
        return true;
    }

    /**
     * robots.txt metnini uretir.
     * @param string $disallowCsv engellenecek bot anahtarlari CSV'si
     * @param bool $closed site geneli arama kapali (seo_robots=0) -> tumu engelli
     */
    public static function render(string $domain, string $disallowCsv = '', bool $closed = false): string
    {
        if ($closed) {
            return "User-agent: *\nDisallow: /\n";
        }
        $domain = rtrim(trim($domain), '/');
        $disallow = self::parseDisallow($disallowCsv);

        $allowed = [];
        $blocked = [];
        foreach (self::BOTS as $key => $agent) {
            if (in_array($key, $disallow, true)) {
                $blocked[] = $agent;
            } else {
                $allowed[] = $agent;
            }
        }

        $lines = ['User-agent: *', 'Allow: /', ''];
        if ($allowed !== []) {
            $lines[] = '# AI tarayicilari: izinli';
            foreach ($allowed as $agent) $lines[] = 'User-agent: ' . $agent;
            $lines[] = 'Allow: /';
            $lines[] = '';
        }
        if ($blocked !== []) {
            $lines[] = '# AI tarayicilari: engelli';
            foreach ($blocked as $agent) $lines[] = 'User-agent: ' . $agent;
            $lines[] = 'Disallow: /';
            $lines[] = '';
        }
        if ($domain !== '') $lines[] = 'Sitemap: ' . $domain . '/sitemap.xml';
        return implode("\n", $lines) . "\n";
    }
}
