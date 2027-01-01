<?php
/**
 * PageDraft - içerik brifinden sayfa taslağı oluşturur.
 *
 * Taslak sayfa `pages` tablosuna status='draft' olarak yazılır; yayınlanmaz,
 * site yeniden oluşturulmaz. Gövde brifteki H2 başlıklarını ve doldurma
 * notlarını taşır; SEO/başlık/açıklama alanları editörde tamamlanır.
 * Slug başlıktan Türkçe karakterler sadeleştirilerek üretilir, çakışmada
 * -2, -3… eki eklenir.
 */
declare(strict_types=1);

final class PageDraft
{
    /**
     * @param array<string,mixed> $brief ContentBrief çıktısı (sayfa brifi ya da GEO brifi)
     * @return array{ok:bool,id?:int,slug?:string,error?:string}
     */
    public static function fromBrief(PDO $pdo, array $brief, string $source = 'seo'): array
    {
        $title = trim((string)($brief['title'] ?? ''));
        if ($title === '') return ['ok' => false, 'error' => 'Brief title is empty'];
        $title = mb_substr($title, 0, 120);
        $slug = self::uniqueSlug($pdo, self::slugify($title));

        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $parts = [];
        if ($source === 'geo' && !empty($brief['question'])) {
            $parts[] = '<p><em>GEO sorusu: ' . $esc((string)$brief['question']) . '</em></p>';
        }
        foreach ((array)($brief['headings'] ?? []) as $h) {
            $h = trim((string)$h);
            if ($h === '') continue;
            $parts[] = '<h2>' . $esc($h) . '</h2>';
            $parts[] = '<p>(Write the text of this section here.)</p>';
        }
        $body = implode("\n", $parts);
        if ($body === '') $body = '<p>(Write the text of this page here.)</p>';

        $descr = mb_substr(trim((string)($brief['subject'] ?? '')), 0, 200);

        // SSS on doldurma: brifteki sorular cevapsiz (bos) olarak yazilir;
        // editor cevaplari doldurur. Sitede/FAQPage semasinda yalniz tam
        // ciftler (soru+cevap) basildigi icin bos cevaplar yayina sizmaz.
        $faq = [];
        foreach ((array)($brief['faq'] ?? []) as $q) {
            $q = trim((string)$q);
            if ($q === '') continue;
            $faq[] = [mb_substr($q, 0, 200), ''];
            if (count($faq) >= 10) break;
        }
        $faqJson = $faq !== [] ? json_encode($faq, JSON_UNESCAPED_UNICODE) : null;

        $stmt = $pdo->prepare('INSERT INTO pages (title, slug, body, status, descr, faq, no_index) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$title, $slug, $body, 'draft', $descr, $faqJson, 0]);
        return ['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'slug' => $slug];
    }

    /** Türkçe karakterleri sadeleştirip ASCII slug üretir. */
    public static function slugify(string $s): string
    {
        $s = strtr($s, [
            'ş' => 's', 'Ş' => 's', 'ı' => 'i', 'İ' => 'i', 'ğ' => 'g', 'Ğ' => 'g',
            'ü' => 'u', 'Ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c',
        ]);
        $s = mb_strtolower($s, 'UTF-8');
        $s = (string)preg_replace('/[^a-z0-9]+/', '-', $s);
        $s = trim($s, '-');
        if ($s === '') $s = 'sayfa-taslagi';
        return mb_substr($s, 0, 60);
    }

    private static function uniqueSlug(PDO $pdo, string $base): string
    {
        $slug = $base;
        for ($i = 2; $i < 100; $i++) {
            $st = $pdo->prepare('SELECT 1 FROM pages WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
            if (!$st->fetch()) return $slug;
            $suffix = '-' . $i;
            $slug = mb_substr($base, 0, 64 - strlen($suffix)) . $suffix;
        }
        return mb_substr($base, 0, 55) . '-' . bin2hex(random_bytes(3));
    }
}
