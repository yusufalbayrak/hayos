<?php
/**
 * ContentBrief — ince (thin) ya da dusuk puanli sayfalar icin editor taslagi.
 *
 * Otomatik icerik URETMEZ; yalnizca denetim verisinden yazim brifi cikarir:
 *  - hedef kelimeler (sayfa baslik + path kelimeleri),
 *  - onerilen H2 basliklari ve bolum sirasi,
 *  - SSS sorulari (FAQPage semasi HayOS tarafindan otomatik basilir),
 *  - ic link fikirleri (ortak kelimeye gore ilgili sayfalar),
 *  - eksikler (kelime acigi, alt metni, meta aciklama, baslik, gelen link).
 *
 * Girdi: SeoAudit::$pageList (keywords + text_lc dolu, temizlemeden once).
 * Cikti: path => brif; SeoAudit raporuna `briefs` alani olarak eklenir.
 */
declare(strict_types=1);

final class ContentBrief
{
    /** Hedef kelime sayisi: SeoAudit::THIN_WORDS (300) + guvenli tampon. */
    public const TARGET_WORDS = 400;
    public const MAX_BRIEFS = 40;

    /**
     * Arsiv/sayfalama, yardimci ve yasal sayfalar icerik brifi hedefi degildir:
     * "Blog - Sayfa 12" ya da "/sepet" gibi sayfalara yazim taslagi uretmek
     * gercek icerik aciklarini listenin disina iter.
     */
    public static function isNonContentPath(string $path): bool
    {
        $p = '/' . trim((string)preg_replace('/\?.*$/', '', (string)$path), '/');
        if (str_starts_with($p, '/kategori/') || $p === '/kategori') return true;
        if (preg_match('#^/notlar(-\d+)?$#i', $p)) return true;
        $base = strtolower(trim($p, '/'));
        $skip = ['notlar','blog','shop','cart','checkout','my-account','sepet','sepetim','odeme','odeme-bilgileri','hesabim','hesap','giris','login','kayit','register','uyelik','arama','search','404','bakim-modu','iletisim','contact','gizlilik','privacy','gizlilik-politikasi','kvkk','cerez','cerez-politikasi','kullanim-kosullari','terms'];
        if (in_array($base, $skip, true)) return true;
        if (str_contains($p, '/notlar-') || str_contains($p, '/blog-')) return true;
        // Yasal / yardimci sayfalar icerik brifi hedefi degildir.
        if (preg_match('#^/(geri-odeme|iade|iptal|cayma|sartlar|kosullar|kullanim|gizlilik|kvkk|cerez|telif|privacy|terms|refund|return|teslimat|mesafeli|guvenlik|sss|faq)(-|/|$)#i', $p)) return true;
        return false;
    }

    /**
     * @param array<int,array<string,mixed>> $pages pageList (keywords/text_lc dolu)
     * @return array<string,array<string,mixed>> path => brif
     */
    public static function generate(array $pages, int $limit = self::MAX_BRIEFS): array
    {
        $picked = [];
        foreach ($pages as $pl) {
            if (!empty($pl['is_error'])) continue;
            if (self::isNonContentPath((string)($pl['path'] ?? ''))) continue;
            $issues = (array)($pl['issues'] ?? []);
            if (in_array('noindex', $issues, true)) continue;
            $thin = in_array('thin_content', $issues, true);
            $weak = (int)($pl['score'] ?? 100) < 70;
            if (!$thin && !$weak) continue;
            $picked[] = $pl;
        }
        usort($picked, static fn(array $a, array $b): int => ((int)($a['score'] ?? 100) <=> (int)($b['score'] ?? 100)) ?: ((int)($a['words'] ?? 0) <=> (int)($b['words'] ?? 0)));
        $picked = array_slice($picked, 0, max(1, $limit));

        // Marka/ortak kelimeler ("grafin", "medya", "kategori") her sayfada
        // gectigi icin anahtar kelime ve baslik onerilerini kirletiyor: sayfa
        // kelimeleri icinde cok yuksek belge sikligina sahip olanlar atilir.
        $df = [];
        $dfSeen = [];
        $total = 0;
        foreach ($pages as $pl) {
            if (!empty($pl['is_error']) || !is_array($pl['keywords'] ?? null)) continue;
            $total++;
            foreach (self::tokens($pl) as $t) {
                if (isset($dfSeen[$t][(string)($pl['path'] ?? '')])) continue;
                $dfSeen[$t][(string)($pl['path'] ?? '')] = true;
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }
        $dfMax = max(3, (int)floor($total * 0.3));

        // Marka kelimeleri: sayfa basliklarinin " - Marka" kuyrugunda tekrar
        // eden kelimeler (or. "Grafin", "Medya"). Anahtar kelime olarak da
        // baslik onerisi olarak da gurultu -> kara liste.
        $suffixCount = [];
        foreach ($pages as $pl) {
            $title = (string)($pl['title'] ?? '');
            if (!preg_match('/\s[-–—|]\s(.+)$/u', $title, $tm)) continue;
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($tm[1]), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
                $suffixCount[$t] = ($suffixCount[$t] ?? 0) + 1;
            }
        }
        $brand = [];
        foreach ($suffixCount as $t => $n) {
            if ((int)$n >= 3) $brand[(string)$t] = true;
        }

        $out = [];
        foreach ($picked as $pl) {
            $out[(string)($pl['path'] ?? '')] = self::forPage($pl, $pages, $df, $dfMax, $brand);
        }
        return $out;
    }

    /**
     * Sayfanin anlamli kelimeleri: baslik + path kelimeleri (SeoAudit::keywords),
     * marka/ortak kelime filtresinden gecmis hali.
     * @param array<string,mixed> $pl
     * @return list<string>
     */
    private static function tokens(array $pl): array
    {
        // mb_strtolower('İstek') = "i" + bilesik nokta + "stek" olur; kelime
        // ortasindaki bilesik isaretleri atip "istek" elde ederiz.
        $clean = static fn(string $k): string => trim((string)preg_replace('/[\x{0300}-\x{036F}]/u', '', $k));
        $out = [];
        foreach ((array)($pl['keywords'] ?? []) as $k) {
            $k = $clean((string)$k);
            if (mb_strlen($k) >= 4) $out[$k] = true;
        }
        // Bilesik isaret parcalanmasindan kalan kuyruklari at: "istek" varken
        // "stek" gibi. (Bir kelime baska kelimenin sonu ise atilir.)
        // PHP sayisal anahtarlari int'e cevirir ("2025" -> 22); karsilastirma
        // str_ends_with oldugu icin anahtarlari metne geri cevir.
        $keys = array_map('strval', array_keys($out));
        $keep = [];
        foreach ($keys as $k) {
            $isSuffix = false;
            foreach ($keys as $other) {
                if ($other !== $k && str_ends_with($other, (string)$k)) { $isSuffix = true; break; }
            }
            if (!$isSuffix) $keep[] = (string)$k;
        }
        return $keep;
    }

    /** Sayfa basligi cogu zaman "Sayfa Adi - Marka" bicimindedir: konu kismi. */
    private static function topicOf(string $title): string
    {
        $title = trim($title);
        if ($title === '') return '';
        $parts = preg_split('/\s+[-–—|]\s+/u', $title) ?: [];
        $head = trim((string)($parts[0] ?? $title));
        return $head !== '' ? $head : $title;
    }

    /**
     * @param array<string,mixed> $pl
     * @param array<string,int> $df kelime -> kac sayfada gecti
     * @return array<string,mixed>
     */
    /**
     * GEO "düşen sorusundan" tekil içerik brifi (motor içerik yazmaz):
     * soru -> kaç kelimelik bölüm, önerilen H2'ler, SSS kaydı ve ipucu.
     * @return array{title:string,question:string,words:int,h2:list<string>,faq:list<string>,hint:string}
     */
    public static function fromGeoQuestion(string $prompt, string $brand = ''): array
    {
        $q = trim((string)preg_replace('/\s+/u', ' ', $prompt));
        $q = str_replace(['{marka}', '{MARKA}'], $brand !== '' ? $brand : 'Marka', $q);
        $subject = trim((string)preg_replace('/[?？.!]+$/u', '', $q));
        return [
            'title' => 'SSS + bölüm: ' . mb_substr($subject, 0, 90),
            'question' => $q,
            'words' => 250,
            'h2' => [
                'Kısa cevap (ilk 40-60 kelime, sorunun net yanıtı)',
                mb_substr($subject, 0, 60) . ' — ayrıntılar ve gerekçe',
                'Sık sorulan benzer sorular',
            ],
            'faq' => [$q],
            'hint' => 'Soruyu sayfanın SSS alanına ekleyin (FAQPage şeması otomatik basılır); ilk cümle net yanıt olsun, marka adı ve sayfa URL\'si geçsin.',
        ];
    }

    /** Soru kelimeleri (basit Turkce stopword filtresiyle). @return list<string> */
    private static function questionKeywords(string $question): array
    {
        static $stop = [
            'nedir' => 1, 'nasil' => 1, 'hangi' => 1, 'icin' => 1, 'mi' => 1, 'mu' => 1, 'midir' => 1,
            'neden' => 1, 'kimdir' => 1, 'nerede' => 1, 'kadar' => 1, 'daha' => 1, 've' => 1, 'ile' => 1,
            'bir' => 1, 'bu' => 1, 'olarak' => 1, 'mı' => 1, 'mıdır' => 1, 'midir?' => 1, 'nasıldır' => 1,
            'nasıl' => 1, 'nerede' => 1, 'hangi' => 1, 'kimin' => 1, 'gibi' => 1, 'very' => 1, 'en' => 1,
        ];
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($parts as $w) {
            $w = (string)$w;
            if (mb_strlen($w) < 3 || isset($stop[$w]) || isset($out[$w])) continue;
            $out[$w] = $w;
            if (count($out) >= 6) break;
        }
        return array_values($out);
    }

    /**
     * GEO dusen sorularini SEO icerik brifleriyle AYNI sekle cevirir (tek cati):
     * source=geo, path bos, question dolu; diger alanlar sayfa brifiyle ayni ad.
     * @param array<string,mixed> $dropped GeoStore::dropped() cikti
     * @return list<array<string,mixed>>
     */
    public static function fromGeoDropped(array $dropped, string $brand = ''): array
    {
        $out = [];
        $prev = (string)($dropped['prev'] ?? '');
        $latest = (string)($dropped['latest'] ?? '');
        foreach ((array)($dropped['items'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $q = (string)($it['prompt'] ?? '');
            if ($q === '') continue;
            $b = self::fromGeoQuestion($q, $brand);
            $notes = [$b['hint']];
            $notes[] = ($prev !== '' && $latest !== '')
                ? "Düşen soru: $prev → $latest" . ((int)($it['prev_hits'] ?? 0) > 0 ? ' (önceki ' . (int)$it['prev_hits'] . ' motor)' : '')
                : 'GEO düşen sorusu';
            $out[] = [
                'key' => 'geo-' . (int)($it['id'] ?? 0),
                'source' => 'geo',
                'path' => '',
                'question' => $b['question'],
                'title' => $b['title'],
                'subject' => (string)($it['category'] ?? ''),
                'words' => 0,
                'target_words' => (int)$b['words'],
                'deficit' => (int)$b['words'],
                'keywords' => self::questionKeywords($b['question']),
                'headings' => (array)$b['h2'],
                'sections' => [],
                'faq' => (array)$b['faq'],
                'link_ideas' => [],
                'notes' => $notes,
            ];
        }
        return $out;
    }

    /**
     * Tek liste: sayfa brifleri (source=seo) + GEO dusen soru brifleri (source=geo).
     * @param array<string|int,array<string,mixed>> $seoBriefs path => brif
     * @param array<string,mixed> $dropped GeoStore::dropped() cikti
     * @return list<array<string,mixed>>
     */
    public static function unified(array $seoBriefs, array $dropped = [], string $brand = ''): array
    {
        $out = [];
        foreach ($seoBriefs as $k => $b) {
            if (!is_array($b)) continue;
            $b['key'] = 'seo-' . (string)($b['path'] ?? $k);
            $b['source'] = 'seo';
            $out[] = $b;
        }
        foreach (self::fromGeoDropped($dropped, $brand) as $g) $out[] = $g;
        return $out;
    }

    private static function forPage(array $pl, array $pages, array $df = [], int $dfMax = 999, array $brand = []): array
    {
        $words = (int)($pl['words'] ?? 0);
        $target = max(self::TARGET_WORDS, (int)ceil($words * 1.5));
        $deficit = max(0, $target - $words);

        $all = self::tokens($pl);
        $topic = self::topicOf((string)($pl['title'] ?? ''));
        // 1) marka/ortak kelimeleri at (df > esik), 2) path'in "kategori" gibi
        // bolum adlarini zaten at (df yuksek olur), 3) uzun kelimeler one.
        $keywords = array_values(array_filter($all, static fn(string $k): bool => ($df[$k] ?? 0) <= $dfMax && $k !== 'kategori' && !isset($brand[$k])));
        if ($keywords === []) $keywords = $all;
        usort($keywords, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $primary = array_slice($keywords, 0, 3);

        // Baslik onerilerinde ana ifade: sayfa konusu ("E-Ticaret"),
        // yoksa ilk anahtar kelime.
        $subject = $topic !== '' ? $topic : ($primary[0] ?? '');

        return [
            'path' => (string)($pl['path'] ?? ''),
            'title' => (string)($pl['title'] ?? ''),
            'subject' => $subject,
            'words' => $words,
            'target_words' => $target,
            'deficit' => $deficit,
            'keywords' => $primary,
            'headings' => self::headings($subject, $primary),
            'sections' => self::sections($subject),
            'faq' => self::questions($subject),
            'link_ideas' => self::linkIdeas($pl, $pages, $df, $dfMax, $brand),
            'notes' => self::notes($pl, $words, $deficit, $target),
        ];
    }

    /** @param list<string> $kws @return list<string> */
    private static function headings(string $subject, array $kws): array
    {
        $out = [];
        $m = self::titleCase($subject);
        if ($m === '') return $out;
        $out[] = $m . ' nedir?';
        $out[] = $m . ' nasıl çalışır?';
        $out[] = $m . ' için adımlar ve süreç';
        $out[] = $m . ' örnekleri';
        $out[] = $m . ' hakkında sık sorulan sorular';
        if (!empty($kws[0]) && mb_strtolower($kws[0]) !== mb_strtolower($subject)) {
            $out[] = self::titleCase($kws[0]) . ' hakkında bilmeniz gerekenler';
        }
        return $out;
    }

    private static function sections(string $subject): array
    {
        $main = $subject !== '' ? mb_strtolower($subject) : 'ana konu';
        return [
            'Kısa giriş: ' . $main . ' kimin için, hangi sorunu çözer?',
            'Ana bölüm: ' . $main . ' detayları (süreç, kapsam, örnek)',
            'Kanıt: sayı, vaka veya referans (gerekiyorsa görsel)',
            'Sık sorulan sorular (3-5 soru)',
            'Kapanış: net bir teklif / iletişim çağrısı',
        ];
    }

    private static function questions(string $subject): array
    {
        if (trim($subject) === '') return [];
        $m = self::titleCase($subject);
        return [
            $m . ' nedir?',
            $m . 'how is it done?',
            $m . ' kimler için uygun?',
            $m . ' fiyatları neye göre belirlenir?',
        ];
    }

    /**
     * Ortak kelimeye gore ilgili sayfalar (brifte "şu sayfalara bağla/sayfalardan bağ al").
     * @param array<string,mixed> $pl
     * @return list<array{path:string,title:string,score:int,reason:string}>
     */
    private static function linkIdeas(array $pl, array $pages, array $df = [], int $dfMax = 999, array $brand = []): array
    {
        $kws = array_values(array_filter(self::tokens($pl), static fn(string $k): bool => ($df[$k] ?? 0) <= $dfMax && $k !== 'kategori' && !isset($brand[$k])));
        if ($kws === []) $kws = self::tokens($pl);
        if ($kws === []) return [];
        $ideas = [];
        foreach ($pages as $other) {
            if (!is_array($other)) continue;
            $opath = (string)($other['path'] ?? '');
            if ($opath === '' || $opath === (string)($pl['path'] ?? '') || !empty($other['is_error'])) continue;
            if (in_array('noindex', (array)($other['issues'] ?? []), true)) continue;
            $text = (string)($other['text_lc'] ?? '');
            if ($text === '') continue;
            $matched = [];
            foreach ($kws as $k) {
                $k = (string)$k;
                if (mb_strlen($k) >= 4 && str_contains($text, $k)) $matched[] = $k;
            }
            if (count($matched) < 2) continue;
            $ideas[] = [
                'path' => $opath,
                'title' => (string)($other['title'] ?? ''),
                'score' => count($matched),
                'reason' => 'Ortak kelime: ' . implode(', ', array_slice($matched, 0, 4)),
            ];
        }
        usort($ideas, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return array_slice($ideas, 0, 3);
    }

    /**
     * @param array<string,mixed> $pl
     * @return list<string>
     */
    private static function notes(array $pl, int $words, int $deficit, int $target): array
    {
        $issues = (array)($pl['issues'] ?? []);
        $notes = [];
        if ($deficit > 0) {
            $notes[] = 'En az ' . $deficit . ' kelime daha ekleyin (şu an ' . $words . ', hedef ' . $target . ').';
        }
        if (in_array('title_missing', $issues, true)) $notes[] = 'Sayfa başlığı ekleyin.';
        elseif (in_array('title_length', $issues, true)) $notes[] = 'Başlığı 25-65 karakter aralığına getirin.';
        if (in_array('desc_missing', $issues, true)) $notes[] = 'Meta açıklama ekleyin (70-155 karakter).';
        elseif (in_array('desc_length', $issues, true)) $notes[] = 'Meta açıklamayı 70-155 karakter aralığına getirin.';
        if (in_array('h1_missing', $issues, true)) $notes[] = 'Sayfaya tek bir H1 ekleyin.';
        if (in_array('img_alt', $issues, true)) $notes[] = 'Görsellerin alt metinlerini doldurun.';
        if (in_array('orphan', $issues, true) || (int)($pl['inbound'] ?? 1) === 0) {
            $notes[] = 'Bu sayfaya gelen iç bağlantı yok; ilgili sayfalardan bağlayın.';
        }
        return $notes;
    }

    /** Turkce uyumlu basit buyuk harf basligi ("e-ticaret" -> "E-Ticaret"). */
    private static function titleCase(string $s): string
    {
        $s = trim($s);
        if ($s === '') return '';
        return mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    }
}
