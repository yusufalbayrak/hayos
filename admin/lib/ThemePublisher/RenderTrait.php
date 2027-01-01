<?php
declare(strict_types=1);

/** ThemePublisher concern: Render methods. */
trait ThemePublisherRenderTrait
{
    /**
     * Aktif menü öğesini işaretler (navigation + menu.* ağaçlarında is_active).
     * Böylece admin'den yönetilen menüler (menu_items) her sayfada doğru
     * bağlantıyı "is-active" olarak gösterebilir. Karşılaştırma yol üzerinden
     * yapılır: protokol/alan adı, sonda "/" ve ".html" farkı yok sayılır.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function withActiveNav(array $data, string $currentUrl): array
    {
        $norm = static function (string $u): string {
            $p = (string)(parse_url($u, PHP_URL_PATH) ?? '');
            $p = '/' . trim($p, '/');
            if ($p !== '/') $p = (string)preg_replace('#\.html?$#i', '', $p);
            $p = '/' . trim($p, '/');
            return strtolower($p === '/' ? '/' : $p);
        };
        $cur = $norm($currentUrl);
        $mark = static function (array $items) use (&$mark, $cur, $norm): array {
            foreach ($items as &$it) {
                if (!is_array($it)) continue;
                $u = (string)($it['url'] ?? '');
                $it['is_active'] = ($u !== '' && $u !== '#' && $norm($u) === $cur);
                if (!empty($it['children']) && is_array($it['children'])) {
                    $it['children'] = $mark($it['children']);
                    // Alt sayfadayken ust menu ogesi de aktif gorunur
                    // (ör. /hizmetlerimiz/bilgisayar-gozlugu -> Hizmetlerimiz).
                    if (!$it['is_active']) {
                        foreach ($it['children'] as $ch) {
                            if (is_array($ch) && !empty($ch['is_active'])) { $it['is_active'] = true; break; }
                        }
                    }
                }
            }
            unset($it);
            return $items;
        };
        if (isset($data['navigation']) && is_array($data['navigation'])) {
            $data['navigation'] = $mark($data['navigation']);
        }
        if (isset($data['menu']) && is_array($data['menu'])) {
            foreach ($data['menu'] as $k => $m) {
                if (is_array($m) && isset($m['items']) && is_array($m['items'])) {
                    $data['menu'][$k]['items'] = $mark($m['items']);
                }
            }
        }
        return $data;
    }

    /**
     * @param array<string,mixed> $siteData
     * @param array<string,mixed> $manifest
     * @return list<string> ham kopyalanan fazla sayfa adlari (sitemap girdisi)
     */
    /**
     * Anasayfa HTML'ini uretir. Yayin ve panel onizlemesi AYNI yolu kullanir:
     * static_page_home ile secili bir sayfa varsa page.html + o sayfanin govdesi,
     * yoksa manifest.templates.home. Tek format burada garanti edilir; onizleme
     * ayri bir sablon sectigi icin paneldeki tema ile yayindaki tema ayrilirdi.
     *
     * @param array<string,mixed> $siteData
     * @param array<string,mixed> $manifest
     * @return array{html:string,template:string,page:?array}
     */
    /**
     * Anasayfa icin sayfa kapsami (page.*) + kullanilan sablon.
     *
     * Yayin, panel onizlemesi ve editorun gercek kapsam sorgusu AYNI veriyi
     * uretir: onceki halde editor sayfa kapsamini istemcideki ORNEK veriden
     * aliyordu; ornekte page.body/page.title/page.slug hic yoktu, dolayisiyla
     * panelde anasayfa bos ve data-page="" kaliyordu.
     *
     * @param array<string,mixed> $siteData
     * @param array<string,mixed> $manifest
     * @return array{page:array<string,mixed>,template:string,home:?array<string,mixed>}
     */
    public function homeContext(array $siteData, array $manifest): array
    {
        $templates = $manifest['templates'] ?? [];
        $domain = (string)($siteData['site']['domain'] ?? '');
        $homePage = $this->homePage($siteData, $manifest);
        if ($homePage === null) {
            return [
                'page' => array_merge((array)($siteData['page'] ?? []), [
                    'title' => $this->fitSeoTitle((string)($siteData['site']['name'] ?? ''), $siteData),
                    'description' => (string)($siteData['site']['description'] ?? ''),
                    'slug' => 'home',
                    'is_home' => true,
                ]),
                'template' => (string)($templates['home'] ?? 'index.html'),
                'home' => null,
            ];
        }
        // Once secili sayfanin kendi meta basligi, yoksa marka adi.
        $homeTitle = trim((string)($homePage['meta_title'] ?? ''));
        if ($homeTitle === '') $homeTitle = (string)($siteData['site']['name'] ?? '');
        return [
            'page' => array_merge(
                $this->pageView($homePage, $siteData, $domain, $domain . '/'),
                ['slug' => 'home', 'is_home' => true, 'title' => $this->fitSeoTitle($homeTitle, $siteData), 'description' => (string)($siteData['site']['description'] ?? '')]
            ),
            'template' => (string)($templates['page'] ?? 'page.html'),
            'home' => $homePage,
        ];
    }

    /** Render edilmis HTML'in <title> icerigini 25-65 araligina oturtur (sablonun kurdugu baslik icin). */
    private function fitHtmlTitle(string $html, array $siteData): string
    {
        if (!preg_match('/<title>(.*?)<\/title>/is', $html, $m)) return $html;
        $current = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $fitted = $this->fitSeoTitle($current, $siteData);
        if ($fitted === $current) return $html;
        return (string)preg_replace_callback('/<title>.*?<\/title>/is', static fn(array $mm): string => '<title>' . htmlspecialchars($fitted, ENT_QUOTES, 'UTF-8') . '</title>', $html, 1);
    }

    /** static_page_home ile secili sayfa satiri (yoksa null). */
    private function homePage(array $siteData, array $manifest): ?array
    {
        $templates = $manifest['templates'] ?? [];
        $homeId = $this->homepageId();
        if ($homeId <= 0 || !isset($templates['page'])) return null;
        foreach ((array)($siteData['pages'] ?? []) as $pg) {
            if ((int)($pg['id'] ?? 0) === $homeId) return $pg;
        }
        return null;
    }

    public function renderHomeHtml(array $siteData, array $manifest): array
    {
        $templates = $manifest['templates'] ?? [];
        $domain = (string)($siteData['site']['domain'] ?? '');
        $homeData = $siteData;
        $homeData['page'] = array_merge((array)($homeData['page'] ?? []), [
            'title' => $this->fitSeoTitle((string)$siteData['site']['name'], $siteData),
            'description' => $siteData['site']['description'],
        ]);
        if (!empty($homeData['posts'])) $homeData['posts'][0]['is_first'] = true;

        // Sayfa kapsami ve sablon secimi tek kaynaktan (homeContext); boylece
        // yayin, panel onizlemesi ve editorun gercek kapsam sorgusu ayni
        // page.* degerlerini uretir.
        $ctx = $this->homeContext($siteData, $manifest);
        $homePage = $ctx['home'];
        $homeData['page'] = $ctx['page'];
        $homeData = $this->withActiveNav($homeData, $domain . '/');
        $this->renderer->setData($homeData);

        if ($homePage === null) {
            $template = $ctx['template'];
            $html = $this->renderer->render($template);
            $jsonLd = (string)($ctx['page']['json_ld'] ?? '');
            if ($jsonLd === '') {
                // Secili ana sayfa yoksa (statik sayfa atanmamis) ana sayfa semasiz
                // kalmasin: WebSite + WebPage (ve varsa Organization) grafigi uret.
                // Boylece taze kurulumda da SEO kapisi jsonld_missing vermez.
                $siteOnly = is_array($siteData['site'] ?? null) ? $siteData['site'] : [];
                $org = SchemaService::organizationNode($siteOnly);
                $website = SchemaService::websiteNode($siteOnly, $org);
                $graph = [];
                if ($org !== null) $graph[] = $org;
                $graph[] = $website;
                $graph[] = [
                    '@type' => 'WebPage',
                    'name' => (string)($siteOnly['name'] ?? ''),
                    'description' => (string)($siteOnly['description'] ?? ''),
                    'url' => $domain . '/',
                    'isPartOf' => $website,
                    'inLanguage' => (string)($siteOnly['language'] ?? 'tr'),
                ];
                $jsonLd = SchemaService::encode($graph);
            }
            return ['html' => $this->applyPageSeo($html, ['no_index' => 0, 'og_image' => '', 'url' => $domain . '/'], $jsonLd), 'template' => $template, 'page' => null];
        }
        // Tam belge sayfalar (template=document): govde basli basina.
        if (($homePage['template'] ?? null) === 'document') {
            $docHtml = $this->renderer->renderString((string)$homePage['body']);
            return ['html' => $this->injectHreflangs($this->applyPageSeo($docHtml, $homePage, (string)($ctx['page']['json_ld'] ?? '')), (array)($ctx['page']['hreflangs'] ?? [])), 'template' => 'document', 'page' => $homePage];
        }
        $template = $ctx['template'];
        $html = $this->renderer->render($template);
        $html = $this->injectHreflangs($this->applyPageSeo($html, $homePage, (string)($ctx['page']['json_ld'] ?? '')), (array)($ctx['page']['hreflangs'] ?? []));
        return ['html' => $html, 'template' => $template, 'page' => $homePage];
    }

    /** Yazi arsivi (notlar.html) govdesi. Yayin ve onizleme ayni yolu kullanir. */
    public function renderPostsHtml(array $siteData, array $manifest, string $domain = '', int $page = 1, string $listFile = ''): string
    {
        $templates = $manifest['templates'] ?? [];
        if (!isset($templates['posts'])) return '';
        $domain = $domain !== '' ? $domain : (string)($siteData['site']['domain'] ?? '');
        $listFile = $listFile !== '' ? $listFile : $this->postsFile();
        $canonical = $domain . '/' . $this->prettyPath($this->pageFile($listFile, $page));
        $postsData = $siteData;
        $postsPageTitle = trim((string)($siteData['site']['posts_page_title'] ?? ''));
        if ($postsPageTitle === '') $postsPageTitle = 'Blog';
        $postsPageDescr = $siteData['site']['description'];
        if (trim((string)($siteData['site']['posts_page_description'] ?? '')) !== '') {
            $postsPageDescr = trim((string)$siteData['site']['posts_page_description']);
        }
        $postsPageSubtitle = trim((string)($siteData['site']['posts_page_subtitle'] ?? ''));
        // Yazilar sayfasi seciliyse (ayar) baslik/aciklama o sayfadan gelir.
        $postsPage = $this->staticPage('static_page_posts', $siteData['pages'] ?? []);
        if ($postsPage !== null) {
            if (trim((string)($postsPage['meta_title'] ?? '')) !== '') $postsPageTitle = trim((string)$postsPage['meta_title']);
            elseif (trim((string)($postsPage['title'] ?? '')) !== '') $postsPageTitle = trim((string)($postsPage['title']));
            if (trim((string)($postsPage['meta_description'] ?? '')) !== '') $postsPageDescr = trim((string)$postsPage['meta_description']);
            elseif (trim((string)($postsPage['descr'] ?? '')) !== '') $postsPageDescr = trim((string)($postsPage['descr']));
        }
        // Arsiv basligi bir sayfanin basligiyla cakisirsa ("Blog" sayfasi +
        // "Blog" yazi arsivi ayni <title>'i iki kez uretiyordu) arsive
        // "Yazıları" eklenir; baslik da 25-65 araligina yaklasir.
        $takenTitles = [];
        foreach ((array)($siteData['pages'] ?? []) as $__pp) {
            foreach (['title', 'meta_title'] as $__k) {
                $__t = mb_strtolower(trim((string)($__pp[$__k] ?? '')), 'UTF-8');
                if ($__t !== '') $takenTitles[$__t] = true;
            }
        }
        if (isset($takenTitles[mb_strtolower($postsPageTitle, 'UTF-8')])) {
            $postsPageTitle .= ' Yazıları';
        }
        // Sayfali yazi arsivinde (notlar-2.html ...) baslik sayfa 1'le ayni
        // kalmasin: " - Sayfa N" eklenir; h1 sayfa 1 basligi olarak kalir.
        $postsH1Title = $postsPageTitle;
        if ($page > 1) $postsPageTitle .= ' - Sayfa ' . $page;
        // Yazilar sayfasi aciklamasi bos kalirsa (site aciklamasi tanimsiz):
        // ilk yazilarin basliklarindan dogal bir aciklama uretilir, yoksa
        // aciklama sayfanin footer metninden geliyordu.
        if (trim($postsPageDescr) === '') {
            $titles = [];
            foreach ((array)($siteData['posts'] ?? []) as $pp) {
                $t = trim((string)($pp['title'] ?? ''));
                if ($t !== '') $titles[] = $t;
                if (count($titles) >= 3) break;
            }
            if ($titles !== []) {
                $sname = trim((string)($siteData['site']['name'] ?? ''));
                $postsPageDescr = ($sname !== '' ? $sname . ' blogu: ' : 'Blog: ') . implode(', ', $titles) . ' ve daha fazlası.';
            }
        }
        $postsData['page'] = array_merge($postsData['page'], ['title' => $this->fitSeoTitle($postsPageTitle, $siteData), 'h1' => $postsH1Title, 'subtitle' => $postsPageSubtitle, 'description' => $postsPageDescr, 'canonical' => $canonical, 'intro' => $postsPage !== null ? $this->withCaptions((string)($postsPage['body'] ?? '')) : '', 'hero_title' => $postsPage !== null ? trim((string)($postsPage['hero_title'] ?? '')) : '', 'hero_subtitle' => ($postsPage !== null && trim((string)($postsPage['hero_subtitle'] ?? '')) !== '') ? trim((string)$postsPage['hero_subtitle']) : trim((string)($siteData['site']['posts_page_subtitle'] ?? ''))]);
        $postsData['posts_count'] = count($siteData['posts'] ?? []);
        $postsData['categories_count'] = count($siteData['category_pages'] ?? []);
        $postsData['page']['json_ld'] = $this->postsIndexJsonLd($siteData, $postsPageTitle, $postsPageDescr, $canonical);
        $postsData = $this->paginateData($postsData, $page, $listFile, $domain);
        $postsData = $this->withActiveNav($postsData, $canonical);
        $this->renderer->setData($postsData);
        $postsHtml = $this->renderer->render($templates['posts']);
        // Site geneli SEO (noindex/og varsayilani) yazi arsivine de yansir.
        $postsHtml = $this->applyPageSeo($postsHtml, ['no_index' => 0, 'og_image' => '', 'description' => $postsPageDescr, 'url' => (string)($postsData['page']['canonical'] ?? '')], (string)($postsData['page']['json_ld'] ?? ''));
        // Arsiv sayfalari pages tablosunda yok; kategori arsivlerine buradan
        // giris verilir (oksuz kalmasinlar).
        $postsHtml = ArchiveLinks::insert($postsHtml, ArchiveLinks::categoriesNav($siteData, ''), ArchiveLinks::NAV_CLASS);
        // Yazi listesi girisi: settings.posts_page_description (varsa gorunur metin).
        return ArchiveLinks::insertIntro($postsHtml, (string)($siteData['site']['posts_page_description'] ?? ''));
    }

    /**
     * Yazi listesi icin schema.org grafigi: CollectionPage + ItemList.
     *
     * KANONIK URL ACIKCA GECIRILIR; `siteData['page']['canonical']` OKUNMAZ.
     * O her zaman kok sayfa degerini tasir (anasayfa "/"), boylece /notlar
     * JSON-LD'de "/" olarak cikiyordu. Kategori sayfalari da bu sablonu
     * paylasir ve her biri kendi canonical'ini (/kategori/<slug>) hazirlar.
     *
     * @param array<string,mixed> $siteData
     */
    private function postsIndexJsonLd(array $siteData, string $title, string $description, string $canonical): string
    {
        return SchemaService::encode(SchemaService::postsIndexGraph(
            $siteData,
            $title,
            $description,
            $canonical,
            '/' . $this->prettyPath($this->postsFile())
        ));
    }

    /** 404 govdesi. Yayin ve onizleme ayni yolu kullanir. */
    public function renderNotFoundHtml(array $siteData, array $manifest, string $domain = ''): string
    {
        $templates = $manifest['templates'] ?? [];
        if (!isset($templates['not_found'])) return '';
        $domain = $domain !== '' ? $domain : (string)($siteData['site']['domain'] ?? '');
        $nf = $siteData;
        // Aciklama 70-155 araliginda olmali (SEO denetimi + arama sonucu);
        // tek cumlelik "Aradığınız sayfa bulunamadı." kisa kaliyordu.
        $nfDescr = 'Aradığınız sayfa bulunamadı ya da taşınmış olabilir. Ana sayfaya dönüp menüden aradığınız içeriğe ulaşabilirsiniz.';
        $nf['page'] = array_merge($nf['page'], ['title' => $this->fitSeoTitle('Sayfa bulunamadı', $siteData), 'description' => $nfDescr, 'canonical' => $domain . '/404.html']);
        $this->renderer->setData($nf);
        // Sablonda bayat/bos aciklama ve kisa baslik ("Sayfa bulunamadi")
        // kalmasin: HayOS'un metinleri yazilir.
        $nfHtml = $this->applyPageSeo($this->renderer->render($templates['not_found']), ['description' => $nfDescr, 'og_image' => '', 'no_index' => 1]);
        return $this->fitHtmlTitle($nfHtml, $siteData);
    }

    /** Bir yazinin yorum agacini + sayacini yazi verisine baglar. */
    private function postComments(array $post, array $commentsMap): array
    {
        $tree = $commentsMap[(int)($post['id'] ?? 0)] ?? [];
        $total = count($tree);
        foreach ($tree as $c) $total += count($c['replies'] ?? []);
        $post['comments'] = $tree;
        $post['has_comments'] = $tree !== [];
        $post['comments_count'] = $total;
        return $post;
    }

    /**
     * Yazi sablonu icin renderer veri baglami. Yayin dongusu, ceviri
     * varyantlari ve onizleme ayni baglami uretir.
     *
     * @return array{data:array<string,mixed>,meta_title:string}
     */
    private function postView(array $siteData, array $post): array
    {
        $metaTitle = trim((string)($post['meta_title'] ?? ''));
        $metaDescr = trim((string)($post['meta_description'] ?? ''));
        $postData = $siteData;
        $postData['page'] = array_merge($postData['page'], [
            'title' => (string)($post['title'] ?? ''),
            'description' => $metaDescr !== '' ? $metaDescr : (string)($post['description'] ?? ''),
            'canonical' => (string)($post['url'] ?? ''),
            'language' => $siteData['site']['language'] ?? 'tr',
            'hreflangs' => $this->hreflangs($post, $siteData),
        ]);
        $related = $siteData['related_posts_map'][(int)($post['id'] ?? 0)] ?? [];
        $postData['related_posts'] = $related;
        // Tekrarlayan basliksiz liste kompozisyonu: has_* bayragi
        // section'i bir kez acar, icteki liste iterate eder.
        // (Cift {{#related_posts}} NxN kart basar.)
        $postData['has_related_posts'] = $related !== [];
        $postData['post'] = $this->postComments($post, $siteData['comments_by_post'] ?? []);
        // post.description (temada meta aciklama / ozet olarak kullanilir) SEO
        // alanini oncelikle kullanir; bos ise postComments'in verdigi ozet kalir.
        if ($metaDescr !== '') $postData['post']['description'] = $metaDescr;
        // Onceki/sonraki yazi gezinmesi: siteData['posts'] yeni->eski sirali.
        // Yaygin blog/WP sozlesmesi: onceki yazi daha ESKI (i+1), sonraki yazi
        // daha YENI (i-1). Sablonlarda "← Onceki yazi" solda, "Sonraki yazi →"
        // sagda bu sirayla kullanilir (Örnek Optik post.html).
        $listPosts = array_values($siteData['posts'] ?? []);
        $selfIdx = null;
        foreach ($listPosts as $ix => $lp) {
            if ((int)($lp['id'] ?? 0) === (int)($post['id'] ?? 0)) { $selfIdx = $ix; break; }
        }
        $prevPost = ($selfIdx !== null && isset($listPosts[$selfIdx + 1])) ? $listPosts[$selfIdx + 1] : null;
        $nextPost = ($selfIdx !== null && isset($listPosts[$selfIdx - 1])) ? $listPosts[$selfIdx - 1] : null;
        $postData['post']['prev_post'] = $prevPost ? ['title' => (string)($prevPost['title'] ?? ''), 'url' => (string)($prevPost['url'] ?? ''), 'link' => (string)($prevPost['link'] ?? '')] : null;
        $postData['post']['next_post'] = $nextPost ? ['title' => (string)($nextPost['title'] ?? ''), 'url' => (string)($nextPost['url'] ?? ''), 'link' => (string)($nextPost['link'] ?? '')] : null;
        return ['data' => $postData, 'meta_title' => $metaTitle];
    }

    /**
     * Tek yazi govdesi. Onizlemede $post verilmezse en gecerli gercek yazi
     * secilir; boylece "Yazi" sablonu ornek veriyle degil canli icerikle basar.
     */
    public function renderPostHtml(array $siteData, array $manifest, ?array $post = null, string $domain = ''): string
    {
        $templates = $manifest['templates'] ?? [];
        if (!isset($templates['post'])) return '';
        if ($post === null) {
            // collectSiteData() zaten published_at'a gore yeniden eskiye sirali
            // doner; yine de en gecerliyi acikca sec (bos/null tarihli yazilarda
            // ilk kayit dusmesin diye).
            $best = null;
            $bestKey = null;
            foreach ((array)($siteData['posts'] ?? []) as $p) {
                $key = (string)($p['published_at'] ?? $p['created_at'] ?? '');
                if ($best === null || $key > $bestKey) { $best = $p; $bestKey = $key; }
            }
            if ($best === null) return '';
            $post = $best;
        }
        $view = $this->postView($siteData, $post);
        $this->renderer->setData($view['data']);
        return $this->applyPostSeo($this->renderer->render($templates['post']), $post, $view['meta_title'], (string)($view['data']['post']['json_ld'] ?? $post['json_ld'] ?? ''));
    }

    private function renderTemplates(string $releasePath, array $siteData, array $manifest, string $themePath = ''): array
    {
        $templates = $manifest['templates'] ?? [];
        $domain = $siteData['site']['domain'];
        if ($themePath !== '') $this->renderThemePath = $themePath;
        if ($releasePath !== '') $this->renderReleasePath = $releasePath;

        if (isset($templates['home'])) {
            $home = $this->renderHomeHtml($siteData, $manifest);
            file_put_contents($releasePath . '/index.html', $home['html']);
        }
        if (isset($templates['posts'])) {
            // Kategori arsivleri asagida posts sablonuyla basilmaya devam eder.
            $postsHtml = $this->renderPostsHtml($siteData, $manifest, $domain);
            file_put_contents($releasePath . '/' . $this->postsFile(), $postsHtml);
            // Sayfalama: settings.posts_per_page > 0 ise 2..N (notlar-2.html ...).
            foreach ($this->extraPageNumbers($siteData['posts'] ?? []) as $pn) {
                file_put_contents($releasePath . '/' . $this->pageFile($this->postsFile(), $pn), $this->renderPostsHtml($siteData, $manifest, $domain, $pn));
            }
            // Kategori arsivleri: posts sablonuyla, kategoriye filtreli.
            // Satir baglantilari kok-goreli (/slug); gorsel/dosya yollari ../ ile cozulur.
            foreach (($siteData['category_pages'] ?? []) as $catPage) {
                $cname = (string)($catPage['name'] ?? '');
                $cfile = (string)($catPage['file'] ?? '');
                if ($cname === '' || $cfile === '') continue;
                $cf = array_values(array_filter($siteData['posts'], static fn($p) => (string)($p['category'] ?? '') === $cname));
                if ($cf === []) continue;
                foreach ($cf as &$fp) {
                    $fp['file'] = '../' . basename((string)$fp['file']);
                    // Uzantisiz SEO linki de alt dizinden kokte cikis ister.
                    $fp['link'] = '/' . $this->prettyPath(basename((string)$fp['file']));
                }
                unset($fp);
                $catData = $siteData;
                $catData['posts'] = $cf;
                // Kategori ciktisi bir alt dizindedir (kategori/<slug>.html):
                // tema kokune gore asset yollari ../ ile cozulur, aksi halde
                // CSS/JS kategori sayfalarinda 404 olur.
                $catAssets = $siteData['assets'] ?? ['css' => 'assets/css/style.css', 'js' => 'assets/js/main.js'];
                foreach ($catAssets as $ak => $av) {
                    if (is_string($av) && $av !== '' && !preg_match('#^(https?://|/|data:)#', $av)) $catAssets[$ak] = '../' . ltrim($av, '/');
                }
                $catData['assets'] = $catAssets;
                // Kategori aciklamasi (categories.descr) varsa hem meta aciklama
                // hem arsivin gorunur girisi olur; bossa uretilen metin kullanilir.
                $catIntro = trim((string)($catPage['descr'] ?? ''));
                $catDescr = $catIntro !== '' ? $catIntro : $this->categoryDescription($cname, (string)($siteData['site']['name'] ?? ''), (string)($siteData['site']['description'] ?? ''));
                // Kategori basligi bir sayfayla cakisirsa arsive "Yazıları" ekle
                // (ayni <title> iki kez uretilmesin).
                $catTitle = $cname;
                foreach ((array)($siteData['pages'] ?? []) as $__pp) {
                    if (mb_strtolower(trim((string)($__pp['title'] ?? '')), 'UTF-8') === mb_strtolower($cname, 'UTF-8')) {
                        $catTitle = $cname . ' Yazıları';
                        break;
                    }
                }
                // Kategori arsivi: sayfa kimligi kategoriye ait (h1/breadcrumb/lead).
                // hero_title bos kalirsa posts.html "Yazilar" yazar; cat_slug body
                // sinifi ve sablon icin asagida page'e konur.
                $catData['page'] = array_merge($siteData['page'], ['title' => $this->fitSeoTitle($catTitle, $siteData), 'description' => $catDescr, 'canonical' => $domain . '/' . $this->prettyPath($cfile), 'intro' => '', 'hero_title' => $cname, 'hero_subtitle' => $catDescr, 'cat_slug' => (string)($catPage['slug'] ?? '')]);
                $catData['posts_count'] = count($cf);
                $catData['categories_count'] = count($siteData['category_pages'] ?? []);
                // Kategori sayfa 1'i de X yazi ile kes + sayfalama cubugunu doldur.
                // Onceden yalniz -2/-3 sayfalari paginateData'dan geciyordu; sayfa 1
                // TUM yazilari basiyor ve cubuk bos kaliyordu (alt sayfalar erisilemez).
                // Alt sayfalar TAM listeden kesilsin diye tam kopya ayri tutulur.
                $catFull = $catData;
                $catData = $this->paginateData($catData, 1, $cfile, $domain);
                // Kategori sayfasi posts sablonunu kullandigi icin page.json_ld
                // ZORUNLU: posts.html'deki {{{ page.json_ld }}} aksi halde BOS
                // <script type="application/ld+json"></script> basar ve Google
                // structured data'yi gormez (parcalanan JSON). Ayni ureticiden
                // gecer, ItemList yalniz BU kategoriye filtrelenmis postlari
                // sayar.
                $catData['page']['json_ld'] = $this->postsIndexJsonLd(
                    $catData,
                    $cname . ' - ' . $siteData['site']['name'],
                    $catDescr,
                    $domain . '/' . $this->prettyPath($cfile)
                );
                $this->renderer->setData($catData);
                $catHtml = $this->renderer->render($templates['posts']);
                // Tema assetleri koklu yazabiliyor; alt dizinde hepsi onek alir.
                $catHtml = $this->prefixRelativeUrls($catHtml, '../');
                // Site geneli SEO kategori arsivine de uygulanir.
                // Ince arsiv (yazi sayisi az) arama sonucuna cikmaz: noindex.
                $catNoindex = IndexPolicy::isThinArchive(count($cf)) ? 1 : 0;
                $catHtml = $this->applyPageSeo($catHtml, ['no_index' => $catNoindex, 'og_image' => '', 'description' => $catDescr, 'url' => (string)($catData['page']['canonical'] ?? '')], (string)($catData['page']['json_ld'] ?? ''));
                $catHtml = ArchiveLinks::insert($catHtml, ArchiveLinks::categoriesNav($siteData, (string)($catPage['slug'] ?? '')), ArchiveLinks::NAV_CLASS);
                $catHtml = ArchiveLinks::insertIntro($catHtml, $catIntro);
                $outCat = $releasePath . '/' . $cfile;
                $outCatDir = dirname($outCat);
                if (!is_dir($outCatDir) && !mkdir($outCatDir, 0755, true) && !is_dir($outCatDir)) {
                    throw new RuntimeException('Kategori dizini oluşturulamadı: ' . $outCatDir);
                }
                file_put_contents($outCat, $catHtml);
                // Kategori sayfalamasi: kategori/<slug>-2.html ...
                foreach ($this->extraPageNumbers($cf) as $pn) {
                    $catPageData = $this->paginateData($catFull, $pn, $cfile, $domain);
                    // Sayfali kategori arsivinin title'i sayfa 1'le cakisir; " - Sayfa N" eklenir.
                    $catPageData['page']['title'] = $this->fitSeoTitle($catTitle . ' - Sayfa ' . $pn, $siteData);
                    $catPageData['page']['json_ld'] = $this->postsIndexJsonLd($catPageData, $cname . ' - ' . $siteData['site']['name'], (string)($catPageData['page']['description'] ?? $catDescr), (string)$catPageData['page']['canonical']);
                    $this->renderer->setData($catPageData);
                    $catPageHtml = $this->prefixRelativeUrls($this->renderer->render($templates['posts']), '../');
                    $catPageHtml = $this->applyPageSeo($catPageHtml, ['no_index' => $catNoindex, 'og_image' => '', 'description' => $catDescr, 'url' => (string)($catPageData['page']['canonical'] ?? '')], (string)($catPageData['page']['json_ld'] ?? ''));
                    $catPageHtml = ArchiveLinks::insert($catPageHtml, ArchiveLinks::categoriesNav($siteData, (string)($catPage['slug'] ?? '')), ArchiveLinks::NAV_CLASS);
                    $catPageHtml = ArchiveLinks::insertIntro($catPageHtml, $catIntro);
                    file_put_contents($releasePath . '/' . $this->pageFile($cfile, $pn), $catPageHtml);
                }
            }
        }
        if (isset($templates['not_found'])) {
            file_put_contents($releasePath . '/404.html', $this->renderNotFoundHtml($siteData, $manifest, $domain));
        }
        if (isset($templates['post'])) {
            $postTemplate = $templates['post'];
            $trByPost = $siteData['translations_by_post'] ?? [];
            $commentsMap = $siteData['comments_by_post'] ?? [];
            foreach ($siteData['posts'] as $p) {
                $view = $this->postView($siteData, $p);
                $postData = $view['data'];
                $metaTitle = $view['meta_title'];
                $this->renderer->setData($postData);
                $html = $this->renderer->render($postTemplate);
                $html = $this->applyPostSeo($html, $p, $metaTitle, (string)($postData['post']['json_ld'] ?? $p['json_ld'] ?? ''));
                $html = $this->fitHtmlTitle($html, $siteData);
                $html = $this->injectHreflangs($html, (array)($postData['page']['hreflangs'] ?? []));
                // Yazinin altinda kategori arsivi + yazi listesi baglantisi.
                $html = ArchiveLinks::insert($html, ArchiveLinks::postTaxonomy($p, $siteData), ArchiveLinks::TAXONOMY_CLASS, true);
                file_put_contents($releasePath . '/' . $p['file'], $html);
                // Gercek cevrilmis icerik varyantlari.
                foreach (($p['tr_langs'] ?? []) as $lang) {
                    $lang = (string)$lang;
                    $row = $trByPost[(int)$p['id']][$lang] ?? null;
                    if (!$row) continue;
                    $tp = $this->enrichPost(array_merge($p, [
                        'title' => (string)$row['title'], 'descr' => (string)$row['descr'],
                        'ozet' => (string)$row['ozet'], 'body' => (string)$row['body'],
                        'faq' => $row['faq'], 'cover_alt' => (string)$row['cover_alt'],
                    ]), $domain, $siteData['site'] ?? []);
                    $base = $p['file'];
                    $pos = strrpos($base, '.html');
                    $file = $pos === false ? $base . '.' . $lang : substr($base, 0, $pos) . '.' . $lang . '.html';
                    $tp['url'] = $domain . '/' . $this->prettyPath($file);
                    $tp['file'] = $file;
                    $tp['json_ld'] = $this->postJsonLd($tp, $siteData['site'] ?? []);
                    $langData = $postData;
                    $langData['post'] = $this->postComments($tp, $commentsMap);
                    $langData['page'] = array_merge($postData['page'], ['language' => $lang, 'canonical' => $tp['url'], 'title' => $tp['title'], 'description' => $tp['description']]);
                    $langData['site']['language'] = $lang;
                    $this->renderer->setData($langData);
                    $postLangHtml = $this->fitHtmlTitle($this->renderer->render($postTemplate), $siteData);
                    $postLangHtml = $this->injectHreflangs($postLangHtml, (array)($langData['page']['hreflangs'] ?? []));
                    file_put_contents($releasePath . '/' . $file, $postLangHtml);
                }
            }
        }
        if (isset($templates['page'])) {
            $pageTemplate = $templates['page'];
            $homeId = $this->homepageId();
            foreach ($siteData['pages'] as $pg) {
                $isHome = $homeId > 0 && (int)($pg['id'] ?? 0) === $homeId;
                // Ev sayfasi yalnizca /index.html olarak cikar; slug dosyasi
                // hem yinelenen icerik hem dogrulama kirilmasidir (belge govdedeki
                // tema degiskenleri sayfa baglaminda cozulemez).
                if ($isHome) continue;
                // Yazi listesi dosyasi (notlar.html) arsiv bolumunundur; ayni
                // slug'li sayfa dosyasi ustune yazmaz, liste basligi/aciklamasi
                // o sayfadan gelir.
                if (($pg['file'] ?? '') === $this->postsFile()) continue;
                $pageData = $siteData;
                $pageData['page'] = $this->pageView($pg, $siteData, $domain, $isHome ? $domain . '/' : $pg['url']);
                $pageData = $this->withActiveNav($pageData, (string)($pg['url'] ?? '/'));
                // Hiyerarsik cikti (ebeveyn/cocuk.html) alt klasordedir: tema
                // kokune gore asset yollari ../ ile cozulmezse CSS/JS 404 olur
                // (kategori arsivlerindeki duzeltmeyle ayni kural).
                $depthPrefix = $this->nestedAssetPrefix((string)($pg['file'] ?? ''));
                if ($depthPrefix !== '') {
                    $pageAssets = $siteData['assets'] ?? [];
                    foreach ($pageAssets as $ak => $av) {
                        if (is_string($av) && $av !== '' && !preg_match('#^(https?://|/|data:)#', $av)) $pageAssets[$ak] = $depthPrefix . ltrim($av, '/');
                    }
                    $pageData['assets'] = $pageAssets;
                }
                $this->renderer->setData($pageData);
                // Tam belge sayfalar (pages.template = 'document'): govde basli basina
                // bir HTML belgedir; tema statik sayfasiyla ayni hattan (site verisiyle
                // render edilip aynen) yayinlanir. Standart sayfalar page.html kullanir.
                // Hiyerarsik cikti (ebeveyn/cocuk.html) icin alt klasor acilir.
                $outFile = $releasePath . '/' . $pg['file'];
                $outDir = dirname($outFile);
                if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
                    throw new RuntimeException('Sayfa dizini oluşturulamadı: ' . $outDir);
                }
                if (($pg['template'] ?? null) === 'document') {
                    // Tam belge: govde basli basina HTML'dir, aynen yayinlanir.
                    // clean_body burada YASAK: makale govdesi icin yazilmis
                    // arindiricidir, belge iskeletini (<head>, CSS/JS) söker.
                    // Sema yine HayOS'tan girer (tema basmadiysa head'e eklenir).
                    $docHtml = $this->renderer->renderString((string)$pg['body']);
                    file_put_contents($outFile, $this->injectHreflangs($this->applyPageSeo($docHtml, $pg, (string)($pageData['page']['json_ld'] ?? '')), (array)($pageData['page']['hreflangs'] ?? [])));
                } else {
                    $html = $this->renderer->render($pageTemplate);
                    $html = $this->applyPageSeo($html, $pg, (string)($pageData['page']['json_ld'] ?? ''));
                    $html = $this->injectHreflangs($html, (array)($pageData['page']['hreflangs'] ?? []));
                    file_put_contents($outFile, $html);
                    // Cevrilmis sayfa varyantlari (yazilarla ayni hat).
                    $trByPage = $siteData['translations_by_page'] ?? [];
                    foreach (($pg['tr_langs'] ?? []) as $lang) {
                        $lang = (string)$lang;
                        $row = $trByPage[(int)$pg['id']][$lang] ?? null;
                        if (!$row) continue;
                        $tp = array_merge($pg, [
                            'title' => (string)$row['title'], 'short' => (string)($row['short'] ?? ''),
                            'descr' => (string)$row['descr'], 'ozet' => (string)$row['ozet'],
                            'body' => (string)$row['body'], 'faq' => $row['faq'],
                            'cover_alt' => (string)$row['cover_alt'],
                            'meta_title' => (string)($row['meta_title'] ?? ''),
                            'meta_description' => (string)($row['meta_description'] ?? ''),
                        ]);
                        $base = $pg['file'];
                        $pos = strrpos($base, '.html');
                        $vfile = $pos === false ? $base . '.' . $lang : substr($base, 0, $pos) . '.' . $lang . '.html';
                        $tp['url'] = $domain . '/' . $this->prettyPath($vfile);
                        $pageData['page'] = array_merge($this->pageView($tp, $siteData, $domain, $tp['url']), ['language' => $lang]);
                        $pageData['site']['language'] = $lang;
                        $this->renderer->setData($pageData);
                        $vhtml = $this->renderer->render($pageTemplate);
                        $vhtml = $this->applyPageSeo($vhtml, $tp, (string)($pageData['page']['json_ld'] ?? ''));
                        $vhtml = $this->injectHreflangs($vhtml, (array)($pageData['page']['hreflangs'] ?? []));
                        $vOut = $releasePath . '/' . $vfile;
                        $vDir = dirname($vOut);
                        if (!is_dir($vDir) && !mkdir($vDir, 0755, true) && !is_dir($vDir)) continue;
                        file_put_contents($vOut, $vhtml);
                    }
                }
            }
        }
        $extraPages = $themePath !== '' ? $this->publishExtraPages($releasePath, $themePath, $manifest, $siteData) : [];
        $this->generateSitemap($releasePath, $siteData, $extraPages);
        $this->generateRobots($releasePath, $siteData);
        // IndexNow dogrulama anahtari: /<anahtar>.txt site kokunde yayinlanir.
        $this->writeIndexNowKey($releasePath);
        // Arama motoru dogrulama dosyalari (GSC/Bing): storage/verification -> kok.
        try {
            $__vStorage = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
            VerificationFiles::syncToRelease($__vStorage . '/verification', $releasePath);
        } catch (Throwable $e) {
            error_log('verification sync: ' . $e->getMessage());
        }
        $this->exportRedirects($releasePath);
        return $extraPages;
    }

    /**
     * Rol sablonlari disindaki tema kokundeki *.html dosyalari statik
     * sayfa olarak yayinlanir (basit siteler: hizmet/kurs/iletisim
     * sayfalari). Rol sablonlariyla AYNI motor ve veriyle render edilir;
     * boylece {{ site.* }}/{{ page.* }} etiketleri yayinda ham kalmaz.
     * Dosyalar yuklemede guvenlik taramasindan gecmistir.
     * @param array<string,mixed> $siteData
     * @return list<string> yayinlanan dosya adlari
     */
    private function publishExtraPages(string $releasePath, string $themePath, array $manifest, array $siteData = []): array
    {
        $roles = [];
        foreach (($manifest['templates'] ?? []) as $roleFile) {
            if (is_string($roleFile)) $roles[basename($roleFile)] = true;
        }
        $domain = (string)($siteData['site']['domain'] ?? '');
        $siteName = (string)($siteData['site']['name'] ?? '');
        // DB sayfa ciktilari (pages tablosu) statik kopyalari EZER: panelden yonetilen
        // sayfalar, temadaki ayni adli statik dosyadan onceliklidir.
        $pageBases = [];
        foreach (($siteData['page_bases'] ?? []) as $file) {
            $pageBases[(string)$file] = true;
        }
        $published = [];
        foreach (glob($themePath . '/*.html') ?: [] as $file) {
            $base = basename((string)$file);
            if (isset($roles[$base])) continue;
            // Yazi listesi dinamik uretilir (POSTS_FILE); temadaki ayni adli
            // statik dosya dinamik ciktiyi ezemez.
            if ($base === $this->postsFile()) continue;
            if (isset($pageBases[$base])) continue;
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $base)) continue;
            $stem = (string)pathinfo($base, PATHINFO_FILENAME);
            $title = ucwords(str_replace(['-', '_'], ' ', $stem));
            $pageData = $siteData;
            $pageData['page'] = array_merge(is_array($siteData['page'] ?? null) ? $siteData['page'] : [], [
                'title' => $this->fitSeoTitle($title, $siteData),
                'description' => (string)($siteData['site']['description'] ?? ''),
                'canonical' => $domain !== '' ? $domain . '/' . $this->prettyPath($base) : $base,
                'language' => $siteData['site']['language'] ?? 'tr',
            ]);
            $this->renderer->setData($pageData);
            // Rol sablonlariyla ayni hat: Mustache render + (php temalarda) PHP.
            if (file_put_contents($releasePath . '/' . $base, $this->renderer->render($base)) !== false) $published[] = $base;
        }
        sort($published);
        return $published;
    }

    /**
     * Faz 9 (CMS senkronu): temada statik olarak yayinlanan ekstra sayfa
     * dosyalarini DB pages tablosuna import eder. Boylece aktif temadaki
     * iceriklerin tamami panelden yonetilebilir (URL editörü == yayin).
     * Kurallar:
     *  - DB'de ayni slug'da PUBLISHED sayfa varsa -> dokunulmaz (panel kazanir).
     *  - Yoksa veya draft ise -> temanin render edilmis ciktisi body olarak
     *    yazilir, template=document, status=published yapilir.
     *  - Yayini GERI ALMAZ; hata yalnizca loglanir (terminal adimlar sonrasi).
     * @param list<string> $extraPages yayinlanan statik dosya adlari
     */
    public function syncStaticPagesToDb(string $releasePath, array $extraPages): void
    {
        try { \MiniCms\DB\Schema::ensurePages($this->pdo); } catch (\Throwable $ignored) {
        }
        foreach ($extraPages as $base) {
            if (!is_string($base) || !preg_match('/^[A-Za-z0-9._-]+\.html$/', $base)) continue;
            $stem = basename($base, '.html');
            if ($stem === '' || $stem === 'index' || $stem !== (string)pathinfo($base, PATHINFO_FILENAME)) continue;
            $slug = strtolower($stem);
            if (!preg_match('/^[a-z0-9-]+$/', $slug)) continue;

            $stmt = $this->pdo->prepare('SELECT id, status FROM pages WHERE slug = ? LIMIT 1');
            $stmt->execute([$slug]);
            $row = $stmt->fetch();
            if ($row && (string)$row['status'] === 'published') continue;

            $body = @file_get_contents($releasePath . '/' . $base);
            if ($body === false || trim($body) === '') continue;

            $title = '';
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $m)) {
                $title = trim(html_entity_decode((string)$m[1], ENT_QUOTES, 'UTF-8'));
                $title = (string)preg_replace('/\s*[·|–—-]\s*(.+)$/u', '', $title);
            }
            if ($title === '') $title = ucwords(str_replace(['-', '_'], ' ', $slug));
            $title = mb_substr(trim($title), 0, 200);
            if ($title === '') $title = $slug;

            if ($row) {
                $this->pdo->prepare("UPDATE pages SET body = ?, title = ?, template = 'document', status = 'published', updated_at = NOW() WHERE id = ?")
                    ->execute([$body, $title, (int)$row['id']]);
                audit('page.sync_from_theme', $slug . ' (guncellendi)');
                continue;
            }
            $this->pdo->prepare("INSERT INTO pages (slug, title, short, hero_title, hero_subtitle, category, body, status, template, purpose, show_in_menu, seo_score, cover_alt, descr, no_index) VALUES (?, ?, ?, ?, ?, '', ?, 'published', 'document', 'normal', 0, 70, '', '', 0)")
                ->execute([$slug, $title, mb_substr($title, 0, 120), $title, $title, $body]);
            audit('page.sync_from_theme', $slug . ' (document olusturuldu)');
        }
    }
}
