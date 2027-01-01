<?php
declare(strict_types=1);

/** ThemePublisher concern: Content methods. */
trait ThemePublisherContentTrait
{
    /** @param array<string,mixed> $p */
    public function enrichPost(array $p, string $domain, array $site = []): array
    {
        $file = !empty($p['file']) ? (string)$p['file'] : ($p['slug'] . '.html');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', basename($file))) $file = $p['slug'] . '.html';
        $p['url'] = $domain . '/' . $this->prettyPath(basename($file));
        $p['file'] = basename($file);
        // SEO: şablonlarda link için uzantısız kök-göreli yol ({{ link }}).
        $p['link'] = '/' . $this->prettyPath(basename($file));
        $p['description'] = (string)($p['descr'] ?? '');
        $p['summary'] = (string)($p['descr'] ?? '');
        $p['cover_image'] = (string)($p['cover_image'] ?? '');
        $p['cover_alt'] = (string)($p['cover_alt'] ?? '');
        $ctok = $this->imageTokens($p['cover_image']);
        $p['cover_srcset'] = $ctok['srcset'];
        $p['cover_width'] = $ctok['width'];
        $p['cover_height'] = $ctok['height'];
        $p['published_at_formatted'] = tr_date_faz8($p['published_at'] ?? null);
        // Okuma suresi DB'den gelmiyorsa govdeden HESAPLANIR. Onceki hali
        // "words" ve "reading_min" alanlarina bagliydi; yazi API'si bunlari
        // spacesiz gonderince tum yazilar "1 dk" gorunuyordu (words=0).
        // Turkce karakterler icin str_word_count yerine whitespace paylasimi.
        if ((int)($p['words'] ?? 0) <= 0) {
            $plain = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($p['body'] ?? ''))));
            $p['words'] = $plain === '' ? 0 : count(preg_split('~ ~u', $plain));
        }
        if ((int)($p['reading_min'] ?? 0) <= 1 && (int)($p['words'] ?? 0) > 0) {
            // 200 kelime/dakika (Turkce okuma ortalami)
            $p['reading_min'] = max(1, (int)round(((int)$p['words']) / 200));
        }
        $p['reading_minutes'] = max(1, (int)($p['reading_min'] ?? 1));
        $p['reading_min'] = $p['reading_minutes'];
        // Sanitize edilmis govde: raw izni yalnizca bu alanlarda.
        $body = (string)($p['body'] ?? '');
        $bodyHtml = function_exists('clean_body') ? clean_body($body, true, true, true, true, true) : htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Govde isleme (kisa kod genisletme + altyazi sarma) tek kaynaktan gecmeli;
        // sablonlar body_html (eski ad post.body) kullanir. Doc sozlesmesi:
        // body_html == body (ayni icerik). Ayri kalmasi form shortcode'unun
        // yayinda genislememesi demek olur (gorunmez bosluk).
        $processed = $this->withCaptions($bodyHtml);
        $p['body_html'] = $processed;
        $p['body'] = $processed;
        $faqRaw = $p['faq'] ?? [];
        $faq = $faqRaw;
        if (is_string($faq)) $faq = json_decode($faq, true) ?: [];
        $p['faq_html'] = $this->faqHtml(is_array($faq) ? $faq : []);
        $p['faq_json'] = is_string($faqRaw) ? $faqRaw : json_encode($faqRaw, JSON_UNESCAPED_UNICODE);
        // Sema icin FAQ ciftleri: DB satirlari once, bossa govdedeki gorunur
        // akordeonlardan. postJsonLd() bu listeyi kullanir; `faq` alani
        // template icin HTML'e cevrilir.
        $faqPairs = SchemaService::faqPairs(is_array($faq) ? $faq : []);
        if ($faqPairs === []) $faqPairs = SchemaService::faqFromHtml($processed);
        $p['faq_pairs'] = $faqPairs;
        $p['faq'] = $p['faq_html'];
        $category = (string)($p['category'] ?? '');
        // Kategori sozlesmesi: `Sistem` -> noindex + sitemap disi (tesekkurler, yardimci sayfalar).
        $p['noindex'] = ($category === 'Sistem');
        $p['page_type'] = $this->pageType($category);
        $p['breadcrumb'] = $this->breadcrumbTrail($p, $domain);
        $p['children'] = $this->childPages($p, $domain);
        $p['facts'] = $this->pageFacts($p);
        // Sablon kompozisyon bayraklari (sablon ayni, gorunum tipe gore).
        $pt = $p['page_type'];
        $p['show_author'] = in_array($pt, ['insight', 'case'], true);
        $p['show_facts'] = ($pt === 'case' || $pt === 'service');
        $p['show_children'] = in_array($pt, ['hub', 'service', 'case'], true);
        $p['show_related'] = in_array($pt, ['insight', 'case'], true);
        $p['json_ld'] = $this->postJsonLd($p, $site);
        return $p;
    }

    /**
     * Tip-ozel alt blok verisi (sablon ayni, kompozisyon veriye gore degisir):
     * hub -> hizmet sayfalari; hizmet -> vaka kanitlari; vaka -> diger vakalar.
     * @param array<string,mixed> $p @return list<array{title:string,url:string,description:string,category:string}>
     */
    private function childPages(array $p, string $domain): array
    {
        $type = $this->pageType((string)($p['category'] ?? ''));
        $want = [];
        if ($type === 'hub') $want = ['Hizmet'];
        elseif ($type === 'service') $want = ['Vaka'];
        elseif ($type === 'case') $want = ['Vaka'];
        else return [];
        try {
            $in = implode(',', array_fill(0, count($want), '?'));
            $st = $this->pdo->prepare("SELECT id, title, descr, file, category FROM posts WHERE status = 'published' AND category IN ($in) ORDER BY id");
            $st->execute($want);
            $out = [];
            foreach ($st->fetchAll() as $r) {
                if ((int)($r['id'] ?? 0) === (int)($p['id'] ?? -1)) continue;
                $file = basename((string)($r['file'] ?? ''));
                if ($file === '') continue;
                $out[] = ['title' => (string)($r['title'] ?? ''), 'url' => $domain . '/' . $this->prettyPath($file), 'description' => (string)($r['descr'] ?? ''), 'category' => (string)($r['category'] ?? '')];
            }
            return array_slice($out, 0, 4);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Kuenye verisi: yalnizca gercek alanlar (vaka + hizmet).
     * @param array<string,mixed> $p @return list<array{label:string,value:string}>
     */
    private function pageFacts(array $p): array
    {
        $t = $this->pageType((string)($p['category'] ?? ''));
        if ($t !== 'case' && $t !== 'service') return [];
        return [
            ['label' => 'Tür', 'value' => $t === 'case' ? 'Vaka analizi' : 'Hizmet'],
            ['label' => 'Alan', 'value' => (string)($p['category'] ?? '')],
            ['label' => 'Yayın', 'value' => (string)($p['published_at_formatted'] ?? '')],
            ['label' => 'Okuma', 'value' => max(1, (int)($p['reading_minutes'] ?? 1)) . ' dakika'],
        ];
    }

    private function pageType(string $category): string
    {
        if ($category === 'Hizmet' || $category === 'Hizmetler') return 'service';
        if ($category === 'Marka Danışmanlığı') return 'hub';
        if ($category === 'Vaka') return 'case';
        if ($category === 'İçgörü') return 'insight';
        if ($category === 'Sistem') return 'system';
        if ($category === 'Kurumsal') return 'page';
        if ($category === '') return 'page';
        // Yakalanmis sitelerin blog yazilari kendi kategori adlarini tasir
        // (Saglik, SEO Calismalari, Bollard Aydinlatma...); bunlar yazi
        // oldugu icin Article semasi almalidir.
        return 'insight';
    }

    /** Sayfa CTA icerigi: dolu alan ozellestirir, bos alan varsayilana duser. */
    private function pageCta(array $pg): array
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = trim((string)($pg['cta_title'] ?? ''));
        $text = trim((string)($pg['cta_text'] ?? ''));
        $button = trim((string)($pg['cta_button'] ?? ''));
        $link = trim((string)($pg['cta_link'] ?? ''));
        return [
            'title_html' => $title !== '' ? $esc($title) : 'Sitenizin teknik SEO raporunu <span class="accent">ücretsiz</span> alın.',
            'text' => $text !== '' ? $text : 'Mini audit ile kaybın nerede olduğunu ilk kez net görün. Hiçbir yükümlülük yok.',
            'button' => $button !== '' ? $button : 'Analiz Talep Et',
            'link' => $link !== '' ? $link : 'kesif-gorusmesi',
        ];
    }

    /** Govde ozeti: siniri asarsa son kelime bitiminde keser, ... ekler. */
    private function wordExcerpt(string $text, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (mb_strlen($text) <= $limit) return $text;
        $cut = mb_substr($text, 0, $limit);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > (int)($limit * 0.5)) $cut = mb_substr($cut, 0, $sp);
        $cut = rtrim($cut, " ,;:");
        // Zaten nokta/ünlem ile bitiyorsa "..."" eklemeyelim ("...." olmasin).
        if (preg_match('/[.!?…]$/u', $cut)) return $cut;
        return $cut . '...';
    }

    /**
     * Tam belge sayfanin SEO aciklamasi: belgenin kendi meta description
     * icerigidir; yoksa og:description'a bakar.
     */
    private function documentDescription(string $body, string $fallback): string
    {
        foreach ([
            '/<meta\b[^>]*\bname=["\']description["\'][^>]*\bcontent=["\']([^"\']*)["\']/is',
            '/<meta\b[^>]*\bcontent=["\']([^"\']*)["\'][^>]*\bname=["\']description["\']/is',
            '/<meta\b[^>]*\bproperty=["\']og:description["\'][^>]*\bcontent=["\']([^"\']*)["\']/is',
            '/<meta\b[^>]*\bcontent=["\']([^"\']*)["\'][^>]*\bproperty=["\']og:description["\']/is',
        ] as $pat) {
            if (!preg_match_all($pat, $body, $mm)) continue;
            foreach ($mm[1] as $rawVal) {
                $cand = trim(html_entity_decode((string)$rawVal, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($cand === '') continue;
                // Govde tema sablonundan geldiyse meta icerigi cozulmemis
                // mustache etiketi olabilir ({{ page.description }}); kendini
                // gosteren degeri atla, sonraki eslesmeye/site aciklamasina dus.
                if (strpos($cand, '{{') !== false || strpos($cand, '}}') !== false) continue;
                return $cand;
            }
        }
        return $fallback;
    }

    /**
     * Govdeden temiz SEO ozeti: menü, ekran okuyucu (screen-reader-text /
     * skip-link) ve gizli (aria-hidden) bloklarla script/style/svg'yi atar;
     * once <p> paragraflarindan toplar, paragraf yoksa temiz metne duser.
     * Migrasyon govdeleri tam tema sayfasidir: metnin basi "Skip to content
     * ... page opens in new window" gibi menü/aria etiketleriyle doludur,
     * dogrudan strip_tags ozet cop uretiyordu (SEO denetimi: aciklama
     * "Skip to content X page opens in new window...").
     */
    private function bodyExcerpt(string $html, int $limit): string
    {
        $clean = (string)preg_replace('/<(script|style|noscript|svg|template|iframe)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $clean = (string)preg_replace('/<(header|nav|footer|aside)\b[^>]*>.*?<\/\1>/is', ' ', $clean);
        $clean = (string)preg_replace('/<(\w+)\b[^>]*class=["\'][^"\']*\b(?:screen-reader-text|skip-link)\b[^"\']*["\'][^>]*>.*?<\/\1>/is', ' ', $clean);
        $clean = (string)preg_replace('/<(\w+)\b[^>]*\baria-hidden=["\']true["\'][^>]*>.*?<\/\1>/is', ' ', $clean);

        $parts = [];
        $len = 0;
        if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $clean, $m)) {
            foreach ($m[1] as $pHtml) {
                $text = $this->plainText($pHtml);
                if (mb_strlen($text) < 20) continue;   // menü/etiket artigi
                $parts[] = $text;
                $len += mb_strlen($text) + 1;
                if ($len >= $limit) break;
            }
        }
        $text = $parts !== [] ? implode(' ', $parts) : $this->plainText($clean);
        return $this->wordExcerpt($text, $limit);
    }

    /** HTML'den duz metin: blok etiketleri bosluga doner, inline etiketler silinir; varliklar cozulur. */
    private function plainText(string $html): string
    {
        $html = (string)preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        // Blok etiketleri bosluk, inline etiketler (b, span, strong...) kaybolur:
        // "getiri<b>yi</b>" -> "getiriyi" (kelime ortadan bolunmesin).
        $html = (string)preg_replace('#</?(?:address|article|blockquote|br|dd|div|dl|dt|figcaption|figure|h[1-6]|hr|li|main|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul)\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Standart sayfa ciktisina editor SEO alanlarini uygular (gorunmez degisiklik):
     * - SSS doluysa FAQPage JSON-LD (</body> onune, yoksa sona eklenir).
     * - OG gorseli doluysa og:image + twitter:image degistirilir.
     * - no_index=1 ise robots index,follow -> noindex,nofollow olur.
     * Hicbiri dolu degilse HTML aynen doner.
     * @param array<string,mixed> $pg
     */
    private function applyPageSeo(string $html, array $pg, string $jsonLd = ''): string
    {
        // Canonical: tema basmadiysa (ozellikle basli basina HTML govdeden
        // uretilen document sayfalari) HayOS sayfanin kendi URL'sini yazar.
        // Mevcut canonical'a dokunulmaz. En basta calisir: asagidaki OG
        // varsayilan gorseli ve hreflang enjeksiyonu host'u canonical'dan turetir.
        $pgCanonical = trim((string)($pg['canonical'] ?? ''));
        if ($pgCanonical === '' && preg_match('#^https?://#i', trim((string)($pg['url'] ?? '')))) {
            $pgCanonical = trim((string)$pg['url']);
        }
        if ($pgCanonical !== '' && !preg_match('/<link\b[^>]*\brel=["\']canonical["\']/i', $html)) {
            $cTag = '<link rel="canonical" href="' . htmlspecialchars($pgCanonical, ENT_QUOTES, 'UTF-8') . '">';
            if (stripos($html, '</head>') !== false) {
                $html = (string)preg_replace_callback('#</head>#i', static fn(array $m): string => "    " . $cTag . "\n" . $m[0], $html, 1);
            } elseif (preg_match('/<head\b[^>]*>/i', $html)) {
                $html = (string)preg_replace_callback('/<head\b[^>]*>/i', static fn(array $m): string => $m[0] . "\n    " . $cTag, $html, 1);
            }
        }
        // H1 duzeni: tam 1 H1 kurali. Yakalanmis tam HTML govdelerde baslik
        // h2 olarak gelir (H1 yok) ya da tema basligi + govde basligi iki H1
        // uretir. Tekrarlar h2'ye indirilir, H1 hic yoksa ilk h2 terfi eder;
        // hic baslik yoksa sayfa basligindan H1 eklenir.
        $html = $this->normalizeHeadings($html, $pg);
        // Meta aciklama: tema bos biraktiysa ya da hic basmadiysa (arsiv
        // sablonlari) buradan yazilir; uzunluk/eksik duzeltmesi yayin sonunda
        // SeoDescription hattinda yapilir.
        $pgDescr = trim(html_entity_decode(strip_tags((string)($pg['description'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($pgDescr !== '') {
            $escD = htmlspecialchars($pgDescr, ENT_QUOTES, 'UTF-8');
            $descrCount = 0;
            $html = (string)preg_replace_callback('/<meta\b[^>]*\bname\s*=\s*["\']description["\'][^>]*>/i', static function (array $m) use ($escD): string {
                // Aciklama cagirandan geliyorsa (arsiv, yazilar sayfasi, 404)
                // HayOS'un metni temanin bayat degerini ezer.
                if (preg_match('/\bcontent\s*=\s*"[^"]*"/i', $m[0])) return (string)preg_replace('/\bcontent\s*=\s*"[^"]*"/i', 'content="' . $escD . '"', $m[0], 1);
                if (preg_match("/\\bcontent\\s*=\\s*'[^']*'/i", $m[0])) return (string)preg_replace("/\\bcontent\\s*=\\s*'[^']*'/i", 'content="' . $escD . '"', $m[0], 1);
                return (string)preg_replace('/\s*\/?>$/', ' content="' . $escD . '">', $m[0], 1);
            }, $html, -1, $descrCount);
            if ($descrCount === 0) {
                $html = (string)preg_replace('/<head\b[^>]*>/i', '$0' . "\n    " . '<meta name="description" content="' . $escD . '">', $html, 1);
            }
        }
        // Sema: tema JSON-LD basmadiysa HayOS basar (tek uretici SchemaService).
        $html = $this->injectJsonLd($html, $jsonLd);
        $faqRaw = (string)($pg['faq_json'] ?? $pg['faq'] ?? '');
        if ($faqRaw !== '' && $faqRaw !== '[]') {
            $dec = json_decode($faqRaw, true);
            $items = [];
            if (is_array($dec)) {
                foreach ($dec as $f) {
                    if (!is_array($f)) continue;
                    $q = trim((string)($f[0] ?? ''));
                    $a = trim((string)($f[1] ?? ''));
                    if ($q === '' || $a === '') continue;
                    $items[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
                    if (count($items) >= 10) break;
                }
            }
            if ($items !== [] && stripos($html, '"FAQPage"') === false) {
                $ld = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
                if (str_contains($html, '</body>')) $html = str_replace('</body>', $ld . '</body>', $html);
                else $html .= $ld;
            }
        }
        $og = trim((string)($pg['og_image'] ?? ''));
        $ogApplied = false;
        if ($og !== '') {
            $domain = '';
            if (preg_match('/<link rel="canonical" href="([^"]+)"/', $html, $m)) {
                $domain = (string)parse_url((string)$m[1], PHP_URL_SCHEME) . '://' . (string)parse_url((string)$m[1], PHP_URL_HOST);
            }
            if ($domain !== '' && $domain !== '://') {
                $abs = $domain . '/' . ltrim($og, '/');
                $replaced = 0;
                // Sabit bir URL'ye bagimli kalmak yerine temadaki og:image /
                // twitter:image meta'sinin icerigini adminin sectigi gorselle degistir.
                $html = (string)preg_replace_callback('/<meta[^>]+(?:property="og:image"|name="twitter:image")[^>]*>/i', static function (array $m) use ($abs, &$replaced): string {
                    $replaced++;
                    return (string)preg_replace('/content="([^"]*)"/', 'content="' . $abs . '"', $m[0], 1);
                }, $html);
                // Meta hic yoksa head'e standart og:image ekle.
                if ($replaced === 0 && strpos($html, 'property="og:image"') === false) {
                    $html = (string)preg_replace('/<head[^>]*>/', '$0' . "\n    " . '<meta property="og:image" content="' . $abs . '">', $html, 1);
                }
                $ogApplied = true;
            }
        }
        // Site geneli varsayilan paylasim gorseli: sayfada OG gorseli yoksa duser.
        $defaultOg = trim($this->siteSetting('seo_default_image'));
        if (!$ogApplied && $defaultOg !== '' && strpos($html, 'property="og:image"') === false) {
            $absOg = preg_match('#^https://#i', $defaultOg) ? $defaultOg : '';
            if ($absOg === '' && preg_match('/<link rel="canonical" href="([^"]+)"/', $html, $m) && ($host = parse_url((string)$m[1], PHP_URL_HOST))) {
                $absOg = (string)parse_url((string)$m[1], PHP_URL_SCHEME) . '://' . $host . '/' . ltrim($defaultOg, '/');
            }
            if ($absOg !== '') {
                $html = (string)preg_replace('/<head[^>]*>/', '$0' . "\n    " . '<meta property="og:image" content="' . htmlspecialchars($absOg, ENT_QUOTES, 'UTF-8') . '">', $html, 1);
            }
        }
        // Open Graph: tema eksik og:* alanlarini biraktiysa baslik, aciklama,
        // canonical URL ve gorsel (og_image > seo_default_image > kapak > logo)
        // HayOS tamamlar. Mevcut dolu og alanlarina dokunulmaz.
        $html = $this->ensureOgMeta($html, $pg, $pgDescr, $pgCanonical);
        // Sayfa bazli no_index veya site geneli arama kapatma (seo_robots=0).
        // Temada robots meta yoksa bile head'e noindex eklenir (varsayilan
        // davranis index'tir; kapatma ancak acik meta ile garanti olur).
        if (!empty($pg['no_index']) || $this->siteSetting('seo_robots') === '0') {
            $robotsCount = 0;
            $robotsHtml = (string)preg_replace('/<meta\b[^>]*\bname=["\']robots["\'][^>]*>/i', '<meta name="robots" content="noindex, nofollow">', $html, 1, $robotsCount);
            if ($robotsHtml !== '') $html = $robotsHtml;
            if ($robotsCount === 0) {
                $html = (string)preg_replace('/<head[^>]*>/', '$0' . "\n    " . '<meta name="robots" content="noindex, nofollow">', $html, 1);
            }
        }
        // hreflang: sayfanin ceviri varyantlari varsa (3+ kayit: kendisi +
        // ceviriler + x-default) karsilikli alternate linkler head'e yazilir.
        if (isset($pg['hreflangs']) && is_array($pg['hreflangs'])) {
            $html = $this->injectHreflangs($html, $pg['hreflangs']);
        }
        // GA4: site ayarinda G-... kimligi varsa gtag.js head'e eklenir
        // (tema snippet'i tasimiyorsa; mevcut ayni kimlik varsa tekrar yazilmaz).
        $html = $this->ensureGa4Tag($html);
        return $html;
    }

    /** Site ayarindaki GA4 olcum kimligi icin gtag snippet'ini head'e ekler. */
    private function ensureGa4Tag(string $html): string
    {
        if ($this->siteSetting('feature_analytics') === '0') return $html;
        $ga = trim($this->siteSetting('ga_id'));
        if (!preg_match('/^G-[A-Z0-9]{4,}$/', $ga)) return $html;
        // Tema ayni kimlikle gtag.js'yi zaten basmissa tekrar eklemeyiz; yalniz
        // meta ga-id tasiyan temalarda (gtag betigi yok) snippet eklenir.
        if (stripos($html, 'googletagmanager.com/gtag/js') !== false && stripos($html, $ga) !== false) return $html;
        if (stripos($html, '<head') === false) return $html;
        $snippet = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . '"></script>' . "\n"
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',\'' . $ga . '\');</script>';
        if (stripos($html, '</head>') !== false) {
            return (string)preg_replace_callback('#</head>#i', static fn(array $m): string => "    " . $snippet . "\n" . $m[0], $html, 1);
        }
        return (string)preg_replace('/<head\b[^>]*>/i', '$0' . "\n    " . $snippet, $html, 1);
    }

    /**
     * Eksik Open Graph etiketlerini tamamlar: og:title, og:description,
     * og:url, og:image. Dolu olan mevcut alanlar korunur.
     * @param array<string,mixed> $pg
     */
    private function ensureOgMeta(string $html, array $pg, string $pgDescr, string $pgCanonical): string
    {
        if (stripos($html, '<head') === false) return $html;
        $have = [];
        if (preg_match_all('/<meta\b[^>]*\bproperty=["\']og:(title|description|url|image)["\'][^>]*>/i', $html, $m)) {
            foreach ($m[1] as $i => $k) {
                if (preg_match('/\bcontent=["\']([^"\']*)["\']/i', $m[0][$i], $cm) && trim($cm[1]) !== '') $have[strtolower((string)$k)] = trim($cm[1]);
            }
        }
        if (preg_match_all('/<meta\b[^>]*\bcontent=["\']([^"\']*)["\'][^>]*\bproperty=["\']og:(title|description|url|image)["\'][^>]*>/i', $html, $m2)) {
            foreach ($m2[2] as $i => $k) {
                $k = strtolower((string)$k);
                if (!isset($have[$k]) && trim($m2[1][$i]) !== '') $have[$k] = trim($m2[1][$i]);
            }
        }
        // Canonical ve koken (goreli gorsel URL'sini mutlaklastirmak icin).
        $canonical = $pgCanonical;
        if (preg_match('/<link\b[^>]*\brel=["\']canonical["\'][^>]*\bhref=["\']([^"\']+)["\']/i', $html, $cm)) $canonical = (string)$cm[1];
        elseif (preg_match('/<link\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*\brel=["\']canonical["\']/i', $html, $cm)) $canonical = (string)$cm[1];
        $origin = '';
        if ($canonical !== '' && preg_match('#^https?://#i', $canonical)) {
            $h = parse_url($canonical, PHP_URL_HOST);
            if ($h) $origin = (string)parse_url($canonical, PHP_URL_SCHEME) . '://' . $h;
        }
        $vals = [];
        if (empty($have['title'])) {
            $t = '';
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
                $t = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($t === '') $t = trim((string)($pg['meta_title'] ?? $pg['title'] ?? ''));
            if ($t !== '') $vals['title'] = $t;
        }
        if (empty($have['description'])) {
            $d = $pgDescr;
            if ($d === '' && preg_match('/<meta\b[^>]*\bname=["\']description["\'][^>]*\bcontent=["\']([^"\']*)["\']/i', $html, $dm)) {
                $d = trim(html_entity_decode($dm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            // Meta aciklama yayin sonunda (SeoDescription) uretilebiliyor; o
            // ana kadar sayfanin kendi alanlarindan ozet cikar.
            if ($d === '') $d = trim((string)($pg['meta_description'] ?? ''));
            if ($d === '') $d = trim((string)($pg['ozet'] ?? ''));
            if ($d === '') $d = trim((string)($pg['short'] ?? ''));
            if ($d === '') $d = trim((string)($pg['descr'] ?? ''));
            if ($d === '') $d = trim((string)$this->siteSetting('site_description'));
            if ($d !== '') $vals['description'] = $d;
        }
        if (empty($have['url']) && $canonical !== '' && preg_match('#^https?://#i', $canonical)) $vals['url'] = $canonical;
        if (empty($have['image'])) {
            $img = trim((string)($pg['og_image'] ?? ''));
            if ($img === '') $img = trim((string)$this->siteSetting('seo_default_image'));
            if ($img === '') $img = trim((string)($pg['cover_image'] ?? ''));
            if ($img === '') $img = trim((string)$this->siteSetting('logo'));
            if ($img !== '') {
                if (preg_match('#^https?://#i', $img)) $vals['image'] = $img;
                elseif ($origin !== '' && !preg_match('/\.svg(#|\?|$)/i', $img)) $vals['image'] = $origin . '/' . ltrim($img, '/');
            }
        }
        $add = '';
        foreach (['title', 'description', 'url', 'image'] as $k) {
            if (!isset($vals[$k]) || $vals[$k] === '') continue;
            $add .= "\n    " . '<meta property="og:' . $k . '" content="' . htmlspecialchars($vals[$k], ENT_QUOTES, 'UTF-8') . '">';
        }
        if ($add === '') return $html;
        return (string)preg_replace_callback('/<\/head>/i', static fn(array $m): string => $add . "\n" . $m[0], $html, 1);
    }

    /**
     * H1 duzenini tam 1'e getirir:
     * - Birden fazla H1 varsa sonrakiler H2'ye indirilir (attr/class korunur).
     * - H1 yoksa ilk H2 H1'e terfi edilir (attr/class korunur).
     * - Hic H1/H2 yoksa sayfa basligi <main> ya da <body> basina H1 olarak eklenir.
     * @param array<string,mixed> $pg
     */
    private function normalizeHeadings(string $html, array $pg): string
    {
        if ($html === '' || stripos($html, '<html') === false) return $html;
        $count = preg_match_all('/<h1\b[^>]*>.*?<\/h1>/is', $html);
        if ($count === false) return $html;
        if ($count > 1) {
            $seenOpen = 0;
            $out = (string)preg_replace_callback('/<h1(\b[^>]*)>/i', static function (array $m) use (&$seenOpen): string {
                $seenOpen++;
                return $seenOpen === 1 ? $m[0] : '<h2' . $m[1] . '>';
            }, $html);
            $seenClose = 0;
            return (string)preg_replace_callback('#</h1>#i', static function (array $m) use (&$seenClose): string {
                $seenClose++;
                return $seenClose === 1 ? '</h1>' : '</h2>';
            }, $out);
        }
        if ($count === 1) return $html;
        // H1 yok: ilk H2'yi terfi ettir
        $promoted = 0;
        $out = (string)preg_replace_callback('/<h2(\b[^>]*)>(.*?)<\/h2>/is', static function (array $m) use (&$promoted): string {
            if ($promoted > 0) return $m[0];
            $promoted++;
            return '<h1' . $m[1] . '>' . $m[2] . '</h1>';
        }, $html, 1);
        if ($promoted > 0) return $out;
        // H1/H2 yok: sayfa basligindan gorunur H1 uret
        $title = trim((string)($pg['h1'] ?? $pg['title'] ?? ''));
        if ($title === '') return $html;
        $siteName = trim((string)$this->siteSetting('site_name'));
        if ($siteName !== '') {
            foreach ([' - ', ' – ', ' | '] as $sep) {
                $suf = $sep . $siteName;
                if (mb_strlen($title) > mb_strlen($suf) && mb_substr($title, -mb_strlen($suf)) === $suf) {
                    $title = rtrim(mb_substr($title, 0, -mb_strlen($suf)));
                    break;
                }
            }
        }
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? $title);
        if ($title === '') return $html;
        $tag = '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>';
        if (preg_match('/<main\b[^>]*>/i', $html)) {
            return (string)preg_replace('/<main\b[^>]*>/i', '$0' . "\n    " . $tag, $html, 1);
        }
        if (preg_match('/<body\b[^>]*>/i', $html)) {
            return (string)preg_replace('/<body\b[^>]*>/i', '$0' . "\n" . $tag, $html, 1);
        }
        return $html;
    }

    /**
     * Ceviri varyantlari olan sayfaya hreflang alternate linklerini yazar.
     * Sablonun bastigi eski hreflang linkleri temizlenir; canonical'in hemen
     * altina eklenir (yoksa <head> acilisindan sonra).
     * @param array<int,array{lang?:string,href?:string}> $hls
     */
    private function injectHreflangs(string $html, array $hls): string
    {
        // 3'ten az kayit (kendisi + x-default) = cevirisi yok, link gerekmez.
        if (count($hls) < 3) return $html;
        $tags = '';
        foreach ($hls as $h) {
            $lang = trim((string)($h['lang'] ?? ''));
            $href = trim((string)($h['href'] ?? ''));
            if ($lang === '' || $href === '') continue;
            $tags .= "\n    " . '<link rel="alternate" hreflang="' . htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') . '" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
        }
        if ($tags === '') return $html;
        // Sablonun eski hreflang satirlari varsa kaldir (yalnizca head ici degil,
        // tum dokuman guvenli: hreflang sadece head'de olur).
        $html = (string)preg_replace('/[ \t]*<link\b[^>]*\bhreflang\s*=[^>]*>\s*\n?/i', '', $html);
        if (preg_match('/<link\b[^>]*\brel=["\']canonical["\'][^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = (int)$m[0][1] + strlen((string)$m[0][0]);
            return substr($html, 0, $pos) . $tags . substr($html, $pos);
        }
        return (string)preg_replace('/<head\b[^>]*>/i', '$0' . $tags, $html, 1);
    }

    /**
     * Tema JSON-LD basmadiysa (ya da tema sablonunda `{{{ page.json_ld }}}`
     * yoksa) HayOS'un urettigi grafigi <head>'e kendisi ekler. Boylece sema
     * "tema dogru yazdi mi" sansina kalmaz. Mevcut bir ld+json blogu varsa
     * dokunulmaz (cift sema uretilmez; eksik tipi SeoGate raporlar).
     */
    private function injectJsonLd(string $html, string $jsonLd): string
    {
        $jsonLd = trim($jsonLd);
        if ($jsonLd === '' || stripos($html, 'application/ld+json') !== false) return $html;
        if (json_decode($jsonLd, true) === null) return $html;
        $tag = '<script type="application/ld+json">' . $jsonLd . '</script>';
        if (stripos($html, '</head>') !== false) {
            return (string)preg_replace('#</head>#i', $tag . "\n" . '</head>', $html, 1);
        }
        if (stripos($html, '</body>') !== false) {
            return (string)preg_replace('#</body>#i', $tag . "\n" . '</body>', $html, 1);
        }
        return $html . $tag;
    }

    /** Yazi SEO hatti (sayfa SEO hatti + ozel meta baslik + sema enjeksiyonu). */
    private function applyPostSeo(string $html, array $p, string $metaTitle, string $jsonLd = ''): string
    {
        $html = $this->applyPageSeo($html, $p, $jsonLd);
        if ($metaTitle !== '' && str_contains($html, '</title>')) {
            $html = (string)preg_replace('/<title>.*?<\/title>/s', '<title>' . htmlspecialchars($metaTitle, ENT_QUOTES, 'UTF-8') . '</title>', $html, 1);
        }
        return $html;
    }

    /** @param array<string,mixed> $p @return list<array{label:string,url:string}> */
    private function breadcrumbTrail(array $p, string $domain): array
    {
        $home = ['label' => 'Ana Sayfa', 'url' => $domain . '/'];
        $parents = [];
        switch ((string)($p['category'] ?? '')) {
            case 'Hizmet':
                $parents[] = ['label' => 'Marka Danışmanlığı', 'url' => $domain . '/marka-danismanligi'];
                break;
            case 'Vaka':
                $parents[] = ['label' => 'Çalışmalar', 'url' => $domain . '/calismalar'];
                break;
            case 'İçgörü':
                $parents[] = ['label' => 'İçgörüler', 'url' => $domain . '/' . $this->prettyPath($this->postsFile())];
                break;
        }
        $trail = array_merge([$home], $parents);
        $trail[] = ['label' => (string)($p['title'] ?? ''), 'url' => $domain . '/' . $this->prettyPath(basename((string)($p['file'] ?? '')))];
        return $trail;
    }

    /** @param list<array{0:mixed,1:mixed}>|array $faq */
    /** Sayfa bolumleri (blocks JSON) -> govde HTML. Tipler: baslik, metin,
     *  gorsel, dugme, ayrac, bosluk, sss, cta. Metinler kacar, HTML alanlar
     *  yonetici guven sinirindadir (govde ile ayni). */
    /** Sayfa bolumleri -> govde HTML. Sekil: {rows:[{layout, columns:[[el]]}]}
     *  ya da eski duz liste (sarilir). Tipler: baslik, metin, gorsel, dugme,
     *  ayrac, bosluk, sss, cta, bilgi. Metinler kacar, HTML alanlar yonetici
     *  guven sinirindadir (govde ile ayni). */
    private function renderBlocks($blocks): string
    {
        if (is_string($blocks)) $blocks = json_decode($blocks, true) ?: [];
        if (!is_array($blocks)) return '';
        if (array_is_list($blocks)) $blocks = ['rows' => [['id' => 'r1', 'layout' => '1', 'columns' => [$blocks]]]];
        $rows = isset($blocks['rows']) && is_array($blocks['rows']) ? $blocks['rows'] : [];
        $out = '';
        foreach (array_slice(array_values($rows), 0, 20) as $row) {
            if (!is_array($row)) continue;
            $layout = (string)($row['layout'] ?? '1');
            $colCount = substr_count($layout, '+') + 1;
            $cols = isset($row['columns']) && is_array($row['columns']) ? array_values($row['columns']) : [];
            $colHtml = '';
            for ($ci = 0; $ci < $colCount; $ci++) {
                $els = isset($cols[$ci]) && is_array($cols[$ci]) ? $cols[$ci] : [];
                $inner = '';
                foreach ($els as $blk) $inner .= $this->renderBlockEl($blk);
                $colHtml .= '<div class="pg-col">' . $inner . '</div>';
            }
            $out .= '<div class="pg-row pg-cols-' . $colCount . '" data-layout="' . htmlspecialchars($layout, ENT_QUOTES, 'UTF-8') . '">' . $colHtml . '</div>';
        }
        return $out;
    }

    /** Tek oge -> HTML (renderBlocks icinden). */
    private function renderBlockEl($blk): string
    {
        if (!is_array($blk)) return '';
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $type = (string)($blk['type'] ?? '');
        $d = is_array($blk['data'] ?? null) ? $blk['data'] : [];
        switch ($type) {
            case 'baslik':
                $lvl = min(4, max(2, (int)($d['seviye'] ?? 2)));
                $t = trim((string)($d['metin'] ?? ''));
                if ($t === '') return '';
                return '<div class="pg-block pg-baslik"><h' . $lvl . '>' . $e($t) . '</h' . $lvl . '></div>';
            case 'metin':
                $h = trim((string)($d['html'] ?? ''));
                if ($h === '') return '';
                return '<div class="pg-block pg-metin">' . $this->withCaptions($h) . '</div>';
            case 'gorsel':
                $src = trim((string)($d['src'] ?? ''));
                if ($src === '' || str_contains($src, '..') || preg_match('/[<>"\s]/', $src)) return '';
                return '<div class="pg-block pg-gorsel"><img src="' . $e($src) . '" alt="' . $e((string)($d['alt'] ?? '')) . '" loading="lazy"></div>';
            case 'dugme':
                $t = trim((string)($d['metin'] ?? ''));
                $href = trim((string)($d['href'] ?? ''));
                if ($t === '' || $href === '' || str_contains($href, '..') || preg_match('/["<>\s]/', $href)) return '';
                return '<div class="pg-block pg-dugme"><a class="pg-btn" href="' . $e($href) . '">' . $e($t) . '</a></div>';
            case 'ayrac':
                return '<div class="pg-block pg-ayrac"><hr></div>';
            case 'bosluk':
                $h = min(200, max(8, (int)($d['yukseklik'] ?? 32)));
                return '<div class="pg-block pg-bosluk" style="height:' . $h . 'px" aria-hidden="true"></div>';
            case 'sss':
                $items = is_array($d['ogeler'] ?? null) ? $d['ogeler'] : [];
                $lis = '';
                foreach (array_slice($items, 0, 10) as $qa) {
                    if (!is_array($qa)) continue;
                    $q = trim((string)($qa[0] ?? ''));
                    $a = trim((string)($qa[1] ?? ''));
                    if ($q === '' || $a === '') continue;
                    $lis .= '<details class="pg-sss-oge"><summary>' . $e($q) . '</summary><div>' . $e($a) . '</div></details>';
                }
                if ($lis === '') return '';
                return '<div class="pg-block pg-sss">' . $lis . '</div>';
            case 'cta':
                $t = trim((string)($d['baslik'] ?? ''));
                $href = trim((string)($d['href'] ?? ''));
                if ($href !== '' && (str_contains($href, '..') || preg_match('/["<>\s]/', $href))) return '';
                $h = '<div class="pg-block pg-cta"><div class="pg-cta-kutu">';
                if ($t !== '') $h .= '<h3>' . $e($t) . '</h3>';
                $a = trim((string)($d['aciklama'] ?? ''));
                if ($a !== '') $h .= '<p>' . $e($a) . '</p>';
                $b = trim((string)($d['dugme'] ?? ''));
                if ($b !== '' && $href !== '') $h .= '<a class="pg-btn" href="' . $e($href) . '">' . $e($b) . '</a>';
                return $h . '</div></div>';
            case 'bilgi':
                $t = trim((string)($d['baslik'] ?? ''));
                $m = trim((string)($d['metin'] ?? ''));
                if ($t === '' && $m === '') return '';
                $h = '<div class="pg-block pg-bilgi"><div class="pg-bilgi-kutu">';
                if ($t !== '') $h .= '<h4>' . $e($t) . '</h4>';
                if ($m !== '') $h .= '<p>' . $e($m) . '</p>';
                return $h . '</div></div>';
        }
        return '';
    }

    private function faqHtml(array $faq): string
    {
        if (!$faq) return '';
        // Tema deseni (kd-acc): numarali akordeon, stil site.css'te hazir.
        $chevron = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';
        $out = '';
        $i = 0;
        foreach ($faq as $f) {
            if (!is_array($f)) continue;
            $q = htmlspecialchars(trim((string)($f[0] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $a = htmlspecialchars(trim((string)($f[1] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($q === '' || $a === '') continue;
            $i++;
            $out .= '<details class="kd-acc"><summary><span class="n">S' . $i . '</span>' . $q . $chevron . '</summary><div class="body">' . $a . '</div></details>';
        }
        return $out;
    }

    /** @param array<string,mixed> $p @param array<string,mixed> $site @return string JSON */
    private function postJsonLd(array $p, array $site = []): string
    {
        return SchemaService::encode(SchemaService::postGraph($p, $site));
    }

    /** @param array<string,mixed>|null $manifest */
    /**
     * Alt dizine yazilan sayfalarda (ornegin kategori/<slug>.html) koklu
     * asset ve sayfa baglantilarini oneke cevirir. Temalar bazen
     * href="assets/css/site.css" yazar; kok dizinde tesadufen calisir ama
     * /kategori/ altinda /kategori/assets/... olarak cozulup 404 verir.
     * Mutlak (http/https, //, /), koklu (../, ./) ve ozel semali degerler
     * degistirilmez.
     */
    /**
     * Kategori arsivi meta aciklamasi: kisa "X kategorisindeki yazilar."
     * (30-50 karakter) SEO alt sinirinin (70) altinda kaliyordu; site adi ve
     * aciklayici kuyrukla hedef araliga (70-155) cekilir.
     */
    private function categoryDescription(string $cname, string $siteName, string $siteDesc): string
    {
        $cname = trim($cname);
        $siteName = trim($siteName);
        $base = $cname . ' kategorisindeki tüm yazılar'
            . ($siteName !== '' ? ': ' . $siteName . ' blogunda' : ':')
            . ' bu konuda uzman bilgiler, pratik öneriler ve güncel gelişmeler.';
        $len = mb_strlen($base);
        if ($len > 155) {
            $base = $cname . ' kategorisindeki yazılar: uzman bilgiler, pratik öneriler ve güncel gelişmeler.';
            $len = mb_strlen($base);
        }
        if ($len < 70 && trim($siteDesc) !== '') {
            $cand = trim($base . ' ' . trim($siteDesc));
            if (mb_strlen($cand) >= 70 && mb_strlen($cand) <= 155) $base = $cand;
        }
        return $base;
    }
}
