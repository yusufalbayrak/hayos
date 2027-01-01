<?php
// Canonical public/site çıktısını sayfa bazında denetler.
declare(strict_types=1);

error_reporting(0);

require __DIR__ . '/bootstrap.php';
requireAuth();

use MiniCms\Security\RateLimit;

// Pahalı tarama: tüm site HTML'leri baştan okunur. Kotasız ard arda
// çağrı CPU/IO şişirir; panel kullanımı için 10/dk yeterli.
RateLimit::check($pdo, 'seo_scan', 10, 60);

try {
    $siteRoot = realpath((string)$config['paths']['public'] . '/site');
    if ($siteRoot === false || !is_dir($siteRoot)) {
        out(['ok' => true, 'rows' => [], 'pages' => [], 'scanned' => 0, 'at' => date('H:i:s'), 'site_not_published' => 1]);
        exit;
    }

    $stmt = $pdo->prepare("SELECT v FROM settings WHERE k='domain' LIMIT 1");
    $stmt->execute();
    $domain = trim((string)$stmt->fetchColumn());
    if ($domain !== '' && !preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;
    $siteHost = (string)parse_url($domain, PHP_URL_HOST);

    $pages = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($siteRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($siteRoot) + 1));
        $pages[$relative] = $relative === 'index.html' ? 'Ana sayfa' : ($relative === 'notlar.html' ? 'Yazılar' : $relative);
    }
    ksort($pages);

    $checks = [];
    $h1Bad = $titleBad = $canonBad = $viewBad = $indexBad = $descBad = [];
    $linkBad = $canonMismatch = $jsonldBad = [];
    foreach ($pages as $relative => $label) {
        $html = file_get_contents($siteRoot . '/' . $relative);
        if ($html === false) continue;
        // Tema partial'lari da html dosyasi olarak yayinlanir (notlar, hero,
        // footer vs.); bunlar sayfa degil, kontrolleri gurultu uretir.
        // Yalniz tam belge (<html>) sayan tarama gercek sayfalari denetler.
        if (!preg_match('/<html[\s>]/i', $html)) { unset($pages[$relative]); continue; }
        $h1 = preg_match_all('/<h1[\s>]/i', $html);
        // Belge basligi yalniz <head> icinde sayilir; govdedeki SVG erisilebilirlik
        // basliklari (<title>) sayacta gurultu uretir. Head yoksa (kirik tema)
        // SVG bloklari atilip tum belgeye dusulur.
        $titleInput = preg_match('#<head[^>]*>(.*?)</head>#is', $html, $headM) ? $headM[1] : (string)preg_replace('#<svg[^>]*>.*?</svg>#is', '', $html);
        $titleOk = (bool)preg_match('#<title[^>]*>(.*?)</title>#is', $titleInput, $titleMatch);
        $titleCount = preg_match_all('/<title[\s>]/i', $titleInput);
        $titleText = $titleOk ? trim((string)strip_tags((string)$titleMatch[1])) : '';
        $hasCanon = (bool)preg_match('/<link\b[^>]*\brel=["\'][^"\']*canonical[^"\']*["\'][^>]*>/i', $html);
        $hasView = (bool)preg_match('/<meta\b[^>]*\bname=["\']viewport["\'][^>]*>/i', $html);
        $hasNoindex = (bool)preg_match('/<meta\b[^>]*\bcontent=["\'][^"\']*noindex[^"\']*["\'][^>]*>/i', $html);
        $hasDesc = (bool)preg_match('/<meta\b[^>]*\bname=["\']description["\'][^>]*>/i', $html);
        $is404 = $relative === '404.html';
        $checks[] = ['page' => $label, 'file' => $relative, 'h1' => $h1, 'title' => (int)($titleOk && $titleCount === 1 && $titleText !== ''), 'canon' => (int)$hasCanon, 'view' => (int)$hasView, 'noindex' => (int)$hasNoindex, 'desc' => (int)$hasDesc, 'exists' => 1];
        if ($h1 !== 1) $h1Bad[] = $label;
        if (!$titleOk || $titleCount !== 1 || $titleText === '') $titleBad[] = $label;
        if (!$hasCanon) $canonBad[] = $label;
        if (!$hasView) $viewBad[] = $label;
        if ($is404 ? !$hasNoindex : $hasNoindex) $indexBad[] = $label;
        if (!$hasDesc) $descBad[] = $label;

        if (preg_match_all('/href\s*=\s*["\']([^"\']+)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $href) {
                $href = trim((string)$href);
                if ($href === '' || str_starts_with($href, '#') || preg_match('#^(data:|mailto:|tel:)#i', $href)) continue;
                $urlPath = $href;
                if (preg_match('#^https?://#i', $href)) {
                    $host = (string)parse_url($href, PHP_URL_HOST);
                    if ($host === '' || $siteHost === '' || strcasecmp($host, $siteHost) !== 0) continue;
                    $urlPath = (string)parse_url($href, PHP_URL_PATH);
                }
                $clean = ltrim((string)preg_replace('/[#?].*$/', '', $urlPath), '/');
                if ($clean === '') $clean = 'index.html';
                $target = realpath($siteRoot . '/' . $clean);
                if ($target === false || !str_starts_with($target, $siteRoot . DIRECTORY_SEPARATOR) || !is_file($target)) {
                    $linkBad[] = $label . ' -> ' . $clean;
                    if (count($linkBad) >= 8) break;
                }
            }
        }
        if (preg_match('/<link\b[^>]*\brel=["\'][^"\']*canonical[^"\']*["\'][^>]*\bhref=["\']([^"\']+)["\']/i', $html, $canonical)
            || preg_match('/<link\b[^>]*\bhref=["\']([^"\']+)["\'][^>]*\brel=["\'][^"\']*canonical[^"\']*["\']/i', $html, $canonical)) {
            $canonUrl = trim((string)$canonical[1]);
            if ($canonUrl !== '' && $siteHost !== '' && strcasecmp((string)parse_url($canonUrl, PHP_URL_HOST), $siteHost) !== 0) $canonMismatch[] = $label;
        }
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $blocks)) {
            foreach ($blocks[1] as $raw) {
                json_decode(trim((string)$raw), true);
                if (json_last_error() !== JSON_ERROR_NONE) { $jsonldBad[] = $label; break; }
            }
        }
    }

    $robots = is_file($siteRoot . '/robots.txt') ? (string)file_get_contents($siteRoot . '/robots.txt') : '';
    $sitemap = is_file($siteRoot . '/sitemap.xml') ? (string)file_get_contents($siteRoot . '/sitemap.xml') : '';
    $urlCount = preg_match_all('/<loc>([^<]+)<\/loc>/', $sitemap, $locations);
    $listed = [];
    foreach ($locations[1] ?? [] as $url) $listed[] = ltrim((string)parse_url(trim((string)$url), PHP_URL_PATH), '/');
    $sitemapMissing = [];
    foreach (array_keys($pages) as $page) if ($page !== '404.html' && !in_array($page, $listed, true)) $sitemapMissing[] = $page;

    $short = static fn(array $items): string => mb_substr(implode(', ', array_slice($items, 0, 3)), 0, 110);
    $rows = [
        ['robots.txt yayında', $robots !== '' ? 'dosya mevcut' : 'bulunamadı', (int)($robots !== '')],
        ['robots sitemap satırı', stripos($robots, 'sitemap:') !== false ? 'adres tanımlı' : 'sitemap satırı yok', (int)(stripos($robots, 'sitemap:') !== false)],
        ['sitemap.xml', $urlCount > 0 && str_contains($sitemap, '<lastmod>') ? $urlCount . ' adres listeli' : 'okunamadı veya lastmod yok', (int)($urlCount > 0 && str_contains($sitemap, '<lastmod>'))],
        ['Sayfa başına tek H1', $h1Bad ? 'sorunlu: ' . $short($h1Bad) : count($pages) . ' sayfa temiz', (int)!$h1Bad],
        ['Sayfa başına title', $titleBad ? 'eksik veya boş: ' . $short($titleBad) : 'tüm sayfalarda tek ve dolu', (int)!$titleBad],
        ['Canonical etiketi', $canonBad ? 'eksik: ' . $short($canonBad) : 'tüm sayfalarda mevcut', (int)!$canonBad],
        ['Meta description', $descBad ? 'eksik: ' . $short($descBad) : 'tüm sayfalarda mevcut', (int)!$descBad],
        ['noindex kontrolü', $indexBad ? 'hatalı: ' . $short($indexBad) : '404 hariç indekslenebilir', (int)!$indexBad],
        ['Mobil viewport', $viewBad ? 'eksik: ' . $short($viewBad) : 'tüm sayfalarda mevcut', (int)!$viewBad],
        ['Kırık iç link', $linkBad ? 'kırık: ' . $short($linkBad) : 'kırık link yok', (int)!$linkBad],
        ['Canonical alan adı', $canonMismatch ? 'uyumsuz: ' . $short($canonMismatch) : 'tümü eşleşiyor', (int)!$canonMismatch],
        ['Sitemap URL eşleşmesi', $sitemapMissing ? 'eksik: ' . $short($sitemapMissing) : 'tüm sayfalar listeli', (int)!$sitemapMissing],
        ['JSON-LD geçerliliği', $jsonldBad ? 'bozuk: ' . $short($jsonldBad) : 'tümü geçerli', (int)!$jsonldBad],
    ];

    out(['ok' => true, 'rows' => $rows, 'pages' => $checks, 'scanned' => count($pages), 'at' => date('H:i:s')]);
} catch (Throwable $e) {
    out(['ok' => false, 'error' => 'scan_failed', 'message' => 'Tarama sırasında hata oluştu.']);
}
