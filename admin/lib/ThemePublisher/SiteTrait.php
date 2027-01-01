<?php
declare(strict_types=1);

/** ThemePublisher concern: Site methods. */
trait ThemePublisherSiteTrait
{
    /** Iletisim/sosyal: ayar degeri, bos ise tema varsayilani. Tirnak/aci
     *  parantez kirpilir (href ve JSON-LD icinde guvenli kalsin). */
    private function siteContact(array $settings): array
    {
        $clean = static fn(string $s): string => trim(str_replace(['"', '<', '>'], '', $s));
        $email = $clean((string)($settings['email'] ?? ''));
        $phone = $clean((string)($settings['phone'] ?? ''));
        if ($phone === '') $phone = '+90 551 169 50 52';
        return [
            'email' => $email !== '' ? $email : 'hi@yusufalbayrak.dev',
            'phone' => $phone,
            'phone_href' => 'tel:' . preg_replace('/[^\d+]/', '', $phone),
            'location' => ($location = $clean((string)($settings['location'] ?? ''))) !== '' ? $location : 'Ankara, Türkiye',
        ];
    }

    /** JSON-LD sameAs listesi: [{url, last}] (bos liste de gecerli JSON). */
    private function socialList(array $settings): array
    {
        $out = [];
        foreach (['social_x', 'social_linkedin', 'social_instagram'] as $key) {
            $url = trim((string)($settings[$key] ?? ''));
            if ($url !== '') $out[] = ['url' => $url];
        }
        foreach ($out as $i => &$row) $row['last'] = ($i === count($out) - 1);
        unset($row);
        return $out;
    }

    /** Ozellik bayragi (settings feature_*): kayit yoksa varsayilan gecerli. */
    private function flag(string $key, bool $default = true): bool
    {
        if (function_exists('feature_enabled')) return feature_enabled($this->pdo, $key, $default);
        try {
            $st = $this->pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            if ($v === false || $v === null || $v === '') return $default;
            return (string)$v === '1';
        } catch (Throwable $e) {
            return $default;
        }
    }

    /** Sabit sayfa secimi (settings static_page_*): yayinlanmis sayfa satiri, yoksa null. */
    private function staticPage(string $key, array $pages): ?array
    {
        try {
            $st = $this->pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            $id = is_numeric($v) ? (int)$v : 0;
            if ($id <= 0) return null;
            foreach ($pages as $pg) {
                if ((int)($pg['id'] ?? 0) === $id && ($pg['status'] ?? '') === 'published') return $pg;
            }
            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Ayarlarda secili anasayfa (static_page_home): yayinlanmis sayfa id'si, yoksa 0. */
    private function homepageId(): int
    {
        try {
            $v = $this->pdo->query("SELECT v FROM settings WHERE k = 'static_page_home' LIMIT 1")->fetchColumn();
            $id = is_numeric($v) ? (int)$v : 0;
            if ($id <= 0) return 0;
            $st = $this->pdo->prepare('SELECT status FROM pages WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            return $st->fetchColumn() === 'published' ? $id : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * <title> normalizasyonu: 25-65 karakter araligina getirir (SeoTitle).
     * Migrasyon sayfalarinda baslik yalniz sayfa adi olabiliyor ("İletişim");
     * SeoAudit/SeoGate bunu "baslik uzunlugu" diye isaretliyordu.
     */
    private function fitSeoTitle(string $title, array $siteData): string
    {
        $tag = trim((string)($siteData['site']['description'] ?? ''));
        if ($tag === '') $tag = trim((string)($siteData['site']['tagline'] ?? ''));
        return SeoTitle::fit($title, (string)($siteData['site']['name'] ?? ''), $tag);
    }

    /** Sayfa gorunum verisi: page.html sablonuna gomulen alanlar (slug + anasayfa ortak). */
    private function pageView(array $pg, array $siteData, string $domain, string $canonical): array
    {
        $metaTitle = trim((string)($pg['meta_title'] ?? ''));
        $metaDescr = trim((string)($pg['meta_description'] ?? ''));
        $ffaq = $pg['faq'] ?? [];
        if (is_string($ffaq)) $ffaq = json_decode($ffaq, true) ?: [];
        if (!is_array($ffaq)) $ffaq = [];
        $bodyHtml = ($pg['template'] ?? null) === 'document' ? (string)($pg['body'] ?? '') : (($pg['template'] ?? null) === 'blocks' ? $this->renderBlocks($pg['blocks'] ?? []) : $this->withCaptions((string)($pg['body'] ?? '')));
        // FAQ semasi: DB satirlari once; bossa govdedeki gorunur <details>
        // akordeonlarindan turetilir (icerige gomulmus SSS de semaya girer).
        $faqPairs = SchemaService::faqPairs($ffaq);
        if ($faqPairs === []) $faqPairs = SchemaService::faqFromHtml($bodyHtml);
        $pgLd = $pg;
        $pgLd['faq_pairs'] = $faqPairs;
        // BreadcrumbList semasi: kirinti zinciri DB satirinda yok, pageView
        // hesaplar; semaya da ayni zincir verilmezse BreadcrumbList hic cikmazdi.
        $crumbs = $this->breadcrumbFor($pg, $siteData);
        $pgLd['breadcrumb'] = $crumbs;
        // Kapak gorseli: gercek olcu + varyantlardan srcset (CLS 0).
        $coverTokens = $this->imageTokens((string)($pg['cover_image'] ?? ''));
        return array_merge($siteData['page'], [
            'slug' => (string)($pg['slug'] ?? ''),
            // title: <title>/OG icin SEO basligi (marka ekli olabilir, 25-65 araligina oturtulur).
            // h1: sayfanin DUZ adi; h1 etiketi marka ekli basligi gosteriyordu.
            'title' => $this->fitSeoTitle($metaTitle !== '' ? $metaTitle : (string)$pg['title'], $siteData),
            'h1' => trim((string)($pg['title'] ?? '')),
            'description' => $metaDescr !== '' ? $metaDescr : $pg['description'],
            'canonical' => $canonical,
            // Ceviri varyantlari: applyPageSeo bunlari hreflang linki olarak basar.
            'hreflangs' => $this->hreflangs($pg, $siteData),
            'hero_title' => trim((string)($pg['hero_title'] ?? '')),
            'hero_subtitle' => trim((string)($pg['hero_subtitle'] ?? '')),
            'body' => $bodyHtml,
            'cover_image' => (string)($pg['cover_image'] ?? ''),
            'cover_alt' => (string)($pg['cover_alt'] ?? ''),
            'cover_srcset' => $coverTokens['srcset'],
            'cover_width' => $coverTokens['width'],
            'cover_height' => $coverTokens['height'],
            'faq_html' => $this->faqHtml($ffaq),
            'has_faq' => $ffaq !== [],
            'show_cta' => ((int)($pg['cta_show'] ?? 1)) === 1,
            'cta' => $this->pageCta($pg),
            'breadcrumb' => $crumbs,
            'json_ld' => $this->pageJsonLd($pgLd, $siteData, $canonical),
        ]);
    }

    /**
     * Yerel is dugumu (schema.org LocalBusiness): adres, koordinat, calisma
     * saatleri, iletişim ve sosyal hesaplar.
     *
     * Ayarlardan okunur; site adi + alan adi varsa her zaman uretilir.
     * Yapilandirilmis alanlar (address_*, geo_*, opening_hours, price_range,
     * area_served) settings tablosunda opsiyoneldir; yoksa dugumden bos
     * alan olarak cikmaz (schema.org'ta bos alan gurultudur).
     *
     * @param array<string,mixed> $site
     * @return array<string,mixed>|null
     */
    private function localBusinessNode(array $site): ?array
    {
        // Sema uretimi SchemaService'te tektir (HayOS semayi uretir, tema yazmaz).
        return SchemaService::organizationNode($site);
    }

    /**
     * Aktif şubeler (locations tablosu). Tablo yoksa (eski kurulum) boş dizi:
     * tek adresli siteler eskisi gibi settings üzerinden çalışır.
     * @return list<array<string,mixed>>
     */
    private function loadLocations(): array
    {
        try {
            return $this->pdo->query(
                "SELECT id, name, slug, street, locality, region, postal_code, country, lat, lng, phone, email, opening_hours, is_primary, active, sort_order"
                . " FROM locations WHERE active = 1 ORDER BY is_primary DESC, sort_order ASC, id ASC"
            )->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * "Pzt-Cum 08:00-18:00; Cmt 09:00-13:00" bicimini
     * OpeningHoursSpecification listesine cevirir. Ingilizce kisaltilmalar
     * (Mon-Fri) da kabul edilir. Gecersiz satir sessizce atlanir: saat
     * bilgisi yanlis yazilmis bir schema'dan iyi degildir.
     *
     * @return list<array<string,mixed>>
     */
    private function openingHours(string $raw): array
    {
        return SchemaService::openingHours($raw);
    }

    /** "8:00" -> "08:00"; gecersizse ''. */
    private function hhmm(string $t): string
    {
        return SchemaService::hhmm($t);
    }

    /**
     * Sayisal degeri aralik kontrolunden gecirir; gecersizse null.
     */
    private function decimalInRange(mixed $v, float $min, float $max): ?float
    {
        return SchemaService::decimalInRange($v, $min, $max);
    }

    /**
     * Yerel varlik yolunu alan adi ile mutlak URL'e cevirir.
     * Uzak URL yalnizca https ise korunur; `..` iceren yol reddedilir.
     */
    private function absoluteAssetUrl(string $path, string $domain): string
    {
        return SchemaService::absoluteAssetUrl($path, $domain);
    }

    /**
     * Sayfa icin schema.org grafigi: WebPage + BreadcrumbList (+ FAQPage).
     * Yazi tarafi postJsonLd() ile ayni sozlesmeyi paylasir; sayfa sablonu
     * `{{{ page.json_ld }}}` ile basar. Ustune yazilabilir ham JSON-LD icin
     * `page.raw_json_ld` ayri bir alandir.
     *
     * @param array<string,mixed> $pg @param array<string,mixed> $siteData
     */
    private function pageJsonLd(array $pg, array $siteData, string $canonical): string
    {
        return SchemaService::encode(SchemaService::pageGraph($pg, $siteData, $canonical));
    }

    /**
     * Sayfanin yayinlanmis ebeveyn zinciri (kok -> onceki). Guncel sayfa
     * haric tutulur; MustacheLite en sonda kendi sayfasini ekler. Hiyerarsi
     * yoksa bos liste doner ($page.breadcrumb ile kodlanmistir).
     * @param array<string,mixed> $pg @param array<string,mixed> $siteData
     * @return list<array{title:string,url:string}>
     */
    private function breadcrumbFor(array $pg, array $siteData): array
    {
        $byId = [];
        foreach (($siteData['pages'] ?? []) as $row) {
            if (is_array($row) && isset($row['id'])) $byId[(int)$row['id']] = $row;
        }
        $cur = (int)($pg['parent_id'] ?? 0);
        $seen = [];
        $rev = [];
        while ($cur > 0 && isset($byId[$cur]) && !isset($seen[$cur])) {
            $seen[$cur] = true;
            $rev[] = $byId[$cur];
            $cur = (int)($byId[$cur]['parent_id'] ?? 0);
        }
        // Kok kirintisi her zaman eklenir: ust sayfasi olmayan sayfalar da
        // (hakkimizda vb.) BreadcrumbList semasi alabilsin.
        $home = rtrim((string)($siteData['site']['domain'] ?? ''), '/');
        $out = $home !== '' ? [['title' => 'Anasayfa', 'url' => $home . '/']] : [];
        for ($i = count($rev) - 1; $i >= 0; $i--) {
            $out[] = [
                'title' => trim((string)($rev[$i]['title'] ?? '')),
                'url' => (string)($rev[$i]['url'] ?? '/'),
            ];
        }
        return $out;
    }

    /** Çıktı dosyasının tema köküne göre derinlik öneki (hiyerarşik sayfalar). */
    private function nestedAssetPrefix(string $file): string
    {
        $dir = dirname($file);
        if ($dir === '.' || $dir === '' || $dir === '/') return '';
        return str_repeat('../', substr_count($dir, '/') + 1);
    }
}
