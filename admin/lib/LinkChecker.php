<?php
/**
 * LinkChecker - yayin ciktisinin ic baglanti ve kaynak denetimi.
 *
 * Yayinlanan HTML sayfalarindaki ic baglantilari (a[href]) ve yerel kaynak
 * referanslarini (link[href], script[src], img[src]) router'in gercek
 * davranisini taklit ederek cozer:
 *  - temiz URL -> <ad>.html / <dizin>/<ad>.html
 *  - ".html" ve kuyruk egik adresler 301 ile temiz adrese gider (baglanti
 *    dogrudan temiz adrese verilmeli; "redirected" olarak raporlanir)
 *  - .redirects.json kurallari (301) izlenir; zincir (A->B->C), dongu ve
 *    hedefi olmayan yonlendirme ayri kodlarla raporlanir
 *  - harici adresler (baska host), mailto:, tel:, javascript:, data:, #...
 *    atlanir.
 *
 * Rapor storage/seo/links-latest.json dosyasina yazilir; yayin akisinda
 * advisory calisir (yayini durdurmaz). Panel SEO Panosu bu raporu okur.
 */
declare(strict_types=1);

require_once __DIR__ . '/VerificationFiles.php';

final class LinkChecker
{
    public const VERSION = 1;
    private const MAX_HOPS = 8;

    /**
     * Release dizinini tarar; ic baglanti raporu dondurur.
     *
     * @param array<string,mixed> $opts domain gecersizse opts['urls'] = list<string> ile sayfa yollari verilebilir
     * @return array<string,mixed>
     */
    public static function checkRelease(string $releasePath, string $domain, array $opts = []): array
    {
        $releasePath = rtrim($releasePath, '/');
        $host = self::hostOf($domain);
        $redirects = self::loadRedirects($releasePath);

        $report = [
            'version' => self::VERSION,
            'generated_at' => date('c'),
            'domain' => $domain,
            'summary' => [
                'pages' => 0,
                'links' => 0,
                'assets' => 0,
                'broken_links' => 0,
                'broken_assets' => 0,
                'redirected' => 0,
                'chains' => 0,
                'loops' => 0,
                'ok' => true,
            ],
            'pages' => [],
        ];
        if (!is_dir($releasePath)) return $report;

        $files = [];
        $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($releasePath, FilesystemIterator::SKIP_DOTS));
        foreach ($rit as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($releasePath))), '/');
            if (str_starts_with($rel, 'assets/') || str_starts_with($rel, 'blocks/')) continue;
            if (VerificationFiles::engine(basename($rel)) !== '') continue;
            $files[$rel] = $file->getPathname();
        }
        ksort($files);

        foreach ($files as $rel => $path) {
            $html = @file_get_contents($path);
            if (!is_string($html) || !preg_match('/<html[\s>]/i', $html)) continue;
            $report['summary']['pages']++;
            $issues = [];
            $seen = [];
            $refs = self::extractRefs($html);
            foreach ($refs as $ref) {
                $kind = $ref['kind'];
                $raw = $ref['href'];
                $url = self::internalPath($raw, $rel, $host, $domain);
                if ($url === null) continue; // harici / atlanan sema / sayfa ici cubuk
                $key = $kind . '|' . $url;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                if ($kind === 'link') $report['summary']['links']++;
                else $report['summary']['assets']++;

                $res = self::resolve($releasePath, $url, $redirects);
                if ($res['code'] === 'ok') continue;
                $issue = [
                    'code' => $res['code'],
                    'kind' => $kind,
                    'href' => $raw,
                    'target' => $url,
                    'resolved' => $res['resolved'],
                    'reason' => $res['reason'],
                ];
                $issues[] = $issue;
                if ($res['code'] === 'broken' || $res['code'] === 'redirect_target_missing') {
                    if ($kind === 'link') $report['summary']['broken_links']++;
                    else $report['summary']['broken_assets']++;
                } elseif ($res['code'] === 'redirect_loop') {
                    $report['summary']['loops']++;
                } elseif ($res['code'] === 'redirect_chain') {
                    $report['summary']['chains']++;
                    if ($res['redirKind'] === 'link') $report['summary']['redirected']++;
                } else {
                    $report['summary']['redirected']++;
                }
            }
            if ($issues !== []) {
                $report['pages'][] = ['file' => $rel, 'issues' => $issues];
            }
        }
        $s = $report['summary'];
        $report['summary']['ok'] = $s['broken_links'] === 0 && $s['broken_assets'] === 0 && $s['loops'] === 0;
        return $report;
    }

    /**
     * Sayfadaki ic kaynak/baglanti referanslari.
     * @return list<array{kind:string,href:string}>
     */
    private static function extractRefs(string $html): array
    {
        $out = [];
        // a[href] -> kind=link
        if (preg_match_all('/<a\b[^>]*?\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $v = trim((string)(($hit[1] ?? '') !== '' ? $hit[1] : (($hit[2] ?? '') !== '' ? $hit[2] : ($hit[3] ?? ''))));
                if ($v !== '') $out[] = ['kind' => 'link', 'href' => $v];
            }
        }
        // link[href], script[src], img[src] -> kind=asset
        $tags = [
            '/<link\b[^>]*?\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
            '/<script\b[^>]*?\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
            '/<img\b[^>]*?\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
        ];
        foreach ($tags as $re) {
            if (preg_match_all($re, $html, $m, PREG_SET_ORDER)) {
                foreach ($m as $hit) {
                    $v = trim((string)(($hit[1] ?? '') !== '' ? $hit[1] : (($hit[2] ?? '') !== '' ? $hit[2] : ($hit[3] ?? ''))));
                    if ($v !== '') $out[] = ['kind' => 'asset', 'href' => $v];
                }
            }
        }
        return $out;
    }

    /**
     * Ham href'i ic yola cevirir (yol + sorgu atilir). Harici/sema disi/# ise null.
     * @return string|null '/' ile baslayan normalize edilmemis yol (yol; sorgu/cubuk haric)
     */
    private static function internalPath(string $href, string $pageRel, string $host, string $domain): ?string
    {
        $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $href = trim($href);
        if ($href === '' || $href[0] === '#') return null;
        // sema: http(s) disindaki her sey disari (mailto:, tel:, javascript:, data:, sms:, ...)
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $href, $sm)) {
            $scheme = strtolower($sm[1]);
            if ($scheme !== 'http' && $scheme !== 'https') return null;
            $p = parse_url($href);
            if (!is_array($p)) return null;
            $h = self::hostOf('https://' . (string)($p['host'] ?? ''));
            if ($host === '' || $h === '' || $h !== $host) return null; // harici baglanti
            $path = (string)($p['path'] ?? '/');
            return $path === '' ? '/' : $path;
        }
        // protokol-goreli //host/...
        if (str_starts_with($href, '//')) {
            $p = parse_url('https:' . $href);
            if (!is_array($p)) return null;
            $h = self::hostOf('https://' . (string)($p['host'] ?? ''));
            if ($host === '' || $h !== $host) return null;
            $path = (string)($p['path'] ?? '/');
            return $path === '' ? '/' : $path;
        }
        // sorgu/cubuk ayir
        $path = $href;
        $q = strpos($path, '?');
        if ($q !== false) $path = substr($path, 0, $q);
        $f = strpos($path, '#');
        if ($f !== false) $path = substr($path, 0, $f);
        if ($path === '') return null;
        if ($path[0] === '/') return $path;

        // goreli yol: sayfanin klasorune gore coz
        $baseDir = dirname('/' . ltrim($pageRel, '/'));
        $baseDir = $baseDir === '/' ? '' : $baseDir;
        return $baseDir . '/' . $path;
    }

    /**
     * Router davranisini taklit ederek yolu cozer.
     * @param array<string,string> $redirects lowercase 'from' (ham, sonda / korunur) => 'to'
     * @return array{code:string,resolved:string,reason:string,redirKind:string}
     */
    private static function resolve(string $releasePath, string $urlPath, array $redirects): array
    {
        $path = self::normalizeDots((string)preg_replace('#/+#', '/', $urlPath));
        $firstKind = '';
        $hops = 0;
        $start = strtolower($path);
        while (true) {
            $rel = ltrim($path, '/');
            if ($rel === '' || $rel === 'index.html') {
                // Kok ve index.html: index varsa 200 (index.html router'da ozel durum).
                return is_file($releasePath . '/index.html')
                    ? self::finish('ok', '/', $hops, '', $firstKind)
                    : self::finish('broken', '/', $hops, 'index.html missing', $firstKind);
            }
            // 1) kuyruk egik: /x/ -> /x (dosya varsa 301)
            if (str_ends_with($rel, '/')) {
                $trimmed = rtrim($rel, '/');
                if ($trimmed !== '' && is_file($releasePath . '/' . $trimmed . '.html')) {
                    $hops++;
                    if ($firstKind === '') $firstKind = 'slash';
                    $path = '/' . $trimmed;
                    if ($hops > self::MAX_HOPS) return self::finish('redirect_loop', $path, $hops, '301 dongusu (egik)', $firstKind);
                    continue;
                }
            }
            // 2) .html uzanti: dosya varsa 301 -> temiz adres
            if (str_ends_with(strtolower($rel), '.html') && is_file($releasePath . '/' . $rel)) {
                $hops++;
                if ($firstKind === '') $firstKind = 'html';
                $path = '/' . substr($rel, 0, -5);
                if ($hops > self::MAX_HOPS) return self::finish('redirect_loop', $path, $hops, '301 dongusu (.html)', $firstKind);
                continue;
            }
            // 3) .redirects.json kurallari (router gibi kuyruk egigi duyarsiz, buyuk/kucuk harf duyarsiz)
            $lookup = rtrim(strtolower('/' . $rel), '/');
            if (isset($redirects[$lookup])) {
                $dest = trim($redirects[$lookup]);
                if ($dest === '') return self::finish('redirect_target_missing', $lookup, $hops, 'yonlendirme hedefi bos', $firstKind);
                $hops++;
                if ($firstKind === '') $firstKind = 'rule';
                // Harici adrese yonlendirme: dosya kontrolu anlamsiz; dongu olamaz.
                if (preg_match('#^https?://#i', $dest)) {
                    return self::finish('ok', $dest, max(1, $hops), '', $firstKind);
                }
                $destPath = (string)preg_split('/[?#]/', $dest)[0];
                $path = str_starts_with($destPath, '/') ? $destPath : '/' . $destPath;
                if ($hops > self::MAX_HOPS || strtolower($path) === $start) {
                    return self::finish('redirect_loop', $path, $hops, '301 dongusu (kural)', $firstKind);
                }
                continue;
            }
            // 4) uzantisiz temiz URL -> <rel>.html
            if (!str_contains($rel, '.') && preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)?$#', $rel) && is_file($releasePath . '/' . $rel . '.html')) {
                return self::finish('ok', '/' . $rel, $hops, '', $firstKind);
            }
            // 5) fiziksel dosya (asset, xml, pdf, ...)
            if (is_file($releasePath . '/' . $rel)) {
                return self::finish('ok', '/' . $rel, $hops, '', $firstKind);
            }
            // 6) bulunamadi
            $why = $hops > 0 ? 'redirect target not found: /' . $rel : 'target missing: /' . $rel;
            $code = $hops > 0 ? 'redirect_target_missing' : 'broken';
            return self::finish($code, '/' . $rel, $hops, $why, $firstKind);
        }
    }

    /** '/a/b/../c' -> '/a/c' (kok disina tasan '..' yok sayilir). */
    private static function normalizeDots(string $path): string
    {
        if (!str_contains($path, '.')) return $path;
        $trail = str_ends_with($path, '/') && $path !== '/';
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $seg;
        }
        $res = '/' . implode('/', $out);
        if ($trail && $res !== '/') $res .= '/';
        return $res;
    }

    /** @return array{code:string,resolved:string,reason:string,redirKind:string} */
    private static function finish(string $baseCode, string $resolved, int $hops, string $reason, string $firstKind): array
    {
        $code = $baseCode;
        if ($baseCode === 'ok' && $hops >= 2) $code = 'redirect_chain';
        $redirKind = $hops > 0 ? 'link' : '';
        if ($baseCode === 'ok' && $hops === 1) $code = 'redirected';
        if ($baseCode === 'ok' && $hops === 0) $code = 'ok';
        if ($baseCode === 'broken' || $baseCode === 'redirect_target_missing' || $baseCode === 'redirect_loop') {
            $code = $baseCode;
        }
        $why = $reason;
        if ($code === 'redirected') {
            $why = $firstKind === 'html' ? '301: .html -> temiz adres' : ($firstKind === 'slash' ? '301: kuyruk egik -> temiz adres' : '301: yonlendirme kurali');
        } elseif ($code === 'redirect_chain') {
            $why = $hops . ' adimli 301 zinciri -> ' . $resolved;
        }
        return ['code' => $code, 'resolved' => $resolved, 'reason' => $why, 'redirKind' => $redirKind];
    }

    /** @return array<string,string> lowercase 'from' => 'to' */
    private static function loadRedirects(string $releasePath): array
    {
        $map = [];
        $file = $releasePath . '/.redirects.json';
        if (!is_file($file)) return $map;
        $dec = json_decode((string)@file_get_contents($file), true);
        if (!is_array($dec)) return $map;
        foreach ($dec as $rule) {
            if (!is_array($rule)) continue;
            $from = rtrim(strtolower(trim((string)($rule['from'] ?? ''))), '/');
            $to = trim((string)($rule['to'] ?? ''));
            if ($from === '' || $from === '/' || !str_starts_with($from, '/')) continue;
            $map[$from] = $to;
        }
        return $map;
    }

    private static function hostOf(string $domain): string
    {
        $domain = trim($domain);
        if ($domain === '') return '';
        if (!preg_match('#^https?://#i', $domain)) $domain = 'https://' . ltrim($domain, '/');
        $host = strtolower((string)(parse_url($domain, PHP_URL_HOST) ?? ''));
        if (str_starts_with($host, 'www.')) $host = substr($host, 4);
        return $host;
    }

    /** Raporu storage/seo/links-latest.json'e yazar. */
    public static function saveReport(array $report, string $storageDir): string
    {
        $dir = rtrim($storageDir, '/') . '/seo';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $path = $dir . '/links-latest.json';
        @file_put_contents($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $path;
    }

    /** @return array<string,mixed>|null */
    public static function loadReport(string $storageDir): ?array
    {
        $path = rtrim($storageDir, '/') . '/seo/links-latest.json';
        if (!is_file($path)) return null;
        $dec = json_decode((string)@file_get_contents($path), true);
        return is_array($dec) ? $dec : null;
    }
}
