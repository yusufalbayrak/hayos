<?php
declare(strict_types=1);

/** ThemeValidator concern: Archive methods. */
trait ThemeValidatorArchiveTrait
{
    public function validate(string $zipPath, string $originalName = ''): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->extractPath = '';
        $this->strictExternal = false;
        $this->seenRemote = [];
        $this->vendored = [];
        $this->vendoredAssets = [];
        $this->vendoredBytes = 0;
        $this->vendorCounter = 0;
        $this->originalName = $originalName;

        // 1. ZIP var mi? Sikistirilmis boyut + magic byte.
        if (!is_file($zipPath)) {
            $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => 'ZIP dosyası bulunamadı'];
            return $this->result();
        }

        $zipBytes = filesize($zipPath);
        if ($zipBytes === false || $zipBytes <= 0) {
            $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => 'ZIP dosyası okunamadı'];
            return $this->result();
        }
        if ($zipBytes > self::MAX_ZIP_BYTES) {
            $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => 'ZIP dosyası çok büyük (maks ' . $this->formatBytes(self::MAX_ZIP_BYTES) . ')'];
            return $this->result();
        }
        if (!$this->hasZipSignature($zipPath)) {
            $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => 'Geçersiz ZIP imzası'];
            return $this->result();
        }

        // 2. ZIP ac ve icerigi acmadan listele.
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => 'Geçersiz veya bozuk ZIP dosyası'];
            return $this->result();
        }

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) continue;
            $entry = (string)$stat['name'];
            // OS gezgin artıkları tema değildir: sessizce atla (ret yok).
            if (self::isOsJunkEntry($entry)) continue;
            $names[] = ['name' => $entry, 'size' => (int)$stat['size'], 'comp' => (int)($stat['comp_size'] ?? 0)];
        }

        // 3. Acmadan once: yol + uzanti + boyut kontrolleri.
        $this->preScan($names);
        if (!empty($this->errors)) {
            $zip->close();
            return $this->result();
        }

        // 4. Toplam + adet + oran (zip bomb).
        $totalSize = 0;
        $totalComp = 0;
        $fileCount = 0;
        foreach ($names as $n) {
            if ($this->isDirectory($n['name'])) continue;
            $totalSize += $n['size'];
            $totalComp += max($n['comp'], 1);
            $fileCount++;
        }
        if ($totalSize > self::MAX_TOTAL_SIZE) {
            $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => 'Toplam açılmış boyut çok büyük: ' . $this->formatBytes($totalSize)];
        }
        if ($fileCount > self::MAX_FILE_COUNT) {
            $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => "Dosya sayısı çok fazla: $fileCount (maks " . self::MAX_FILE_COUNT . ')'];
        }
        if ($totalComp > 0 && ($totalSize / $totalComp) > self::MAX_RATIO) {
            $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => 'Şüpheli sıkıştırma oranı (zip bomb şüphesi)'];
        }
        if ($this->hasCaseCollision($names)) {
            $this->errors[] = ['code' => 'CASE_COLLISION', 'message' => 'Paket içinde büyük/küçük harf çakışması var'];
        }
        if (!empty($this->errors)) {
            $zip->close();
            return $this->result();
        }

        // 5. Guvenli acma: tek tek, yol dogrulamali (Zip Slip engeli).
        $this->extractPath = sys_get_temp_dir() . '/theme_validate_' . bin2hex(random_bytes(8));
        mkdir($this->extractPath, 0700, true);
        if (!$this->safeExtract($zip, $names)) {
            $zip->close();
            $this->cleanup();
            return $this->result();
        }
        $zip->close();

        // 6. Symlink/hardlink kontrolu (acildiktan sonra).
        if ($this->hasLinks($this->extractPath)) {
            $this->errors[] = ['code' => 'SYMLINK_DETECTED', 'message' => 'Paket içinde symlink/hardlink tespit edildi'];
            $this->cleanup();
            return $this->result();
        }

        // 7. Ic ice klasorleri recursive tara: gercek dosya listesi.
        $allFiles = $this->listFiles($this->extractPath);

        // 8. En az bir HTML sablon olmali (ice aktarma modu tek dosyalik
        //    AI ciktilarini da kabul eder; theme.json sart degil).
        $htmlFiles = array_values(array_filter($allFiles, static fn($f) => str_ends_with(strtolower((string)$f), '.html')));
        if ($htmlFiles === []) {
            $this->errors[] = ['code' => 'MISSING_TEMPLATE', 'message' => 'Pakette hiç HTML şablon yok'];
            $this->cleanup();
            return $this->result();
        }

        // 9. Manifest oku; yoksa otomatik uret. Dogrulama, eksik roller
        //    iskeletle tamamlandiktan SONRA yapilir (ice aktarma modu).
        $manifest = null;
        $manifestPath = $this->extractPath . '/theme.json';
        $manifestValid = true;
        if (is_file($manifestPath)) {
            $content = file_get_contents($manifestPath);
            $manifest = json_decode((string)$content, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->errors[] = ['code' => 'INVALID_MANIFEST', 'message' => 'theme.json geçersiz JSON: ' . json_last_error_msg()];
                $manifestValid = false;
            }
        } else {
            $manifest = $this->buildManifest($allFiles);
        }

        // 9b. Eksik zorunlu roller iskeletle tamamlanir (uyariyla).
        if (is_array($manifest)) {
            $manifest = $this->completeRoles($manifest);
            $allFiles = $this->listFiles($this->extractPath);
            if ($manifestValid) $this->validateManifest($manifest);
        }

        // 9d. AI iletisim formu (method=post, action=*.php) taramadan ONCE
        // cekirdek /api/contact ucuna baglanir.
        foreach ($allFiles as $rel) {
            if (!str_ends_with(strtolower((string)$rel), '.html')) continue;
            $full = $this->extractPath . '/' . $rel;
            $content = file_get_contents($full);
            if ($content === false) continue;
            if (!str_contains($content, '.php')) continue;
            $rw = self::rewritePhpFormAction($content);
            if ($rw['rewrote']) {
                file_put_contents($full, $rw['content']);
                $this->warnOnce('FORM_REWRITTEN', "'$rel' içindeki form çekirdek /api/contact ucuna bağlandı.", 'form:' . $rel);
            }
        }

        // 9c. PHP dosyalari: php_enabled yoksa ret; varsa guven taramasi
        // (kod-calistirma ailesi hata, supheli islevler uyari).
        $scriptsOff = !is_array($manifest) || empty($manifest['scripts_enabled']);
        $phpOff = !is_array($manifest) || empty($manifest['php_enabled']);
        $phpFiles = array_values(array_filter(
            $allFiles,
            static fn($f) => in_array(strtolower((string)pathinfo((string)$f, PATHINFO_EXTENSION)), self::PHP_EXTENSIONS, true)
        ));
        if ($phpFiles !== [] && $phpOff) {
            $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => 'Pakette PHP dosyası var ancak manifest php_enabled içermiyor (' . $phpFiles[0] . ')'];
        } elseif ($phpFiles !== []) {
            foreach ($phpFiles as $rel) {
                $content = file_get_contents($this->extractPath . '/' . $rel);
                if ($content === false) continue;
                $this->scanPhpCode($content, $rel);
            }
        }

        // 10. Sablon yollari + icerik guvenligi.
        if (is_array($manifest) && isset($manifest['templates'])) {
            $this->validateTemplates($manifest['templates']);
        }
        if (is_array($manifest) && isset($manifest['templates']) && is_array($manifest['templates'])) {
            foreach ($manifest['templates'] as $path) {
                if (!is_string($path)) continue;
                $fullPath = $this->extractPath . '/' . $path;
                if (is_file($fullPath)) {
                    $this->validateTemplateFile($fullPath, $path, $scriptsOff, $phpOff);
                } else {
                    $this->errors[] = ['code' => 'MISSING_TEMPLATE', 'message' => "Şablon dosyası bulunamadı: $path"];
                }
            }
        }

        // 11. Tum HTML'lerde guvenlik taramasi (manifest disindakiler dahil).
        // 11b. Tum JS dosyalarinda eval/Function/document.write/innerHTML taramasi.
        // 11c. Scriptsiz varsayilan: scripts_enabled=false iken .js dosyasi ve
        //      sablon <script>'i kesin ret (SCRIPTS_DISABLED); JSON-LD serbest.
        // Alan yoksa da guvenli varsayilan scriptsizdir.
        // 11d. Statik metin dosyalari (.xml/.txt: sitemap, robots, humans):
        //      yayinda oldugu gibi sunulur, yurutulmez; sunucu kodu izi rettir.
        foreach ($allFiles as $rel) {
            $lower = strtolower($rel);
            if (str_ends_with($lower, '.html') || str_ends_with($lower, '.js')) {
                $this->validateTemplateFile($this->extractPath . '/' . $rel, $rel, $scriptsOff, $phpOff);
            } elseif (str_ends_with($lower, '.xml') || str_ends_with($lower, '.txt')) {
                $this->validateStaticTextFile($this->extractPath . '/' . $rel, $rel);
            }
        }

        // 12. Uzak kaynak yerellestirme (auto vendor): uzak script/style
        // indirilir, taranir, pakete gomulur, URL locale cevrilir.
        // Indirilemeyen -> hata; uzak img -> uyari (yayinda calisir).
        $this->localizeExternalResources($allFiles);
        if (is_array($manifest) && $this->vendoredAssets !== []) {
            $assets = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
            foreach ($this->vendoredAssets as $va) $assets[] = $va;
            $manifest['assets'] = array_values(array_unique($assets));
        }

        // 12b. Cikarilmis dosyalar icin MIME/uzanti uyumsuzlugu (derinlik savunmasi;
        // asil sinir allowlist + yasakli-uzanti retleridir). Ornegin .png uzantili
        // PHP/HTML icerik reddedilir (MIME_MISMATCH).
        $this->checkMimeConsistency($allFiles);

        // 11e. Partial referanslari: {{> ad }} icin partials/<ad>.html pakette
        // olmali. Tanimsiz partial yayinda sessizce bos basar -> uyari.
        try {
            $partialNames = [];
            foreach ($allFiles as $rel) {
                $lowerRel = strtolower($rel);
                if (!str_starts_with($lowerRel, 'partials/') || !str_ends_with($lowerRel, '.html')) continue;
                $pname = \MiniCms\Theme\MustacheLite::normalizePartialName(substr($rel, strlen('partials/')));
                if ($pname !== '') $partialNames[$pname] = true;
            }
            foreach ($allFiles as $rel) {
                if (!str_ends_with(strtolower($rel), '.html')) continue;
                $html = (string)@file_get_contents($this->extractPath . '/' . $rel);
                if ($html === '' || !str_contains($html, '{{')) continue;
                if (!preg_match_all('/\{\{\s*>\s*([A-Za-z0-9_][\w.\/-]*)\s*\}\}/', $html, $pm)) continue;
                foreach (array_unique($pm[1]) as $ref) {
                    $ref = (string)$ref;
                    $pname = \MiniCms\Theme\MustacheLite::normalizePartialName($ref);
                    if ($pname === '' || isset($partialNames[$pname])) continue;
                    $this->warnOnce(
                        'MISSING_PARTIAL',
                        "Şablon '$rel' tanımsız partial kullanıyor: {{> $ref }} (partials/$pname.html pakette yok; yayında boş basar).",
                        'partial:' . $ref
                    );
                }
            }
        } catch (Throwable $e) {
            // Partial denetimi opsiyoneldir; hata paketi reddetmez.
        }

        // 13. preview_image paket icinde mi?
        if (is_array($manifest) && !empty($manifest['preview_image']) && !is_file($this->extractPath . '/' . $manifest['preview_image'])) {
            $this->errors[] = ['code' => 'MISSING_TEMPLATE', 'message' => 'preview_image pakette bulunamadı: ' . $manifest['preview_image']];
        }

        // 13b. Kök sitemap.xml / robots.txt yayında canlı veriyle yeniden
        // üretilir; paketteki kopya yayına çıkmaz (bilgilendirme uyarısı).
        foreach (['sitemap.xml', 'robots.txt'] as $generated) {
            if (is_file($this->extractPath . '/' . $generated)) {
                $this->warnOnce('SEO_REGENERATED', "'$generated' yayında otomatik yeniden üretilir; paketteki kopya yayınlanmaz.", 'seo:' . $generated);
            }
        }

        // 13c. Tasarim/erisilebilirlik kapisi (Katman 5): renk tokenlari ve
        // WCAG kontrast oranlari (metin >= 4.5:1, marka/UI >= 3:1). Uyaridir;
        // yayini engellemez. Token yoksa "denetlenemedi" uyarisi dusulur.
        try {
            $cssCorpus = '';
            foreach ($allFiles as $rel) {
                $lower = strtolower($rel);
                $full = $this->extractPath . '/' . $rel;
                if (str_ends_with($lower, '.css')) {
                    $cssCorpus .= "\n" . (string)@file_get_contents($full);
                } elseif (str_ends_with($lower, '.html')) {
                    $html = (string)@file_get_contents($full);
                    if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $sm)) {
                        $cssCorpus .= "\n" . implode("\n", $sm[1]);
                    }
                }
            }
            if (trim($cssCorpus) !== '') {
                foreach (ContrastChecker::analyze($cssCorpus)['warnings'] as $cw) {
                    $this->warnOnce((string)$cw['code'], (string)$cw['message'], 'contrast:' . $cw['code'] . ':' . $cw['message']);
                }
            }
        } catch (Throwable $e) {
            // Tasarim denetimi opsiyoneldir; hata paketi reddetmez.
        }

        $result = $this->result();
        $result['manifest'] = $manifest;
        $result['extract_path'] = $this->extractPath;

        return $result;
    }

    public function cleanup(): void
    {
        if ($this->extractPath !== '' && is_dir($this->extractPath) && !$this->isLink($this->extractPath)) {
            $this->rrmdir($this->extractPath);
        }
        $this->extractPath = '';
    }

    // --- acmadan onceki tarama ---

    /** @param list<array{name:string,size:int,comp:int}> $names */
    private function preScan(array $names): void
    {
        foreach ($names as $n) {
            if (count($this->errors) >= 25) return;
            $name = $n['name'];
            if ($name === '' || $this->isDirectory($name)) continue;

            if (!$this->isSafeEntryName($name)) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Yasaklı yol tespit edildi: $name"];
                continue;
            }
            if ($n['size'] > self::MAX_FILE_SIZE) {
                $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => "Dosya çok büyük: $name (" . $this->formatBytes($n['size']) . ' > ' . $this->formatBytes(self::MAX_FILE_SIZE) . ')'];
                continue;
            }
            if ($this->hasForbiddenExtension($name) || $this->hasForbiddenBasename($name)) {
                $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => "Yasaklı dosya: $name"];
                continue;
            }
            if ($this->hasDoubleExtension($name)) {
                $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => "Çift uzantılı dosya reddedildi: $name"];
                continue;
            }
            // SVG v1'de reddedilir (guvenilir sanitize kutuphanesi yok).
            if (strtolower((string)pathinfo($name, PATHINFO_EXTENSION)) === 'svg') {
                $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => "SVG v1'de desteklenmiyor: $name"];
                continue;
            }
            // Ic ice arsiv reddedilir.
            $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'], true)) {
                $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => "İç içe arşiv reddedildi: $name"];
                continue;
            }
            // Bilinmeyen uzanti: uyari degil, kesin ret.
            if (!$this->hasAllowedExtension($name)) {
                $this->errors[] = ['code' => 'FORBIDDEN_EXTENSION', 'message' => "İzin verilmeyen dosya türü: $name"];
                continue;
            }
        }
    }

    private function isSafeEntryName(string $name): bool
    {
        // Mutlak yol / surucu / traversal / NUL / kontrol karakteri yasaktir.
        if ($name === '') return false;
        if (str_starts_with($name, '/') || str_starts_with($name, '\\')) return false;
        if (preg_match('/^[a-z]:/i', $name)) return false;
        if (strpos($name, "\0") !== false) return false;
        if (preg_match('/[\x00-\x1F\x7F]/', $name)) return false;
        foreach (explode('/', str_replace('\\', '/', $name)) as $seg) {
            if ($seg === '..') return false;
            if ($seg === '') return false; // reddet: boş segment (path//to/file)
            if ($seg === '.' || $seg === '~') return false;
        }
        if (str_starts_with($name, '.') || str_contains($name, '/.')) {
            // dotfile (gizli sunucu dosyasi) reddedilir; assets icindeki normal dosyalar etkilenmez.
            $base = strtolower(basename($name));
            if (str_starts_with($base, '.')) return false;
        }
        return true;
    }

    /** @param list<array{name:string,size:int,comp:int}> $names */
    private function hasCaseCollision(array $names): bool
    {
        $seen = [];
        foreach ($names as $n) {
            if ($this->isDirectory($n['name'])) continue;
            $k = strtolower($n['name']);
            if (isset($seen[$k])) return true;
            $seen[$k] = true;
        }
        return false;
    }

    // --- guvenli acma ---

    /** @param list<array{name:string,size:int,comp:int}> $names */
    private function safeExtract(ZipArchive $zip, array $names): bool
    {
        $realBase = realpath($this->extractPath);
        if ($realBase === false) {
            $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => 'Geçici klasör açılamadı'];
            return false;
        }
        foreach ($names as $n) {
            $name = $n['name'];
            if ($this->isDirectory($name)) {
                if (!$this->isSafeEntryName(rtrim($name, '/'))) {
                    $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Yasaklı klasör: $name"];
                    return false;
                }
                @mkdir($realBase . '/' . $name, 0700, true);
                continue;
            }
            $target = $realBase . '/' . $name;
            $parent = dirname($target);
            $realParent = realpath($parent);
            if ($realParent === false) {
                @mkdir($parent, 0700, true);
                $realParent = realpath($parent);
            }
            if ($realParent === false || strpos($realParent, $realBase) !== 0) {
                $this->errors[] = ['code' => 'PATH_TRAVERSAL', 'message' => "Paket dışına yazma engellendi: $name"];
                return false;
            }
            $data = $zip->getFromName($name);
            if ($data === false) {
                $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => "ZIP girdisi okunamadı: $name"];
                return false;
            }
            if (strlen($data) > self::MAX_FILE_SIZE) {
                $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => "Dosya çok büyük: $name"];
                return false;
            }
            if (file_put_contents($target, $data, LOCK_EX) === false) {
                $this->errors[] = ['code' => 'INVALID_ZIP', 'message' => "Geçici yazma başarısız: $name"];
                return false;
            }
            chmod($target, 0600);
        }
        return true;
    }

    private function hasZipSignature(string $path): bool
    {
        $h = fopen($path, 'rb');
        if ($h === false) return false;
        $sig = fread($h, 4);
        fclose($h);
        if (!is_string($sig) || strlen($sig) < 4) return false;
        return $sig === 'PK' . chr(3) . chr(4)
            || $sig === 'PK' . chr(5) . chr(6)
            || $sig === 'PK' . chr(7) . chr(8);
    }

    /** @return list<string> kok'e gore relative dosya yollari */
    private function listFiles(string $base): array
    {
        $out = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if ($f->isLink() || !$f->isFile()) continue;
            $rel = substr($f->getPathname(), strlen($base) + 1);
            if ($rel !== false && $rel !== '') $out[] = $rel;
        }
        sort($out);
        return $out;
    }

    private function isLink(string $path): bool
    {
        return is_link($path);
    }

    private function hasLinks(string $dir): bool
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            // Symlink + hardlink (nlink>1) engeli.
            if ($file->isLink()) return true;
            try {
                $st = $file->isFile() ? stat($file->getPathname()) : false;
                if (is_array($st) && ($st['nlink'] ?? 1) > 1) return true;
            } catch (Throwable $e) {
            }
        }
        return false;
    }
}
