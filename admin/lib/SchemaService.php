<?php
/**
 * SchemaService — schema.org JSON-LD uretimi, dogrulanmasi ve FAQ cikarimi.
 *
 * HayOS'un "sema uretilir, tema yazmaz" kuralinin tek kaynagi. Tema
 * `{{{ page.json_ld }}}` yazsa da yazmasa da yayin hattindaki JSON-LD buradan
 * uretilir: ThemePublisher::applyPageSeo eksikse head'e enjekte eder.
 *
 * Kurallar:
 *  - Bos deger dugume yazilmaz (schema.org'da bos alan gurultudur).
 *  - Ayni varlik her sayfada ayni @id ile tekil kalir.
 *  - Sube (locations) dugumleri kurulusa `parentOrganization`, kurulus
 *    subelere `department` ile baglanir.
 *  - FAQ, DB satirlarindan once govdedeki gorunur <details> akordeonlarindan
 *    (class: faq / faq-item / sss / kd-acc) turetilir; sema her zaman
 *    gorunur icerige dayanir.
 */
declare(strict_types=1);

class SchemaService
{
    public const CONTEXT = 'https://schema.org';

    /* ---------------------------------------------------------------------
     * Kurulus varligi
     * ------------------------------------------------------------------- */

    /**
     * Yerel is dugumu (LocalBusiness): adres, koordinat, calisma saatleri,
     * iletisim ve sosyal hesaplar. Yapilandirilmis alanlar (address_*,
     * geo_*, opening_hours, ...) opsiyoneldir; bos alan dugumden cikmaz.
     * Aktif subeler varsa ana dugume `department` referanslari eklenir.
     *
     * @param array<string,mixed> $site
     * @return array<string,mixed>|null
     */
    public static function organizationNode(array $site): ?array
    {
        $name = trim((string)($site['name'] ?? ''));
        $domain = rtrim(trim((string)($site['domain'] ?? '')), '/');
        if ($name === '' || !preg_match('#^https?://[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::\d{1,5})?$#', $domain)) return null;

        $local = is_array($site['local'] ?? null) ? $site['local'] : [];
        $node = [
            '@type' => 'LocalBusiness',
            '@id' => $domain . '/#organization',
            'name' => $name,
            'url' => $domain . '/',
        ];

        $descr = trim((string)($site['description'] ?? ''));
        if ($descr !== '') $node['description'] = $descr;

        // Logo ayni zamanda `image` olarak da yazilir: Google user'lar
        // `logo` yerine `image` u tercih ettiğinden ikisi birlikte kalir.
        $logo = self::absoluteAssetUrl((string)($site['logo'] ?? ''), $domain);
        if ($logo !== '') {
            $node['logo'] = $logo;
            $node['image'] = $logo;
        }

        $phone = trim((string)($site['phone'] ?? ''));
        if ($phone !== '') $node['telephone'] = $phone;
        $email = trim((string)($site['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) $node['email'] = $email;

        // Adres: yapilandirilmis alanlar once; yoksa serbest metin
        // (settings.location) streetAddress olarak yazilir.
        $street = trim((string)($local['street'] ?? ''));
        $locality = trim((string)($local['locality'] ?? ''));
        $region = trim((string)($local['region'] ?? ''));
        $postal = trim((string)($local['postal_code'] ?? ''));
        $country = strtoupper(trim((string)($local['country'] ?? '')));
        if ($street === '' && $locality === '' && $region === '' && $postal === '' && $country === '') {
            $free = trim((string)($site['location'] ?? ''));
            if ($free !== '') $street = $free;
        }
        $address = self::postalAddress($street, $locality, $region, $postal, $country);
        if ($address !== null) $node['address'] = $address;

        $geo = self::geoNode($local['lat'] ?? null, $local['lng'] ?? null);
        if ($geo !== null) $node['geo'] = $geo;

        $hours = self::openingHours((string)($local['hours'] ?? ''));
        if ($hours !== []) $node['openingHoursSpecification'] = $hours;

        $price = trim((string)($local['price_range'] ?? ''));
        if ($price !== '') $node['priceRange'] = mb_substr($price, 0, 16);

        $area = trim((string)($local['area_served'] ?? ''));
        if ($area !== '') {
            $served = [];
            foreach (preg_split('/[,;]+/u', $area) ?: [] as $a) {
                $a = trim($a);
                if ($a !== '' && mb_strlen($a) <= 80) $served[] = $a;
            }
            if ($served !== []) $node['areaServed'] = $served;
        }

        $sameAs = [];
        foreach ((array)($site['social'] ?? []) as $u) {
            $u = trim((string)$u);
            if ($u !== '' && preg_match('#^https://[^\s]+$#i', $u)) $sameAs[] = $u;
        }
        if ($sameAs !== []) $node['sameAs'] = array_values(array_unique($sameAs));

        // Subeler: aktif ve adi olan her sube bir department referansidir.
        $dept = [];
        foreach (self::locationNodes($site) as $locNode) {
            $dept[] = ['@id' => (string)$locNode['@id']];
        }
        if ($dept !== []) $node['department'] = $dept;

        return $node;
    }

    /**
     * Aktif sube dugumleri (locations tablosu). Her sube kendi @id'siyle
     * tekil bir LocalBusiness'tir; adres/telefon/geo/saat tasir ve
     * `parentOrganization` ile ana kurulusa baglanir.
     *
     * @param array<string,mixed> $site
     * @return list<array<string,mixed>>
     */
    public static function locationNodes(array $site): array
    {
        $domain = rtrim(trim((string)($site['domain'] ?? '')), '/');
        $orgName = trim((string)($site['name'] ?? ''));
        if ($domain === '' || $orgName === '') return [];
        $rows = is_array($site['locations'] ?? null) ? $site['locations'] : [];
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            if (isset($row['active']) && (int)$row['active'] === 0) continue;
            $name = trim((string)($row['name'] ?? ''));
            if ($name === '') continue;
            $slug = trim((string)($row['slug'] ?? ''));
            if ($slug === '') $slug = self::slugify($name);
            if ($slug === '') continue;
            $id = $domain . '/#location-' . $slug;
            if (isset($seen[$id])) continue;
            $seen[$id] = true;

            $node = [
                '@type' => 'LocalBusiness',
                '@id' => $id,
                'name' => $name,
                'url' => $domain . '/',
                'parentOrganization' => ['@id' => $domain . '/#organization'],
            ];

            $address = self::postalAddress(
                trim((string)($row['street'] ?? '')),
                trim((string)($row['locality'] ?? '')),
                trim((string)($row['region'] ?? '')),
                trim((string)($row['postal_code'] ?? '')),
                strtoupper(trim((string)($row['country'] ?? '')))
            );
            if ($address !== null) $node['address'] = $address;

            $geo = self::geoNode($row['lat'] ?? null, $row['lng'] ?? null);
            if ($geo !== null) $node['geo'] = $geo;

            $phone = trim((string)($row['phone'] ?? ''));
            if ($phone !== '') $node['telephone'] = $phone;
            $email = trim((string)($row['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) $node['email'] = $email;

            $hours = self::openingHours((string)($row['opening_hours'] ?? $row['hours'] ?? ''));
            if ($hours !== []) $node['openingHoursSpecification'] = $hours;

            $out[] = $node;
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    private static function postalAddress(string $street, string $locality, string $region, string $postal, string $country): ?array
    {
        if ($street === '' && $locality === '' && $region === '' && $postal === '' && $country === '') return null;
        $addr = ['@type' => 'PostalAddress'];
        if ($street !== '') $addr['streetAddress'] = $street;
        if ($locality !== '') $addr['addressLocality'] = $locality;
        if ($region !== '') $addr['addressRegion'] = $region;
        if ($postal !== '') $addr['postalCode'] = $postal;
        if ($country !== '' && preg_match('/^[A-Z]{2}$/', $country)) $addr['addressCountry'] = $country;
        return $addr;
    }

    /** @return array<string,mixed>|null */
    private static function geoNode(mixed $latRaw, mixed $lngRaw): ?array
    {
        $lat = self::decimalInRange($latRaw, -90.0, 90.0);
        $lng = self::decimalInRange($lngRaw, -180.0, 180.0);
        if ($lat === null || $lng === null) return null;
        return ['@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng];
    }

    /**
     * "Pzt-Cum 08:00-18:00; Cmt 09:00-13:00" bicimini
     * OpeningHoursSpecification listesine cevirir. Ingilizce kisaltilmalar
     * (Mon-Fri) da kabul edilir. Gecersiz satir sessizce atlanir.
     *
     * @return list<array<string,mixed>>
     */
    public static function openingHours(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') return [];
        $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $map = [
            'pzt' => 'Monday', 'sal' => 'Tuesday', 'car' => 'Wednesday', 'çar' => 'Wednesday',
            'per' => 'Thursday', 'cum' => 'Friday', 'cmt' => 'Saturday', 'paz' => 'Sunday',
            'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday',
            'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday',
        ];
        $out = [];
        foreach (preg_split('/[;\n]+/u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (!preg_match('/^(\S+)\s+(\d{1,2}:[0-5]\d)\s*-\s*(\d{1,2}:[0-5]\d)$/u', $line, $m)) continue;
            $parts = preg_split('/\s*-\s*/u', $m[1]) ?: [];
            $first = mb_strtolower(trim((string)($parts[0] ?? '')));
            $last = mb_strtolower(trim((string)($parts[1] ?? $parts[0] ?? '')));
            if (!isset($map[$first]) || !isset($map[$last])) continue;
            $from = array_search($map[$first], $order, true);
            $to = array_search($map[$last], $order, true);
            if ($from === false || $to === false || $to < $from) continue;
            $days = array_slice($order, (int)$from, (int)$to - (int)$from + 1);
            if ($days === []) continue;
            $opens = self::hhmm($m[2]);
            $closes = self::hhmm($m[3]);
            if ($opens === '' || $closes === '' || $opens === $closes) continue;
            $out[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => count($days) === 1 ? $days[0] : $days,
                'opens' => $opens,
                'closes' => $closes,
            ];
        }
        return $out;
    }

    /** "8:00" -> "08:00"; gecersizse ''. */
    public static function hhmm(string $t): string
    {
        if (!preg_match('/^(\d{1,2}):([0-5]\d)$/', trim($t), $m)) return '';
        $h = (int)$m[1];
        if ($h > 23) return '';
        return sprintf('%02d:%s', $h, $m[2]);
    }

    public static function decimalInRange(mixed $v, float $min, float $max): ?float
    {
        if (is_int($v) || is_float($v)) {
            $f = (float)$v;
        } else {
            $s = trim((string)$v);
            if ($s === '' || !is_numeric($s)) return null;
            $f = (float)$s;
        }
        return ($f >= $min && $f <= $max) ? $f : null;
    }

    public static function absoluteAssetUrl(string $path, string $domain): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') return '';
        if (preg_match('#^https?://#i', $path)) return preg_match('#^https://#i', $path) ? $path : '';
        if (str_contains($path, '..')) return '';
        return $domain . '/' . ltrim($path, '/');
    }

    /* ---------------------------------------------------------------------
     * FAQ — DB satirlari ve govdedeki gorunur akordeonlar
     * ------------------------------------------------------------------- */

    /**
     * FAQ kaynagini [soru, cevap] ciftlerine normalize eder. Kabul edilen
     * bicimler: JSON string, [[q,a], ...] demetleri, [{q,a}] / [{question,answer}]
     * nesneleri. Bos/eksik ciftler atlanir, sinirlar DB ile aynidir.
     *
     * @return list<array{0:string,1:string}>
     */
    public static function faqPairs(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) continue;
            $q = trim((string)($row[0] ?? $row['q'] ?? $row['question'] ?? ''));
            $a = trim((string)($row[1] ?? $row['a'] ?? $row['answer'] ?? ''));
            if ($q === '' || $a === '') continue;
            $out[] = [mb_substr($q, 0, 200), mb_substr($a, 0, 2000)];
            if (count($out) >= 10) break;
        }
        return $out;
    }

    /**
     * Govdedeki gorunur SSS akordeonlarindan [soru, cevap] ciftlerini cikarir.
     * Yalnizca FAQ'a benzeyen <details> bloklari alinir (class: faq, faq-item,
     * sss, kd-acc, accordion ya da ozniteliksizse summary'nin soru olmasi).
     * Boylece icerige gomulmus SSS, DB'de ayri karsiligi olmasa da semaya girer
     * ve sema her zaman gorunur icerikle eslesir.
     *
     * @return list<array{0:string,1:string}>
     */
    public static function faqFromHtml(string $html): array
    {
        if ($html === '' || stripos($html, '<details') === false) return [];
        $out = [];
        $seen = [];
        $collect = static function (bool $hintOnly) use ($html, &$out, &$seen): void {
            if (!preg_match_all('#<details\b([^>]*)>(.*?)</details>#is', $html, $blocks, PREG_SET_ORDER)) return;
            foreach ($blocks as $b) {
                $attrs = (string)($b[1] ?? '');
                $inner = (string)($b[2] ?? '');
                $isHint = (bool)preg_match('/class\s*=\s*["\'][^"\']*(faq|sss|kd-acc|accordion|akordeon)/i', $attrs);
                if ($hintOnly && !$isHint) continue;
                if (!preg_match('#<summary\b[^>]*>(.*?)</summary>#is', $inner, $sm)) continue;
                // Şablonun numara rozeti (<span class="n">S1</span>) soru
                // metnine karışmasın: sema metni temiz soru olmalı.
                $stripBadge = static fn(string $h): string => (string)preg_replace(
                    '#<span\b[^>]*\bclass=["\'][^"\']*\bn\b[^"\']*["\'][^>]*>.*?</span>#is',
                    '',
                    $h
                );
                $q = self::plain($stripBadge((string)$sm[1]));
                $ansHtml = (string)preg_replace('#<summary\b[^>]*>.*?</summary>#is', '', $inner);
                $a = self::plain($stripBadge($ansHtml));
                if ($q === '' || $a === '') continue;
                if (!$isHint && !str_contains($q, '?')) continue;
                $pair = [mb_substr($q, 0, 200), mb_substr($a, 0, 2000)];
                $key = mb_strtolower($pair[0]);
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $out[] = $pair;
                if (count($out) >= 10) return;
            }
        };
        $collect(true);
        if ($out === []) $collect(false);
        return $out;
    }

    private static function plain(string $html): string
    {
        $html = (string)preg_replace('#<(br|/p|/div|/li)\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }

    /**
     * FAQ ciftlerinden schema.org FAQPage dugumu.
     * @param list<array{0:string,1:string}> $pairs
     * @return array<string,mixed>|null
     */
    public static function faqNode(array $pairs): ?array
    {
        $entities = [];
        foreach ($pairs as $p) {
            $q = trim((string)($p[0] ?? ''));
            $a = trim((string)($p[1] ?? ''));
            if ($q === '' || $a === '') continue;
            $entities[] = [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
            ];
        }
        if ($entities === []) return null;
        return ['@type' => 'FAQPage', 'mainEntity' => $entities];
    }

    /* ---------------------------------------------------------------------
     * Sayfa / yazi / arsiv grafikleri
     * ------------------------------------------------------------------- */

    /** @return array<string,mixed> */
    public static function websiteNode(array $site, ?array $org): array
    {
        $domain = rtrim((string)($site['domain'] ?? ''), '/');
        $website = [
            '@type' => 'WebSite',
            'name' => (string)($site['name'] ?? ''),
            'url' => $domain . '/',
        ];
        if ($org !== null) $website['publisher'] = ['@id' => $org['@id']];
        return $website;
    }

    /**
     * Sayfa grafigi: [LocalBusiness (+subeler), WebPage, BreadcrumbList, FAQPage].
     * @param array<string,mixed> $pg
     * @param array<string,mixed> $siteData
     * @return list<array<string,mixed>>
     */
    public static function pageGraph(array $pg, array $siteData, string $canonical): array
    {
        $site = is_array($siteData['site'] ?? null) ? $siteData['site'] : [];
        $domain = rtrim((string)($site['domain'] ?? ''), '/');
        $canonical = trim($canonical);
        if ($canonical !== '' && $canonical !== $domain . '/' && str_ends_with($canonical, '/')) {
            $canonical = rtrim($canonical, '/');
        }

        $org = self::organizationNode($site);
        $website = self::websiteNode($site, $org);

        $graph = [];
        if ($org !== null) {
            $graph[] = $org;
            foreach (self::locationNodes($site) as $locNode) $graph[] = $locNode;
        }
        $category = (string)($pg['category'] ?? '');
        $isService = preg_match('/hizmet|service/i', $category) === 1;
        $pageId = $canonical !== '' ? $canonical . '#webpage' : '';
        $img = trim((string)($pg['og_image'] ?? ''));
        if ($img === '') $img = trim((string)($pg['cover_image'] ?? ''));
        if ($img !== '' && !preg_match('#^https?://#i', $img) && $domain !== '' && !preg_match('/\.svg(#|\?|$)/i', $img)) {
            $img = $domain . '/' . ltrim($img, '/');
        }
        if ($img !== '' && !preg_match('#^https?://#i', $img)) $img = '';
        $pageNode = [
            '@type' => 'WebPage',
            'name' => (string)($pg['title'] ?? ''),
            'description' => (string)($pg['description'] ?? ''),
            'url' => $canonical,
            'isPartOf' => $website,
            'inLanguage' => (string)($site['language'] ?? 'tr'),
        ];
        if ($pageId !== '') $pageNode['@id'] = $pageId;
        if ($img !== '') $pageNode['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => $img];
        $updated = trim((string)($pg['updated_at'] ?? ''));
        if ($updated !== '') $pageNode['dateModified'] = str_replace(' ', 'T', substr($updated, 0, 19));
        if ($isService) $pageNode['about'] = ['@id' => $canonical . '#service'];
        $graph[] = $pageNode;

        if ($isService) {
            $svc = [
                '@type' => 'Service',
                '@id' => $canonical . '#service',
                'name' => (string)($pg['title'] ?? ''),
                'description' => (string)($pg['description'] ?? ''),
                'url' => $canonical,
                'areaServed' => ['@type' => 'Country', 'name' => 'TR'],
            ];
            if ($org !== null) $svc['provider'] = ['@id' => $org['@id']];
            elseif (trim((string)($site['name'] ?? '')) !== '') $svc['provider'] = ['@type' => 'Organization', 'name' => (string)$site['name']];
            if ($img !== '') $svc['image'] = $img;
            $graph[] = $svc;
        }

        $crumbs = is_array($pg['breadcrumb'] ?? null) ? $pg['breadcrumb'] : [];
        $breadcrumb = self::breadcrumbNode($crumbs, (string)($pg['title'] ?? ''), $canonical);
        if ($breadcrumb !== null) $graph[] = $breadcrumb;

        $pairs = isset($pg['faq_pairs']) && is_array($pg['faq_pairs'])
            ? self::faqPairs($pg['faq_pairs'])
            : self::faqPairs($pg['faq'] ?? []);
        $faq = self::faqNode($pairs);
        if ($faq !== null) $graph[] = $faq;

        return $graph;
    }

    /**
     * @param list<array<string,mixed>> $crumbs
     * @return array<string,mixed>|null
     */
    public static function breadcrumbNode(array $crumbs, string $currentName, string $canonical): ?array
    {
        if ($crumbs === []) return null;
        $items = [];
        $pos = 1;
        foreach ($crumbs as $c) {
            if (!is_array($c)) continue;
            $name = (string)($c['title'] ?? '');
            $url = (string)($c['url'] ?? '');
            if ($name === '' || $url === '') continue;
            $items[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $name, 'item' => $url];
        }
        if ($items === []) return null;
        $items[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $currentName, 'item' => $canonical];
        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * Yazi grafigi: kurulus (+subeler) + Article/Service/WebPage + BreadcrumbList (+FAQPage).
     * @param array<string,mixed> $p
     * @param array<string,mixed> $site
     * @return list<array<string,mixed>>
     */
    public static function postGraph(array $p, array $site = []): array
    {
        $authorName = (string)(($site['author']['name'] ?? null) ?? '');
        $domain = rtrim((string)($site['domain'] ?? ''), '/');
        $org = self::organizationNode($site);
        $url = (string)($p['url'] ?? '');
        $img = trim((string)($p['cover_image'] ?? ''));
        if ($img === '') $img = trim((string)($p['og_image'] ?? ''));
        if ($img !== '' && !preg_match('#^https?://#i', $img) && $domain !== '' && !preg_match('/\.svg(#|\?|$)/i', $img)) {
            $img = $domain . '/' . ltrim($img, '/');
        }
        if ($img !== '' && !preg_match('#^https?://#i', $img)) $img = '';
        $type = (string)($p['page_type'] ?? 'insight');
        if ($type === 'service') {
            $main = [
                '@type' => 'Service',
                'name' => (string)($p['title'] ?? ''),
                'description' => (string)($p['description'] ?? ''),
                'url' => $url,
                'serviceType' => (string)($p['title'] ?? ''),
                'areaServed' => ['@type' => 'Country', 'name' => 'TR'],
            ];
            if ($org !== null) $main['provider'] = ['@id' => $org['@id']];
            elseif ($authorName !== '') $main['provider'] = ['@type' => 'Person', 'name' => $authorName];
            elseif (trim((string)($site['name'] ?? '')) !== '') $main['provider'] = ['@type' => 'Organization', 'name' => (string)$site['name']];
            if ($img !== '') $main['image'] = $img;
            if ($url !== '') $main['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $url . '#webpage'];
        } elseif ($type === 'hub' || $type === 'page' || $type === 'system') {
            $main = [
                '@type' => 'WebPage',
                'name' => (string)($p['title'] ?? ''),
                'description' => (string)($p['description'] ?? ''),
                'url' => $url,
            ];
            if ($url !== '') $main['@id'] = $url . '#webpage';
        } else {
            $main = [
                '@type' => 'Article',
                'headline' => (string)($p['title'] ?? ''),
                'description' => (string)($p['description'] ?? ''),
                'datePublished' => substr((string)($p['published_at'] ?? ''), 0, 10),
            ];
            if ($url !== '') $main['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $url . '#webpage'];
            $modified = trim((string)($p['updated_at'] ?? ''));
            if ($modified === '') $modified = trim((string)($p['published_at'] ?? ''));
            if ($modified !== '') $main['dateModified'] = str_replace(' ', 'T', substr($modified, 0, 19));
            if ($authorName !== '') $main['author'] = ['@type' => 'Person', 'name' => $authorName];
            elseif ($org !== null) $main['author'] = ['@id' => $org['@id']];
            if ($org !== null) $main['publisher'] = ['@id' => $org['@id']];
            if ($img !== '') $main['image'] = [$img];
            $section = trim((string)($p['category'] ?? ''));
            if ($section !== '') $main['articleSection'] = $section;
            if ((int)($p['words'] ?? 0) > 0) $main['wordCount'] = (int)$p['words'];
        }
        $graph = [];
        if ($org !== null) {
            $graph[] = $org;
            foreach (self::locationNodes($site) as $locNode) $graph[] = $locNode;
        }
        $graph[] = $main;
        $crumbs = is_array($p['breadcrumb'] ?? null) ? $p['breadcrumb'] : [];
        if (count($crumbs) > 1) {
            $items = [];
            $i = 1;
            foreach ($crumbs as $c) {
                if (!is_array($c)) continue;
                $items[] = ['@type' => 'ListItem', 'position' => $i++, 'name' => (string)($c['label'] ?? ''), 'item' => (string)($c['url'] ?? '')];
            }
            if ($items !== []) $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }
        $pairs = isset($p['faq_pairs']) && is_array($p['faq_pairs'])
            ? self::faqPairs($p['faq_pairs'])
            : self::faqPairs($p['faq_rows'] ?? $p['faq'] ?? []);
        $faq = self::faqNode($pairs);
        if ($faq !== null) $graph[] = $faq;
        return $graph;
    }

    /**
     * Yazi arsivi / kategori grafigi: CollectionPage + ItemList.
     * @param array<string,mixed> $siteData
     * @param list<string> $requiredTypes yoksa bos
     * @return list<array<string,mixed>>
     */
    public static function postsIndexGraph(array $siteData, string $title, string $description, string $canonical, string $defaultPath = '/notlar'): array
    {
        $site = is_array($siteData['site'] ?? null) ? $siteData['site'] : [];
        $domain = rtrim((string)($site['domain'] ?? ''), '/');
        if (trim($canonical) === '') $canonical = $domain . $defaultPath;

        $items = [];
        $pos = 1;
        $modified = '';
        foreach (($siteData['posts'] ?? []) as $p) {
            if (!is_array($p)) continue;
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => (string)($p['title'] ?? ''),
                'url' => (string)($p['url'] ?? ''),
            ];
            $d = trim((string)(($p['updated_at'] ?? '') ?: ($p['published_at'] ?? '')));
            if ($d !== '' && ($modified === '' || strcmp($d, $modified) > 0)) $modified = $d;
        }

        $org = self::organizationNode($site);
        $website = self::websiteNode($site, $org);

        $graph = [];
        if ($org !== null) {
            $graph[] = $org;
            foreach (self::locationNodes($site) as $locNode) $graph[] = $locNode;
        }
        $collection = [
            '@type' => 'CollectionPage',
            '@id' => $canonical . '#collection',
            'name' => $title,
            'description' => $description,
            'url' => $canonical,
            'isPartOf' => $website,
            'inLanguage' => (string)($site['language'] ?? 'tr'),
        ];
        if ($modified !== '') $collection['dateModified'] = str_replace(' ', 'T', substr($modified, 0, 19));
        $graph[] = $collection;
        $graph[] = [
            '@type' => 'ItemList',
            '@id' => $canonical . '#itemlist',
            'itemListElement' => $items,
            'numberOfItems' => count($items),
        ];
        return $graph;
    }

    /**
     * Grafigi tek JSON-LD belgesine cevirir.
     * @param list<array<string,mixed>> $graph
     */
    public static function encode(array $graph): string
    {
        $graph = array_values(array_filter($graph, static fn($n) => is_array($n) && $n !== []));
        if ($graph === []) return '';
        return (string)json_encode(
            ['@context' => self::CONTEXT, '@graph' => $graph],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /* ---------------------------------------------------------------------
     * Dogrulama (yayin aninda)
     * ------------------------------------------------------------------- */

    /**
     * JSON-LD belgesini soz dizimsel olarak dogrular ve zorunlu @type
     * gruplarini denetler. Donen liste bos = gecerli.
     *
     * @param list<list<string>> $requiredGroups her grup icinden en az bir tip
     * @return list<string>
     */
    public static function validateJsonLd(string $json, array $requiredGroups = []): array
    {
        $errors = [];
        if (trim($json) === '') return ['bos JSON-LD'];
        $dec = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($dec)) {
            return ['invalid JSON: ' . json_last_error_msg()];
        }
        $ctx = $dec['@context'] ?? null;
        if (!is_string($ctx) || $ctx === '') $errors[] = '@context eksik';
        $types = self::collectTypes($dec);
        if ($types === []) $errors[] = '@type missing';
        foreach ($requiredGroups as $group) {
            $hit = false;
            foreach ($group as $want) {
                if (in_array($want, $types, true)) { $hit = true; break; }
            }
            if (!$hit) $errors[] = 'required type missing: ' . implode('/', $group);
        }
        return $errors;
    }

    /**
     * JSON-LD degerindeki tum @type adlarini (tekil ve dizi) toplar.
     * @param mixed $data
     * @return list<string>
     */
    public static function collectTypes(mixed $data): array
    {
        $out = [];
        $walk = static function (mixed $node) use (&$walk, &$out): void {
            if (!is_array($node)) return;
            if (isset($node['@type'])) {
                foreach ((array)$node['@type'] as $t) {
                    if (is_string($t) && $t !== '') $out[] = $t;
                }
            }
            foreach ($node as $k => $v) {
                if ($k === '@type') continue;
                if (is_array($v)) $walk($v);
            }
        };
        $walk($data);
        return array_values(array_unique($out));
    }

    /** JSON-LD degerindeki tum PostalAddress dugumlerini toplar. */
    public static function collectAddresses(mixed $data): array
    {
        $out = [];
        $walk = static function (mixed $node) use (&$walk, &$out): void {
            if (!is_array($node)) return;
            $t = $node['@type'] ?? '';
            $isAddr = $t === 'PostalAddress' || (is_array($t) && in_array('PostalAddress', $t, true));
            if ($isAddr) $out[] = $node;
            foreach ($node as $k => $v) {
                if ($k === '@type') continue;
                if (is_array($v)) $walk($v);
            }
        };
        $walk($data);
        return $out;
    }

    /** Yerel slug (TR karakter destekli, bagimlilik gerektirmez). */
    public static function slugify(string $text): string
    {
        if (function_exists('slugify')) return (string)slugify($text);
        $map = ['ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'ç' => 'c', 'Ç' => 'c', 'ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u'];
        $s = strtr($text, $map);
        $s = strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '-', $s));
        return trim($s, '-');
    }
}
