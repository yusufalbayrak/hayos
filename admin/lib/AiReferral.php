<?php
// AI yonlendirme takibi: ziyaretcinin hangi AI aramasindan (ChatGPT, Perplexity,
// Gemini, Copilot, Claude...) geldigini referrer/utm bilgisinden siniflandirir
// ve raporlar. Kimliksizdir; yalnizca host adi saklanir.
declare(strict_types=1);

final class AiReferral
{
    /** Kaynak anahtari => panel etiketi */
    public const SOURCES = [
        'chatgpt' => 'ChatGPT',
        'perplexity' => 'Perplexity',
        'gemini' => 'Gemini',
        'copilot' => 'Copilot',
        'claude' => 'Claude',
        'grok' => 'Grok',
        'meta_ai' => 'Meta AI',
        'deepseek' => 'DeepSeek',
        'you' => 'You.com',
        'phind' => 'Phind',
        'poe' => 'Poe',
    ];

    /** Referrer host eslesmesi (suffix karsilastirmasi) => kaynak */
    public const HOSTS = [
        'chatgpt.com' => 'chatgpt',
        'chat.openai.com' => 'chatgpt',
        'perplexity.ai' => 'perplexity',
        'gemini.google.com' => 'gemini',
        'bard.google.com' => 'gemini',
        'copilot.microsoft.com' => 'copilot',
        'copilot.cloud.microsoft' => 'copilot',
        'claude.ai' => 'claude',
        'grok.com' => 'grok',
        'x.ai' => 'grok',
        'meta.ai' => 'meta_ai',
        'chat.deepseek.com' => 'deepseek',
        'you.com' => 'you',
        'phind.com' => 'phind',
        'poe.com' => 'poe',
    ];

    /** utm_source / utm_medium'da gecen anahtar kelimeler => kaynak */
    public const UTM_MAP = [
        'chatgpt' => 'chatgpt', 'openai' => 'chatgpt',
        'perplexity' => 'perplexity',
        'gemini' => 'gemini', 'bard' => 'gemini',
        'copilot' => 'copilot', 'bingchat' => 'copilot',
        'claude' => 'claude', 'anthropic' => 'claude',
        'grok' => 'grok',
        'metaai' => 'meta_ai', 'meta-ai' => 'meta_ai',
        'deepseek' => 'deepseek',
        'phind' => 'phind', 'poe' => 'poe', 'you.com' => 'you',
    ];

    public static function ensure(PDO $pdo): void
    {
        try {
            $cols = $pdo->query('SHOW COLUMNS FROM pageviews')->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('referrer_host', $cols, true)) $pdo->exec('ALTER TABLE pageviews ADD COLUMN referrer_host VARCHAR(120) NULL AFTER path');
            if (!in_array('ai_source', $cols, true)) $pdo->exec('ALTER TABLE pageviews ADD COLUMN ai_source VARCHAR(32) NULL AFTER referrer_host');
            $idx = $pdo->query("SHOW INDEX FROM pageviews WHERE Key_name = 'idx_pageviews_ai'")->fetchAll();
            if ($idx === []) $pdo->exec('ALTER TABLE pageviews ADD KEY idx_pageviews_ai (ai_source, viewed_at)');
        } catch (Throwable $e) {
        }
    }

    public static function hostOf(?string $url): string
    {
        $url = trim((string)$url);
        if ($url === '') return '';
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            // Protokolsuz referrer gelirse basina sema ekleyip dene
            $host = parse_url('https://' . $url, PHP_URL_HOST);
        }
        if (!is_string($host) || $host === '') return '';
        $host = strtolower(rtrim($host, '.'));
        if (str_starts_with($host, 'www.')) $host = substr($host, 4);
        return mb_substr($host, 0, 120);
    }

    /**
     * @return array{source:string,host:string}|null AI kaynagi degilse null
     */
    public static function classify(?string $referrer, string $utmSource = ''): ?array
    {
        $host = self::hostOf($referrer);
        if ($host !== '') {
            foreach (self::HOSTS as $h => $src) {
                if ($host === $h || str_ends_with($host, '.' . $h)) return ['source' => $src, 'host' => $host];
            }
        }
        $utm = strtolower(trim($utmSource));
        if ($utm !== '') {
            $compact = preg_replace('/[^a-z0-9.-]/', '', $utm) ?? '';
            if (isset(self::UTM_MAP[$utm])) return ['source' => self::UTM_MAP[$utm], 'host' => $host];
            if (isset(self::UTM_MAP[$compact])) return ['source' => self::UTM_MAP[$compact], 'host' => $host];
            foreach (self::UTM_MAP as $needle => $src) {
                if ($needle !== 'poe' && str_contains($utm, $needle)) return ['source' => $src, 'host' => $host];
            }
        }
        return null;
    }

    /** @return array<string,mixed> */
    public static function summary(PDO $pdo, int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $st = $pdo->prepare('SELECT COUNT(*) c FROM pageviews WHERE viewed_at >= ?');
        $st->execute([$since]);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND ai_source IS NOT NULL');
        $st->execute([$since]);
        $aiTotal = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT ai_source, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND ai_source IS NOT NULL GROUP BY ai_source ORDER BY c DESC');
        $st->execute([$since]);
        $sources = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $key = (string)$r['ai_source'];
            $count = (int)$r['c'];
            $sources[] = [
                'source' => $key,
                'label' => (string)(self::SOURCES[$key] ?? $key),
                'count' => $count,
                'share' => $aiTotal > 0 ? round($count / $aiTotal * 100, 1) : 0.0,
            ];
        }

        $st = $pdo->prepare('SELECT path, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND ai_source IS NOT NULL GROUP BY path ORDER BY c DESC, path ASC LIMIT 10');
        $st->execute([$since]);
        $topPages = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $topPages[] = ['path' => (string)$r['path'], 'count' => (int)$r['c']];

        $st = $pdo->prepare('SELECT DATE(viewed_at) d, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND ai_source IS NOT NULL GROUP BY DATE(viewed_at)');
        $st->execute([$since]);
        $byDay = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $byDay[(string)$r['d']] = (int)$r['c'];
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $ts = strtotime("-$i days");
            $key = date('Y-m-d', $ts);
            $daily[] = ['date' => $key, 'label' => date('d.m', $ts), 'count' => $byDay[$key] ?? 0];
        }

        $st = $pdo->prepare('SELECT path, viewed_at, ai_source, referrer_host FROM pageviews WHERE viewed_at >= ? AND ai_source IS NOT NULL ORDER BY viewed_at DESC, id DESC LIMIT 15');
        $st->execute([$since]);
        $recent = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $recent[] = [
                'path' => (string)$r['path'],
                'viewed_at' => (string)$r['viewed_at'],
                'source' => (string)$r['ai_source'],
                'label' => (string)(self::SOURCES[(string)$r['ai_source']] ?? $r['ai_source']),
                'referrer_host' => (string)($r['referrer_host'] ?? ''),
            ];
        }

        return [
            'days' => $days,
            'since' => $since,
            'total_views' => $total,
            'ai_total' => $aiTotal,
            'ai_share' => $total > 0 ? round($aiTotal / $total * 100, 1) : 0.0,
            'sources' => $sources,
            'top_pages' => $topPages,
            'daily' => $daily,
            'recent' => $recent,
        ];
    }
}
