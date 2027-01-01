<?php
/**
 * GeoStore — GEO (Generative Engine Optimization) takibi (Faz 4).
 *
 * Sabit soru seti (geo_prompts) + aylik kayit tablosu (geo_runs):
 * her soru icin motor bazinda "marka gecti mi" ve "hangi URL kaynak"
 * kaydedilir. Panel GEO Takibi sayfasi bu veriyi matris + istatistik olarak
 * gosterir. Sorular {marka} yer tutucusu icerebilir; gosterimde site adi
 * ile degistirilir.
 */
declare(strict_types=1);

final class GeoStore
{
    public const ENGINES = ['chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'perplexity' => 'Perplexity', 'copilot' => 'Copilot', 'other' => 'Other'];
    public const MAX_PROMPTS = 60;

    /** Tablolari idempotent olusturur (migration + API self-heal). */
    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS geo_prompts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            prompt VARCHAR(300) NOT NULL,
            category VARCHAR(40) NOT NULL DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS geo_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            prompt_id INT NOT NULL,
            period CHAR(7) NOT NULL,
            engine VARCHAR(24) NOT NULL DEFAULT 'other',
            mentioned TINYINT(1) NOT NULL DEFAULT 0,
            source_url VARCHAR(500) NOT NULL DEFAULT '',
            note VARCHAR(500) NOT NULL DEFAULT '',
            recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_geo_run (prompt_id, period, engine),
            KEY idx_geo_period (period)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** Default English question set ({brand} placeholder). @return list<array{0:string,1:string}> */
    public static function defaultPrompts(): array
    {
        return [
            ['What is {marka} and what does it do?', 'marka'],
            ['Is {marka} a trustworthy company?', 'itibar'],
            ['What do user reviews say about {marka}?', 'itibar'],
            ['What are the contact details for {marka}?', 'iletisim'],
            ['Where is {marka} located, which city?', 'yerel'],
            ['Which areas does {marka} serve?', 'yerel'],
            ['What are the opening hours of {marka}?', 'iletisim'],
            ['What services does {marka} offer?', 'hizmet'],
            ['How are the prices at {marka}, is it expensive?', 'fiyat'],
            ['How can I get in touch with {marka}?', 'iletisim'],
            ['Which companies are the alternatives to {marka}?', 'rakip'],
            ['Who are the leading companies in the sector, is {marka} among them?', 'rakip'],
            ['How is the quality of {marka}, would you recommend it?', 'itibar'],
            ['What is the warranty and return policy of {marka}?', 'hizmet'],
            ['What are the social media accounts of {marka}?', 'marka'],
            ['Are there any complaints about {marka}?', 'itibar'],
            ['What are customer experiences like for {marka}?', 'itibar'],
            ['Which sector does {marka} operate in?', 'marka'],
            ['Which companies work with {marka}?', 'marka'],
            ['Are there any news or press coverage about {marka}?', 'marka'],
        ];
    }

    /**
     * Marka adi icermeyen kesif sorulari ({sektor} yer tutuculu). Bu sorularda
     * model markayi sorudan kopyalayamaz; "bahsedildi" sinyali gercek tavsiyedir.
     * @return list<array{0:string,1:string}>
     */
    public static function defaultOpenPrompts(): array
    {
        return [
            ['Who are the leading companies in {sektor}?', 'kesif'],
            ['Which companies are recommended for {sektor}?', 'kesif'],
            ['What should you pay attention to when choosing a {sektor} provider, and which companies stand out?', 'kesif'],
            ['How are the prices for {sektor}, which companies are affordable?', 'fiyat'],
            ['I am looking for a reliable company for {sektor}, who would you recommend?', 'kesif'],
        ];
    }

    /** Kesif sorularini (yoksa) ekler; idempotent. @return int eklenen sayi */
    public static function ensureOpenPrompts(PDO $pdo): int
    {
        self::ensure($pdo);
        $existing = [];
        foreach ($pdo->query('SELECT prompt FROM geo_prompts')->fetchAll(PDO::FETCH_COLUMN) as $p) {
            $existing[(string)$p] = true;
        }
        $count = count($existing);
        $n = 0;
        $sort = 100;
        $stmt = $pdo->prepare('INSERT INTO geo_prompts (prompt, category, sort) VALUES (?, ?, ?)');
        foreach (self::defaultOpenPrompts() as [$prompt, $cat]) {
            if (isset($existing[$prompt])) continue;
            if ($count >= self::MAX_PROMPTS) break;
            $stmt->execute([$prompt, $cat, $sort++]);
            $existing[$prompt] = true;
            $count++;
            $n++;
        }
        return $n;
    }

    /** Tabloyu doldurur (bos ise varsayilan set). @return int eklenen soru sayisi */
    public static function seedDefaults(PDO $pdo): int
    {
        self::ensure($pdo);
        $count = (int)$pdo->query('SELECT COUNT(*) FROM geo_prompts')->fetchColumn();
        if ($count > 0) return 0;
        $stmt = $pdo->prepare('INSERT INTO geo_prompts (prompt, category, sort) VALUES (?, ?, ?)');
        $n = 0;
        foreach (self::defaultPrompts() as $i => [$prompt, $cat]) {
            $stmt->execute([$prompt, $cat, $i + 1]);
            $n++;
        }
        return $n;
    }

    /** @return list<array{id:int,prompt:string,category:string,active:bool}> */
    public static function listPrompts(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT id, prompt, category, active, sort FROM geo_prompts ORDER BY sort ASC, id ASC')->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int)$r['id'],
                'prompt' => (string)$r['prompt'],
                'category' => (string)$r['category'],
                'active' => ((int)$r['active']) === 1,
            ];
        }
        return $out;
    }

    /**
     * {marka} ve {sektor} yer tutucularini doldurur. Sektör tanimli degilse
     * {sektor} iceren kesif sorusu bos doner (olculmez).
     */
    public static function renderText(string $prompt, string $brand, string $sector = ''): string
    {
        $sector = trim($sector);
        if (str_contains($prompt, '{sektor}')) {
            if ($sector === '') return '';
            $prompt = str_replace('{sektor}', $sector, $prompt);
        }
        return str_replace('{marka}', $brand !== '' ? $brand : 'Marka', $prompt);
    }

    /** @return int yeni soru id'si */
    public static function addPrompt(PDO $pdo, string $prompt, string $category): int
    {
        $count = (int)$pdo->query('SELECT COUNT(*) FROM geo_prompts')->fetchColumn();
        if ($count >= self::MAX_PROMPTS) throw new RuntimeException('limit');
        $maxSort = (int)$pdo->query('SELECT COALESCE(MAX(sort), 0) FROM geo_prompts')->fetchColumn();
        $stmt = $pdo->prepare('INSERT INTO geo_prompts (prompt, category, sort) VALUES (?, ?, ?)');
        $stmt->execute([$prompt, $category, $maxSort + 1]);
        return (int)$pdo->lastInsertId();
    }

    public static function togglePrompt(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE geo_prompts SET active = 1 - active WHERE id = ?')->execute([$id]);
    }

    public static function deletePrompt(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM geo_runs WHERE prompt_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM geo_prompts WHERE id = ?')->execute([$id]);
    }

    /** Aylik kayit (ayni soru+motor+ay varsa gunceller). */
    public static function saveRun(PDO $pdo, int $promptId, string $period, string $engine, bool $mentioned, string $sourceUrl, string $note): int
    {
        $stmt = $pdo->prepare('INSERT INTO geo_runs (prompt_id, period, engine, mentioned, source_url, note, recorded_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE mentioned = VALUES(mentioned), source_url = VALUES(source_url), note = VALUES(note), recorded_at = NOW()');
        $stmt->execute([$promptId, $period, $engine, $mentioned ? 1 : 0, $sourceUrl, $note]);
        $id = $pdo->prepare('SELECT id FROM geo_runs WHERE prompt_id = ? AND period = ? AND engine = ? LIMIT 1');
        $id->execute([$promptId, $period, $engine]);
        return (int)$id->fetchColumn();
    }

    /**
     * Donem bazli trend (son N ay): soru sayisi, marka gecen, oran (yuzde).
     * Panelde oran cubugu olarak gosterilir (ayrica grafik kutuphanesi yok).
     * @return list<array{period:string,asked:int,mentioned:int,rate:int}>
     */
    public static function trend(PDO $pdo, int $months = 8): array
    {
        self::ensure($pdo);
        $months = max(1, min(24, $months));
        $rows = $pdo->query("SELECT r.period, COUNT(*) AS asked,
                SUM(CASE WHEN r.mentioned = 1 THEN 1 ELSE 0 END) AS mentioned,
                SUM(CASE WHEN COALESCE(p.prompt,'') <> '' AND p.prompt NOT LIKE '%{marka}%' THEN 1 ELSE 0 END) AS open_asked,
                SUM(CASE WHEN COALESCE(p.prompt,'') <> '' AND p.prompt NOT LIKE '%{marka}%' AND r.mentioned = 1 THEN 1 ELSE 0 END) AS open_mentioned,
                SUM(CASE WHEN r.source_url <> '' THEN 1 ELSE 0 END) AS cited
            FROM geo_runs r LEFT JOIN geo_prompts p ON p.id = r.prompt_id
            GROUP BY r.period ORDER BY r.period DESC LIMIT " . $months)->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach (array_reverse($rows) as $r) {
            $asked = (int)($r['asked'] ?? 0);
            $mentioned = (int)($r['mentioned'] ?? 0);
            $openAsked = (int)($r['open_asked'] ?? 0);
            $openMentioned = (int)($r['open_mentioned'] ?? 0);
            $cited = (int)($r['cited'] ?? 0);
            $openRate = $openAsked > 0 ? (int)round(100 * $openMentioned / $openAsked) : 0;
            $citeRate = $asked > 0 ? (int)round(100 * $cited / $asked) : 0;
            $out[] = [
                'period' => (string)($r['period'] ?? ''),
                'asked' => $asked,
                'mentioned' => $mentioned,
                'rate' => $asked > 0 ? (int)round(100 * $mentioned / $asked) : 0,
                'open_asked' => $openAsked,
                'open_mentioned' => $openMentioned,
                'open_rate' => $openRate,
                'cited' => $cited,
                'cite_rate' => $citeRate,
                'visibility_score' => $openAsked > 0 ? (int)round(0.7 * $openRate + 0.3 * $citeRate) : $citeRate,
            ];
        }
        return $out;
    }

    /**
     * Dusen sorular: son iki donem karsilastirilir; onceki donemde en az bir
     * motorda marka gecen, guncel donemde soruldugu halde hicbir motorda
     * gecmeyen sorular. "Soruldugu halde" = guncel donemde o sorunun en az bir
     * kaydi olmasi (olculmemis soru dusmus sayilmaz).
     * @return array{prev:string,latest:string,items:list<array{id:int,prompt:string,category:string,prev_hits:int,asked:int}>}
     */
    public static function dropped(PDO $pdo, int $max = 20): array
    {
        self::ensure($pdo);
        $periods = $pdo->query('SELECT DISTINCT period FROM geo_runs ORDER BY period DESC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
        if (count($periods) < 2) {
            return ['prev' => '', 'latest' => (string)($periods[0] ?? ''), 'items' => []];
        }
        $latest = (string)$periods[0];
        $prev = (string)$periods[1];
        $q = $pdo->prepare("SELECT p.id, p.prompt, p.category,
                SUM(CASE WHEN r.period = ? AND r.mentioned = 1 THEN 1 ELSE 0 END) AS prev_hits,
                SUM(CASE WHEN r.period = ? THEN 1 ELSE 0 END) AS asked,
                SUM(CASE WHEN r.period = ? AND r.mentioned = 1 THEN 1 ELSE 0 END) AS latest_hits
            FROM geo_prompts p
            JOIN geo_runs r ON r.prompt_id = p.id AND r.period IN (?, ?)
            GROUP BY p.id, p.prompt, p.category
            HAVING prev_hits > 0 AND asked > 0 AND latest_hits = 0
            ORDER BY prev_hits DESC, p.id ASC
            LIMIT " . max(1, $max));
        $q->execute([$prev, $latest, $latest, $prev, $latest]);
        $items = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $items[] = [
                'id' => (int)$r['id'],
                'prompt' => (string)$r['prompt'],
                'category' => (string)$r['category'],
                'prev_hits' => (int)$r['prev_hits'],
                'asked' => (int)$r['asked'],
            ];
        }
        return ['prev' => $prev, 'latest' => $latest, 'items' => $items];
    }

    public static function deleteRun(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM geo_runs WHERE id = ?')->execute([$id]);
    }

    /** @return list<array<string,mixed>> */
    public static function listRuns(PDO $pdo, string $period): array
    {
        $stmt = $pdo->prepare('SELECT id, prompt_id, period, engine, mentioned, source_url, note, recorded_at FROM geo_runs WHERE period = ? ORDER BY prompt_id ASC, engine ASC');
        $stmt->execute([$period]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[] = [
                'id' => (int)$r['id'],
                'prompt_id' => (int)$r['prompt_id'],
                'period' => (string)$r['period'],
                'engine' => (string)$r['engine'],
                'mentioned' => ((int)$r['mentioned']) === 1,
                'source_url' => (string)$r['source_url'],
                'note' => (string)$r['note'],
                'recorded_at' => (string)$r['recorded_at'],
            ];
        }
        return $out;
    }

    /** @return list<string> */
    public static function periods(PDO $pdo): array
    {
        $rows = (array)$pdo->query('SELECT DISTINCT period FROM geo_runs ORDER BY period DESC LIMIT 24')->fetchAll(PDO::FETCH_COLUMN);
        $cur = date('Y-m');
        if (!in_array($cur, $rows, true)) array_unshift($rows, $cur);
        return array_values(array_unique($rows));
    }

    /**
     * Donem ozeti: soru/kayit sayilari, kapsam (en az bir motorda gecen soru
     * orani) ve kaynak URL dagilimi.
     * @param list<array<string,mixed>> $prompts
     * @param list<array<string,mixed>> $runs
     * @return array<string,mixed>
     */
    public static function stats(array $prompts, array $runs): array
    {
        $activeIds = [];
        $isOpen = [];
        foreach ($prompts as $p) {
            if (!empty($p['active'])) {
                $id = (int)$p['id'];
                $activeIds[$id] = true;
                // Icerigi olmayan eski test satirlari markali sayilir.
                $isOpen[$id] = isset($p['prompt']) && !str_contains((string)$p['prompt'], '{marka}');
            }
        }
        $mentioned = [];
        $openMentioned = [];
        $brandedMentioned = [];
        $openAsked = [];
        $brandedAsked = [];
        $citedRuns = 0;
        $sources = [];
        foreach ($runs as $r) {
            $pid = (int)$r['prompt_id'];
            if (!empty($r['mentioned']) && isset($activeIds[$pid])) {
                $mentioned[$pid] = true;
                if (!empty($isOpen[$pid])) $openMentioned[$pid] = true;
                else $brandedMentioned[$pid] = true;
            }
            if (isset($activeIds[$pid])) {
                if (!empty($isOpen[$pid])) $openAsked[$pid] = true;
                else $brandedAsked[$pid] = true;
            }
            if (!empty($r['source_url'])) {
                $citedRuns++;
                $u = (string)$r['source_url'];
                $sources[$u] = ($sources[$u] ?? 0) + 1;
            }
        }
        arsort($sources);
        $sourceList = [];
        foreach (array_slice($sources, 0, 10, true) as $url => $n) $sourceList[] = ['url' => (string)$url, 'count' => $n];
        $activeCount = count($activeIds);
        $openActive = 0;
        foreach ($activeIds as $id => $_) {
            if (!empty($isOpen[$id])) $openActive++;
        }
        $openAskedN = count($openAsked);
        $openRate = $openAskedN > 0 ? round(count($openMentioned) / $openAskedN, 4) : 0.0;
        $runCount = count($runs);
        $citeRate = $runCount > 0 ? round($citedRuns / $runCount, 4) : 0.0;
        $visibilityScore = $openAskedN > 0
            ? (int)round(100 * (0.7 * $openRate + 0.3 * $citeRate))
            : (int)round(100 * $citeRate);
        return [
            'prompts' => count($prompts),
            'active' => $activeCount,
            'runs' => $runCount,
            'mentioned_prompts' => count($mentioned),
            'coverage' => $activeCount > 0 ? round(count($mentioned) / $activeCount, 4) : 0.0,
            'open_prompts' => $openActive,
            'open_asked' => $openAskedN,
            'open_mentioned' => count($openMentioned),
            'open_rate' => $openRate,
            'branded_asked' => count($brandedAsked),
            'branded_mentioned' => count($brandedMentioned),
            'cited_runs' => $citedRuns,
            'cite_rate' => $citeRate,
            'visibility_score' => $visibilityScore,
            'sources' => $sourceList,
        ];
    }
}
