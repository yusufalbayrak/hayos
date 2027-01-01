<?php
declare(strict_types=1);

/** ThemePublisher concern: Publish methods. */
trait ThemePublisherPublishTrait
{
    /**
     * @return array{ok:bool,release?:string,slug?:string,version?:string,error?:string,message:string}
     */
    public function publish(string $slug, string $version): array
    {
        // Pages şeması bu kolonlari garanti etmezse yayin siradaki
        // INSERT/SELECT'te "column bulunamadi" ile patlar. Yayin oncesi
        // idempotent DDL ile dogrula (istenir filmse geri kalmasin).
        try {
            \MiniCms\DB\Schema::ensurePages($this->pdo);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'SCHEMA', 'message' => 'pages şeması doğrulanamadı: ' . $e->getMessage()];
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return ['ok' => false, 'error' => 'INVALID_SLUG', 'message' => 'Geçersiz slug'];
        }
        $theme = $this->repo->getBySlugAndVersion($slug, $version);
        if (!$theme) {
            return ['ok' => false, 'error' => 'THEME_NOT_FOUND', 'message' => 'Tema bulunamadı: ' . $slug . ' ' . $version];
        }
        $themePath = (string)$theme['storage_path'];
        $wasActiveTheme = (string)($theme['status'] ?? '') === 'active';
        if (!is_dir($themePath)) {
            $this->repo->setError((int)$theme['id'], 'THEME_NOT_FOUND', 'Tema dosyalari yok');
            return ['ok' => false, 'error' => 'THEME_NOT_FOUND', 'message' => 'Tema dosyaları bulunamadı'];
        }

        $manifest = json_decode((string)$theme['manifest_json'], true);
        if (!is_array($manifest)) {
            return ['ok' => false, 'error' => 'INVALID_MANIFEST', 'message' => 'Tema manifesti bozuk'];
        }
        $scriptsEnabled = !empty($manifest['scripts_enabled']);
        // Tek hostta scriptli yayin sandbox'lidir (router CSP); ayri host
        // sarti kalkti. Uyarilar temanin script_warning alaninda tasinir.
        // Tema PHP'si sunucuda yurutulur (WordPress guven siniri: yukleyen
        // admin'e guvenilir). Global kill-switch kapaliysa yayin durur.
        $phpWanted = !empty($manifest['php_enabled']);
        $phpAllowed = $phpWanted && ($this->config['features']['theme_php'] ?? false);
        if ($phpWanted && !$phpAllowed) {
            return [
                'ok' => false,
                'error' => 'PHP_DISABLED',
                'message' => 'Bu tema PHP çalıştırıyor; features.theme_php kapalı olduğu için yayınlanamaz.',
            ];
        }

        // Crash kurtarma: onceki switch iki rename arasinda olduyse
        // public/site yok ama yedek duruyordur; once onu yerine koy.
        $this->recoverOrphanedSwitch();

        // Yayin kilidi: iki aktivasyon ayni anda calismasin.
        if (!is_dir($this->releasesDir)) mkdir($this->releasesDir, 0755, true);
        $lockPath = $this->releasesDir . '/.publish.lock';
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            return ['ok' => false, 'error' => 'LOCK_FAILED', 'message' => 'Yayın kilidi açılamadı'];
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return ['ok' => false, 'error' => 'PUBLISH_LOCKED', 'message' => 'Başka bir yayın sürüyor, sonra tekrar deneyin'];
        }

        $releaseName = '';
        $releasePath = '';
        try {
            $this->repo->updateStatus((int)$theme['id'], 'validating');
            $siteData = $this->collectSiteData();
            $releaseName = 'release_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
            $releasePath = $this->releasesDir . '/' . $releaseName;
            mkdir($releasePath, 0755, true);

            // theme_releases satiri: validating.
            $releaseId = $this->insertRelease((int)$theme['id'], $slug, $version, $releaseName, $releasePath, 'validating');

            $this->renderer = new ThemeRenderer($themePath);
            $this->renderThemePath = $themePath;
            $this->renderer->setEngine((string)($manifest['engine'] ?? 'mustache'));
            $this->renderer->setPhpEnabled($phpAllowed);

            // Faz 8: tema degisiminde onceki aktif temanin admin bloklarini
            // hedef temaya aktar (hedefte o rol icin DB kaydi yoksa; paket
            // default'unu bozmaz). Ayni tema tekrar yayinlanirsa hedef==aktif,
            // aktarim no-op'tur ve populateBlocks theme_id'den okumaya devam eder.
            $this->carryBlocksToTheme((int)$theme['id']);

            // Blokları render et, sonra veriyi renderer'a yükle (themes_preview.php
            // ile birebir; tersi yapılırsa renderer eski blocks=[] yakalar).
            $this->populateBlocks($siteData, $themePath, $manifest, (int)$theme['id']);
            $this->renderer->setData($siteData);

            $this->renderReleasePath = $releasePath;
            $this->copyAssets($themePath, $releasePath, $manifest);
            $this->renderPartials($releasePath, $siteData);
            $extraPages = $this->renderTemplates($releasePath, $siteData, $manifest, $themePath);
            $this->applyEmptyArchivePolicy($releasePath);
            // Icon fontlari varsa SVG sprite'a cevir (HTML + CSS; optimizeCss'ten once).
            try {
                $this->applyIconSprite($releasePath, false);
                $this->applyFontFamilyMapToHtml($releasePath);
            } catch (Throwable $e) {
                error_log('icon sprite: ' . $e->getMessage());
            }
            // Gorsel hatti: width/height (CLS 0) + varyantlardan srcset + lazy.
            // injectHeroPreloads'tan ONCE calisir; boylece LCP preload'u
            // imagesrcset'i de tasir ve LCP'den lazy cikarilir.
            $this->optimizeImages($releasePath);
            // CSS hatti: minify + kullanilmayan @font-face budama; rapor
            // storage/seo/css-latest.json (data-URI font denetimi dahil).
            try {
                $cssReport = $this->optimizeCss($releasePath);
                $cssStorage = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
                CssPipeline::saveReport($cssReport, $cssStorage);
            } catch (Throwable $e) {
                error_log('css pipeline: ' . $e->getMessage());
            }
            // Gereksiz/tekrar eden script etiketlerini kaldir (i18n -> main gibi).
            try {
                $this->pruneRedundantScripts($releasePath);
            } catch (Throwable $e) {
                error_log('redundant scripts: ' . $e->getMessage());
            }
            // Icon sprite override CSS + head link (optimizeCss sonrasi; prune edilmesin).
            try {
                $this->applyIconSprite($releasePath, true);
            } catch (Throwable $e) {
                error_log('icon sprite css: ' . $e->getMessage());
            }
            $this->injectHeroPreloads($releasePath);
            $this->injectFontPreloads($releasePath);
            $this->stampAssetVersions($releasePath);
            $this->writeSitePolicy($releasePath, $scriptsEnabled, (string)($siteData['site']['domain'] ?? ''));
            $this->writeAppearance($releasePath, $manifest);
            // Icerik linki normalizasyonu: ic baglantilardaki ".html" uzantisi
            // temiz URL'ye cevrilir (router'in 301 adimini ortadan kaldirir).
            try {
                $this->normalizeHtmlLinks($releasePath, (string)($siteData['site']['domain'] ?? ''));
            } catch (Throwable $e) {
                error_log('html link normalize: ' . $e->getMessage());
            }
            // Meta aciklama hatti: bos / asiri uzun / artikli aciklamalari
            // 70-155 araligina oturtur (bos olani sayfanin kendi metninden uretir).
            try {
                $this->normalizeDescriptions($releasePath, $siteData);
            } catch (Throwable $e) {
                error_log('meta description: ' . $e->getMessage());
            }
            // Analitik beacon: analitik aciksa yayinlanan sayfalara hafif takip
            // betigi ekler (AI yonlendirme/referrer siniflandirmasi icin).
            try {
                require_once dirname(__DIR__) . '/AnalyticsBeacon.php';
                $adminHost = class_exists(\MiniCms\Security\ThemePolicy::class)
                    ? \MiniCms\Security\ThemePolicy::adminHost()
                    : (string)getenv('MINICMS_ADMIN_HOST');
                AnalyticsBeacon::inject(
                    $releasePath,
                    $this->flag('feature_analytics', true),
                    $adminHost
                );
            } catch (Throwable $e) {
                error_log('analytics beacon: ' . $e->getMessage());
            }

            $validation = $this->validateRelease($releasePath, $extraPages, (string)($siteData['site']['domain'] ?? ''));
            if (!$validation['ok']) {
                throw new RuntimeException('Release doğrulama başarısız: ' . implode(', ', $validation['errors']));
            }
            // SEO kapisi (Katman 2): yayin cikitisi sayfa sayfa olculur,
            // rapor storage/seo/gate-latest.json dosyasina yazilir. "strict"
            // modda hata varken yayin iptal edilir (eski release yayinda kalir);
            // "warn" (varsayilan) yalniz rapor uretir.
            $seoMode = $this->siteSetting('seo_gate_mode', 'warn');
            if (!in_array($seoMode, ['off', 'warn', 'strict'], true)) $seoMode = 'warn';
            if ($seoMode !== 'off' && $this->siteSetting('seo_robots') !== '0') {
                $seoReport = SeoGate::checkRelease($releasePath, (string)($siteData['site']['domain'] ?? ''), [
                    'noindex_allowed' => $this->noindexAllowedFiles(),
                    // 301 kaynagi dosyalar artik servis edilmez: SeoGate onlari
                    // olcmez (kopya sayfa yonlendirildiyse baslik tekrari hatasi
                    // kalkar, kanonik sayfa tek kalir).
                    'skip_files' => $this->redirectSourceFiles(),
                    'has_org' => trim((string)($siteData['site']['name'] ?? '')) !== '',
                    'site_name' => trim((string)($siteData['site']['name'] ?? '')),
                ]);
                try {
                    $storageDir = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
                    SeoGate::saveReport($seoReport, $storageDir);
                } catch (Throwable $e) {
                    error_log('seo gate rapor: ' . $e->getMessage());
                }
                if ($seoMode === 'strict' && empty($seoReport['ok'])) {
                    throw new RuntimeException('SEO kapısı (katı mod): ' . SeoGate::errorSummary($seoReport));
                }
            }
            // SEO motoru: yayin cikitisinin SEO denetim raporu her zaman tazelenir;
            // skor esigi (seo_score_min > 0) katı modda yayini durdurur.
            $seoScoreMin = (int)$this->siteSetting('seo_score_min', '0');
            $scoreAudit = null;
            $scorePassed = true;
            try {
                require_once dirname(__DIR__) . '/SeoAudit.php';
                $scoreAudit = SeoAudit::run($releasePath, (string)($siteData['site']['domain'] ?? ''));
                $scoreThreshold = SeoAudit::thresholdCheck($scoreAudit, $seoScoreMin);
                $scoreAudit['threshold'] = $scoreThreshold + ['mode' => $seoMode];
                $scorePassed = (bool)$scoreThreshold['passed'];
                $auditStorage = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
                SeoAudit::save($scoreAudit, $auditStorage);
            } catch (Throwable $e) {
                error_log('seo audit: ' . $e->getMessage());
            }
            if ($seoMode === 'strict' && $seoScoreMin > 0 && !$scorePassed) {
                $scoreNow = $scoreAudit !== null ? (int)($scoreAudit['summary']['score'] ?? 0) : 0;
                throw new RuntimeException('SEO score threshold: score ' . $scoreNow . ', at least ' . $seoScoreMin . ' required.');
            }
            // Performans butcesi (Katman 4): rapor her zaman yazilir; mod
            // 'strict' ise butce uyarisi/olcum yoklugu yayini durdurur
            // ('warn' advisory, 'off' olcum yapilmaz).
            $perfMode = $this->siteSetting('perf_gate_mode', 'warn');
            if (!in_array($perfMode, ['off', 'warn', 'strict'], true)) $perfMode = 'warn';
            if ($perfMode !== 'off') {
                $perfReport = null;
                try {
                    $perfReport = PerfGate::checkRelease($releasePath, (string)($siteData['site']['domain'] ?? ''), [
                        'skip_files' => $this->redirectSourceFiles(),
                    ]);
                    $perfStorage = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
                    PerfGate::saveReport($perfReport, $perfStorage);
                } catch (Throwable $e) {
                    error_log('perf gate: ' . $e->getMessage());
                }
                $perfBlock = PerfGate::strictBlock($perfReport, $perfMode);
                if ($perfBlock !== null) throw new RuntimeException($perfBlock);
            }
            // Icerik denetimi: ic baglanti + kaynak + yonlendirme zinciri raporu.
            // Advisory calisir; yayini durdurmaz, rapor storage/seo/links-latest.json.
            try {
                $linkReport = LinkChecker::checkRelease($releasePath, (string)($siteData['site']['domain'] ?? ''));
                $linkStorage = (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir));
                LinkChecker::saveReport($linkReport, $linkStorage);
            } catch (Throwable $e) {
                error_log('link checker: ' . $e->getMessage());
            }
            // Ic baglanti raporu (yetim sayfalara eklenen "Ilgili sayfalar").
            try {
                InternalLinks::saveReport((array)($siteData['internal_links'] ?? []), (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir)));
            } catch (Throwable $e) {
                error_log('internal links report: ' . $e->getMessage());
            }
            $this->updateRelease($releaseId, 'ready');
            $this->repo->updateStatus((int)$theme['id'], 'ready');

            // Eski release bilgisi switch ONCESI kaydedilir.
            $previousActive = $this->repo->getActive();
            $previousRelease = $this->currentReleaseName();
            if ($previousActive && ($previousActive['slug'] !== $slug || $previousActive['version'] !== $version)) {
                $this->repo->setPreviousActive([
                    'slug' => (string)$previousActive['slug'],
                    'version' => (string)$previousActive['version'],
                    'release' => $previousRelease,
                ]);
            }

            // Atomik switch: public/ tek canonical document root.
            $this->repo->updateStatus((int)$theme['id'], 'building');
            $this->updateRelease($releaseId, 'building');
            $this->switchPublic($releasePath);

            // DB active durumu ancak basarili switch SONRASI.
            try {
                $this->pdo->beginTransaction();
                $this->repo->updateStatus((int)$theme['id'], 'active');
                $this->updateRelease($releaseId, 'active', true);
                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                // Dosya sistemini eski release'e dondur.
                $this->restorePrevious($previousRelease);
                throw new RuntimeException('DB güncellemesi başarısız, eski sürüme dönüldü: ' . $e->getMessage());
            }

            // Basarili yayin artik terminal durumdur; sonraki bakim adimlari
            // (checksum, eski release supurme) hata verirse yayin GERI ALINMAZ.
            // Aksi halde aktif release 'failed' isaretlenip dizini silinerek
            // tema sistemi tutarsiz kalabiliyordu (DB aktif, disk/checksum yok).
            try {
                $this->updateReleaseChecksum($releaseId, $releasePath);
            } catch (Throwable $e) {
                error_log('theme publish checksum: ' . $e->getMessage());
            }
            try {
                $this->cleanupOldReleases();
            } catch (Throwable $e) {
                error_log('theme publish cleanup: ' . $e->getMessage());
            }
            // CMS senkronu (Faz 9): temada statik olarak yayinlanan ekstra
            // sayfalar DB pages'e import edilir — panelden yonetilebilsin.
            // Kural: DB'de ayni slug'da PUBLISHED sayfa varsa dokunulmaz
            // (panel icerigi kazanir); yoksa/draft ise temanin render edilmis
            // ciktisi document sayfa olarak yazilir ve published yapilir.
            // Boylece "aktif temadaki her sey DB'de" garantisi saglanir.
            // Hata yayini geri almaz (terminal adimlardan sonra).
            try {
                $this->syncStaticPagesToDb($releasePath, $extraPages);
            } catch (Throwable $e) {
                error_log('theme publish page sync: ' . $e->getMessage());
            }
            // IndexNow bildirimi (Faz 3): degisen URL'ler Bing/Yandex'e
            // duyurulur. Terminal adim: hata yayini geri almaz.
            try {
                $this->pingIndexNow($releasePath, $siteData, (string)($previousRelease ?? ''));
            } catch (Throwable $e) {
                error_log('theme publish indexnow: ' . $e->getMessage());
            }
            // Edge onbellek temizligi: Cloudflare entegrasyonu tanimliysa yayin
            // sonrasi purge. Terminal adim; hata yayini geri almaz.
            try {
                require_once dirname(__DIR__) . '/CachePurge.php';
                CachePurge::purge($this->pdo, (string)($this->config['paths']['storage'] ?? dirname($this->releasesDir)));
            } catch (Throwable $e) {
                error_log('theme publish cache purge: ' . $e->getMessage());
            }

            flock($lock, LOCK_UN);
            fclose($lock);
            return ['ok' => true, 'release' => $releaseName, 'slug' => $slug, 'version' => $version, 'message' => 'Site başarıyla yayınlandı', 'internal_links' => (array)($siteData['internal_links'] ?? [])];
        } catch (Throwable $e) {
            error_log('theme publish: ' . $e->getMessage());
            if ($releasePath !== '' && is_dir($releasePath)) $this->rrmdir($releasePath);
            if (isset($releaseId)) {
                try {
                    $this->updateRelease($releaseId, 'failed', false, 'PUBLISH_FAILED', mb_substr($e->getMessage(), 0, 255));
                } catch (Throwable $ignored) {
                }
            }
            try {
                $t = $this->repo->getBySlugAndVersion($slug, $version);
                if ($t) {
                    $this->repo->setError((int)$t['id'], 'PUBLISH_FAILED', mb_substr($e->getMessage(), 0, 255), $wasActiveTheme);
                    // Basarisiz yayin, aktif temayi aktiflikten dusurmesin.
                    if ($wasActiveTheme) $this->repo->restoreActive((int)$t['id']);
                }
            } catch (Throwable $ignored) {
            }
            flock($lock, LOCK_UN);
            fclose($lock);
            return ['ok' => false, 'error' => 'PUBLISH_FAILED', 'message' => $e->getMessage()];
        }
    }

    // --- veri toplama (Faz 6 sozlesmesi: site/page/posts/post/related/navigation/translations/assets) ---

    public function collectSiteData(): array
    {
        $settings = [];
        try {
            foreach ($this->pdo->query('SELECT k, v FROM settings')->fetchAll() as $r) $settings[$r['k']] = $r['v'];
        } catch (Throwable $e) {
        }
        $posts = [];
        try {
            $stmt = $this->pdo->query("SELECT * FROM posts WHERE status = 'published' ORDER BY COALESCE(published_at, updated_at) DESC, id DESC");
            $posts = $stmt->fetchAll();
        } catch (Throwable $e) {
        }
        // Gercek cevrilmis icerik (TODO yok): yayinlanmis ceviriler.
        $trRows = [];
        try {
            $trRows = $this->pdo->query("SELECT * FROM post_translations WHERE status = 'published'")->fetchAll();
        } catch (Throwable $e) {
        }
        $trByPost = [];
        foreach ($trRows as $tr) $trByPost[(int)$tr['post_id']][$tr['lang']] = $tr;
        // Sayfa cevirileri (yayinlanmis): standart sayfa varyantlari icin.
        $trByPage = [];
        try {
            foreach ($this->pdo->query("SELECT * FROM page_translations WHERE status = 'published'")->fetchAll() as $tr) {
                $trByPage[(int)$tr['page_id']][$tr['lang']] = $tr;
            }
        } catch (Throwable $e) {
        }
        foreach ($posts as &$p) {
            $p['tr_langs'] = array_keys($trByPost[(int)$p['id']] ?? []);
        }
        unset($p);

        $domain = (string)($settings['domain'] ?? 'https://ornek.com');
        if (!preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;
        $lang = (string)($settings['default_lang'] ?? 'tr');

        $site = [
            'name' => (string)($settings['site_name'] ?? 'Site'),
            'role' => (string)($settings['role'] ?? ''),
            'description' => (string)($settings['site_desc'] ?? ''),
            'domain' => $domain,
            'language' => $lang,
            'logo' => (string)($settings['logo'] ?? ''),
            'favicon' => (string)($settings['favicon'] ?? ''),
            'author' => [
                'name' => (string)($settings['author_name'] ?? ''),
                'bio' => (string)($settings['author_bio'] ?? ''),
                'avatar' => (string)($settings['author_avatar'] ?? ''),
            ],
            'email' => (string)($settings['email'] ?? ''),
            'phone' => (string)($settings['phone'] ?? ''),
            'location' => (string)($settings['location'] ?? ''),
            'social' => [
                'x' => (string)($settings['social_x'] ?? ''),
                'linkedin' => (string)($settings['social_linkedin'] ?? ''),
                'instagram' => (string)($settings['social_instagram'] ?? ''),
            ],
            // Yerel is schema.org dugumu icin yapilandirilmis alanlar.
            // Hepsi opsiyoneldir; settings tablosunda yoksa bos gelir ve
            // localBusinessNode() onlari sessizce atlar.
            'local' => [
                'street' => trim((string)($settings['address_street'] ?? '')),
                'locality' => trim((string)($settings['address_locality'] ?? '')),
                'region' => trim((string)($settings['address_region'] ?? '')),
                'postal_code' => trim((string)($settings['postal_code'] ?? '')),
                'country' => trim((string)($settings['address_country'] ?? '')),
                'lat' => trim((string)($settings['geo_lat'] ?? '')),
                'lng' => trim((string)($settings['geo_lng'] ?? '')),
                'hours' => trim((string)($settings['opening_hours'] ?? '')),
                'price_range' => trim((string)($settings['price_range'] ?? '')),
                'area_served' => trim((string)($settings['area_served'] ?? '')),
            ],
            // Şubeler (locations tablosu): SchemaService her aktif şubeyi
            // ayrı LocalBusiness düğümü olarak kuruluşa bağlar.
            'locations' => $this->loadLocations(),
            'contact' => $this->siteContact($settings),
            'social_list' => $this->socialList($settings),
            // Telif yili: sabit "2024" yazmak temada bayat gorunum uretiyordu.
            'year' => (string)date('Y'),
            'ga_id' => $this->flag('feature_analytics', true) ? (string)($settings['ga_id'] ?? '') : '',
            // Yazı listesi sayfasının başlığı (settings.posts_page_title; boşsa 'Notlar').
            'posts_page_title' => (string)($settings['posts_page_title'] ?? ''),
            // Yazı arşivi sayfasına özel alt başlık ve meta açıklama (boşsa site açıklaması kullanılır).
            'posts_page_subtitle' => (string)($settings['posts_page_subtitle'] ?? ''),
            'posts_page_description' => (string)($settings['posts_page_description'] ?? ''),
            // Yazı arşivinin güncel adresi (başlık/slug ayarına göre değişebilir).
            'posts_path' => '/' . $this->prettyPath($this->postsFile()),
            'posts_url' => $domain . '/' . $this->prettyPath($this->postsFile()),
        ];
        // Duvar: eski duz anahtarlar da korunur (tema geriye donuklugu).
        $site += [
            'site_name' => $site['name'],
            'site_desc' => $site['description'],
            'author_name' => $site['author']['name'],
            'author_bio' => $site['author']['bio'],
            'author_avatar' => $site['author']['avatar'],
            'logo' => $site['logo'],
            'favicon' => $site['favicon'],
        ];

        $pages = [];
        $pageBases = [];
        try {
            $pageRows = $this->pdo->query("SELECT * FROM pages ORDER BY id")->fetchAll();
            $byId = [];
            foreach ($pageRows as $row) $byId[(int)$row['id']] = $row;
            foreach ($pageRows as $pg) {
                // Hiyerarsik cikti yolu: ust zincir slug'lari + kendi slug (derinlik en fazla 5).
                $chain = [$pg['slug']];
                $up = (int)($pg['parent_id'] ?? 0);
                $seen = [(int)$pg['id'] => true];
                $depth = 0;
                while ($up > 0 && $depth < 5 && isset($byId[$up]) && !isset($seen[$up])) {
                    $seen[$up] = true;
                    array_unshift($chain, (string)$byId[$up]['slug']);
                    $up = (int)($byId[$up]['parent_id'] ?? 0);
                    $depth++;
                }
                $file = implode('/', $chain) . '.html';
                // Rezerve kok dizinlerle cakisma olursa (assets/, blocks/):
                // sayfa kokte yayinlanir, ic ice klasor acilmaz.
                if (isset($chain[1]) && in_array($chain[0], ['assets', 'blocks'], true)) {
                    $file = $pg['slug'] . '.html';
                }
                // Durum kolonu yoksa (eski kurulum) tum sayfalar yayinlanir.
                if (isset($pg['status']) && $pg['status'] !== 'published') {
                    continue;
                }
                // Statik sablon bastirma listesi: yalnizca yayinlanan sayfalar
                // temanin ayni adli statik dosyasini ezmesin/isten silmesin.
                // Taslak sayfalar dahil edilirse temadaki <slug>.html kaybolurdu.
                $pageBases[$file] = true;
                // SEO: URL'ler uzantisiz sunulur (/kurslar). Fiziksel dosya
                // ayni zamanda .html uretilir; router uzantisiz istegi cozer.
                $pg['url'] = $domain . '/' . $this->prettyPath($file);
                $pg['file'] = $file;
                // Ev amaci tasiyan sayfanin kanonik adresi koktur (/).
                if (($pg['purpose'] ?? 'normal') === 'home') $pg['url'] = $domain . '/';
                // Amac checkout olan sayfa yayinda noindex alir (odeme sayfasi
                // aramada cikmaz): meta + sitemap disi + dogrulama muafiyeti.
                if (($pg['purpose'] ?? 'normal') === 'checkout') {
                    $pg['no_index'] = 1;
                    $pg['noindex'] = 1;
                }
                // Yardimci sayfalar (sepet, odeme, hesap, istek listesi, teklif,
                // 404 kopyasi...) arama sonucuna cikmaz: otomatik noindex
                // (robots meta + sitemap disi + SeoGate muafiyeti ayni kuraldan).
                if (IndexPolicy::autoNoindexPage($pg)) $pg['no_index'] = 1;
                $explicitDescr = trim((string)($pg['descr'] ?? ''));
                if ($explicitDescr !== '') {
                    $pg['description'] = mb_substr($explicitDescr, 0, 200);
                } elseif (($pg['template'] ?? null) === 'document') {
                    // Tam belge sayfada aciklama belgenin kendi meta description'idir
                    // (yoksa og:description). Govdeden turetilemez: strip_tags Mustache
                    // isaretlerini ({{ }}) temizlemez; tek pas render ic ice cozmedigi
                    // icin ciktida ham kalirdi.
                    $pg['description'] = $this->documentDescription((string)$pg['body'], (string)$site['description']);
                } else {
                    // Once govdenin kendi meta description / og:description'i
                    // (yakalanmis parca da olabilir), yoksa menü ve ekran okuyucu
                    // etiketlerini atlayan temiz paragraf ozeti (bodyExcerpt).
                    // Eski yol strip_tags(body) idi: migrasyon govdesinin basi
                    // "Skip to content ... page opens in new window" dolduruyordu.
                    $fromMeta = $this->documentDescription((string)$pg['body'], '');
                    $pg['description'] = $fromMeta !== ''
                        ? mb_substr($fromMeta, 0, 200)
                        : $this->bodyExcerpt((string)$pg['body'], 200);
                }
                $pages[] = $pg;
                // Yayinlanmis sayfa cevirileri (tam belge haric: belge aynen basilir).
                if (($pg['template'] ?? null) !== 'document') {
                    $pg['tr_langs'] = array_keys($trByPage[(int)$pg['id']] ?? []);
                    if ($pg['tr_langs'] !== []) $pages[count($pages) - 1]['tr_langs'] = $pg['tr_langs'];
                }
            }
        } catch (Throwable $e) {
        }

        $navigation = [
            ['label' => 'Ana Sayfa', 'url' => $domain . '/', 'is_active' => true],
            ['label' => (trim((string)($settings['posts_page_title'] ?? '')) ?: 'Notlar'), 'url' => $domain . '/' . $this->prettyPath($this->postsFile()), 'is_active' => false],
        ];
        
        // DB menü önbelleğini her yayında tazele: panelde düzenlenen menüler
        // varsayılana dönmeden yayına anında yansır (önceden hiç kod yazmıyordu).
        try {
            require_once dirname(__DIR__) . '/menu-cache.php';
            write_menu_cache($this->pdo);
        } catch (Throwable $e) {
        }
        // DB menü cache'i varsa kullan (yoksa varsayılan)
        $menuCacheFile = menu_cache_file();
        $menuData = [];
        if (is_file($menuCacheFile)) {
            $menuData = json_decode(file_get_contents($menuCacheFile), true);
            if (!is_array($menuData)) $menuData = [];
            if (!empty($menuData['primary'])) {
                $navigation = [];
                foreach ($menuData['primary'] as $item) {
                    $navigation[] = [
                        'label' => $item['label'] ?? '',
                        'url' => $item['url'] ?? '/',
                        'is_active' => false,
                    ];
                }
            }
        }
        // Konum verili menü ağaçları: şablonlar {{#menu.header}} … ile çizer.
        // Boşsa yine boş dizi gelir (tema "boşsa boş" davranır); yoksa fallback.
        $menu = [];
        try {
            $menuRows = $this->pdo->query("SELECT slug, location, columns FROM menus ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $menuRows = [];
        }
        foreach ($menuRows as $m) {
            $slug = (string)($m['slug'] ?? '');
            $loc = (string)($m['location'] ?? '');
            if ($slug === '') continue;
            $tree = $menuData[$loc] ?? [];
            foreach ($tree as &$it) self::menuSlugUpsert($it);
            unset($it);
            $menu[$slug] = [
                'columns' => (int)($m['columns'] ?? 4),
                'location' => $loc,
                'items' => $tree,
            ];
        }
        $categories = array_values(array_unique(array_column($posts, 'category')));
        sort($categories);

        foreach ($posts as &$p) {
            $p = $this->enrichPost($p, $domain, $site);
        }
        unset($p);
        // Govde listeleri (home/notlar): yayinlanmis gonderiler. Hub/hizmet/vaka
        // sayfalari 'pages' tablosuna tasindigi icin -- yalnizca notlar burada kalir.
        // Kategori sinirlamasi YOK: taxonomy categories tablosundan gelir;
        // yeni kategori otomatik dahil olur ('İçgörü' geriye donukluk icin kalir).
        $insightCategories = ['İçgörü'];
        try {
            foreach ($this->pdo->query('SELECT name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) as $cn) {
                $cn = (string)$cn;
                if ($cn !== '' && !in_array($cn, $insightCategories, true)) $insightCategories[] = $cn;
            }
        } catch (Throwable $e) {
            // categories tablosu yoksa (eski kurulum) tum kategoriler girer.
            foreach ($posts as $p) {
                $cn = (string)($p['category'] ?? '');
                if ($cn !== '' && !in_array($cn, $insightCategories, true)) $insightCategories[] = $cn;
            }
        }
        $insights = array_values(array_filter($posts, static fn($p) => in_array((string)($p['category'] ?? ''), $insightCategories, true)));
        $relatedByPost = [];
        foreach ($posts as $p) {
            $same = array_values(array_filter($posts, fn($r) => (int)$r['id'] !== (int)$p['id'] && (string)$r['category'] === (string)$p['category']));
            $rest = array_values(array_filter($posts, fn($r) => (int)$r['id'] !== (int)$p['id'] && (string)$r['category'] !== (string)$p['category']));
            $relatedByPost[(int)$p['id']] = array_slice(array_merge($same, $rest), 0, 3);
        }
        // Kategori arsiv sayfalari: yazisi olan her kategori icin
        // kategori/<slug>.html (posts sablonuyla, filtreli liste).
        // Bos kategoriye sayfa uretilmez (ince icerik yok); ceviri
        // varyanti uretilmez (varsayilan dil).
        $categoryPages = [];
        $catSlugByName = [];
        try {
            $catRows = $this->pdo->query('SELECT slug, name, descr FROM categories ORDER BY name')->fetchAll();
        } catch (Throwable $e) {
            $catRows = [];
        }
        foreach ($catRows as $cat) {
            $cslug = (string)($cat['slug'] ?? '');
            $cname = (string)($cat['name'] ?? '');
            if ($cslug === '' || $cname === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $cslug)) continue;
            $cf = array_values(array_filter($posts, static fn($p) => (string)($p['category'] ?? '') === $cname));
            if ($cf === []) continue;
            $categoryPages[] = ['slug' => $cslug, 'name' => $cname, 'descr' => trim((string)($cat['descr'] ?? '')), 'file' => 'kategori/' . $cslug . '.html', 'total' => count($cf)];
            $catSlugByName[$cname] = $cslug;
        }
        // Yazi kartlarindaki kategori etiketi kendi arsivine linklenir.
        foreach ($posts as &$postRow) {
            $postRow['category_slug'] = $catSlugByName[(string)($postRow['category'] ?? '')] ?? '';
        }
        unset($postRow);
        // Ic baglanti: yetim (hicbir sayfadan link almayan) sayfalari anahtar
        // kelime ortusune gore ilgili sayfalarin govdesine eklenen "Ilgili
        // sayfalar" bloguyla baglar. Butun sayfalar zaten linkliyse hicbir sey
        // degismez; rapor storage/seo/internal-links-latest.json.
        $internalLinks = ['orphans' => 0, 'linked_orphans' => 0, 'injected_pages' => 0, 'links' => 0, 'remaining_orphans' => 0];
        try {
            $internalLinks = InternalLinks::inject($pages, (string)$domain, str_starts_with(strtolower((string)$lang), 'tr'), (int)$this->homepageId());
        } catch (Throwable $e) {
            error_log('internal links: ' . $e->getMessage());
        }

        $translations = [];
        foreach ($trByPost as $pid => $langs) $translations[$pid] = array_keys($langs);

        // Onaylanmis yorumlar: yazilara gore agaclari toplanir (2 seviye ic ice).
        $commentsByPost = [];
        $featured = function_exists('feature_enabled') ? feature_enabled($this->pdo, 'feature_comments', true) : true;
        if ($featured) {
            try {
                $st = $this->pdo->query("SELECT post_id, id, author_name, author_email, body, created_at, parent_id FROM comments WHERE status = 'onayli' ORDER BY id ASC");
                $bucket = [];
                foreach ($st ? $st->fetchAll() : [] as $r) {
                    $bucket[(int)$r['post_id']][] = $r;
                }
                foreach ($bucket as $pid => $rows) {
                    $commentsByPost[$pid] = function_exists('comment_tree') ? comment_tree($rows) : [];
                }
            } catch (\Throwable $e) {
                $commentsByPost = [];
            }
        }

        // Kisa SEO basliklarini besleyen site tanitimi (slogan): site_desc
        // bossa ana sayfanin hero basligi kullanilir (or. "Profesyonel Web
        // Tasarim Ajansi"). site.description'a DOKUNULMAZ (aciklama metni
        // olarak bos kalmali; bu yalniz basliklari tamamlar).
        $tagline = trim((string)$site['description']);
        if ($tagline === '') {
            $homeId = (int)($settings['static_page_home'] ?? 0);
            foreach ($pages as $row) {
                $isHome = ($homeId > 0 && (int)($row['id'] ?? 0) === $homeId)
                    || (string)($row['purpose'] ?? '') === 'home'
                    || (string)($row['slug'] ?? '') === 'home';
                if (!$isHome) continue;
                $cand = trim((string)($row['hero_title'] ?? ''));
                if ($cand === '' && preg_match('#<h1[^>]*>(.*?)</h1>#is', (string)($row['body'] ?? ''), $hm)) {
                    $cand = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                if ($cand !== '') {
                    $tagline = mb_convert_case((string)preg_replace('/\s+/u', ' ', $cand), MB_CASE_TITLE, 'UTF-8');
                    break;
                }
            }
        }
        $site['tagline'] = $tagline;

        return [
            'site' => $site,
            'page' => ['title' => $site['name'], 'description' => $site['description'], 'canonical' => $domain . '/', 'language' => $lang, 'hreflangs' => [['lang' => $lang, 'href' => $domain . '/']]],
            'posts' => $posts,
            'insights' => $insights,
            'categories' => $categories,
            'pages' => $pages,
            'page_bases' => array_keys($pageBases),
            'internal_links' => $internalLinks,
            'navigation' => $navigation,
            'menu' => $menu,
            'related_posts_map' => $relatedByPost,
            'comments_by_post' => $commentsByPost,
            'comments_open' => $featured,
            'translations' => $translations,
            'translations_by_post' => $trByPost,
            'translations_by_page' => $trByPage,
            'category_pages' => $categoryPages,
            'assets' => ['css' => 'assets/css/style.css', 'js' => 'assets/js/main.js'],
            'current_year' => date('Y'),
            'blocks' => [], // blocks[role] = rendered HTML (Faz 1); renderTemplates ile dolar
        ];
    }

    /**
     * Faz 8: tema degisiminde veri gecisi.
     * Onceki aktif temanin theme_blocks kayitlarini hedef temaya aktarir.
     * Yalnizca hedefte o rol icin kayit YOKSA kopyalanir (INSERT ... SELECT
     * + ON DUPLICATE no-op): hedef tema kendi admin duzenlemesini korur,
     * paket default'u da ezilmez. Ayni tema tekrar yayinlanirsa eski aktif
     * yoktur/ozdeştir -> no-op. Rollback/aktiflik cekismesi durumunda bile
     * kaynak satirlar silinmez (kopya bolunur), veri kaybi olmaz.
     */
    private function carryBlocksToTheme(int $targetThemeId): void
    {
        $active = $this->repo->getActive();
        if (!$active || (int)($active['id'] ?? 0) === $targetThemeId) return;
        try {
            $this->pdo->prepare(
                'INSERT IGNORE INTO theme_blocks (theme_id, role, content, checksum) '
                . 'SELECT ?, role, content, checksum FROM theme_blocks WHERE theme_id = ?'
            )->execute([$targetThemeId, (int)$active['id']]);
        } catch (Throwable $e) {
            error_log('theme publish carryBlocks: ' . $e->getMessage());
        }
    }

    /**
     * Blok veri tablosunu oluştur (Faz 1).
     * Her bloğu render edip $data['blocks'][role] içine koyar.
     *
     * Taslak katmani: ayni tema yolundaki renderer yeniden kullanilir, boylece
     * editordeki kaydedilmemis blok dosyalari da onizlemeye girer. Yayinda
     * katman bos oldugu icin davranis degismez.
     */
    public function populateBlocks(array &$data, string $themePath, ?array $manifest = null, int $themeId = 0): void
    {
        $blocks = $manifest['blocks'] ?? null;
        if (!is_array($blocks) || $blocks === []) return;

        $renderer = $this->blockRenderer($themePath);
        $renderer->setData($data);
        $renderer->setEngine((string)($manifest['engine'] ?? 'mustache'));
        $out = [];
        foreach ($blocks as $role => $path) {
            // (Faz 8) DB-oncelikli blok kompozisyonu: admin'in theme_blocks'a
            // yazdigi editor kaydi yayin dokusuna once gelir; yoksa paket
            // icindeki varsayilan bloğa dusulur (tema degisince admin icerigi
            // tasinir; paketi bozmaz).
            $dbHtml = '';
            if ($themeId > 0) {
                try {
                    $stmt = $this->pdo->query(
                        'SELECT content FROM theme_blocks WHERE theme_id = ' . (int)$themeId .
                        ' AND role = ' . $this->pdo->quote((string)$role) . ' ORDER BY id DESC LIMIT 1'
                    );
                    $row = $stmt ? $stmt->fetch() : false;
                    if (is_array($row) && is_string($row['content'] ?? null)) $dbHtml = (string)$row['content'];
                } catch (\Throwable $e) {
                    $dbHtml = '';
                }
            }
            try {
                // Acik taslak (overlay) en ust oncelik: editorde gorulen blok
                // yayinda gorunecek blokla ayni olmali. Onceki sira DB > dosya
                // idi; admin theme_blocks'a kaydetmedigi surece editor panelde
                // kaydedilmemis blogu gosterirken yayin eskisini basardi.
                $draft = $renderer->overrides()[(string)$path] ?? null;
                if (is_string($draft) && $draft !== '') {
                    // Taslak da motordan gecer: blogun icindeki {{ site.* }}
                    // yer tutuculari cozulmeden "{{" kaliyor.
                    $out[$role] = $renderer->renderString($draft);
                } else {
                    $out[$role] = $dbHtml !== '' ? $dbHtml : $renderer->renderBlock((string)$path);
                }
            } catch (\Throwable $e) {
                $out[$role] = $dbHtml !== '' ? $dbHtml : '';
            }
        }
        $data['blocks'] = $out;
    }

    /**
     * Blok render icin renderer: ayni tema yolundaki publish renderer'i
     * (taslak katmanini ve motor/ PHP ayarlarini tasir) yeniden kullanilir.
     * Farkli yol (ornegin theme_rollback) icin overlay'i koruyan yeni
     * renderer kurulur.
     */
    private function blockRenderer(string $themePath): ThemeRenderer
    {
        $want = rtrim($themePath, '/');
        if ($this->renderer->themePath() === $want) {
            return $this->renderer;
        }
        return new ThemeRenderer($themePath, null, $this->renderer->overrides());
    }
}
