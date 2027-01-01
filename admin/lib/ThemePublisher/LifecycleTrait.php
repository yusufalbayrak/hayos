<?php
declare(strict_types=1);

/** ThemePublisher concern: Lifecycle methods. */
trait ThemePublisherLifecycleTrait
{
    /**
     * Tum uretim HTML'lerinde render kalintisi (`{{`) taranir: rol
     * sablonlari + ceviri varyantlari + fazla sayfalar (hepsi render edilir).
     * @param list<string> $rawPages artik kullanilmiyor (geriye donuk imza);
     * fazla sayfalar da render edildigi icin muafiyet kalmadi.
     * @return array{ok:bool,errors:list<string>}
     */
    private function validateRelease(string $releasePath, array $rawPages = [], string $domain = ''): array
    {
        unset($rawPages);
        $errors = [];
        foreach (['index.html', $this->postsFile(), '404.html', 'sitemap.xml', 'robots.txt', 'rss.xml'] as $file) {
            $p = $releasePath . '/' . $file;
            if (!is_file($p)) $errors[] = "Eksik dosya: $file";
            elseif (filesize($p) === 0) $errors[] = "Boş dosya: $file";
        }
        // RSS yapisal gecerlilik: okuyucular bozuk XML'de tum beslemeyi
        // reddeder. simplexml yoksa bu adim sessizce atlanir (kopma olmaz).
        if (function_exists('simplexml_load_file')) {
            $rssPath = $releasePath . '/rss.xml';
            if (is_file($rssPath)) {
                $prev = libxml_use_internal_errors(true);
                $rss = simplexml_load_file($rssPath);
                foreach (libxml_get_errors() as $e) libxml_clear_errors();
                libxml_use_internal_errors($prev);
                if ($rss === false) $errors[] = 'rss.xml geçersiz XML';
                elseif (!isset($rss->channel->title)) $errors[] = 'rss.xml channel/title eksik';
            }
        }
        // Hiyerarsik sayfa ciktilari (ebeveyn/cocuk.html) icin recursive tara.
        // assets/ (tema dosyalari aynasi) ve blocks/ (Faz 1 blok onbellegi)
        // yayin ciktisi degil: denetim disi.
        $articles = [];
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $path = $file->getPathname();
            if (str_starts_with($path, $releasePath . '/assets/')) continue;
            if (str_starts_with($path, $releasePath . '/blocks/')) continue;
            $articles[] = $path;
        }
        $postsFile = $this->postsFile();
        $articles = array_values(array_unique(array_filter($articles, static function ($a) use ($postsFile) {
            $b = basename((string)$a);
            return !in_array($b, ['index.html', $postsFile, '404.html'], true);
        })));
        if ($articles === []) {
            // Yazi yoksa notlar/index yine uretilmis olmali; article zorunlulugu veri varsa gecerli.
            try {
                $n = (int)$this->pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
                if ($n > 0) $errors[] = 'Hiç yazı dosyası üretilmedi';
            } catch (Throwable $e) {
                $errors[] = 'Hiç yazı dosyası üretilmedi';
            }
        }
        foreach (['index.html', $this->postsFile(), '404.html'] as $file) {
            $p = $releasePath . '/' . $file;
            if (is_file($p)) {
                $content = file_get_contents($p);
                if ($content === false || strlen($content) < 100) $errors[] = "$file çok küçük veya okunamıyor";
                elseif (strpos($content, '<html') === false && strpos($content, '<!doctype') === false) $errors[] = "$file HTML görünmüyor";
                elseif (strpos($content, '{{') !== false) $errors[] = "$file içinde render edilmemiş değişken kaldı";
            }
        }
        // Tum uretim HTML'lerinde render kalintisi tara (ornekleme yok:
        // 21. dosya da denetlenir; fazla sayfalar dahil cunku render edilir).
        foreach ($articles as $a) {
            $c = @file_get_contents((string)$a);
            if (!is_string($c)) continue;
            if (strpos($c, '{{') !== false) $errors[] = basename((string)$a) . ' içinde render edilmemiş değişken kaldı';
            // Yapıştırılan SVG/JS parçalarından sızan PHP/XML işlem yönergesi
            // HTML'de bogus comment olur: içeriği yutar, doğrulayıcı hata verir.
            if (preg_match('/<\?(?:xml|php)\b/i', $c)) $errors[] = basename((string)$a) . ' içinde PHP/XML işlem yönergesi (<?…) kaldı';
        }
        // Sitemap URL eslesmesi: indexable uretim dosyalari sitemap'te olmali.
        // Noindex yardimci sayfalar (or. tesekkurler.html) sitemap disidir.
        $noindexFiles = [];
        // Once HTML'in kendisinden: applyPageSeo noindex sayfalara robots meta
        // basar. Uzun CPU adimlarinda DB baglantisi koparsa ("gone away") bile
        // sitemap dogrulamasi yardimci sayfalari "eksik URL" sanmaz.
        foreach ($articles as $a) {
            $c = @file_get_contents((string)$a);
            if (!is_string($c) || $c === '') continue;
            if (preg_match('#<meta\b[^>]*\bname=["\']robots["\'][^>]*\bcontent=["\'][^"\']*noindex#i', $c)
                || preg_match('#<meta\b[^>]*\bcontent=["\'][^"\']*noindex[^"\']*["\'][^>]*\bname=["\']robots["\']#i', $c)) {
                $noindexFiles[basename((string)$a)] = true;
                $noindexFiles[ltrim(str_replace($releasePath . '/', '', (string)$a), '/')] = true;
            }
        }
        try {
            foreach ($this->pdo->query("SELECT slug, file FROM posts WHERE status = 'published' AND (category = 'Sistem' OR no_index = 1)")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $noindexFiles[basename((string)($row['file'] ?? ''))] = true;
                $pslug = trim((string)($row['slug'] ?? ''));
                if ($pslug !== '') { $noindexFiles['article-' . $pslug . '.html'] = true; $noindexFiles[$pslug . '.html'] = true; }
            }
            // Amac checkout/home olan sayfalar sitemap disidir (noindex).
            // checkout yayinda noindex, home canonical / oldugundan slug
            // dosyasi sitemap'te ayni URL ile yer almaz.
            // Hiyerarsik dosyada basename kendi slug'idir.
            foreach ($this->pdo->query("SELECT slug FROM pages WHERE (purpose IN ('checkout','home') OR no_index = 1) AND status = 'published'")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
                $slug = trim((string)$slug);
                if ($slug !== '') $noindexFiles[$slug . '.html'] = true;
            }
            // IndexPolicy ile otomatik noindex alan yardimci sayfalar (sepet,
            // odeme, hesap, istek listesi, teklif, 404 kopyasi) ve ince kategori
            // arsivleri sitemap'e girmez; dogrulama "eksik URL" demesin.
            foreach ($this->pdo->query("SELECT slug, title, purpose, no_index FROM pages WHERE status = 'published'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!IndexPolicy::autoNoindexPage($row)) continue;
                $slug = trim((string)($row['slug'] ?? ''));
                if ($slug !== '') $noindexFiles[$slug . '.html'] = true;
            }
            foreach ($this->pdo->query("SELECT c.slug, COUNT(p.id) AS n FROM categories c LEFT JOIN posts p ON p.category = c.name AND p.status = 'published' GROUP BY c.slug")->fetchAll(PDO::FETCH_ASSOC) as $crow) {
                if (!IndexPolicy::isThinArchive((int)($crow['n'] ?? 0))) continue;
                $cslug = trim((string)($crow['slug'] ?? ''));
                if ($cslug !== '') {
                    $noindexFiles['kategori/' . $cslug . '.html'] = true;
                    $noindexFiles[$cslug . '.html'] = true;
                }
            }
            // Anasayfa secili sayfanin slug dosyasi canonical / oldugundan
            // sitemap disi birakilir (yineleme yok).
            try {
                $hid = $this->homepageId();
                if ($hid > 0) {
                    $hst = $this->pdo->prepare('SELECT slug FROM pages WHERE id = ? LIMIT 1');
                    $hst->execute([$hid]);
                    $hslug = trim((string)$hst->fetchColumn());
                    if ($hslug !== '') $noindexFiles[$hslug . '.html'] = true;
                }
            } catch (Throwable $e) {
                error_log('validateRelease homepage: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            // Sessiz yutma: hata olursa noindex listesi bos kalir ve sitemap
            // dogrulamasi yardimci sayfalari "eksik URL" sanir. En azindan logla.
            error_log('validateRelease noindex list: ' . $e->getMessage());
        }
        $sm = is_file($releasePath . '/sitemap.xml') ? (string)file_get_contents($releasePath . '/sitemap.xml') : '';
        // 301 kaynagi olan URL'ler sitemap'e bilerek girmez (bkz. generateSitemap);
        // dogrulama da bu dosyalari "eksik" saymaz.
        $redirSet = [];
        try {
            if (isset($this->pdo)) $redirSet = RedirectService::sourceSet(RedirectService::allRules($this->pdo));
        } catch (Throwable $e) {
        }
        foreach ($articles as $a) {
            $base = basename((string)$a);
            if (isset($noindexFiles[$base])) continue;
            // GSC HTML dogrulama dosyasi (google<hex>.html) sayfa degildir:
            // sitemap'te yeri yok, dogrulama da onu "eksik URL" saymaz.
            if (VerificationFiles::engine($base) !== '') continue;
            // Kategori arsivleri gibi alt dizindeki dosyalarda basename tek
            // basina yetmez: sitemap URL'si kategori/reklam seklindedir.
            $rel = ltrim(str_replace($releasePath, '', (string)$a), '/');
            $pretty = $this->prettyPath($rel);
            if (RedirectService::isRedirectSource($pretty, $redirSet)) continue;
            if ($sm !== '' && !preg_match('#<loc>[^<]*/\Q' . $pretty . '\E</loc>#', $sm)) $errors[] = 'Sitemap eksik URL: ' . $rel;
        }
        return ['ok' => $errors === [], 'errors' => $errors];
    }

    // --- atomik switch: public/ tek canonical document root ---

    private function switchPublic(string $releasePath): void
    {
        // KRITIK SINIR: yayin yalnizca public/site/ alanina yazar. public/admin/
        // (degismez admin assetleri) ve public kokundeki giris noktalari
        // (index.php, .htaccess) tema aktivasyonundan ASLA etkilenmez.
        //
        // HAYOS_SITE_DIR: paylasilmis hostinglerde DOCUMENT_ROOT public/site
        // degil de ayri bir klasor olabilir. Ayarlanirsa yayin oraya gider.
        $siteDir = $this->siteDir();
        if (!is_dir($siteDir)) {
            if (!mkdir($siteDir, 0755, true) && !is_dir($siteDir)) {
                throw new RuntimeException('Site dizini oluşturulamadı: ' . $siteDir);
            }
        }
        if (!is_dir($releasePath)) throw new RuntimeException('Release klasörü yok');
        // Desteklenmeyen hosting tespiti: symlink zorunlu DEGIL; dogrudan kopya+rename kullanilir.
        // Once staging'e kopyala, sonra atomik rename ile site'i degistir.
        $staging = $this->releasesDir . '/.staging_' . bin2hex(random_bytes(4));
        $this->copyDir($releasePath, $staging);
        $backup = $this->releasesDir . '/.site_backup_' . bin2hex(random_bytes(4));
        $movedBackup = false;

        // KORU: uygulama klasörleri ve .htaccess yayından etkilenmesin.
        // DOCUMENT_ROOT site dosyalarıyla paylaşılıyorsa (panel, api, admin,
        // app, storage) bunlar önce ayrılır, switch sonrası geri konur.
        $korunacak = ['panel', 'admin', 'app', 'storage', 'api'];
        // Site-ozel korunacak ust klasorler (or. docroot altindaki baska uygulamalar):
        // settings.publish_preserve_dirs = "biricik,crm,.well-known"
        try {
            $preserveRaw = $this->pdo->query("SELECT v FROM settings WHERE k='publish_preserve_dirs'")->fetchColumn();
            if (is_string($preserveRaw) && trim($preserveRaw) !== '') {
                foreach (preg_split('/[\s,]+/', trim($preserveRaw)) ?: [] as $pd) {
                    $pd = trim($pd, " \t\n\r,");
                    if ($pd !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $pd) && !in_array($pd, $korunacak, true)) $korunacak[] = $pd;
                }
            }
        } catch (Throwable $e) {
            // eski semada settings yoksa genel liste yeterli
        }
        $ayrilan = [];
        foreach ($korunacak as $k) {
            $kaynak = $siteDir . '/' . $k;
            if (is_dir($kaynak) || is_link($kaynak)) {
                $hedef = $this->releasesDir . '/.koru_' . bin2hex(random_bytes(4)) . '_' . $k;
                if (@rename($kaynak, $hedef)) $ayrilan[$k] = $hedef;
            }
        }
        $htaccessYedek = null;
        $htaccessKaynak = $siteDir . '/.htaccess';
        if (is_file($htaccessKaynak)) {
            $htaccessYedek = $this->releasesDir . '/.htaccess_' . bin2hex(random_bytes(3));
            @copy($htaccessKaynak, $htaccessYedek);
        }

        try {
            // site icindeki eski uretimi yedekle (rollback icin kisa sureli).
            if (is_dir($siteDir)) {
                rename($siteDir, $backup);
                $movedBackup = true;
            }
            rename($staging, $siteDir);
            // iCloud/Finder kopyalari ("site 2.css") kaynakta degil, iCloud
            // senkronunun YENI dosya yazimiyla burada olusur; staging temiz
            // oldugu icin ancak swap SONRASI budanabilirler. Bu yuzden
            // onceki sürüm yedekte dururken yapilir: hata halinde asagida
            // rollback yapar, budama tekrar calismaz.
            $this->pruneIcloudCopies($siteDir);
            // NOT: yedek burada SILINMEZ; DB commit'i sonrasinda calinan
            // cleanupOldReleases() supurur. Commit oncesi crash olursa yedek
            // kurtarma icin durur (onceki kodda crash penceresi vardi:
            // site=yeni, DB=eski, yedek yok).
        } catch (Throwable $e) {
            if (is_dir($staging)) $this->rrmdir($staging);
            if ($movedBackup && !is_dir($siteDir) && is_dir($backup)) {
                rename($backup, $siteDir);
            }
            throw new RuntimeException('Site switch başarısız: ' . $e->getMessage());
        }

        // KORU: ayrilan uygulama klasörlerini geri koy.
        foreach ($ayrilan as $k => $v) {
            $hedef = $siteDir . '/' . $k;
            if (!file_exists($hedef) && !is_link($hedef)) @rename($v, $hedef);
        }
        // Yayinin urettigi .htaccess (301 kurallari, CSP, temiz URL, sitemap
        // istisnalari) her docroot tipinde gecerli olmali. Paylasimli
        // docroot'ta eski dosyayi geri yazmak yeni 301 kurallarini sessizce
        // cop atiyordu (panel/api kendi alt klasorlerindeki .htaccess ile
        // calisir). Yalnizca yeni .htaccess hic uretilmediyse yedek geri konur.
        if (!is_file($siteDir . '/.htaccess') && $htaccessYedek && is_file($htaccessYedek)) {
            @copy($htaccessYedek, $siteDir . '/.htaccess');
        }
    }

    /**
     * iCloud/Finder kopya dosyalarini siler: "index 2.html", ".htaccess 2",
     * "sitemap 2.xml", "site 3.css". Bu dosyalar yayin agacini sisirip
     * denetimleri kirmiziya dusuruyor; asil kaynak (release) temiz oldugu
     * icin yalnizca karinti tarafi budanir. Gercek kaynak dosya silinmez:
     * kalip " N." + uzanti olarak eslesir, "index.html" tutmaz.
     */
    private function pruneIcloudCopies(string $dir): void
    {
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $path = $file->getPathname();
                if ($file->isDir()) {
                    // Bos kalan kopya klasorlerini de kaldir.
                    if (preg_match('/ \d+$/', $file->getFilename()) && !$this->dirHasFiles($path)) {
                        @rmdir($path);
                    }
                    continue;
                }
                if (preg_match('/ \d+(?=\.[A-Za-z0-9]+$|\.\w+$)/', $path)) @unlink($path);
            }
        } catch (Throwable $e) {
            error_log('pruneIcloudCopies: ' . $e->getMessage());
        }
    }

    private function dirHasFiles(string $dir): bool
    {
        $entries = @scandir($dir);
        if ($entries === false) return false;
        foreach ($entries as $e) {
            if ($e !== '.' && $e !== '..') return true;
        }
        return false;
    }

    private function currentReleaseName(): ?string
    {
        try {
            $row = $this->pdo->query("SELECT release_name FROM theme_releases WHERE status = 'active' ORDER BY activated_at DESC, id DESC LIMIT 1")->fetch();
            return $row ? (string)$row['release_name'] : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function restorePrevious(?string $releaseName): void
    {
        if ($releaseName === null) return;
        $path = $this->releasesDir . '/' . $releaseName;
        if (!is_dir($path)) return;
        try {
            $this->switchPublic($path);
        } catch (Throwable $e) {
            error_log('theme publish restore: ' . $e->getMessage());
        }
    }

    private function insertRelease(int $themeId, string $slug, string $version, string $name, string $path, string $status): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO theme_releases (theme_id, slug, version, release_name, path, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$themeId, $slug, $version, $name, $path, $status]);
        return (int)$this->pdo->lastInsertId();
    }

    private function updateRelease(int $id, string $status, bool $touchActive = false, ?string $code = null, ?string $msg = null): void
    {
        if ($touchActive) {
            $this->pdo->prepare("UPDATE theme_releases SET status = 'archived' WHERE status = 'active' AND id <> ?")->execute([$id]);
            $this->pdo->prepare("UPDATE theme_releases SET status = ?, activated_at = NOW() WHERE id = ?")->execute([$status, $id]);
        } else {
            $this->pdo->prepare("UPDATE theme_releases SET status = ? WHERE id = ?")->execute([$status, $id]);
        }
        if ($code !== null) {
            $this->pdo->prepare("UPDATE theme_releases SET error_code = ?, error_message = ? WHERE id = ?")->execute([$code, $msg ?? '', $id]);
        }
    }

    private function updateReleaseChecksum(int $id, string $releasePath): void
    {
        $hashes = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($releasePath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if ($f->isFile() && !$f->isLink()) $hashes[] = hash_file('sha256', $f->getPathname());
        }
        sort($hashes);
        $sum = hash('sha256', implode('', $hashes));
        $this->pdo->prepare("UPDATE theme_releases SET checksum = ? WHERE id = ?")->execute([$sum, $id]);
    }

    /**
     * Crash kurtarma: switch'in iki rename'i arasinda process olduyse
     * public/site yoktur ama .site_backup_* durur. En yeni yedegi yerine
     * koyar; artik staging'leri temizler. Her publish oncesi + router
     * 503 yolunda cagrilir (kilit disi, idempotent).
     * @return bool kurtarma yapildiysa true
     */
    public function recoverOrphanedSwitch(): bool
    {
        $siteDir = $this->siteDir();
        if (is_dir($siteDir)) {
            foreach (glob($this->releasesDir . '/.staging_*') ?: [] as $s) {
                if (is_dir($s) && filemtime($s) < time() - 3600) $this->rrmdir($s);
            }
            return false;
        }
        $candidates = glob($this->releasesDir . '/.site_backup_*') ?: [];
        $best = null;
        $bestTime = 0;
        foreach ($candidates as $c) {
            if (!is_dir($c)) continue;
            $t = (int)filemtime($c);
            if ($t >= $bestTime) {
                $bestTime = $t;
                $best = $c;
            }
        }
        if ($best === null) return false;
        if (@rename($best, $siteDir)) {
            error_log('theme publish: orphan backup kurtarildi (' . basename($best) . ')');
            return true;
        }
        return false;
    }

    private function cleanupOldReleases(): void
    {        // En az 3 saglam release sakla (active + son 2). Basarisizlar her zaman temizlenir.
        try {
            $rows = $this->pdo->query("SELECT release_name, path, status FROM theme_releases ORDER BY id DESC")->fetchAll();
        } catch (Throwable $e) {
            return;
        }
        $keepActive = 0;
        // Hizli rollback icin onceki aktif release'in dizinini silme.
        $previousRelease = '';
        try {
            $pv = $this->pdo->query("SELECT v FROM settings WHERE k = 'previous_theme' LIMIT 1")->fetchColumn();
            if (is_string($pv) && $pv !== '') {
                $pj = json_decode($pv, true);
                if (is_array($pj) && !empty($pj['release'])) $previousRelease = (string)$pj['release'];
            }
        } catch (Throwable $e) {
        }
        foreach ($rows as $r) {
            $status = (string)$r['status'];
            if ($status === 'failed') {
                $p = (string)$r['path'];
                $realP = realpath($p) ?: $p;
                $realBase = realpath($this->releasesDir) ?: $this->releasesDir;
                if ($p !== '' && is_dir($p) && str_starts_with($realP, rtrim($realBase, '/') . DIRECTORY_SEPARATOR)) $this->rrmdir($p);
                $this->pdo->prepare("DELETE FROM theme_releases WHERE release_name = ?")->execute([$r['release_name']]);
                continue;
            }
            if (in_array($status, ['active', 'archived'], true)) {
                $keepActive++;
                if ($keepActive > $this->maxReleases) {
                    // Onceki aktif release'i sakla (hizli rollback imkani).
                    if ($previousRelease !== '' && (string)$r['release_name'] === $previousRelease) {
                        continue;
                    }
                    $p = (string)$r['path'];
                    if ($p !== '' && is_dir($p)) $this->rrmdir($p);
                    $this->pdo->prepare("UPDATE theme_releases SET path = '' WHERE release_name = ?")->execute([$r['release_name']]);
                }
            }
        }
        // Dosya sistemi supurmesi: DB'de kaydi olmayan staging/backup artiklari.
        foreach (glob($this->releasesDir . '/.staging_*') ?: [] as $s) $this->rrmdir($s);
        foreach (glob($this->releasesDir . '/.site_backup_*') ?: [] as $s) $this->rrmdir($s);
        // Geriye donuk uyumluluk: eski pattern ile kalmis artiklar.
        foreach (glob($this->releasesDir . '/.public_backup_*') ?: [] as $s) $this->rrmdir($s);
        // Yetim release dizinleri: yukaridaki satirda 'path' bosaltilir ama
        // dizin DB'de isaret edilmedigi icin hep diskte kaliyordu (aylar icinde
        // onlarca kopya birikiyordu). Saklanacaklar: hala yolu olan kayitlar ve
        // hizli rollback icin onceki release.
        $keep = [];
        foreach ($rows as $r) {
            if ((string)$r['path'] !== '') $keep[basename((string)$r['path'])] = true;
        }
        if ($previousRelease !== '') $keep[$previousRelease] = true;
        $realBase2 = realpath($this->releasesDir) ?: $this->releasesDir;
        foreach (glob($this->releasesDir . '/release_*') ?: [] as $d) {
            if (!is_dir($d) || is_link($d)) continue;
            if (isset($keep[basename($d)])) continue;
            $realD = realpath($d) ?: $d;
            if (!str_starts_with($realD, rtrim($realBase2, '/') . DIRECTORY_SEPARATOR)) continue;
            $this->rrmdir($d);
        }
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) return;
        foreach (array_diff((array)scandir($dir), ['.', '..']) as $item) {
            $path = $dir . '/' . $item;
            if (is_link($path)) unlink($path);
            elseif (is_dir($path)) $this->rrmdir($path);
            else unlink($path);
        }
        rmdir($dir);
    }

    /**
     * iCloud/Finder buyuk bir klasoru senkronlarken her dosyayi "X 2.ext"
     * adiyla ikinci bir kez yazar. Yayin bunlari da kopyalayip yayin dizinine
     * tasiyordu; 97 dosyalik bir pakette `tests/run.php`in "yayinda
     * iCloud/Finder kopyasi yok" kapisi kirmizi oluyor ve gereksiz dosyalar
     * sunucuya cikiyor. Asil kaynak `storage/themes` DEGIL, yayin diziniydi;
     * yine de koruma iki katmanda dogru: kopyalanmaz.
     * Desn `tests/run.php:816` ile ayni olmali.
     */
    private static function isFinderDuplicate(string $name): bool
    {
        return (bool)preg_match('/ \d+(?=\.[a-z0-9]+$|\.\w+$)/', $name);
    }

    private function copyDir(string $src, string $dst): void
    {
        if (!is_dir($dst)) mkdir($dst, 0755, true);
        foreach ((array)scandir($src) as $item) {
            if ($item === '.' || $item === '..') continue;
            if (self::isFinderDuplicate((string)$item)) continue;
            $s = $src . '/' . $item;
            $d = $dst . '/' . $item;
            if (is_link($s)) continue;
            if (is_dir($s)) $this->copyDir($s, $d);
            else copy($s, $d);
        }
    }

    /** @param list<string> $exceptTop ilk duzey klasor adlari (or. ['js']) */
    private function copyDirExcept(string $src, string $dst, array $exceptTop): void
    {
        if (!is_dir($dst)) mkdir($dst, 0755, true);
        foreach ((array)scandir($src) as $item) {
            if ($item === '.' || $item === '..') continue;
            if (in_array($item, $exceptTop, true)) continue;
            if (self::isFinderDuplicate((string)$item)) continue;
            $s = $src . '/' . $item;
            $d = $dst . '/' . $item;
            if (is_link($s)) continue;
            if (is_dir($s)) $this->copyDir($s, $d);
            else copy($s, $d);
        }
    }

    /**
     * Canonical URL'lerde tutarlı trailing slash:
     * statik dosyalar (html/css/js/...) slash almaz, dizinler slash alır.
     */
    private function canonicalUrl(string $path): string
    {
        if ($path === '' || preg_match('#\.(html|xml|css|js|json|png|jpg|jpeg|webp|gif|ico|svg|woff2?|ttf|eot|pdf)$#i', $path)) {
            return $path;
        }
        return rtrim($path, '/') . '/';
    }

    /**
     * SEO dostu genel URL yolu: sayfa URL'lerinde .html uzantisi yok.
     * Fiziksel dosya adı korunur (uretim .html ile yapılır); yalnızca
     * sunulan URL'de sonek atılır. Varlık dosyaları aynen kalır.
     */
    /** Liste sayfasi dosyasi: sayfa 1 -> notlar.html, sayfa 2 -> notlar-2.html (kategori/<slug>-2.html). */
    private function pageFile(string $listFile, int $page): string
    {
        if ($page <= 1) return $listFile;
        $base = (string)preg_replace('#\.html$#i', '', $listFile);
        return $base . '-' . $page . '.html';
    }

    /** @return list<int> Sayfa 2..N (sayfalama kapaliysa bos). */
    private function extraPageNumbers(array $posts): array
    {
        return $this->extraPageNumbersByCount(count($posts));
    }

    /** @return list<int> Toplam kayit sayisindan sayfa 2..N. */
    private function extraPageNumbersByCount(int $total): array
    {
        $per = (int)$this->siteSetting('posts_per_page', '12');
        if ($per <= 0 || $total <= $per) return [];
        $pages = (int)ceil($total / $per);
        return $pages > 1 ? range(2, $pages) : [];
    }

    /**
     * Liste verisini sayfaya gore keser ve sablona `pagination` nesnesini ekler.
     * Anahtar: settings.posts_per_page (0 = tek sayfa, sayfalama kapali; varsayilan 12).
     * Sablon: {{#pagination.has_prev}}<a href="{{ pagination.prev_url }}">…{{/pagination.has_prev}}
     */
    private function paginateData(array $data, int $page, string $listFile, string $domain): array
    {
        $per = (int)$this->siteSetting('posts_per_page', '12');
        if ($per < 0) $per = 0;
        $posts = array_values($data['posts'] ?? []);
        $total = count($posts);
        $totalPages = ($per > 0 && $total > 0) ? (int)ceil($total / $per) : 1;
        if ($page < 1) $page = 1;
        if ($page > $totalPages) $page = $totalPages;
        if ($per > 0) {
            $data['posts'] = array_slice($posts, ($page - 1) * $per, $per);
        }
        $url = fn(int $n): string => $domain . '/' . $this->prettyPath($this->pageFile($listFile, $n));
        // Sablon linkleri kok-goreli olsun (canonical/hreflang absolute kalir).
        $relUrl = fn(int $n): string => '/' . $this->prettyPath($this->pageFile($listFile, $n));
        $pages = [];
        for ($i = 1; $i <= $totalPages; $i++) {
            $pages[] = ['number' => $i, 'url' => $url($i), 'rel' => $relUrl($i), 'is_current' => ($i === $page)];
        }
        $data['pagination'] = [
            'current' => $page,
            'per_page' => $per,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages,
            'prev_url' => $page > 1 ? $url($page - 1) : '',
            'next_url' => $page < $totalPages ? $url($page + 1) : '',
            'prev_rel' => $page > 1 ? $relUrl($page - 1) : '',
            'next_rel' => $page < $totalPages ? $relUrl($page + 1) : '',
            'pages' => $pages,
        ];
        $data['page']['canonical'] = $url($page);
        return $data;
    }

    private function prettyPath(string $file): string
    {
        if (preg_match('#^(index|404)\.html$#', $file)) return $file;
        return preg_replace('#\.html$#', '', $file) ?? $file;
    }
}
