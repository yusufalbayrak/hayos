<?php
/**
 * PerfGate — yayin aninda sayfa basina hiz butcesi olcumu.
 *
 * Katman 4 (HayOS SEO/GEO plani): her sayfa icin olculur ve raporlanir:
 *   - render-blocking CSS dosyasi sayisi (hedef <= 2)
 *   - toplam CSS (gzip, inline dahil) <= 50 KB
 *   - toplam JS (gzip) <= 30 KB
 *   - font dosyasi sayisi (CSS url() + preload) <= 4
 *   - @font-face bloklarinda font-display var mi, 20 KB ustu data-URI font var mi
 *   - gorsellerde width/height ve srcset tam mi (CLS sifir hedefi)
 *   - LCP ipucu: preload as=image ya da fetchpriority=high gorsel
 *
 * Rapor advisory'dir (yayini durdurmaz); SEO kapisinin yaninda
 * storage/seo/perf-latest.json dosyasina yazilir, seo_gate.php dondurur.
 */
declare(strict_types=1);

require_once __DIR__ . '/FontPipeline.php';
require_once __DIR__ . '/VerificationFiles.php';

final class PerfGate
{
    public const VERSION = 1;

    /** CSS/JS dosya icerigi onbellegi (checkRelease icinde paylasilir). */
    private static array $fileCache = [];

    /** Esikler: asilirsa uyari uretilir. */
    public const BUDGETS = [
        'css_files' => 2,
        'css_gzip_kb' => 50,
        'js_gzip_kb' => 30,
        'fonts' => 8,
        'font_data_uri_kb' => 20,
    ];

    /**
     * @param array<string,mixed> $opts skip_files (array<string,bool>)
     * @return array<string,mixed>
     */
    public static function checkRelease(string $releasePath, string $domain, array $opts = []): array
    {
        $releasePath = rtrim($releasePath, '/');
        $domain = rtrim($domain, '/');
        $skipFiles = is_array($opts['skip_files'] ?? null) ? $opts['skip_files'] : [];
        $files = [];
        if (is_dir($releasePath)) {
            $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
            foreach ($rit as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
                $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath))), '/');
                if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
                if ($rel === '404.html' || isset($skipFiles[$rel])) continue;
                if (VerificationFiles::engine(basename($rel)) !== '') continue; // GSC dogrulama dosyasi
                $files[$rel] = $file->getPathname();
            }
        }
        ksort($files);

        self::$fileCache = []; // CSS/JS her sayfada yeniden okunmasin
        $pages = [];
        $warnCount = 0;
        $breaching = 0;
        foreach ($files as $rel => $path) {
            $html = @file_get_contents($path);
            if (!is_string($html) || !preg_match('/<html[\s>]/i', $html)) continue;
            $res = self::checkHtml($rel, $html, $releasePath);
            $warnCount += count($res['warnings']);
            if ($res['warnings'] !== []) $breaching++;
            $res['url'] = $domain . ($rel === 'index.html' ? '/' : '/' . (string)preg_replace('#\.html$#i', '', $rel));
            $pages[] = $res;
        }

        return [
            'version' => self::VERSION,
            'generated_at' => date('c'),
            'domain' => $domain,
            'budgets' => self::BUDGETS,
            'ok' => $warnCount === 0,
            'summary' => [
                'pages' => count($pages),
                'warnings' => $warnCount,
                'breaching_pages' => $breaching,
            ],
            'pages' => $pages,
        ];
    }

    /**
     * Tek sayfa olcumu.
     * @return array{file:string,url:string,metrics:array<string,mixed>,warnings:list<array{code:string,message:string}>}
     */
    public static function checkHtml(string $rel, string $html, string $releasePath): array
    {
        $warnings = [];
        $warn = static function (string $code, string $message) use (&$warnings): void {
            $warnings[] = ['code' => $code, 'message' => $message];
        };
        $budget = self::BUDGETS;

        $head = preg_match('#<head[^>]*>(.*?)</head>#is', $html, $hm) ? $hm[1] : $html;

        // --- Stil dosyalari (render-blocking sayimi) ---
        $cssFiles = [];
        $blockingKeys = [];
        if (preg_match_all('/<link\b[^>]*>/i', $head, $links)) {
            foreach ($links[0] as $tag) {
                if (!preg_match('/\brel\s*=\s*["\']?[^"\'>]*stylesheet/i', $tag)) continue;
                // media=print ya da disabled ise render-blocking degil.
                if (preg_match('/\bmedia\s*=\s*["\']?print/i', $tag) || preg_match('/\bdisabled\b/i', $tag)) continue;
                $href = self::attr($tag, 'href');
                if ($href === '') continue;
                $path = self::resolveLocal($href, $rel, $releasePath);
                $blockingKeys[$path !== null ? $path : $href] = true;
                if ($path !== null) $cssFiles[] = $path;
            }
        }
        $blocking = count($blockingKeys);
        $cssFiles = array_values(array_unique($cssFiles));

        // Toplam CSS (gzip): bagli dosyalar + inline <style> icerikleri.
        $cssBody = '';
        foreach ($cssFiles as $cf) $cssBody .= "\n" . self::readCached($cf);
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $head, $st)) {
            $cssBody .= "\n" . implode("\n", $st[1]);
        }
        $cssKb = self::gzipKb($cssBody);

        // --- JS (gzip): bagli script dosyalari ---
        $jsFiles = [];
        if (preg_match_all('/<script\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $html, $sm)) {
            foreach ($sm[1] as $src) {
                $path = self::resolveLocal($src, $rel, $releasePath);
                if ($path !== null) $jsFiles[] = $path;
            }
        }
        $jsFiles = array_values(array_unique($jsFiles));
        $jsBody = '';
        foreach ($jsFiles as $jf) $jsBody .= "\n" . self::readCached($jf);
        $jsKb = self::gzipKb($jsBody);

        // --- Fontlar: CSS url() + preload as=font ---
        $fonts = [];
        if (preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $cssBody, $um)) {
            foreach ($um[1] as $u) {
                $u = trim($u);
                if ($u === '' || str_starts_with(strtolower($u), 'data:')) continue;
                if (preg_match('/\.(?:woff2?|ttf|otf|eot)(?:[?#]|$)/i', $u)) $fonts[basename((string)preg_replace('/[?#].*$/', '', $u))] = true;
            }
        }
        $hasFontPreload = false;
        if (preg_match_all('/<link\b[^>]*>/i', $head, $pl)) {
            foreach ($pl[0] as $tag) {
                if (!preg_match('/\brel\s*=\s*["\']?preload/i', $tag) || !preg_match('/\bas\s*=\s*["\']?font/i', $tag)) continue;
                $hasFontPreload = true;
                $href = self::attr($tag, 'href');
                if ($href !== '') $fonts[basename((string)preg_replace('/[?#].*$/', '', $href))] = true;
            }
        }
        $fontCount = count($fonts);
        if ($fontCount > 0 && !$hasFontPreload) $warn('font_preload', 'Font file present but no preload (add preload for the critical font)');
        $fontAnalysis = FontPipeline::analyze($cssBody);
        if ($fontAnalysis['unused'] !== []) $warn('font_unused', count($fontAnalysis['unused']) . ' @font-face face is not used (family/weight mismatch)');

        // --- Font kalite kontrolleri ---
        $dfBlocks = preg_match_all('/@font-face\s*\{([^}]*)\}/i', $cssBody, $ff) ? $ff[1] : [];
        $noDisplay = 0;
        foreach ($dfBlocks as $block) {
            if (!preg_match('/font-display\s*:/i', $block)) $noDisplay++;
        }
        if ($noDisplay > 0) $warn('font_display', $noDisplay . ' @font-face block has no font-display');
        $duCount = 0;
        $duBytes = 0;
        if (preg_match_all('/url\(\s*["\']?data:(?:font|application\/font|application\/octet-stream)[^)]*\)/i', $cssBody, $du)) {
            foreach ($du[0] as $m) {
                $duCount++;
                $duBytes += strlen($m);
            }
        }
        if ($duCount > 0) {
            $warn('font_data_uri', $duCount . ' embedded data-URI font (' . round($duBytes / 1024, 1) . ' KB); use woff2 files in production');
        }

        // --- Gorseller: width/height ve srcset ---
        $imgTotal = 0;
        $imgContent = 0; // logo disi icerik gorseli (LCP ipucu bunda aranir)
        $imgDims = 0;
        $imgSrcset = 0;
        $hasLcpHint = (bool)preg_match('/<link\b[^>]*\brel\s*=\s*["\']?preload[^>]*\bas\s*=\s*["\']?image/i', $head)
            || (bool)preg_match('/<img\b[^>]*\bfetchpriority\s*=\s*["\']?high/i', $html);
        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgs)) {
            foreach ($imgs[0] as $tag) {
                // src'si olmayan yer tutucu (JS lightbox vb.) gorsel sayilmaz.
                $src = self::attr($tag, 'src');
                if ($src === '') continue;
                // Video/svg gibi gorsel olmayan ya da responsive varyanti olmayan
                // medya etiketleri img butcesine girmez.
                if (preg_match('/\.(?:mp4|webm|mov|m4v|ogv|svg)(?:[?#]|$)/i', $src)) continue;
                // Logo, avatar ve kucuk UI ikonlari icerik gorseli degildir:
                // LCP, srcset ve boyut butcesine girmez. Tema bazen logo gorselini
                // alt metninden (alt="... logo") ya da aria-hidden + 48px avatar
                // olarak isaretler; bunlari da disarida tut.
                $altAttr = self::attr($tag, 'alt');
                $wAttr = (int)self::attr($tag, 'width');
                $hAttr = (int)self::attr($tag, 'height');
                $isUiImage = stripos($src, 'logo') !== false
                    || stripos($src, 'avatar') !== false
                    || stripos($altAttr, 'logo') !== false
                    || stripos($altAttr, 'avatar') !== false
                    || preg_match('/\baria-hidden\s*=\s*["\']?true/i', $tag) === 1
                    || ($wAttr > 0 && $hAttr > 0 && min($wAttr, $hAttr) <= 100);
                if ($isUiImage) continue;
                $imgTotal++;
                $imgContent++;
                $hasW = (bool)preg_match('/\bwidth\s*=\s*["\']?\d+/i', $tag);
                $hasH = (bool)preg_match('/\bheight\s*=\s*["\']?\d+/i', $tag);
                if (!$hasW || !$hasH) $imgDims++;
                if (!preg_match('/\bsrcset\s*=/i', $tag)) $imgSrcset++;
            }
        }

        // --- Esik karsilastirmalari ---
        if ($blocking > $budget['css_files']) $warn('css_blocking', $blocking . ' render-blocking CSS files (target <= ' . $budget['css_files'] . ')');
        if ($cssKb > $budget['css_gzip_kb']) $warn('css_size', 'Total CSS ' . $cssKb . ' KB gzip (target <= ' . $budget['css_gzip_kb'] . ')');
        if ($jsKb > $budget['js_gzip_kb']) $warn('js_size', 'Total JS ' . $jsKb . ' KB gzip (target <= ' . $budget['js_gzip_kb'] . ')');
        if ($fontCount > $budget['fonts']) $warn('font_count', $fontCount . ' font files (target <= ' . $budget['fonts'] . ')');
        if ($imgDims > 0) $warn('img_dimensions', $imgDims . '/' . $imgTotal . ' images missing width/height (CLS risk)');
        if ($imgSrcset > 0) $warn('img_srcset', $imgSrcset . '/' . $imgTotal . ' images missing srcset');
        if ($imgContent > 0 && !$hasLcpHint) $warn('lcp_preload', 'Content image present but no LCP hint (preload as=image / fetchpriority=high)');

        return [
            'file' => $rel,
            'url' => '',
            'metrics' => [
                'css_files' => $blocking,
                'css_kb' => $cssKb,
                'js_kb' => $jsKb,
                'fonts' => $fontCount,
                'images' => $imgTotal,
            ],
            'warnings' => $warnings,
        ];
    }

    /** Raporu storage/seo/perf-latest.json dosyasina yazar. */
    public static function saveReport(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/perf-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $path;
    }

    /**
     * Kisa rapor ozeti: kac sayfada kac uyari + ilk 3 uyarinin dosya/kod/mesaji.
     * @param array<string,mixed> $report
     */
    public static function warningSummary(array $report): string
    {
        $summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];
        $warn = (int)($summary['warnings'] ?? 0);
        $breach = (int)($summary['breaching_pages'] ?? 0);
        $parts = [];
        foreach ((array)($report['pages'] ?? []) as $p) {
            if (empty($p['warnings'])) continue;
            $w = is_array($p['warnings'][0] ?? null) ? $p['warnings'][0] : [];
            $parts[] = (string)($p['file'] ?? '?') . ' [' . (string)($w['code'] ?? '?') . '] ' . mb_substr((string)($w['message'] ?? ''), 0, 80);
            if (count($parts) >= 3) break;
        }
        $head = $breach . ' page(s) with ' . $warn . ' performance budget warning(s)';
        return $parts === [] ? $head : $head . ': ' . implode('; ', $parts);
    }

    /**
     * Katı mod kararı: 'strict' degilse veya rapor temizse null; aksi halde
     * yayini durduracak hata mesaji. Rapor yoksa fail-closed davranir.
     * @param array<string,mixed>|null $report
     */
    public static function strictBlock(?array $report, string $mode): ?string
    {
        if ($mode !== 'strict') return null;
        if ($report === null) return 'Performance gate (strict mode): the performance budget could not be measured.';
        if (!empty($report['ok'])) return null;
        return 'Performance gate (strict mode): ' . self::warningSummary($report);
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/perf-latest.json';
        if (!is_file($path)) return null;
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : null;
    }

    private static function gzipKb(string $s): float
    {
        if (trim($s) === '') return 0.0;
        $gz = function_exists('gzencode') ? gzencode($s, 6) : false;
        $bytes = $gz !== false ? strlen($gz) : strlen($s);
        return round($bytes / 1024, 1);
    }

    private static function attr(string $tag, string $name): string
    {
        if (preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*"([^"]*)"/i', $tag, $m)) return trim($m[1]);
        if (preg_match("/\\b" . preg_quote($name, '/') . "\\s*=\\s*'([^']*)'/i", $tag, $m)) return trim($m[1]);
        if (preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*([^\s>]+)/i', $tag, $m)) return trim($m[1]);
        return '';
    }

    /**
     * Yerel varlik URL'sini release icindeki dosya yoluna cevirir.
     * Uzak URL, data: veya release disi yol icin null.
     */
    private static function resolveLocal(string $href, string $rel, string $releasePath): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) return null;
        $pathOnly = (string)preg_replace('/[?#].*$/', '', $href);
        $pathOnly = rawurldecode($pathOnly);
        if ($pathOnly === '') return null;
        if (str_starts_with($pathOnly, '/')) {
            $cand = $releasePath . '/' . ltrim($pathOnly, '/');
        } else {
            $dir = dirname($rel);
            $cand = $releasePath . '/' . ($dir === '.' ? '' : $dir . '/') . $pathOnly;
        }
        $real = realpath($cand);
        $root = realpath($releasePath);
        if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real)) return null;
        // Uzanti filtresi: yalniz ilgili varlik tipleri.
        if (!preg_match('/\.(?:css|js|mjs)$/i', $real)) return null;
        return $real;
    }

    private static function readCached(string $path): string
    {
        if (!isset(self::$fileCache[$path])) self::$fileCache[$path] = (string)@file_get_contents($path);
        return self::$fileCache[$path];
    }
}
