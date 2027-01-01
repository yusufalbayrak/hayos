<?php
declare(strict_types=1);

/** ThemeValidator concern: Vendor methods. */
trait ThemeValidatorVendorTrait
{
    /**
     * Uzak kaynak yerellestirme (auto vendor). HTML/CSS/JS dosyalarindaki
     * uzak script/style referanslarini indirir, tarar, assets/vendor/ altina
     * gomer ve URL'yi locale cevirir. Indirilemeyen -> hata.
     * @param list<string> $allFiles
     */
    private function localizeExternalResources(array $allFiles): void
    {
        foreach ($allFiles as $rel) {
            $lower = strtolower((string)$rel);
            $isHtml = str_ends_with($lower, '.html');
            $isCss = str_ends_with($lower, '.css');
            $isJs = str_ends_with($lower, '.js');
            if (!$isHtml && !$isCss && !$isJs) continue;
            $full = $this->extractPath . '/' . $rel;
            $content = file_get_contents($full);
            if ($content === false) continue;
            $changed = false;
            if ($isHtml) {
                // Gomulu <script> bloklari (JSON-LD haric) harici dosyaya
                // tasinir: yayin CSP'si inline calistirmaz; boylece AI
                // animasyonlari yayinda calisir. Guvensiz kod reddedilir.
                $content = (string)preg_replace_callback(
                    '/<script\b([^>]*)>(.*?)<\/script\s*>/is',
                    function (array $m) use ($rel, &$changed): string {
                        if (preg_match('/\bsrc\s*=/i', $m[1])) return $m[0];
                        if (preg_match('/type\s*=\s*["\']?\s*application\/ld\+json/i', $m[1])) return $m[0];
                        if (trim($m[2]) === '') return $m[0];
                        if ($this->hasUnsafeJs($m[2])) {
                            $this->errors[] = ['code' => 'UNSAFE_JS', 'message' => "'$rel' içindeki gömülü script güvenli değil (eval/Function/document.write/innerHTML)"];
                            return $m[0];
                        }
                        $this->vendorCounter++;
                        $name = 'inline-' . $this->vendorCounter . '.js';
                        $vendorDir = $this->extractPath . '/assets/vendor';
                        if (!is_dir($vendorDir)) mkdir($vendorDir, 0755, true);
                        file_put_contents($vendorDir . '/' . $name, $m[2]);
                        $this->vendoredAssets[] = 'assets/vendor/' . $name;
                        $this->vendoredBytes += strlen($m[2]);
                        $changed = true;
                        $this->warnOnce('INLINE_EXTERNALIZED', "'$rel' içindeki gömülü script harici dosyaya taşındı (assets/vendor/$name); yayında çalışır.", 'inline:' . $rel);
                        return '<script' . $m[1] . ' src="' . $this->vendorRelPath($rel, 'assets/vendor/' . $name) . '"></script>';
                    },
                    $content
                );
                // <script src=R> -> vendor js.
                $content = (string)preg_replace_callback(
                    '/<script\s+[^>]*src\s*=\s*["\']((https?:)?\/\/[^"\']+)["\'][^>]*>/i',
                    function (array $m) use ($rel, &$changed): string {
                        if ($this->isFontHost($m[1])) return $m[0];
                        $local = $this->vendorUrl($m[1], 'js', $rel);
                        if ($local === null) return $m[0];
                        $changed = true;
                        return str_replace($m[1], $local, $m[0]);
                    },
                    $content
                );
                // <link rel=stylesheet href=R> -> vendor css.
                $content = (string)preg_replace_callback(
                    '/<link\s+[^>]*href\s*=\s*["\']((https?:)?\/\/[^"\']+)["\'][^>]*>/i',
                    function (array $m) use ($rel, &$changed): string {
                        if ($this->isFontHost($m[1])) return $m[0];
                        if (!preg_match('/rel\s*=\s*["\']?stylesheet/i', $m[0]) && !preg_match('/\.css(\?|#|$)/i', $m[1])) return $m[0];
                        $local = $this->vendorUrl($m[1], 'css', $rel);
                        if ($local === null) return $m[0];
                        $changed = true;
                        return str_replace($m[1], $local, $m[0]);
                    },
                    $content
                );
                // <style> bloklari + style="..." nitelikleri.
                $content = (string)preg_replace_callback(
                    '/(<style\b[^>]*>)(.*?)(<\/style\s*>)/is',
                    function (array $m) use ($rel, &$changed): string {
                        return $m[1] . $this->localizeCssUrls($m[2], $rel, $changed) . $m[3];
                    },
                    $content
                );
                $content = (string)preg_replace_callback(
                    '/\sstyle\s*=\s*"([^"]*)"/i',
                    function (array $m) use ($rel, &$changed): string {
                        return str_replace($m[1], $this->localizeCssUrls($m[1], $rel, $changed), $m[0]);
                    },
                    $content
                );
            }
            if ($isCss) {
                $content = $this->localizeCssUrls($content, $rel, $changed);
            }
            if ($isJs) {
                // Statik ES importlari -> vendor js.
                $content = (string)preg_replace_callback(
                    '/(import\s+(?:[^"\']+?\s+from\s+)?|import\s*\(\s*)["\']((https?:)?\/\/[^"\']+)["\']/i',
                    function (array $m) use ($rel, &$changed): string {
                        $local = $this->vendorUrl($m[2], 'js', $rel);
                        if ($local === null) return $m[0];
                        $changed = true;
                        return str_replace($m[2], $local, $m[0]);
                    },
                    $content
                );
                // Dinamik uzak cagrilar (fetch/XHR): calisma-zamani API; uyari.
                if (preg_match_all('/\b(?:fetch|XMLHttpRequest)\s*\(?\s*["\']((https?:)?\/\/[^"\']+)["\']/i', $content, $fm)) {
                    foreach ($fm[1] as $url) {
                        $this->warnOnce('REMOTE_API', "'$rel' uzak adrese çalışmazamanlı istek yapıyor ($url): yayın CSP'si harici bağlantıyı engelleyebilir.", 'api:' . $url);
                    }
                }
            }
            if ($changed) file_put_contents($full, $content);
        }
        $allFiles = $this->listFiles($this->extractPath);
        $total = 0;
        foreach ($allFiles as $rel) {
            $size = @filesize($this->extractPath . '/' . $rel);
            if (is_int($size)) $total += $size;
        }
        if ($total > self::MAX_TOTAL_SIZE) {
            $this->errors[] = ['code' => 'ZIP_BOMB', 'message' => 'Yerelleştirme sonrası toplam boyut çok büyük: ' . $this->formatBytes($total)];
        }
    }

    /**
     * CSS icindeki @import / url() referanslarini yerellestirir.
     */
    private function localizeCssUrls(string $content, string $rel, bool &$changed, int $depth = 0): string
    {
        $content = (string)preg_replace_callback(
            '/@import\s+["\']((https?:)?\/\/[^"\']+)["\']/i',
            function (array $m) use ($rel, &$changed, $depth): string {
                if ($this->isFontHost($m[1])) return $m[0];
                $local = $this->vendorUrl($m[1], 'css', $rel, $depth);
                if ($local === null) return $m[0];
                $changed = true;
                return str_replace($m[1], $local, $m[0]);
            },
            $content
        );
        $content = (string)preg_replace_callback(
            '/url\s*\(\s*["\']?((https?:)?\/\/[^"\')]+)["\']?\s*\)/i',
            function (array $m) use ($rel, &$changed, $depth): string {
                if ($this->isFontHost($m[1])) return $m[0];
                $local = $this->vendorUrl($m[1], 'asset', $rel, $depth);
                if ($local === null) return $m[0];
                $changed = true;
                return str_replace($m[1], $local, $m[0]);
            },
            $content
        );
        return $content;
    }

    /**
     * Uzak URL'yi indirip tarayip assets/vendor/ altina gomer; basariliysa
     * gonderen dosyaya gore relative yerel yolu dondurur.
     */
    private function vendorUrl(string $url, string $kind, string $referrer, int $depth = 0): ?string
    {
        if (isset($this->vendored[$url])) {
            return $this->vendorRelPath($referrer, $this->vendored[$url]);
        }
        $fetched = $this->fetchVendor($url);
        if ($fetched === null) {
            $this->errors[] = ['code' => 'EXTERNAL_RESOURCE', 'message' => "'$referrer' içindeki harici kaynak indirilemedi (yerelleştirme başarısız): $url"];
            return null;
        }
        $ext = $this->mimeToVendorExt($fetched['mime'], $url, $kind);
        if ($ext === null) {
            $this->errors[] = ['code' => 'EXTERNAL_RESOURCE', 'message' => "'$referrer' içindeki harici kaynak beklenmeyen türde (yerelleştirilemedi): $url"];
            return null;
        }
        $content = $fetched['content'];
        if ($ext === 'js' && $this->hasUnsafeJs($content)) {
            $this->errors[] = ['code' => 'UNSAFE_JS', 'message' => "Harici JS güvenli değil (eval/Function/document.write/innerHTML): $url"];
            return null;
        }
        if ($ext === 'css' && $depth < 1) {
            $dummy = false;
            $content = $this->localizeCssUrls($content, 'vendor:' . $url, $dummy, $depth + 1);
        } elseif ($ext === 'css') {
            $this->errors[] = ['code' => 'EXTERNAL_RESOURCE', 'message' => "İç içe uzak CSS derinliği aşıldı: $url"];
            return null;
        }
        $this->vendorCounter++;
        $name = 'v' . $this->vendorCounter . '.' . $ext;
        $vendorDir = $this->extractPath . '/assets/vendor';
        if (!is_dir($vendorDir)) mkdir($vendorDir, 0755, true);
        file_put_contents($vendorDir . '/' . $name, $content);
        $rel = 'assets/vendor/' . $name;
        $this->vendored[$url] = $rel;
        $this->vendoredAssets[] = $rel;
        $this->vendoredBytes += strlen($content);
        return $this->vendorRelPath($referrer, $rel);
    }

    private function vendorRelPath(string $referrer, string $vendorRel): string
    {
        $depth = substr_count($referrer, '/');
        if (str_starts_with($referrer, 'vendor:')) $depth = 0;
        if ($depth <= 0) return $vendorRel;
        return str_repeat('../', $depth) . $vendorRel;
    }

    private function mimeToVendorExt(string $mime, string $url, string $kind): ?string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        $map = [
            'text/javascript' => 'js', 'application/javascript' => 'js', 'application/x-javascript' => 'js', 'text/ecmascript' => 'js',
            'text/css' => 'css',
            'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico',
            'font/woff' => 'woff', 'font/woff2' => 'woff2', 'application/font-woff' => 'woff', 'application/font-woff2' => 'woff2',
        ];
        if (isset($map[$mime])) {
            $ext = $map[$mime];
            if ($kind === 'js') return $ext === 'js' ? 'js' : null;
            if ($kind === 'css') return $ext === 'css' ? 'css' : null;
            return $ext;
        }
        // MIME yoksa/yanlissa uzantiya guven (derinlik savunmasi: icerik yine taranir).
        $pathExt = strtolower((string)pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($kind === 'js' && $pathExt === 'js') return 'js';
        if ($kind === 'css' && $pathExt === 'css') return 'css';
        if ($kind === 'asset' && in_array($pathExt, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico', 'woff', 'woff2'], true)) {
            return $pathExt === 'jpeg' ? 'jpg' : $pathExt;
        }
        return null;
    }

    /**
     * SSRF korumali uzak dosya indirme: yalnizca https, genel IP yok,
     * yonlendirme zinciri de ayni kurallardan gecer.
     * @return array{content:string,mime:string}|null
     */
    private function fetchVendor(string $url, int $hops = 0): ?array
    {
        if ($hops > self::VENDOR_MAX_REDIRECTS) return null;
        $parts = parse_url($url);
        if (!is_array($parts)) return null;
        if (strtolower((string)($parts['scheme'] ?? '')) !== 'https') return null;
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) return null;
        if (isset($parts['port']) && (int)$parts['port'] !== 443) return null;
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host)) return null;
        $ips = [];
        $v4 = gethostbyname($host);
        if ($v4 !== $host) $ips[] = $v4;
        foreach ((array)(@dns_get_record($host, DNS_AAAA) ?: []) as $rec) {
            if (!empty($rec['ipv6'])) $ips[] = (string)$rec['ipv6'];
        }
        if ($ips === []) return null;
        foreach ($ips as $ip) {
            if ($this->isBlockedIp($ip)) return null;
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => self::VENDOR_TIMEOUT,
            'max_redirects' => 0,
            'header' => "User-Agent: HayOS-ThemeImporter/1.0\r\nAccept: */*\r\n",
        ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $stream = @fopen($url, 'rb', false, $ctx);
        if ($stream === false) return null;
        $meta = stream_get_meta_data($stream);
        $headers = [];
        $status = 0;
        foreach ((array)($meta['wrapper_data'] ?? []) as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', (string)$line, $sm)) $status = (int)$sm[1];
            elseif (str_contains((string)$line, ':')) {
                [$k, $v] = explode(':', (string)$line, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
        }
        if ($status >= 300 && $status < 400 && !empty($headers['location'])) {
            fclose($stream);
            $next = $this->resolveVendorUrl($url, $headers['location']);
            if ($next === null) return null;
            return $this->fetchVendor($next, $hops + 1);
        }
        if ($status !== 200) { fclose($stream); return null; }
        $content = stream_get_contents($stream, self::VENDOR_MAX_BYTES + 1);
        fclose($stream);
        if (!is_string($content) || $content === '' || strlen($content) > self::VENDOR_MAX_BYTES) return null;
        if ($this->vendoredBytes + strlen($content) > self::VENDOR_MAX_TOTAL) return null;
        return ['content' => $content, 'mime' => (string)($headers['content-type'] ?? '')];
    }

    private function resolveVendorUrl(string $base, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') return null;
        if (preg_match('#^https?://#i', $location)) return $location;
        $parts = parse_url($base);
        if (!is_array($parts) || empty($parts['host'])) return null;
        $origin = 'https://' . $parts['host'];
        if (str_starts_with($location, '/')) return $origin . $location;
        $dir = (string)($parts['path'] ?? '/');
        $dir = substr($dir, 0, (int)strrpos($dir . '/', '/') + 1);
        return $origin . $dir . $location;
    }

    private function isBlockedIp(string $ip): bool
    {
        $ip = strtolower(trim($ip));
        if ($ip === '::1' || str_starts_with($ip, 'fc') || str_starts_with($ip, 'fd') || str_starts_with($ip, 'fe80')) return true;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) return true;
        return false;
    }

    /**
     * MIME/uzanti tutarliligi (derinlik savunmasi): cikarilmis dosyada gercek
     * icerik uzantiyla celisiyorsa ret. finfo + imza kontrollu; asil sinir
     * allowlist/yasakli-uzanti retleri + upload MIME/magic + yeniden-kodlamadir.
     * @param list<string> $files
     */
    private function checkMimeConsistency(array $files): void
    {
        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
        foreach ($files as $rel) {
            $lower = strtolower($rel);
            $full = $this->extractPath . '/' . $rel;
            if (!is_file($full)) continue;
            $head = file_get_contents($full, false, null, 0, 512);
            if ($head === false) continue;
            $imgExt = str_ends_with($lower, '.png') || str_ends_with($lower, '.jpg')
                || str_ends_with($lower, '.jpeg') || str_ends_with($lower, '.webp')
                || str_ends_with($lower, '.gif') || str_ends_with($lower, '.ico');
            if ($imgExt) {
                $looksCode = (bool)preg_match('/<\?(php|=)|<%[\s=]|<script\b/i', $head)
                    || (bool)preg_match('/<!doctype\s+html|<html[\s>]/i', $head);
                $mime = null;
                if ($finfo) {
                    try { $mime = $finfo->file($full) ?: null; } catch (Throwable $e) { $mime = null; }
                }
                $mimeBad = $mime !== null && (str_starts_with((string)$mime, 'text/') || str_contains((string)$mime, 'php') || str_contains((string)$mime, 'html') || str_contains((string)$mime, 'javascript'));
                if ($looksCode || $mimeBad) {
                    $this->errors[] = ['code' => 'MIME_MISMATCH', 'message' => "Görsel dosyası kod içeriyor olabilir: $rel (MIME: " . ($mime ?? 'bilinmiyor') . ')'];
                }
            }
            // Uzun veya gecersiz dosya adi: asiri uzun yol + Windows ayrac/rezerve ad.
            if (strlen($rel) > 200) {
                $this->errors[] = ['code' => 'INVALID_FILENAME', 'message' => "Dosya yolu çok uzun (maks 200): $rel"];
            }
            if (str_contains($rel, '\\') || preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(\.|$)/i', basename($rel))) {
                $this->errors[] = ['code' => 'INVALID_FILENAME', 'message' => "Geçersiz dosya adı: $rel"];
            }
            // Null byte / Unicode yon degistirme (bidi spoofing) kontrolu.
            if (strpos($rel, "\0") !== false || preg_match('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', $rel)) {
                $this->errors[] = ['code' => 'INVALID_FILENAME', 'message' => "Dosya adında yasaklı karakter: $rel"];
            }
        }
    }
}
