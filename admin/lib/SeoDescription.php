<?php
/**
 * SeoDescription - sayfa meta aciklamasini 70-155 karakter araligina oturtur.
 *
 * Sorunlar (goc sitelerinde tipik):
 *  - govdeden gelen aciklama 190-200 karakter: arama sonucunda kesilir;
 *  - arsiv/yazi/ana sayfada meta description hic yok ya da bos;
 *  - kopyala-yapistir artiklari ("Skip to content", "page opens in new window").
 *
 * Yayin sonunda her HTML dosyasinda calisir (applyToHtml): mevcut aciklamayi
 * (yoksa og:description / baslik / govdenin ilk paragraflarini) alir, 70-155
 * araligina getirir, <meta name="description"> + og/twitter description'i
 * ayni metne esitler.
 */
declare(strict_types=1);

final class SeoDescription
{
    public const MIN = 70;
    public const MAX = 155;

    /** HTML etiketlerini/entity'leri ve kopyalama artiklarini temizler. */
    public static function clean(string $s): string
    {
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8E", "\xE2\x80\x8F"], ' ', $s);
        $s = (string)preg_replace('/\b(?:skip to content|page opens in new window|opens in new window|sayfa yeni pencerede açılır)\b/iu', ' ', $s);
        return trim((string)preg_replace('/\s+/u', ' ', $s));
    }

    /**
     * Metni 70-155 araligina getirir; kisa/boşsa yedeklerden tamamlar.
     * Yedekler sirayla denenir, hicbiri yetmezse eldeki en iyi metin doner.
     * @param list<string> $fallbacks
     */
    public static function fit(string $text, array $fallbacks = []): string
    {
        $cur = self::clean($text);
        foreach ($fallbacks as $fb) {
            if (mb_strlen($cur) >= self::MIN) break;
            $fb = self::clean((string)$fb);
            if ($fb === '') continue;
            if ($cur === '') { $cur = $fb; continue; }
            if (mb_stripos($fb, mb_substr($cur, 0, 30)) !== false) continue; // ayni metnin devami
            if (mb_stripos($cur, $fb) !== false) continue;                    // zaten iceride
            $cur = self::trimTo($cur . ' ' . $fb, self::MAX);
        }
        if (mb_strlen($cur) > self::MAX) $cur = self::trimTo($cur, self::MAX);
        // Uzun metin cumle sonundan kirpilinca MIN altina dusebilir (or. 172
        // karakterlik aciklama ilk cumlede 69'da kalir): kalan yedeklerle MIN'e tamamla.
        if (mb_strlen($cur) < self::MIN) {
            foreach ($fallbacks as $fb) {
                if (mb_strlen($cur) >= self::MIN) break;
                $fb = self::clean((string)$fb);
                if ($fb === '') continue;
                if (mb_stripos($fb, mb_substr($cur, 0, 30)) !== false) continue;
                if (mb_stripos($cur, $fb) !== false) continue;
                $cur = self::trimTo($cur . ' ' . $fb, self::MAX);
            }
        }
        return $cur;
    }

    /**
     * HTML'in mevcut aciklamasi; yoksa/boşsa govdenin ilk paragraflarindan
     * uretilmis 70-155 karakterlik metin.
     */
    public static function fromHtml(string $html, array $extraFallbacks = []): string
    {
        $existing = self::metaContent($html, 'name', 'description');
        $og = self::metaContent($html, 'property', 'og:description');
        $primary = $existing !== '' ? $existing : $og;

        $title = '';
        if (preg_match('#<title\b[^>]*>(.*?)</title>#is', $html, $m)) $title = self::clean($m[1]);
        $paras = self::bodyParagraphs($html);
        // Paragraf yoksa/azsa baslik hiyerarsisi (h1/h2) aciklamayi besler:
        // or. gorsel agirlikli sayfada "Site Hızı Optimizasyonu Nasıl Yapılır".
        $fallbacks = array_merge($paras, self::headings($html), [$title], array_map('strval', $extraFallbacks));

        $out = self::fit($primary, $fallbacks);
        if (mb_strlen($out) < self::MIN && $title !== '' && !str_contains(mb_strtolower($out), mb_strtolower(mb_substr($title, 0, 20)))) {
            $out = self::fit($out, [$title]);
        }
        return $out;
    }

    /** HTML'e yazilmis (ya da <head>'e eklenecek) aciklama. */
    public static function applyToHtml(string $html, array $extraFallbacks = []): string
    {
        $desc = self::fromHtml($html, $extraFallbacks);
        if ($desc === '') return $html;
        $esc = htmlspecialchars($desc, ENT_QUOTES, 'UTF-8');

        $count = 0;
        $html = (string)preg_replace_callback(
            '/<meta\b[^>]*\bname\s*=\s*["\']description["\'][^>]*>/i',
            static function (array $m) use ($esc): string {
                if (preg_match('/\bcontent\s*=\s*"[^"]*"/i', $m[0])) {
                    return (string)preg_replace('/\bcontent\s*=\s*"[^"]*"/i', 'content="' . $esc . '"', $m[0], 1);
                }
                if (preg_match("/\\bcontent\\s*=\\s*'[^']*'/i", $m[0])) {
                    return (string)preg_replace("/\\bcontent\\s*=\\s*'[^']*'/i", 'content="' . $esc . '"', $m[0], 1);
                }
                return (string)preg_replace('/\s*\/?>$/', ' content="' . $esc . '">', $m[0], 1);
            },
            $html,
            -1,
            $count
        );
        if ($count === 0) {
            $html = (string)preg_replace('/<head\b[^>]*>/i', '$0' . "\n    " . '<meta name="description" content="' . $esc . '">', $html, 1);
        }

        // og:description / twitter:description ayni metne esitlenir (bos ya da
        // eski aciklama kalmasin; sosyal paylasim ile arama sonucu tutarli olur).
        $html = (string)preg_replace_callback(
            '/<meta\b[^>]*\b(?:property\s*=\s*["\']og:description["\']|name\s*=\s*["\']twitter:description["\'])[^>]*>/i',
            static function (array $m) use ($esc): string {
                if (preg_match('/\bcontent\s*=\s*"[^"]*"/i', $m[0])) {
                    return (string)preg_replace('/\bcontent\s*=\s*"[^"]*"/i', 'content="' . $esc . '"', $m[0], 1);
                }
                if (preg_match("/\\bcontent\\s*=\\s*'[^']*'/i", $m[0])) {
                    return (string)preg_replace("/\\bcontent\\s*=\\s*'[^']*'/i", 'content="' . $esc . '"', $m[0], 1);
                }
                return $m[0];
            },
            $html
        );
        // og:description etiketi hic yoksa (tema basmamis) eklenir; boylece
        // sosyal paylasim aciklamasi da arama sonucuyla ayni metni tasir.
        if (!preg_match('/<meta\b[^>]*\bproperty\s*=\s*["\']og:description["\']/i', $html)) {
            $ogTag = '<meta property="og:description" content="' . $esc . '">';
            if (stripos($html, '</head>') !== false) {
                $html = (string)preg_replace_callback('#</head>#i', static fn(array $m): string => '    ' . $ogTag . "\n" . $m[0], $html, 1);
            } elseif (preg_match('/<head\b[^>]*>/i', $html)) {
                $html = (string)preg_replace_callback('/<head\b[^>]*>/i', static fn(array $m): string => $m[0] . "\n    " . $ogTag, $html, 1);
            }
        }
        return $html;
    }

    /** Verilen meta etiketinin content degeri (yoksa ''). */
    private static function metaContent(string $html, string $attr, string $value): string
    {
        $pat = '/<meta\b[^>]*\b' . preg_quote($attr, '/') . '\s*=\s*["\']' . preg_quote($value, '/') . '["\'][^>]*>/i';
        if (!preg_match($pat, $html, $m)) return '';
        $tag = $m[0];
        if (!preg_match('/\bcontent\s*=\s*"([^"]*)"/i', $tag, $cm) && !preg_match("/\\bcontent\\s*=\\s*'([^']*)'/i", $tag, $cm)) return '';
        return trim(html_entity_decode($cm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Govdeden anlamli paragraflar (baslik/menu/footer/script disi).
     * @return list<string>
     */
    private static function bodyParagraphs(string $html): array
    {
        $body = $html;
        if (preg_match('#<body\b[^>]*>(.*?)</body>#is', $html, $m)) $body = $m[1];
        $body = (string)preg_replace('#<(script|style|noscript|svg|template)\b[^>]*>.*?</\1>#is', ' ', $body);
        $body = (string)preg_replace('#<(header|nav|footer|aside)\b[^>]*>.*?</\1>#is', ' ', $body);
        $body = (string)preg_replace('#<([a-z0-9]+)\b[^>]*class\s*=\s*"[^"]*(?:skip-link|screen-reader-text|sr-only|menu-item|mega-menu|breadcrumb)[^"]*"[^>]*>.*?</\1>#is', ' ', $body);

        // Paragraflardan cumle cumle anlamli olanlari topla; arayuz etiketleri
        // ("Grid view", "Devamını oku", "Sepete ekle") aciklamaya girmesin.
        $ui = '/(grid view|list view|devamını oku|read more|add to cart|sepete ekle|sonuç gösteriliyor|tek bir sonuç|sonuç bulunamadı|post navigation|skip to content|opens in new window|çerez|cookie|gizlilik tercih|previous|next|önceki yazı|sonraki yazı|yorum yap|leave a reply|search for|ara…|tüm hakları saklıdır|©|şartlar ve koşullar)/iu';
        $sentences = [];
        $collect = static function (string $text) use (&$sentences, $ui): void {
            $text = self::clean($text);
            if ($text === '') return;
            foreach (preg_split('/(?<=[.!?…])\s+/u', $text) ?: [] as $sent) {
                $sent = trim($sent);
                if (mb_strlen($sent) < 35) continue;
                if (count(preg_split('/\s+/u', $sent) ?: []) < 6) continue;
                if (preg_match($ui, $sent)) continue;
                $sentences[] = $sent;
            }
        };
        if (preg_match_all('#<p\b[^>]*>(.*?)</p>#is', $body, $pm)) {
            foreach ($pm[1] as $p) {
                $collect((string)preg_replace('#<[^>]+>#', ' ', (string)$p));
                if (count($sentences) >= 6) break;
            }
        }
        if ($sentences === []) $collect($body);
        return array_values(array_unique($sentences));
    }

    /**
     * Govdedeki h1/h2 metinleri (menu/footer disi, 15+ karakter, tekrar yok).
     * @return list<string>
     */
    private static function headings(string $html): array
    {
        $body = $html;
        if (preg_match('#<body\b[^>]*>(.*?)</body>#is', $html, $m)) $body = $m[1];
        $body = (string)preg_replace('#<(script|style|noscript|svg|template)\b[^>]*>.*?</\1>#is', ' ', $body);
        $body = (string)preg_replace('#<(header|nav|footer|aside)\b[^>]*>.*?</\1>#is', ' ', $body);
        $out = [];
        if (preg_match_all('#<h[12]\b[^>]*>(.*?)</h[12]>#is', $body, $hm)) {
            foreach ($hm[1] as $h) {
                $t = self::clean((string)preg_replace('#<[^>]+>#', ' ', (string)$h));
                if (mb_strlen($t) < 15) continue;
                $out[mb_strtolower($t)] = $t;
                if (count($out) >= 4) break;
            }
        }
        return array_values($out);
    }

    /** Metni sinirda keser: once cumle sonu (>=60 karakter sonrasi), yoksa kelime siniri. */
    private static function trimTo(string $s, int $max): string
    {
        if (mb_strlen($s) <= $max) return $s;
        $cut = mb_substr($s, 0, $max + 1, 'UTF-8');
        if (preg_match('/^(.{60,}?[.!?…])(?:\s|$)/us', $cut, $m) && mb_strlen($m[1]) >= 60 && mb_strlen($m[1]) <= $max) {
            return rtrim($m[1]);
        }
        $sp = mb_strrpos($cut, ' ', 0, 'UTF-8');
        $out = ($sp !== false && $sp > 40) ? mb_substr($cut, 0, $sp, 'UTF-8') : mb_substr($s, 0, $max, 'UTF-8');
        return rtrim($out, " ,;:---");
    }
}
