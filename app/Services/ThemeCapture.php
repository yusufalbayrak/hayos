<?php
declare(strict_types=1);

namespace MiniCms\Services;

use MiniCms\Services\ThemeAdapters\ThemeAdapter;
use MiniCms\Services\ThemeAdapters\ThemeAdapterRegistry;

/**
 * Canli bir sitenin gorunumunu HayOS Mustache temasina donusturur.
 * Eklenti/PHP kodu tasimaz; yalnizca HTML/CSS/font/gorsel ve header/footer alir.
 */
final class ThemeCapture
{
    private const MAX_ASSET_BYTES = 8 * 1024 * 1024;
    private const MAX_CSS_BYTES = 20 * 1024 * 1024;
    private const MAX_PAGES = 30;

    /** @var callable(string):?string */
    private $fetcher;
    /** @var array<string,string> */
    private array $assetMap = [];
    private int $downloadedBytes = 0;
    private array $warnings = [];
    private string $themeDir = '';
    private string $themeFamily = 'generic';
    private ?ThemeAdapter $adapter = null;
    private string $mainClassHome = '';
    private string $mainClassPage = '';
    private string $mainClassPost = '';
    private array $contentSlugs = [];
    private bool $allowLocalSource = false;

    public function __construct(?callable $fetcher = null)
    {
        $this->fetcher = $fetcher ?? fn(string $url): ?string => $this->httpGet($url);
    }

    /**
     * @param list<string> $extraPaths ornek: ['about','contact']
     * @return array<string,mixed>
     */
    public function capture(string $sourceUrl, string $slug, string $themesDir, array $extraPaths = [], array $options = []): array
    {
        $sourceUrl = rtrim($sourceUrl, '/') . '/';
        $this->allowLocalSource = !empty($options['allow_local_source']);
        $this->assetMap = [];
        $this->downloadedBytes = 0;
        $this->warnings = [];
        $parts = parse_url($sourceUrl);
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            throw new \RuntimeException('Gecersiz kaynak URL');
        }
        $baseHost = strtolower((string)($parts['host'] ?? ''));
        $homeHtml = ($this->fetcher)($sourceUrl);
        if (!is_string($homeHtml) || $homeHtml === '') throw new \RuntimeException('Kaynak sayfa alinamadi');

        $slug = preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim($slug))) ?: 'captured';
        $slug = trim($slug, '-') ?: 'captured';
        $version = '1.0.0';
        $themeDir = rtrim($themesDir, '/') . '/' . $slug . '_' . $version;
        $this->themeDir = $themeDir;
        $this->ensureDir($themeDir . '/assets/css');
        $this->ensureDir($themeDir . '/assets/captured');
        $this->ensureDir($themeDir . '/blocks');

        $dom = $this->domain($homeHtml);
        $title = trim((string)($dom->getElementsByTagName('title')->item(0)?->textContent ?? ''));
        $bodyClass = '';
        $bodyNode = $dom->getElementsByTagName('body')->item(0);
        if ($bodyNode instanceof \DOMElement) $bodyClass = trim($bodyNode->getAttribute('class'));
        $fontLinks = [];
        $fontPages = [];
        $pageStylesheets = [];
        $cssParts = [];
        $stylesheets = [];
        $inlineStyles = [];
        $pageUrls = [$sourceUrl => true];
        $snapshotUrls = [$sourceUrl => true];
        $cleanExtras = [];
        $this->contentSlugs = [];
        foreach ($extraPaths as $ep) {
            $ep = trim((string)$ep);
            if ($ep === '') continue;
            $lastSeg = trim((string)basename('/' . ltrim($ep, '/')), '/');
            if ($lastSeg !== '') $this->contentSlugs[$lastSeg] = true;
            $cleanExtras[] = rtrim($this->resolveUrl($sourceUrl, '/' . ltrim($ep, '/')), '/') . '/';
        }
        $styleExtras = [];
        // Sayfa bazli CSS her sayfa icin gerekli; kapsamayi kisitlama.
        foreach ($cleanExtras as $abs) $styleExtras[$abs] = true;
        foreach ($cleanExtras as $abs) {
            $snapshotUrls[$abs] = true;
            if (isset($styleExtras[$abs])) $pageUrls[$abs] = true;
        }
        // Ayni alan adindaki ic sayfalari kesfet (menu ve benzeri baglantilar).
        foreach ($dom->getElementsByTagName('a') as $a) {
            if (!($a instanceof \DOMElement)) continue;
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) continue;
            $abs = $this->resolveUrl($sourceUrl, $href);
            $hp = parse_url($abs);
            if (!is_array($hp) || strtolower((string)($hp['host'] ?? '')) !== $baseHost) continue;
            $path = (string)($hp['path'] ?? '/');
            if (preg_match('#/(wp-admin|wp-json|wp-content|wp-includes|feed)(/|$)#i', $path)) continue;
            if (preg_match('/\.(jpg|jpeg|png|webp|gif|svg|pdf|zip|css|js|xml)$/i', $path)) continue;
            if (count($pageUrls) >= 12) break;
            $pageUrls[$abs] = true;
        }
        $pagesHtml = [$sourceUrl => $homeHtml];
        foreach (array_keys($pageUrls) as $purl) {
            if ($purl === $sourceUrl) continue;
            $ph = ($this->fetcher)($purl);
            if ((!is_string($ph) || $ph === '') && !str_ends_with($purl, '/')) $ph = ($this->fetcher)($purl . '/');
            if ((!is_string($ph) || $ph === '') && str_ends_with($purl, '/')) $ph = ($this->fetcher)(rtrim($purl, '/'));
            if (is_string($ph) && $ph !== '') $pagesHtml[$purl] = $ph;
        }
        foreach ($pagesHtml as $purl => $phtml) {
            $pdom = $purl === $sourceUrl ? $dom : $this->domain($phtml);
            $hasGoogleFont = false;
            $pageSheets = [];
            foreach ($pdom->getElementsByTagName('link') as $link) {
                if (!($link instanceof \DOMElement)) continue;
                if (strtolower($link->getAttribute('rel')) !== 'stylesheet') continue;
                $href = trim($link->getAttribute('href'));
                if ($href === '') continue;
                $abs = $this->resolveUrl($purl, $href);
                if (str_contains((string)parse_url($abs, PHP_URL_HOST), 'fonts.googleapis.com')) {
                    $fontLinks[$abs] = true;
                    $hasGoogleFont = true;
                    continue;
                }
                $stylesheets[$abs] = true;
                $pageSheets[$abs] = true;
            }
            foreach ($pdom->getElementsByTagName('style') as $style) {
                $css = trim((string)$style->textContent);
                if ($css !== '') $inlineStyles[] = [$css, $purl];
            }
            $fontPages[$purl] = $hasGoogleFont;
            $pageStylesheets[$purl] = $pageSheets;
        }
        // Sayfa bazli varlik modeli: global site.css yalniz ana sayfanin stylesheet'lerini
        // toplar. Ic sayfaya ozel CSS snapshot satirindaki stylesheets listesinden
        // assets/css/pages/sheet-<hash>.css olarak o sayfaya ozel kalir.
        $globalStylesheets = $pageStylesheets[$sourceUrl] ?? $stylesheets;
        foreach (array_keys($globalStylesheets) as $cssUrl) {
            $css = ($this->fetcher)($cssUrl);
            if (!is_string($css) || $css === '') { $this->warnings[] = 'CSS alinamadi: ' . $cssUrl; continue; }
            if (strlen($css) > self::MAX_CSS_BYTES) { $this->warnings[] = 'CSS cok buyuk: ' . $cssUrl; continue; }
            $cssParts[] = '/* ' . $cssUrl . " */\n" . $this->rewriteCss($css, $cssUrl);
        }
        foreach ($inlineStyles as [$css, $base]) {
            // Ic sayfalarin inline CSS'i yalniz o sayfada gecerli olabilir; global site.css'e
            // koymak baska sayfalara sizar (ornek: albibak .cta-button margin). Sayfa ozeli
            // stiller snapshot styles -> assets/css/pages/inline-<slug>.css uzerinden gelir.
            if ($base !== $sourceUrl) continue;
            $cssParts[] = "/* inline */\n" . $this->rewriteCss($this->balanceCssBraces($css), $base);
        }
        if ($cssParts === []) throw new \RuntimeException('Kaynak sayfada CSS bulunamadi');
        $stylesheets = array_keys($globalStylesheets);
        file_put_contents($themeDir . '/assets/css/site.css', implode("\n", $cssParts));

        $header = $this->extractRegion($dom, 'header', $sourceUrl, $baseHost);
        $footer = $this->extractRegion($dom, 'footer', $sourceUrl, $baseHost);
        $widgets = $this->extractFixedWidgets($dom, $sourceUrl, $baseHost);
        if ($widgets !== '') $footer .= "\n" . $widgets;
        if ($header === '') { $this->warnings[] = 'Header bulunamadi'; $header = '<header class="captured-header"><a href="/">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</a></header>'; }
        if ($footer === '') { $this->warnings[] = 'Footer bulunamadi'; $footer = '<footer class="captured-footer"></footer>'; }
        file_put_contents($themeDir . '/blocks/header.html', $header);
        file_put_contents($themeDir . '/blocks/footer.html', $footer);

        $this->adapter = ThemeAdapterRegistry::detect($homeHtml);
        $this->themeFamily = $this->adapter->family();
        $astra = $this->adapter->isAstra();
        $fixCss = $this->fixCss($astra);
        $this->ensureDir($themeDir . '/assets/js');
        file_put_contents($themeDir . '/assets/js/capture.js', $this->captureScript([], []));
        file_put_contents($themeDir . '/assets/js/slider.js', $this->sliderScript());
        file_put_contents($themeDir . '/assets/css/capture-fix.css', $fixCss);

        $headLinks = '';
        $fontCssParts = [];
        foreach (array_keys($fontLinks) as $fl) {
            $fontCss = ($this->fetcher)((string)$fl);
            if (is_string($fontCss) && $fontCss !== '') {
                $fontCssParts[] = $this->rewriteCss($fontCss, (string)$fl, true);
            } else {
                $headLinks .= '<link href="' . htmlspecialchars((string)$fl, ENT_QUOTES, 'UTF-8') . '" rel="stylesheet">' . "\n";
            }
        }
        if ($fontCssParts !== []) {
            file_put_contents($themeDir . '/assets/css/fonts.css', implode("\n", $fontCssParts));
            $headLinks .= '<link rel="stylesheet" href="assets/css/fonts.css">' . "\n";
        }
        // Google Fonts canli sitede bazi sayfalarda hic yuklenmiyor olabilir (ornek: The7 ic sayfalar).
        // Fontu sadece kaynak sayfada gercekten stylesheet baglantisi olan sayfalara ver.
        $homeHasFont = !empty($fontPages[$sourceUrl]);
        $innerHasFont = false;
        foreach ($fontPages as $fu => $fh) {
            if ($fu !== $sourceUrl && $fh) { $innerHasFont = true; break; }
        }
        $headLinksHome = $homeHasFont ? $headLinks : '';
        $headLinksInner = $innerHasFont ? $headLinks : '';
        if ($homeHasFont && $innerHasFont) {
            $headLinksPage = $headLinks;
        } elseif ($homeHasFont) {
            $headLinksPage = '{{#page.is_home}}' . $headLinks . '{{/page.is_home}}' . "\n";
        } elseif ($innerHasFont) {
            $headLinksPage = '{{^page.is_home}}' . $headLinks . '{{/page.is_home}}' . "\n";
        } else {
            $headLinksPage = '';
        }
        $mainClasses = ['home' => $this->mainClassHome, 'post' => $this->mainClassPost, 'page' => $this->mainClassPage];
        $tplHome = $this->adapter->pageTemplate($bodyClass, $headLinksHome, '', $mainClasses);
        $tplPage = $this->adapter->pageTemplate($bodyClass, $headLinksPage, '', $mainClasses);
        $postClass = $this->adapter->postBodyClass($bodyClass);
        $tplPost = $this->adapter->postTemplate($postClass, $headLinksInner, '', $mainClasses);
        file_put_contents($themeDir . '/page.html', $tplPage);
        file_put_contents($themeDir . '/index.html', $tplHome);
        file_put_contents($themeDir . '/post.html', $tplPost);
        $postsBodyClass = trim((string)preg_replace('/\b(home|one-page-row|transparent|floating-navigation[^\s]*|slideshow-on)\b/i', '', $bodyClass));
        $postsBodyClass = trim($postsBodyClass . ' blog');
        file_put_contents($themeDir . '/posts.html', $this->adapter->postsTemplate($postsBodyClass, $headLinksInner));
        file_put_contents($themeDir . '/404.html', $this->adapter->notFoundTemplate($bodyClass, $headLinksInner));

        $name = $title !== '' ? preg_replace('/\s+[|\-–]\s+.*$/', '', $title) : $slug;
        $manifest = [
            'schema_version' => 1,
            'name' => $name,
            'slug' => $slug,
            'version' => $version,
            'author' => (string)parse_url($sourceUrl, PHP_URL_HOST),
            'description' => 'Kaynak siteden otomatik yakalanmis HayOS temasi.',
            'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'page' => 'page.html', 'not_found' => '404.html'],
            'assets' => array_values(array_filter(['assets/css/site.css', 'assets/css/capture-fix.css', 'assets/js/capture.js', 'assets/js/hayos-fix.js', is_file($themeDir . '/assets/css/fonts.css') ? 'assets/css/fonts.css' : null])),
            'scripts_enabled' => true,
            'blocks' => ['header' => 'blocks/header.html', 'footer' => 'blocks/footer.html'],
            'supports' => ['home', 'pages', 'posts', 'categories'],
        ];
        file_put_contents($themeDir . '/theme.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Rendered content snapshot (WPBakery/Elementor/WoodMart vb.)
        $contentDir = null; $contentCount = 0; $snapHomeClass = ''; $snapPageClass = ''; $snapPostClass = ''; $snapHomeMain = ''; $snapPageMain = ''; $snapPostMain = ''; $snapCssParts = []; $snapCssSeen = []; $snapSheetUrls = []; $bodyClassMap = []; $pageAssetsMap = []; $sheetCssCache = []; $sheetLocal = [];
        if (($options['rendered_content'] ?? true) && $this->hasCommand('node') && is_file(dirname(__DIR__, 2) . '/scripts/theme-render-content.mjs')) {
            $pagesList = [];
            foreach (array_keys($snapshotUrls) as $purl) {
                $pp = (string)(parse_url($purl, PHP_URL_PATH) ?: '/');
                $sl = trim($pp, '/');
                $sl = $sl === '' ? 'home' : $sl;
                $pagesList[] = ['slug' => $sl, 'url' => $purl];
            }
            if ($pagesList !== []) {
                $tmpIn = sys_get_temp_dir() . '/hayos-capture-pages-' . bin2hex(random_bytes(4)) . '.json';
                $tmpOut = sys_get_temp_dir() . '/hayos-capture-content-' . bin2hex(random_bytes(4)) . '.json';
                file_put_contents($tmpIn, json_encode($pagesList, JSON_UNESCAPED_SLASHES));
                $cmd = escapeshellarg((string)(getenv('HAYOS_NODE_BIN') ?: 'node')) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/scripts/theme-render-content.mjs')
                    . ' --pages-json=' . escapeshellarg($tmpIn) . ' --out=' . escapeshellarg($tmpOut);
                $run = $this->runCommand($cmd, 900);
                if ($run['code'] === 0 && is_file($tmpOut)) {
                    $snap = json_decode((string)file_get_contents($tmpOut), true);
                    if (is_array($snap)) {
                        $cDir = $themeDir . '/captured-content';
                        $this->ensureDir($cDir);
                        foreach ($snap as $sl => $row) {
                            if (!is_array($row) || empty($row['ok'])) continue;
                            $mapKey = (string)$sl;
                            $slash = strrpos($mapKey, '/');
                            if ($slash !== false) $mapKey = substr($mapKey, $slash + 1);
                            if ($mapKey === '') $mapKey = 'home';
                            $bc = trim((string)($row['body_class'] ?? ''));
                            if ($bc !== '') $bodyClassMap[$mapKey] = $bc;
                            if (!$astra && $bc !== '') {
                                $mc = trim((string)($row['main_class'] ?? ''));
                                if (str_contains($bc, 'error404')) { /* 404 sayfalarini sablon sinifi yapma */ }
                                elseif ((string)$sl === 'home') { $snapHomeClass = $bc; if ($mc !== '') $snapHomeMain = $mc; }
                                elseif (str_contains($bc, 'single-post') || str_contains($bc, 'post-template')) { if ($snapPostClass === '') { $snapPostClass = $bc; if ($mc !== '') $snapPostMain = $mc; } }
                                elseif (!str_contains($bc, 'home') && !str_contains($bc, 'single-portfolio') && !str_contains($bc, 'dt_portfolio') && ($snapPageClass === '' || str_contains($bc, 'page-template-default') || (str_contains($mc, 'width-100') && !str_contains($snapPageMain, 'width-100')))) { $snapPageClass = $bc; if ($mc !== '') $snapPageMain = $mc; }
                            }
                            $raw = $this->adapter->snapshotHtmlFromRow($row);
                            if ($raw === '') continue;
                            $clean = $this->snapshotHtml($raw, (string)$row['url'], $baseHost);
                            if ($clean === '') continue;
                            file_put_contents($cDir . '/' . preg_replace('/[^a-z0-9_-]/i', '-', (string)$sl) . '.html', $clean);
                            $contentCount++;
                            $rowSheets = [];
                            foreach ((array)($row['stylesheets'] ?? []) as $shUrl) {
                                $shUrl = trim((string)$shUrl);
                                if ($shUrl === '' || !preg_match('#^https?://#i', $shUrl)) continue;
                                // Global site.css'e giren ana sayfa stylesheet'lerini sayfaya tekrar ekleme.
                                if (isset($globalStylesheets[$shUrl])) continue;
                                if (!array_key_exists($shUrl, $sheetCssCache)) {
                                    $scss = ($this->fetcher)($shUrl);
                                    if (!is_string($scss) || trim($scss) === '' || strlen($scss) > 8 * 1024 * 1024) $sheetCssCache[$shUrl] = null;
                                    else $sheetCssCache[$shUrl] = $this->rewriteCss($scss, $shUrl);
                                }
                                if ($sheetCssCache[$shUrl] === null) continue;
                                if (!isset($sheetLocal[$shUrl])) {
                                    $fn = 'sheet-' . md5($shUrl) . '.css';
                                    $this->ensureDir($themeDir . '/assets/css/pages');
                                    file_put_contents($themeDir . '/assets/css/pages/' . $fn, $sheetCssCache[$shUrl]);
                                    $sheetLocal[$shUrl] = '/assets/css/pages/' . $fn;
                                }
                                $rowSheets[] = $sheetLocal[$shUrl];
                            }
                            $inlineParts = [];
                            foreach ((array)($row['styles'] ?? []) as $pageCss) {
                                $pcss = trim((string)$pageCss);
                                if ($pcss !== '') $inlineParts[] = $this->rewriteCss($this->balanceCssBraces($pcss), (string)$row['url']);
                            }
                            if ($inlineParts !== []) {
                                $fn = 'inline-' . preg_replace('/[^a-z0-9_-]/i', '-', (string)$sl) . '.css';
                                $this->ensureDir($themeDir . '/assets/css/pages');
                                file_put_contents($themeDir . '/assets/css/pages/' . $fn, implode("\n", $inlineParts));
                                $rowSheets[] = '/assets/css/pages/' . $fn;
                            }
                            if ($rowSheets !== []) $pageAssetsMap[$mapKey] = array_values(array_unique($rowSheets));
                        }
                        if ($contentCount > 0) $contentDir = $cDir;
                    }
                }
                @unlink($tmpIn); @unlink($tmpOut);
            }
        }

        $this->ensureDir($themeDir . '/assets/css');
        file_put_contents($themeDir . '/assets/css/snapshot.css', '');
        file_put_contents($themeDir . '/assets/js/capture.js', $this->captureScript($bodyClassMap, $pageAssetsMap));
            file_put_contents($themeDir . '/assets/js/hayos-fix.js', $this->runtimeFixScript());
        if (!$astra && ($snapHomeClass !== '' || $snapPageClass !== '' || $snapPostClass !== '' || $snapHomeMain !== '' || $snapPageMain !== '' || $snapPostMain !== '')) {
            $hc = $snapHomeClass !== '' ? $snapHomeClass : $bodyClass;
            $pc = $snapPageClass !== '' ? $snapPageClass : $bodyClass;
            $qc = $snapPostClass !== '' ? $snapPostClass : ($snapPageClass !== '' ? $snapPageClass : $bodyClass);
            $this->mainClassHome = $snapHomeMain;
            $this->mainClassPage = $snapPageMain;
            $this->mainClassPost = $snapPostMain;
            // index.html ana sayfa (static_page_home), page.html ic sayfalar icin ayri body class kullanir.
            file_put_contents($themeDir . '/index.html', $this->adapter->pageTemplate($hc, $headLinksHome, $snapHomeMain, $mainClasses));
            file_put_contents($themeDir . '/page.html', $this->adapter->pageTemplate($pc, $headLinksPage, $snapPageMain, $mainClasses));
            file_put_contents($themeDir . '/post.html', $this->adapter->postTemplate($qc, $headLinksInner, $snapPostMain, $mainClasses));
        }

        return [
            'ok' => true,
            'content_dir' => $contentDir,
            'content_pages' => $contentCount,
            'slug' => $slug,
            'version' => $version,
            'theme_dir' => $themeDir,
            'name' => $name,
            'astra_adapter' => $astra,
            'stylesheets' => count($stylesheets),
            'pages_fetched' => count($pagesHtml),
            'assets' => count($this->assetMap),
            'asset_bytes' => $this->downloadedBytes,
            'css_bytes' => (int)filesize($themeDir . '/assets/css/site.css'),
            'warnings' => array_values(array_unique($this->warnings)),
        ];
    }

    private function runtimeFixScript(): string
    {
        return <<<'JS'
(function () {
  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  function fitHero() {
    var box = document.querySelector('#main-slideshow');
    if (!box) return;
    var wrap = box.querySelector('rs-module-wrap');
    if (!wrap) return;
    var baseW = parseFloat(wrap.style.width) || 1440;
    var baseH = parseFloat(wrap.style.height) || 900;
    function apply() {
      var w = box.clientWidth || window.innerWidth || baseW;
      var s = w / baseW;
      wrap.style.transformOrigin = 'top left';
      wrap.style.left = '0px';
      wrap.style.top = '0px';
      wrap.style.transform = 'scale(' + s + ')';
      box.style.width = '100%';
      box.style.overflow = 'hidden';
      box.style.height = Math.round(baseH * s) + 'px';
    }
    apply();
    window.addEventListener('resize', apply);
    window.addEventListener('orientationchange', apply);
  }

  function initStickyHeader() {
    if (window.matchMedia && window.matchMedia('(max-width: 1024px)').matches) return;
    var header = document.querySelector('.masthead');
    if (!header) return;
    var isHome = document.body.classList.contains('home') || !!document.querySelector('#main-slideshow');
    if (!isHome) {
      document.body.classList.add('hayos-header-sticky');
      return;
    }
    function onScroll() {
      if (window.scrollY > 320) document.body.classList.add('hayos-header-stuck');
      else document.body.classList.remove('hayos-header-stuck');
    }
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  function initCarousels() {
    document.querySelectorAll('.owl-carousel').forEach(function (car) {
      if (car.getAttribute('data-hayos-car') === '1') return;
      car.setAttribute('data-hayos-car', '1');
      var host = document.createElement('div');
      host.className = 'hayos-carousel';
      car.parentNode.insertBefore(host, car);
      host.appendChild(car);

      var prev = document.createElement('button');
      var next = document.createElement('button');
      prev.type = 'button'; next.type = 'button';
      prev.className = 'hayos-car-prev';
      next.className = 'hayos-car-next';
      prev.setAttribute('aria-label', 'Önceki');
      next.setAttribute('aria-label', 'Sonraki');
      prev.innerHTML = '&#8249;';
      next.innerHTML = '&#8250;';
      var dots = document.createElement('div');
      dots.className = 'hayos-car-dots';
      host.appendChild(prev);
      host.appendChild(next);
      host.appendChild(dots);

      function getItems() {
        var list = car.querySelectorAll('.dt-owl-item:not(.cloned), .owl-item:not(.cloned)');
        if (list.length) return Array.prototype.slice.call(list);
        return Array.prototype.slice.call(car.children).filter(function (el) {
          return el.tagName === 'DIV' && !el.classList.contains('owl-nav') && !el.classList.contains('owl-dots') && !el.classList.contains('owl-stage-outer') && !el.classList.contains('owl-stage');
        });
      }
      var list = getItems();
      if (!list.length) { host.classList.add('is-empty'); return; }

      list.forEach(function (it, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'hayos-car-dot';
        b.setAttribute('aria-label', (i + 1) + '. öğe');
        b.addEventListener('click', function () { goTo(i); restart(); });
        dots.appendChild(b);
      });
      var dotEls = Array.prototype.slice.call(dots.children);

      function maxScroll() { return Math.max(0, car.scrollWidth - car.clientWidth); }
      function posOf(i) {
        var it = list[Math.max(0, Math.min(list.length - 1, i))];
        var r = it.getBoundingClientRect();
        var left = r.left - car.getBoundingClientRect().left + car.scrollLeft;
        return Math.max(0, Math.min(maxScroll(), left - 4));
      }
      function current() {
        var sl = car.scrollLeft, best = 0, bd = 1e9;
        list.forEach(function (it, i) {
          var d = Math.abs(posOf(i) - sl);
          if (d < bd) { bd = d; best = i; }
        });
        return best;
      }
      function goTo(i) {
        car.scrollTo({ left: posOf(i), behavior: 'smooth' });
      }
      function sync() {
        var idx = current();
        dotEls.forEach(function (d, i) { d.classList.toggle('active', i === idx); });
        var off = maxScroll() <= 2;
        prev.disabled = off;
        next.disabled = off;
        host.classList.toggle('is-static', off);
      }
      function nextSlide() {
        var m = maxScroll();
        if (car.scrollLeft >= m - 4) goTo(0);
        else goTo(Math.min(list.length - 1, current() + 1));
      }
      function prevSlide() {
        if (car.scrollLeft <= 4) goTo(list.length - 1);
        else goTo(Math.max(0, current() - 1));
      }
      prev.addEventListener('click', function () { prevSlide(); restart(); });
      next.addEventListener('click', function () { nextSlide(); restart(); });
      car.addEventListener('scroll', function () { window.requestAnimationFrame(sync); }, { passive: true });

      var timer = null;
      function tick() { if (maxScroll() > 4 && !document.hidden) nextSlide(); }
      function restart() {
        if (timer) clearInterval(timer);
        timer = setInterval(tick, 5200);
      }
      car.addEventListener('mouseenter', function () { if (timer) { clearInterval(timer); timer = null; } });
      car.addEventListener('mouseleave', restart);
      car.addEventListener('touchstart', function () { if (timer) { clearInterval(timer); timer = null; } }, { passive: true });
      car.addEventListener('touchend', restart, { passive: true });
      sync();
      restart();
      window.addEventListener('resize', sync);
    });
  }


  function initPortfolioFilter() {
    document.querySelectorAll('.css-grid-filter .filter-categories').forEach(function (box) {
      var links = Array.prototype.slice.call(box.querySelectorAll('a'));
      var grid = document.querySelector('.dt-css-grid');
      if (!links.length || !grid) return;
      var cells = Array.prototype.slice.call(grid.children).filter(function (el) { return el.classList && el.classList.contains('wf-cell'); });
      function slugOf(a) {
        for (var i = 0; i < a.classList.length; i++) {
          var c = a.classList[i];
          if (c !== 'act' && c !== 'show-all') return c;
        }
        return 'show-all';
      }
      function apply(slug) {
        links.forEach(function (a) { a.classList.toggle('act', slugOf(a) === slug); });
        cells.forEach(function (cell) {
          var art = cell.querySelector('article') || cell;
          var cls = String(art.className || '');
          var ok = slug === 'show-all' || cls.indexOf('dt_portfolio_category-' + slug) >= 0;
          cell.style.display = ok ? '' : 'none';
        });
      }
      links.forEach(function (a) {
        a.addEventListener('click', function (ev) { ev.preventDefault(); apply(slugOf(a)); });
      });
    });
  }

  function cleanupLegacyPages() {
    var p = decodeURIComponent(location.pathname).replace(/^\/+|\/+$/g, '');
    if (p === 'hesabim') {
      var main = document.querySelector('#main');
      if (main) main.innerHTML = '<div class="hayos-empty-page"><h2>Hesabım</h2><p>Bu sitede üyelik ve hesap sayfası kullanılmıyor. Sipariş ve teklifleriniz için iletişim formunu kullanabilirsiniz.</p><a href="/iletisim">İletişime Geç</a></div>';
    }
    if (p === 'dijital-magaza') {
      document.querySelectorAll('.woocommerce-ordering').forEach(function (el) { el.style.display = 'none'; });
    }
  }

  var HAYOS_STATS = {"albibak-e-ticaret-pazaryeri-sitesi":{"stats":{"Çalışma Günü":"60","Personel":"6","Görev":"122","Bileşen":"37"},"progress":{"Yazılım":"90","Tasarım":"85","SEO & Pazarlama":"70","Veri Girişi":"75"}},"geblo-games-oyun-platformu-sitesi":{"stats":{"Çalışma Günü":"25","Personel":"3","Görev":"47","Bileşen":"16"},"progress":{"Yazılım":"95","Tasarım":"95","SEO & Pazarlama":"70","Veri Girişi":"88"}},"sanal-ofisin-kurumsal-ofis-sitesi":{"stats":{"Çalışma Günü":"5","Personel":"2","Görev":"13","Bileşen":"11"},"progress":{"Yazılım":"100","Tasarım":"95","SEO & Pazarlama":"70","Veri Girişi":"98"}},"bi-dunya-is-makineleri-tek-sayfa-site":{"stats":{"Çalışma Günü":"3","Personel":"1","Görev":"7","Bileşen":"8"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"irpa-aydinlatma-web-sitesi":{"stats":{"Çalışma Günü":"21","Personel":"4","Görev":"38","Bileşen":"25"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"seymen-aydinlatma-katalog-sitesi":{"stats":{"Çalışma Günü":"23","Personel":"3","Görev":"35","Bileşen":"21"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"sesduy-isitme-web-sitesi":{"stats":{"Çalışma Günü":"16","Personel":"3","Görev":"22","Bileşen":"12"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"adana-kulak-isitme-sitesi":{"stats":{"Çalışma Günü":"7","Personel":"2","Görev":"15","Bileşen":"11"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"norma-group-kurumsal-web-sitesi":{"stats":{"Çalışma Günü":"18","Personel":"3","Görev":"17","Bileşen":"14"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"s-t-dupont-gozluk-sitesi":{"stats":{"Çalışma Günü":"32","Personel":"4","Görev":"42","Bileşen":"18"},"progress":{"Yazılım":"95","Tasarım":"95","SEO & Pazarlama":"70","Veri Girişi":"88"}},"anit-tercume-web-sitesi":{"stats":{"Çalışma Günü":"15","Personel":"3","Görev":"19","Bileşen":"16"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"sundry-kuru-temizleme-sitesi":{"stats":{"Çalışma Günü":"11","Personel":"2","Görev":"15","Bileşen":"12"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"ibay-boya-web-sitesi":{"stats":{"Çalışma Günü":"5","Personel":"1","Görev":"10","Bileşen":"8"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"a-gurleroglu-psikolog-sitesi":{"stats":{"Çalışma Günü":"14","Personel":"2","Görev":"15","Bileşen":"14"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"avukaat-blog-sitesi":{"stats":{"Çalışma Günü":"14","Personel":"2","Görev":"15","Bileşen":"14"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"tiklaburada-ilan-sitesi-tasarimi":{"stats":{"Çalışma Günü":"45","Personel":"5","Görev":"55","Bileşen":"26"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"senol-optik-blog-sitesi":{"stats":{"Çalışma Günü":"9","Personel":"1","Görev":"15","Bileşen":"13"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"cast-garden-bahce-mobilyalari-sitesi":{"stats":{"Çalışma Günü":"29","Personel":"3","Görev":"31","Bileşen":"19"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"demagojist-haber-sitesi-tasarimi":{"stats":{"Çalışma Günü":"21","Personel":"6","Görev":"41","Bileşen":"24"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"norma-yonetim-web-sitesi-tasarimi":{"stats":{"Çalışma Günü":"4","Personel":"2","Görev":"13","Bileşen":"12"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"renkli-lens-market-web-sitesi":{"stats":{"Çalışma Günü":"30","Personel":"4","Görev":"40","Bileşen":"20"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"piedratinex-takviye-gida-web-sitesi":{"stats":{"Çalışma Günü":"11","Personel":"2","Görev":"21","Bileşen":"15"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"rhein-rhur-immobilien-web-seite":{"stats":{"Çalışma Günü":"7","Personel":"2","Görev":"15","Bileşen":"11"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"alf-alfa-hay-web-site-design":{"stats":{"Çalışma Günü":"9","Personel":"2","Görev":"16","Bileşen":"13"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"cryptoneks-kripto-borsa-web-sitesi":{"stats":{"Çalışma Günü":"7","Personel":"2","Görev":"15","Bileşen":"11"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}},"faruk-tasdemir-psikolog-sitesi-tasarimi":{"stats":{"Çalışma Günü":"14","Personel":"4","Görev":"33","Bileşen":"17"},"progress":{"Yazılım":"100","Tasarım":"100","SEO & Pazarlama":"100","Veri Girişi":"100"}}};

  function initStatsBlocks() {
    var p = decodeURIComponent(location.pathname).replace(/^\/+|\/+$/g, '');
    var data = HAYOS_STATS[p];
    document.querySelectorAll('.stats-block').forEach(function (block) {
      var n = block.querySelector('.stats-number'), t = block.querySelector('.stats-text');
      if (!n || !t) return;
      var key = t.textContent.trim();
      var val = n.getAttribute('data-counter-value');
      if ((!val || val === '0') && data && data.stats && data.stats[key]) val = data.stats[key];
      if (!val || isNaN(parseInt(val, 10))) return;
      var end = parseInt(val, 10), start = null;
      function step(ts) {
        if (!start) start = ts;
        var k = Math.min(1, (ts - start) / 700);
        n.textContent = String(Math.round(end * k));
        if (k < 1) requestAnimationFrame(step); else n.textContent = String(end);
      }
      requestAnimationFrame(step);
    });
    document.querySelectorAll('.vc_single_bar').forEach(function (bar) {
      var b = bar.querySelector('.vc_bar');
      if (!b) return;
      var key = String(bar.textContent || '').replace(/\s+/g, ' ').trim();
      if (!bar.querySelector('.vc_label')) {
        Array.prototype.slice.call(bar.childNodes).forEach(function (nd) {
          if (nd.nodeType === 3 && String(nd.textContent || '').trim()) nd.parentNode.removeChild(nd);
        });
        var lab = document.createElement('small');
        lab.className = 'vc_label';
        lab.textContent = key;
        bar.insertBefore(lab, bar.firstChild);
      }
      var val = b.getAttribute('data-value') || b.getAttribute('data-percentage-value');
      if ((!val || val === '0') && data && data.progress && data.progress[key]) val = data.progress[key];
      if (!val || isNaN(parseInt(val, 10))) return;
      b.style.width = val + '%';
      b.style.display = 'block';
    });
  }

  function updateTestimonialArrows() {
    document.querySelectorAll('.testimonials-carousel-shortcode').forEach(function (c) {
      var host = c.closest('.hayos-carousel');
      if (!host) return;
      var narrow = c.getBoundingClientRect().width < 600;
      host.classList.toggle('hayos-car-arrows-off', narrow);
    });
  }
  window.addEventListener('resize', updateTestimonialArrows);
  updateTestimonialArrows();

  function fixContactEmail() {
    document.querySelectorAll('.aio-icon-box').forEach(function (box) {
      if (box.textContent.indexOf('Mail Adresi') < 0 || box.textContent.indexOf('info@') >= 0) return;
      var a = box.closest('a');
      if (a) a.setAttribute('href', 'mailto:info@grafinmedya.com');
      var h = box.querySelector('.aio-icon-header');
      if (h) h.insertAdjacentHTML('beforeend', '<div class="aio-icon-description" style="margin-top:6px;font-weight:600"><a href="mailto:info@grafinmedya.com" style="color:inherit;text-decoration:none">info@grafinmedya.com</a></div>');
    });
  }
  ready(function () { fitHero(); initStickyHeader(); initCarousels(); initPortfolioFilter(); cleanupLegacyPages(); initStatsBlocks(); fixContactEmail(); updateTestimonialArrows(); });
  window.addEventListener('load', function () { fitHero(); initCarousels(); });
})();

JS;
    }

    private function hasCommand(string $cmd): bool
    {
        if (!function_exists('proc_open')) return false;
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $p = @proc_open(escapeshellarg($cmd) . ' --version', $spec, $pipes);
        if (!is_resource($p)) return false;
        fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
        return proc_close($p) === 0;
    }

    /** @return array{code:int,output:string} */
    private function runCommand(string $cmd, int $timeout): array
    {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $p = @proc_open($cmd, $spec, $pipes);
        if (!is_resource($p)) return ['code' => 127, 'output' => 'baslatilamadi'];
        fclose($pipes[0]); stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
        $out = ''; $start = microtime(true);
        while (true) {
            $st = proc_get_status($p);
            $out .= (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
            if (!$st['running']) break;
            if (microtime(true) - $start > $timeout) { @proc_terminate($p); break; }
            usleep(100000);
        }
        fclose($pipes[1]); fclose($pipes[2]);
        return ['code' => proc_close($p), 'output' => $out];
    }

    private function stripLazyPlaceholderStyle(string $html): string
    {
        return (string)preg_replace_callback('/<img\b[^>]*>/i', function (array $m): string {
            $tag = $m[0];
            if (preg_match('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $sm) && str_contains($sm[2], 'data:image/svg+xml')) {
                $tag = (string)preg_replace('/\s+style\s*=\s*(["\']).*?\1/is', '', $tag, 1);
            }
            return $tag;
        }, $html);
    }

    private function snapshotHtml(string $html, string $pageUrl, string $baseHost): string
    {
        if ($html === '') return '';
        $html = $this->stripLazyPlaceholderStyle($html);
        $html = (string)preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        // style blokları Content::clean_body içinde güvenli filtreden geçirilir; burada silinmez.
        // Harita/video iframe'lerini varlik yerellestirmesinden koru; clean_body
        // src'yi guvenli embed allowlist'i (Google Maps/YouTube/Vimeo) uzerinden dogrular.
        $iframes = [];
        $html = (string)preg_replace_callback('#<iframe\b[^>]*>(?:.*?</iframe>)?#is', function (array $m) use (&$iframes): string {
            $tag = $m[0];
            if (preg_match('/\bdata-(?:litespeed-)?src\s*=\s*(["\'])(.*?)\1/is', $tag, $dm)) {
                $real = html_entity_decode($dm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($real !== '' && !str_starts_with($real, 'data:')) {
                    if (!preg_match('/\bsrc\s*=\s*(["\'])(?!about:blank|data:)([^"\']*)\1/is', $tag)) {
                        $tag = (string)preg_replace('/\bsrc\s*=\s*(["\']).*?\1/is', '', $tag);
                        $tag = (string)preg_replace('/<iframe\b/i', '<iframe src="' . htmlspecialchars($real, ENT_QUOTES, 'UTF-8') . '"', $tag, 1);
                    }
                }
                $tag = (string)preg_replace('/\s+data-(?:litespeed-)?src\s*=\s*(["\']).*?\1/is', '', $tag);
            }
            $k = count($iframes); $iframes[$k] = $tag; return '__CAPTURE_IFRAME_' . $k . '__';
        }, $html);
        // WoodMart animasyonlari canli JS olmadan opacity:0'da kalmasin.
        $html = (string)preg_replace_callback('/<([a-z0-9]+)\b([^>]*\bclass\s*=\s*(["\'])([^"\']*)\3[^>]*)>/i', function (array $m): string {
            $cls = $m[4];
            if (!preg_match('/\bwd-animation[\w-]*/', $cls)) return $m[0];
            $add = [];
            if (!preg_match('/\bwd-animated\b/', $cls)) $add[] = 'wd-animated';
            if (!preg_match('/\bwd-in\b/', $cls)) $add[] = 'wd-in';
            if ($add === []) return $m[0];
            $newCls = trim($cls . ' ' . implode(' ', $add));
            return (string)preg_replace('/(\bclass\s*=\s*)(["\']).*?\2/i', '$1"' . $newCls . '"', $m[0], 1);
        }, $html);
        // WPBakery/carousel: canli JS'in viewport'a gore yazdigi sabit inline olculeri kaldir.
        $html = (string)preg_replace_callback('/<([a-z0-9]+)\b[^>]*\bclass\s*=\s*(["\'])([^"\']*(?:wd-slide|wd-carousel-wrap|wd-carousel)[^"\']*)\2[^>]*>/i', function (array $m): string {
            $tag = $m[0];
            if (!preg_match('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $sm)) return $tag;
            $st = (string)preg_replace('/(?:^|;)\s*(position|left|right|width|min-width|max-width|height)\s*:[^;]*/i', ';', $sm[2]);
            $st = trim((string)preg_replace('/;+/', ';', $st), '; ');
            if ($st === '') return (string)preg_replace('/\s+style\s*=\s*(["\']).*?\1/is', '', $tag);
            return (string)preg_replace('/(\bstyle\s*=\s*)(["\']).*?\2/is', '$1"' . htmlspecialchars($st, ENT_QUOTES, 'UTF-8') . '"', $tag, 1);
        }, $html);
        // Lazy-load img: gercek adres data-src'de; src bos/placeholder ise terfi ettir.
        $html = (string)preg_replace_callback('/<img\b[^>]*>/is', function (array $m): string {
            $tag = $m[0];
            if (preg_match('/\bdata-(?:litespeed-)?src\s*=\s*(["\'])(.*?)\1/is', $tag, $dm) && $dm[2] !== '' && !str_starts_with($dm[2], 'data:')) {
                if (preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/is', $tag, $sm) && $sm[2] !== '' && !str_starts_with($sm[2], 'data:')) return $tag;
                $src = htmlspecialchars(html_entity_decode($dm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
                $tag = (string)preg_replace('/\bsrc\s*=\s*(["\']).*?\1/is', '', $tag);
                return (string)preg_replace('/<img\b/i', '<img src="' . $src . '"', $tag, 1);
            }
            return $tag;
        }, $html);
        $html = (string)preg_replace_callback('/\b(src|data-src)\s*=\s*(["\'])(.*?)\2/is', function (array $m) use ($pageUrl): string {
            $u = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($u === '' || str_starts_with($u, 'data:') || str_starts_with($u, '#')) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $u);
            $loc = $this->saveAsset($abs);
            return $m[1] . '="' . htmlspecialchars($loc ?? $u, ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
        // srcset: aday URL'leri de yerellestir; mobil/masaustu dogru varyanti secsin.
        $html = (string)preg_replace_callback('/\bsrcset\s*=\s*(["\'])(.*?)\1/is', function (array $m) use ($pageUrl): string {
            $parts = preg_split('/\s*,\s*/', trim($m[2]));
            $out = [];
            foreach ((array)$parts as $part) {
                if ($part === '') continue;
                $bits = preg_split('/\s+/', trim($part), 2);
                $u = trim((string)($bits[0] ?? ''), "\"'");
                if ($u === '') continue;
                $desc = trim((string)($bits[1] ?? ''));
                $abs = $this->resolveUrl($pageUrl, $u);
                $loc = $this->saveAsset($abs);
                $out[] = ($loc ?? $u) . ($desc !== '' ? ' ' . $desc : '');
            }
            return 'srcset="' . htmlspecialchars(implode(', ', $out), ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
        $html = (string)preg_replace_callback('/url\(([^)]+)\)/i', function (array $m) use ($pageUrl): string {
            $raw = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $raw = trim($raw, " \t\n\r\0\x0B\"'");
            if ($raw === '' || str_starts_with($raw, 'data:') || str_starts_with($raw, '#')) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $raw);
            $loc = $this->saveAsset($abs);
            return $loc ? 'url(&quot;' . $loc . '&quot;)' : $m[0];
        }, $html);
        $html = (string)preg_replace_callback('/\bhref\s*=\s*(["\'])(.*?)\1/is', function (array $m) use ($pageUrl, $baseHost): string {
            $u = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($u === '' || str_starts_with($u, '#') || preg_match('#^(mailto:|tel:|sms:|javascript:|data:)#i', $u)) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $u);
            $hp = parse_url($abs);
            if (is_array($hp) && strtolower((string)($hp['host'] ?? '')) === $baseHost) {
                $rawPath = (string)($hp['path'] ?? '/');
                if (preg_match('#/wp-content/uploads/.+\.(?:jpe?g|png|webp|gif|svg|pdf|avif)$#i', $rawPath)) {
                    $localAsset = $this->saveAsset($abs);
                    if ($localAsset !== null) return 'href="' . htmlspecialchars($localAsset, ENT_QUOTES, 'UTF-8') . '"';
                }
                $path = rtrim((string)($hp['path'] ?? '/'), '/');
                if ($path === '') $path = '/';
                if ($path !== '/' && str_contains($path, '/')) {
                    $lastSeg = basename($path);
                    if (isset($this->contentSlugs[$lastSeg])) $path = '/' . $lastSeg;
                }
                return 'href="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"';
            }
            return $m[0];
        }, $html);
        foreach ($iframes as $k => $iframeHtml) $html = str_replace('__CAPTURE_IFRAME_' . $k . '__', $iframeHtml, $html);
        return \clean_body($html, true, true, true, true, true);
    }

    private function sliderScript(): string
    {
        return "(function () {\n"
            . "  function init() {\n"
            . "    var roots = document.querySelectorAll('.wd-slider');\n"
            . "    if (!roots.length) return;\n"
            . "    if (!document.getElementById('capture-slider-css')) {\n"
            . "      var st = document.createElement('style'); st.id = 'capture-slider-css';\n"
            . "      st.textContent = '.wd-slider{width:100vw!important;max-width:none!important;margin-left:calc(50% - 50vw)!important;margin-right:calc(50% - 50vw)!important}.wd-slider .wd-carousel-wrap{display:flex!important;align-items:stretch!important;transition:transform .55s ease!important;will-change:transform}.wd-slider .wd-carousel-wrap>.wd-slide{flex:0 0 100%!important;width:100%!important;max-width:100%!important;margin:0!important}.wd-slider .wd-btn-arrow{cursor:pointer}';\n"
            . "      document.head.appendChild(st);\n"
            . "    }\n"
            . "    roots.forEach(function (root) {\n"
            . "      if (root.getAttribute('data-capture-slider') === '1') return;\n"
            . "      var wrap = root.querySelector('.wd-carousel-wrap');\n"
            . "      if (!wrap) return;\n"
            . "      var slides = [].slice.call(wrap.children).filter(function (el) { return el.classList && el.classList.contains('wd-slide'); });\n"
            . "      if (slides.length < 2) return;\n"
            . "      root.setAttribute('data-capture-slider', '1');\n"
            . "      var pag = [].slice.call(root.querySelectorAll('.wd-nav-pagin-item'));\n"
            . "      var idx = 0;\n"
            . "      slides.forEach(function (s, i) { if (s.classList.contains('wd-active')) idx = i; });\n"
            . "      function render() {\n"
            . "        wrap.style.transform = 'translate3d(' + (-idx * 100) + '%,0,0)';\n"
            . "        slides.forEach(function (s, i) {\n"
            . "          s.classList.add('woodmart-loaded');\n"
            . "          s.classList.remove('wd-slide-next', 'wd-slide-prev');\n"
            . "          s.classList.toggle('wd-active', i === idx);\n"
            . "          s.classList.toggle('wd-slide-visible', i === idx);\n"
            . "          s.classList.toggle('wd-full-visible', i === idx);\n"
            . "          s.setAttribute('aria-hidden', i === idx ? 'false' : 'true');\n"
            . "        });\n"
            . "        pag.forEach(function (p, i) { p.classList.toggle('wd-active', i === idx); });\n"
            . "      }\n"
            . "      function go(n) { idx = (n + slides.length) % slides.length; render(); }\n"
            . "      var timer = null;\n"
            . "      function start() { if (!timer) timer = setInterval(function () { if (!document.hidden) go(idx + 1); }, 5500); }\n"
            . "      function stop() { if (timer) { clearInterval(timer); timer = null; } }\n"
            . "      function reset() { stop(); start(); }\n"
            . "      root.addEventListener('click', function (ev) {\n"
            . "        var t = ev.target;\n"
            . "        if (!t || !t.closest) return;\n"
            . "        if (t.closest('.wd-btn-arrow.wd-prev') || t.closest('.wd-nav-prev')) { ev.preventDefault(); go(idx - 1); reset(); }\n"
            . "        else if (t.closest('.wd-btn-arrow.wd-next') || t.closest('.wd-nav-next')) { ev.preventDefault(); go(idx + 1); reset(); }\n"
            . "        else { var li = t.closest('.wd-nav-pagin-item'); if (li && pag.indexOf(li) >= 0) { ev.preventDefault(); go(pag.indexOf(li)); reset(); } }\n"
            . "      });\n"
            . "      root.addEventListener('mouseenter', stop); root.addEventListener('mouseleave', start);\n"
            . "      root.addEventListener('touchstart', stop, { passive: true }); root.addEventListener('touchend', start, { passive: true });\n"
            . "      render(); start();\n"
            . "      window.addEventListener('load', render);\n"
            . "    });\n"
            . "  }\n"
            . "  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();\n"
            . "  window.addEventListener('load', init);\n"
            . "})();\n";
    }

    private function captureScript(array $bodyClassMap, array $pageAssetsMap = []): string
    {
        $map = json_encode($bodyClassMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($map)) $map = '{}';
        $pageAssets = json_encode($pageAssetsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($pageAssets)) $pageAssets = '{}';
        return "(function () {\n"
            . "  var map = " . $map . ";\n"
            . "  var pageAssets = " . $pageAssets . ";\n"
            . "  try {\n"
            . "    var p = decodeURIComponent(location.pathname).replace(/^\\/+|\\/+$/g, '');\n"
            . "    var cls = map[p === '' ? 'home' : p] || map[p];\n"
            . "    if (cls) document.body.className = cls;\n"
            . "  } catch (e) {}\n"
            . "  function loadPageCss() {\n"
            . "    try {\n"
            . "      var p = decodeURIComponent(location.pathname).replace(/^\\/+|\\/+$/g, '');\n"
            . "      var list = pageAssets[p === '' ? 'home' : p] || pageAssets[p];\n"
            . "      if (!list) return;\n"
            . "      list.forEach(function (href) {\n"
            . "        var l = document.createElement('link');\n"
            . "        l.rel = 'stylesheet'; l.href = href; l.setAttribute('data-capture-page', '1');\n"
            . "        document.head.appendChild(l);\n"
            . "      });\n"
            . "    } catch (e) {}\n"
            . "  }\n"
            . "  loadPageCss();\n"
            . "  document.addEventListener('click', function (ev) {\n"
            . "    var btn = ev.target && ev.target.closest ? ev.target.closest('.menu-toggle') : null;\n"
            . "    if (!btn) return;\n"
            . "    var root = btn.closest('#ast-mobile-header, #masthead') || document;\n"
            . "    var content = root.querySelector('.ast-mobile-header-content');\n"
            . "    if (!content) return;\n"
            . "    var open = content.classList.toggle('capture-open');\n"
            . "    btn.setAttribute('aria-expanded', open ? 'true' : 'false');\n"
            . "  });\n"
            . "  function fixRows() {\n"
            . "    var vw = window.innerWidth;\n"
            . "    document.querySelectorAll('.vc_row[style]').forEach(function (row) {\n"
            . "      var st = row.getAttribute('style') || '';\n"
            . "      if (!/width\\s*:|left\\s*:/.test(st)) return;\n"
            . "      row.style.width = vw + 'px';\n"
            . "      row.style.maxWidth = vw + 'px';\n"
            . "      row.style.left = '0px';\n"
            . "      var baseX = row.getBoundingClientRect().left;\n"
            . "      row.style.left = (-baseX) + 'px';\n"
            . "      if (/padding-(left|right)\s*:/.test(st)) {\n"
            . "        var main = document.querySelector('main');\n"
            . "        if (main) {\n"
            . "          var mr = main.getBoundingClientRect();\n"
            . "          row.style.paddingLeft = Math.max(0, Math.round(mr.left)) + 'px';\n"
            . "          row.style.paddingRight = Math.max(0, Math.round(vw - mr.right)) + 'px';\n"
            . "        }\n"
            . "      }\n"
            . "    });\n"
            . "  }\n"
            . "  function fixAvadaCols() {\n"
            . "    var vw = window.innerWidth;\n"
            . "    if (vw > 800) return;\n"
            . "    document.querySelectorAll('.fusion-layout-column[style]').forEach(function (col) {\n"
            . "      var st = col.getAttribute('style') || '';\n"
            . "      if (!/width\s*:/.test(st)) return;\n"
            . "      col.style.width = '100%';\n"
            . "      col.style.marginLeft = '0px';\n"
            . "      col.style.marginRight = '0px';\n"
            . "    });\n"
            . "  }\n"
            . "  function normPath(u) { try { var a = new URL(u, location.href); return decodeURIComponent(a.pathname).replace(/\\/+$/, '') || '/'; } catch (e) { return ''; } }\n"
            . "  function syncMenu() {\n"
            . "    var path = decodeURIComponent(location.pathname).replace(/\\/+$/, '') || '/';\n"
            . "    document.querySelectorAll('.fusion-main-menu > ul > li, .fusion-mobile-nav-holder > ul > li').forEach(function (li) {\n"
            . "      var a = li.querySelector(':scope > a') || li.querySelector('a');\n"
            . "      if (!a) return;\n"
            . "      var active = normPath(a.getAttribute('href') || '') === path;\n"
            . "      li.classList.toggle('current-menu-item', active);\n"
            . "      li.classList.toggle('current_page_item', active);\n"
            . "    });\n"
            . "  }\n"
            . "  function setupAvadaMobile() {\n"
            . "    var holder = document.querySelector('.fusion-mobile-nav-holder');\n"
            . "    var main = document.querySelector('.fusion-main-menu');\n"
            . "    if (!holder || !main) return;\n"
            . "    var ul = main.querySelector('ul');\n"
            . "    if (ul && !holder.querySelector('ul')) {\n"
            . "      var clone = ul.cloneNode(true);\n"
            . "      clone.classList.add('fusion-mobile-menu');\n"
            . "      clone.querySelectorAll('li').forEach(function (li) { if (li.classList.contains('fusion-menu-cart')) { li.remove(); return; } li.classList.add('fusion-mobile-nav-item'); });\n"
            . "      holder.appendChild(clone);\n"
            . "    }\n"
            . "    var btn = document.querySelector('.fusion-mobile-menu-icons a.awb-icon-bars, .fusion-mobile-menu-icons a.fusion-icon-bars');\n"
            . "    if (btn && !btn.getAttribute('data-capture-menu')) {\n"
            . "      btn.setAttribute('data-capture-menu', '1');\n"
            . "      btn.addEventListener('click', function (ev) {\n"
            . "        ev.preventDefault();\n"
            . "        var open = holder.style.display === 'block';\n"
            . "        holder.style.display = open ? 'none' : 'block';\n"
            . "        btn.setAttribute('aria-expanded', open ? 'false' : 'true');\n"
            . "      });\n"
            . "    }\n"
            . "    window.addEventListener('resize', function () { if (window.innerWidth > 800) { holder.style.display = 'none'; if (btn) btn.setAttribute('aria-expanded', 'false'); } });\n"
            . "  }\n"
            . "  function setupThe7Mobile() {\n"
            . "    if (window.innerWidth > 1024) return;\n"
            . "    if (document.querySelector('.hayos-mobile-nav-btn')) return;\n"
            . "    var header = document.querySelector('.dt-mobile-header');\n"
            . "    if (!header) {\n"
            . "      header = document.createElement('div');\n"
            . "      header.className = 'dt-mobile-header mobile-menu-show-divider';\n"
            . "      var menu = document.querySelector('#primary-menu');\n"
            . "      var list = menu ? menu.cloneNode(true) : null;\n"
            . "      if (list) { list.removeAttribute('id'); list.className = 'mobile-main-nav'; }\n"
            . "      header.innerHTML = '<div class=\"dt-close-mobile-menu-icon\"><div class=\"close-line-wrap\"><span class=\"close-line\"></span><span class=\"close-line\"></span><span class=\"close-line\"></span></div></div>' + (list ? list.outerHTML : '<ul class=\"mobile-main-nav\"><li><a href=\"/\">Grafin</a></li><li><a href=\"/hakkimizda\">Hakkımızda</a></li><li><a href=\"/hizmetlerimiz\">Hizmetlerimiz</a></li><li><a href=\"/referanslar\">Referanslar</a></li><li><a href=\"/blog\">Blog</a></li><li><a href=\"/iletisim\">İletişim</a></li></ul>');\n"
            . "      document.body.appendChild(header);\n"
            . "    }\n"
            . "    var btn = document.createElement('button');\n"
            . "    btn.type = 'button'; btn.className = 'hayos-mobile-nav-btn'; btn.setAttribute('aria-label', 'Menü'); btn.textContent = '☰';\n"
            . "    document.body.appendChild(btn);\n"
            . "    btn.addEventListener('click', function () { var open = document.body.classList.toggle('hayos-mobile-nav-open'); btn.textContent = open ? '✕' : '☰'; });\n"
            . "    header.querySelectorAll('.dt-close-mobile-menu-icon, .menu-close-toggle').forEach(function (c) { c.addEventListener('click', function () { document.body.classList.remove('hayos-mobile-nav-open'); btn.textContent = '☰'; }); });\n"
            . "  }\n"
            . "  function markLoadedImgs() {\n"
            . "    document.querySelectorAll('img.lazy-load,img.lazy-scroll,img.owl-lazy-load,img.iso-lazy-load,img.blog-thumb-lazy-load').forEach(function (img) { img.classList.add('is-loaded'); });\n"
            . "  }\n"
            . "  function retinaLogo() {\n"
            . "    if (window.devicePixelRatio > 1) {\n"
            . "      document.querySelectorAll('img[data-retina_logo_url]').forEach(function (img) {\n"
            . "        var r = img.getAttribute('data-retina_logo_url'); if (r) img.setAttribute('src', r);\n"
            . "      });\n"
            . "    }\n"
            . "  }\n"
            . "  function cleanupUnsupportedPages() {\n"
            . "    var p = decodeURIComponent(location.pathname).replace(/^\\/+|\\/+$/g, '');\n"
            . "    var main = document.querySelector('#main');\n"
            . "    if (!main) return;\n"
            . "    var msg = '';\n"
            . "    if (p === 'sepet' || p === 'odeme') msg = '<div class=\"hayos-empty-page\"><h2>Sepet ve Ödeme</h2><p>Online sepet ve ödeme adımı bu sitede kullanılmıyor. Sipariş ve teklifleriniz için iletişim formunu kullanabilirsiniz.</p><a href=\"/iletisim\">İletişime Geç</a></div>';\n"
            . "    if (p === 'istek-listesi') msg = '<div class=\"hayos-empty-page\"><h2>İstek Listesi</h2><p>İstek listenizde henüz ürün bulunmuyor. Ürünlerimize Dijital Mağaza sayfasından göz atabilirsiniz.</p><a href=\"/dijital-magaza\">Dijital Mağaza</a></div>';\n"
            . "    if (msg !== '') { main.innerHTML = msg; if (p === 'sepet' || p === 'odeme') document.querySelectorAll('.checkout-page-title, .checkout-breadcrumbs').forEach(function (e) { e.remove(); }); }\n"
            . "  }\n"
            . "  function fixAll() { fixRows(); fixAvadaCols(); setupAvadaMobile(); setupThe7Mobile(); markLoadedImgs(); cleanupUnsupportedPages(); syncMenu(); retinaLogo(); }\n"
            . "  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fixAll); else fixAll();\n"
            . "  window.addEventListener('resize', fixAll);\n"
            . "})();\n";
    }

    private function cssSplitBlocks(string $css): array
    {
        $blocks = [];
        $len = strlen($css); $i = 0; $buf = '';
        while ($i < $len) {
            $ch = $css[$i];
            if ($ch === '/' && $i + 1 < $len && $css[$i + 1] === '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = $end === false ? $len : $end + 2;
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $q = $ch; $buf .= $ch; $i++;
                while ($i < $len) {
                    $c = $css[$i]; $buf .= $c;
                    if ($c === '\\' && $i + 1 < $len) { $i++; $buf .= $css[$i]; }
                    elseif ($c === $q) { $i++; break; }
                    $i++;
                }
                continue;
            }
            if ($ch === ';' && trim($buf) !== '') {
                $b = trim($buf);
                if (stripos($b, '@charset') !== 0 && stripos($b, '@import') !== 0) $blocks[] = [$b, null];
                $buf = ''; $i++; continue;
            }
            if ($ch === '{') {
                $prelude = trim($buf); $buf = '';
                $depth = 1; $j = $i + 1; $start = $j;
                while ($j < $len && $depth > 0) {
                    $c = $css[$j];
                    if ($c === '/' && $j + 1 < $len && $css[$j + 1] === '*') {
                        $end = strpos($css, '*/', $j + 2); $j = $end === false ? $len : $end + 2; continue;
                    }
                    if ($c === '"' || $c === "'") {
                        $q = $c; $j++;
                        while ($j < $len) {
                            $cc = $css[$j];
                            if ($cc === '\\') { $j += 2; continue; }
                            if ($cc === $q) { $j++; break; }
                            $j++;
                        }
                        continue;
                    }
                    if ($c === '{') $depth++;
                    elseif ($c === '}') $depth--;
                    $j++;
                }
                $body = substr($css, $start, $j - $start - 1);
                if ($prelude !== '') $blocks[] = [$prelude, $body];
                $i = $j; continue;
            }
            $buf .= $ch; $i++;
        }
        return $blocks;
    }

    private function collectCssKeys(string $css, string $prefix, array &$seen): void
    {
        foreach ($this->cssSplitBlocks($css) as [$prelude, $body]) {
            if ($body === null) continue;
            if (preg_match('/^@(media|supports|layer|container)\b/i', $prelude)) {
                $this->collectCssKeys($body, trim($prefix . ' ' . $prelude), $seen);
                continue;
            }
            $sel = trim((string)preg_replace('/\s+/', ' ', $prelude));
            $seen[trim($prefix) . '|' . $sel] = true;
        }
    }

    private function filterNewCssRules(string $css, array &$seen, string $prefix = ''): string
    {
        $parts = [];
        foreach ($this->cssSplitBlocks($css) as [$prelude, $body]) {
            if ($body === null) { $parts[] = $prelude . ';'; continue; }
            if (preg_match('/^@(media|supports|layer|container)\b/i', $prelude)) {
                $inner = $this->filterNewCssRules($body, $seen, trim($prefix . ' ' . $prelude));
                if (trim($inner) !== '') $parts[] = $prelude . '{' . $inner . '}';
                continue;
            }
            $sel = trim((string)preg_replace('/\s+/', ' ', $prelude));
            $key = trim($prefix) . '|' . $sel;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $parts[] = $prelude . '{' . $body . '}';
        }
        return implode("\n", $parts);
    }

    private function fixCss(bool $astra): string
    {
        $css = "/* ThemeCapture temel duzeltmeler */\nimg{max-width:100%;height:auto;}\n";
        if ($astra) {
            $css .= <<<'CSS'
/* Astra otomatik uyumluluk */
@media (min-width: 922px) {
  #ast-mobile-header, .ast-mobile-header-wrap, .ast-mobile-header-content { display: none !important; }
  #ast-desktop-header { display: block !important; }
  #ast-desktop-header .main-header-menu { background: transparent !important; box-shadow: none !important; height: auto !important; flex-wrap: nowrap !important; align-items: center !important; }
  #ast-desktop-header .main-header-menu > .menu-item { height: auto !important; flex: 0 0 auto !important; white-space: nowrap !important; }
  #ast-desktop-header .main-header-menu > .menu-item > .menu-link { color: #ffffff !important; width: auto !important; white-space: nowrap !important; word-break: normal !important; overflow-wrap: normal !important; border-bottom: 0 !important; padding: 0 10px !important; font-size: 15px !important; }
  #ast-desktop-header .ast-builder-menu-toggle-icon, #ast-desktop-header .menu-toggle { display: none !important; }
}
@media (max-width: 921px) {
  #ast-desktop-header { display: none !important; }
  #ast-mobile-header { display: block !important; }
  .ast-mobile-header-content { display: none !important; }
  .ast-mobile-header-content.capture-open { display: block !important; }
  #ast-mobile-header .ast-primary-header-bar { border-bottom-width: 1px !important; }
  #respond .comment-reply-title { font-size: 18.3312px !important; line-height: 23.8306px !important; font-family: "Open Sans", sans-serif !important; font-weight: 700 !important; margin: 0 !important; }
  .single-post .entry-title { position: relative; top: 1px; }
  body.single #ast-mobile-header .ast-builder-grid-row { padding-left: 20px !important; padding-right: 20px !important; }
  #ast-mobile-header .menu-toggle { width: 39px !important; height: 39px !important; font-size: 19.152px !important; padding: 9.576px !important; }
}
#respond .comment-form-comment > label { display: none !important; }
.ast-comment-content p { white-space: pre-line; }
.ast-comment-list { padding-bottom: 22px !important; }
CSS;
        }
        $css .= <<<'CSS'
/* Capture: lazy image fallback + The7 mobil menu */
/* Archive sayfalari (kategori, notlar) */
.hayos-archive-hero{background:linear-gradient(135deg,#003087 0%,#00a0e3 100%);color:#fff;padding:64px 20px;text-align:center;}
.hayos-archive-hero h1{color:#fff;font-size:40px;line-height:1.2;margin:0;font-weight:700;text-transform:uppercase;}
.hayos-archive-list{max-width:960px;margin:40px auto;padding:0 20px;display:grid;gap:20px;box-sizing:border-box;}
.hayos-archive-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:24px;}
.hayos-archive-card h2{font-size:24px;line-height:1.25;margin:0 0 8px;}
.hayos-archive-card h2 a{color:#0e243d;text-decoration:none;}
.hayos-archive-card p{color:#4b5563;margin:8px 0 12px;line-height:1.6;}
.hayos-archive-more{color:#003087;font-weight:600;text-decoration:none;}
/* The7 Owl Carousel JS'siz gorunur kalsin */
.owl-carousel { display: flex !important; flex-wrap: nowrap !important; gap: 20px; width: auto !important; opacity: 1 !important; visibility: visible !important; overflow-x: auto !important; overflow-y: hidden !important; padding-bottom: 12px; scroll-snap-type: x proximity; -webkit-overflow-scrolling: touch; }
.owl-carousel .owl-stage-outer, .owl-carousel .owl-stage { display: contents !important; }
.owl-carousel .owl-item { display: block !important; flex: 0 0 320px !important; width: 320px !important; max-width: 86vw !important; min-width: 0 !important; float: none !important; opacity: 1 !important; visibility: visible !important; scroll-snap-align: start; }
.owl-carousel .owl-item.cloned { display: none !important; }
.owl-carousel .owl-item img { opacity: 1 !important; visibility: visible !important; width: 100% !important; height: auto !important; display: block !important; }


html body img.lazy-load, html body img.lazy-load:not(.is-loaded), html body img.lazy-scroll:not(.is-loaded), html body img.owl-lazy-load:not(.is-loaded), html body img.iso-lazy-load, html body img.iso-lazy-load:not(.is-loaded), html body img.blog-thumb-lazy-load:not(.is-loaded) { opacity: 1 !important; visibility: visible !important; }
.fancy-media-wrap.layzr-bg, a.layzr-bg { background-image: none !important; }
.hayos-mobile-nav-btn { display: none; }
@media (max-width: 1024px) {
  body::before { content: "GRAFİN MEDYA"; position: fixed; top: 0; left: 0; right: 0; height: 56px; display: flex; align-items: center; padding: 0 18px; background: #111827; color: #fff; font: 700 16px/56px Arial, Helvetica, sans-serif; letter-spacing: .4px; z-index: 99990; box-shadow: 0 2px 8px rgba(0,0,0,.18); }
  .hayos-mobile-nav-btn { display: flex; align-items: center; justify-content: center; position: fixed; top: 6px; right: 10px; z-index: 100000; width: 44px; height: 44px; border: 0; border-radius: 8px; background: transparent; color: #fff; font-size: 24px; line-height: 1; cursor: pointer; }
  body.hayos-mobile-nav-open .dt-mobile-header { transform: translate3d(0,0,0) !important; right: 0 !important; top: 56px !important; height: calc(100% - 56px) !important; }
}

/* The7 portfolyo grid ve hizmet kartlari gorunurluk duzeltmeleri */
.dt-css-grid .wf-cell, .dt-css-grid .post, .dt-css-grid .post-thumbnail, .dt-css-grid .post-thumbnail-wrap, .dt-css-grid .post-thumbnail-rollover { opacity: 1 !important; visibility: visible !important; }

.testimonials-carousel .owl-item, .testimonials-carousel-shortcode .owl-item { max-height: 380px; overflow-y: auto; }
.square_box-icon .aio-icon-square_box { padding-top: 56px; }

.owl-carousel > * { flex: 0 0 320px !important; width: 320px !important; max-width: 86vw !important; min-width: 0 !important; float: none !important; opacity: 1 !important; visibility: visible !important; scroll-snap-align: start; }
.testimonials-carousel-shortcode > .testimonial-item { flex-basis: 420px !important; width: 420px !important; max-height: 380px !important; overflow-y: auto !important; }
.owl-carousel .owl-nav, .owl-carousel .owl-dots, .owl-carousel > .owl-nav, .owl-carousel > .owl-dots { display: none !important; }
.testimonials-carousel-shortcode .testimonial-item { flex: 0 0 420px !important; width: 420px !important; max-height: 380px !important; overflow-y: auto !important; }
.portfolio-carousel-shortcode .owl-item { flex: 0 0 410px !important; width: 410px !important; }
.owl-carousel .dt-owl-item { display: block !important; flex: 0 0 413px !important; width: 413px !important; max-width: 86vw !important; min-width: 0 !important; float: none !important; opacity: 1 !important; visibility: visible !important; scroll-snap-align: start; }
.owl-carousel .dt-owl-item.cloned { display: none !important; }
.owl-carousel .dt-owl-item img { opacity: 1 !important; visibility: visible !important; width: 100% !important; height: auto !important; display: block !important; }

.testimonials-carousel .owl-item::-webkit-scrollbar, .testimonials-carousel-shortcode .owl-item::-webkit-scrollbar { width: 4px; }

.square_box-icon .aio-icon-square_box .aio-icon, .square_box-icon .aio-icon-square_box .aio-icon-img { top: 0 !important; }

/* Hero responsive fit (RevSlider static snapshot) */
#main-slideshow { max-width: 100%; overflow: hidden; }
#main-slideshow rs-module-wrap { max-width: none; }

/* Sticky header */
body:not(.home) .masthead { position: relative !important; z-index: 10000 !important; background: #ffffff !important; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
body.home .masthead { position: absolute !important; }
body.hayos-header-sticky { padding-top: 90px !important; }
body.hayos-header-sticky .masthead { position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; width: 100% !important; bottom: auto !important; transform: none !important; z-index: 10000 !important; background: #ffffff !important; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
body.home.hayos-header-stuck .masthead { position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; width: 100% !important; bottom: auto !important; transform: none !important; z-index: 10000 !important; background: #0b1430 !important; box-shadow: 0 4px 18px rgba(0,0,0,.28); }

/* Functional carousel controls */
.owl-carousel { scrollbar-width: none; -ms-overflow-style: none; padding-bottom: 34px !important; }
.owl-carousel::-webkit-scrollbar { display: none !important; }
.hayos-carousel { position: relative; }
.hayos-car-prev, .hayos-car-next { position: absolute; top: 42%; transform: translateY(-50%); z-index: 6; width: 40px; height: 40px; border-radius: 50%; border: 0; background: rgba(8,45,105,.86); color: #fff; font-size: 28px; line-height: 1; display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 2px 10px rgba(0,0,0,.22); }
.hayos-car-prev { left: 8px; }
.hayos-car-next { right: 8px; }
.hayos-car-prev:disabled, .hayos-car-next:disabled { display: none; }
.hayos-car-dots { position: absolute; left: 0; right: 0; bottom: 3px; display: flex; justify-content: center; gap: 8px; z-index: 5; }
.hayos-car-dot { width: 9px; height: 9px; padding: 0; border-radius: 50%; border: 0; background: #cbd5e1; cursor: pointer; }
.hayos-car-dot.active { background: #003087; width: 22px; border-radius: 5px; }
@media (max-width: 778px) {
  .hayos-car-prev, .hayos-car-next { width: 34px; height: 34px; font-size: 24px; top: 38%; }
}

@media (max-width: 1024px) {
  body.hayos-header-sticky { padding-top: 0 !important; }
  body.home.hayos-header-stuck .masthead { position: absolute !important; transform: none !important; }
}

/* Header single-row spacing + mobile duplicate cleanup */
@media (max-width: 1024px) {
  body .masthead { display: none !important; }
  body { padding-top: 56px !important; }
}

@media (max-width: 1024px) {
  #main .vc_row.wpb_row { width: 100% !important; max-width: 100% !important; left: 0 !important; margin-left: 0 !important; margin-right: 0 !important; }
  #main .vc_row.wpb_row > .wpb_column { max-width: 100% !important; }
}

.hayos-empty-page{max-width:760px;margin:60px auto;padding:40px 24px;text-align:center;background:#fff;border:1px solid #e5e7eb;border-radius:12px;}
.hayos-empty-page h2{font-size:28px;color:#0e243d;margin:0 0 12px;}
.hayos-empty-page p{font-size:17px;line-height:1.6;color:#4b5563;margin:0 0 20px;}
.hayos-empty-page a{display:inline-block;padding:12px 24px;border-radius:999px;background:#003087;color:#fff;text-decoration:none;font-weight:600;}

/* Home feature carousel: old 3-card layout (400px + 50px) */
.carousel-shortcode { gap: 0 !important; }
.carousel-shortcode .dt-owl-item { flex: 0 0 400px !important; width: 400px !important; margin-right: 50px !important; }
@media (max-width: 1024px) {
  .carousel-shortcode .dt-owl-item { flex: 0 0 86vw !important; width: 86vw !important; margin-right: 16px !important; }
}

/* Carousel width parity: team/blog 400+50, testimonials full width */
.team-carousel-shortcode, .blog-carousel-shortcode, .testimonials-carousel-shortcode { gap: 0 !important; }
.team-carousel-shortcode .dt-owl-item, .blog-carousel-shortcode .dt-owl-item { flex: 0 0 400px !important; width: 400px !important; }
.testimonials-carousel-shortcode .dt-owl-item { flex: 0 0 100% !important; width: 100% !important; }

/* Fixes: testimonials readable, stats typography, blog width, eticaret bg, contact */
.testimonials-carousel-shortcode .testimonial-item,
.testimonials-carousel-shortcode .dt-owl-item { max-height: none !important; overflow: visible !important; height: auto !important; }
.testimonials-carousel-shortcode .testimonial-item { overflow-y: visible !important; }
.stats-number { font-size: 32px !important; line-height: 32px !important; }
.stats-text { font-size: 20px !important; line-height: 20px !important; }
.vc_single_bar .vc_bar { display: block; min-height: 8px; }
body.blog .wf-container-main, body.archive .wf-container-main { display: block !important; }
body.blog .content, body.archive .content { width: 100% !important; max-width: none !important; }
body.blog .articles-list, body.archive .articles-list { width: 100% !important; }
body.blog #main article, body.archive #main article { width: 100% !important; }
.vc_column-inner.vc_custom_1749974390216 { background-size: contain !important; background-position: center center !important; background-repeat: no-repeat !important; background-color: #05070a !important; }

/* Progress labels inside bars */
.vc_single_bar { position: relative !important; }
.vc_single_bar .vc_bar { position: absolute !important; left: 0 !important; top: 0 !important; height: 100% !important; border-radius: 2px; }
.vc_single_bar .vc_label { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); z-index: 2; color: #fff !important; font-size: 14px; font-weight: 600; line-height: 1; text-shadow: 0 1px 2px rgba(0,0,0,.25); }
/* Testimonials centered card, arrows outside */
.testimonials-carousel-shortcode .dt-owl-item { display: flex !important; justify-content: center !important; }
.testimonials-carousel-shortcode .testimonial-item { margin-left: auto !important; margin-right: auto !important; }
.hayos-carousel.hayos-car-arrows-off .hayos-car-prev,
.hayos-carousel.hayos-car-arrows-off .hayos-car-next { display: none !important; }
body.blog #main article, body.archive #main article { width: 100% !important; max-width: 100% !important; box-sizing: border-box !important; }
CSS;
        return $css;
    }

    private function extractFixedWidgets(\DOMDocument $dom, string $pageUrl, string $baseHost): string
    {
        $xpath = new \DOMXPath($dom);
        $query = "//*[contains(concat(' ', normalize-space(@class), ' '), ' wd-toolbar ') or contains(concat(' ', normalize-space(@class), ' '), ' wd-sticky-toolbar ') or contains(concat(' ', normalize-space(@class), ' '), ' wd-fixed-footer ')]";
        $nodes = $xpath->query($query);
        if (!$nodes || $nodes->length === 0) return '';
        $html = '';
        foreach ($nodes as $node) {
            if (!$node instanceof \DOMElement) continue;
            // sadece en ust seviye (ic ice linkleri tekrar ekleme)
            if ($node->parentNode instanceof \DOMElement && preg_match('/(^|\s)wd-toolbar(\s|$)/', $node->parentNode->getAttribute('class'))) continue;
            $html .= $this->cleanRegionHtml((string)$dom->saveHTML($node), $pageUrl, $baseHost);
        }
        return $html;
    }

    private function promoteLazyImgs(string $html): string
    {
        return (string)preg_replace_callback('/<img\b[^>]*>/is', function (array $m): string {
            $tag = $m[0];
            if (!preg_match('/\bdata-(?:litespeed-)?src\s*=\s*(["\'])(.*?)\1/is', $tag, $dm)) return $tag;
            $real = html_entity_decode($dm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($real === '' || str_starts_with($real, 'data:')) return $tag;
            if (preg_match('/(?<![-\w])src\s*=\s*(["\'])(?!data:)([^"\']*)\1/is', $tag)) return $tag;
            $tag = (string)preg_replace('/(?<![-\w])src\s*=\s*(["\']).*?\1/is', '', $tag);
            $tag = (string)preg_replace('/\s+data-(?:litespeed-)?src(?:set)?\s*=\s*(["\']).*?\1/is', '', $tag);
            return (string)preg_replace('/<img\b/i', '<img src="' . htmlspecialchars($real, ENT_QUOTES, 'UTF-8') . '"', $tag, 1);
        }, $html);
    }

    private function localizeRetinaLogo(string $html, string $pageUrl): string
    {
        return (string)preg_replace_callback('/\bdata-retina_logo_url\s*=\s*(["\'])(.*?)\1/is', function (array $m) use ($pageUrl): string {
            $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || str_starts_with($url, 'data:')) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $url);
            $local = $this->saveAsset($abs);
            return 'data-retina_logo_url="' . htmlspecialchars($local ?? $url, ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
    }

    private function cleanRegionHtml(string $html, string $pageUrl, string $baseHost): string
    {
        $html = (string)preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        // style blokları Content::clean_body içinde güvenli filtreden geçirilir; burada silinmez.
        $html = $this->stripLazyPlaceholderStyle($html);
        $html = (string)preg_replace('/\s+srcset\s*=\s*(["\']).*?\1/is', '', $html);
        $html = $this->promoteLazyImgs($html);
        $html = $this->localizeRetinaLogo($html, $pageUrl);
        $html = (string)preg_replace_callback('/(?<![-\w])(src)\s*=\s*(["\'])(.*?)\2/is', function (array $m) use ($pageUrl): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || str_starts_with($url, 'data:')) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $url);
            $local = $this->saveAsset($abs);
            return 'src="' . htmlspecialchars($local ?? $url, ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
        $html = (string)preg_replace_callback('/\b(href)\s*=\s*(["\'])(.*?)\2/is', function (array $m) use ($pageUrl, $baseHost): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || str_starts_with($url, '#') || preg_match('#^(mailto:|tel:|sms:|javascript:|data:)#i', $url)) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $url);
            $hp = parse_url($abs);
            if (is_array($hp) && strtolower((string)($hp['host'] ?? '')) === $baseHost) {
                $rawPath = (string)($hp['path'] ?? '/');
                if (preg_match('#/wp-content/uploads/.+\.(?:jpe?g|png|webp|gif|svg|pdf|avif)$#i', $rawPath)) {
                    $localAsset = $this->saveAsset($abs);
                    if ($localAsset !== null) return 'href="' . htmlspecialchars($localAsset, ENT_QUOTES, 'UTF-8') . '"';
                }
                $path = rtrim((string)($hp['path'] ?? '/'), '/');
                if ($path === '') $path = '/';
                if ($path !== '/' && str_contains($path, '/')) {
                    $lastSeg = basename($path);
                    if (isset($this->contentSlugs[$lastSeg])) $path = '/' . $lastSeg;
                }
                return 'href="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"';
            }
            return $m[0];
        }, $html);
        return $html;
    }

    private function extractRegion(\DOMDocument $dom, string $tag, string $pageUrl, string $baseHost): string
    {
        if ($tag === 'header' && $this->adapter !== null) {
            $override = $this->adapter->headerOverride($dom, fn(string $html): string => $this->cleanRegionHtml($html, $pageUrl, $baseHost));
            if ($override !== null) return $override;
        }
        $nodes = $dom->getElementsByTagName($tag);
        if ($nodes->length === 0) return '';
        if ($tag === 'footer') {
            $top = [];
            foreach ($nodes as $candidate) {
                if (!($candidate instanceof \DOMElement)) continue;
                $anc = $candidate->parentNode; $nested = false;
                while ($anc) {
                    if ($anc instanceof \DOMElement && strtolower($anc->tagName) === 'footer') { $nested = true; break; }
                    $anc = $anc->parentNode;
                }
                if (!$nested) $top[] = $candidate;
            }
            if ($top === []) return '';
            if (count($top) > 1) {
                $out = '';
                foreach ($top as $candidate) $out .= $this->cleanRegionHtml((string)$dom->saveHTML($candidate), $pageUrl, $baseHost);
                return $out;
            }
            $node = $top[0];
            return trim($this->cleanRegionHtml((string)$dom->saveHTML($node), $pageUrl, $baseHost));
        }
        $node = null;
        foreach ($nodes as $candidate) {
            if ($candidate instanceof \DOMElement && ($candidate->getAttribute('id') === 'masthead' || $tag === 'footer')) { $node = $candidate; break; }
        }
        if ($node === null) $node = $nodes->item(0);
        if (!$node instanceof \DOMElement) return '';
        $html = (string)$dom->saveHTML($node);
        $html = (string)preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        // style blokları Content::clean_body içinde güvenli filtreden geçirilir; burada silinmez.
        $html = (string)preg_replace('/\s+srcset\s*=\s*(["\']).*?\1/is', '', $html);
        $html = $this->promoteLazyImgs($html);
        $html = $this->localizeRetinaLogo($html, $pageUrl);
        $html = (string)preg_replace_callback('/(?<![-\w])(src)\s*=\s*(["\'])(.*?)\2/is', function (array $m) use ($pageUrl): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || str_starts_with($url, 'data:')) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $url);
            $local = $this->saveAsset($abs);
            return 'src="' . htmlspecialchars($local ?? $url, ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
        $html = (string)preg_replace_callback('/\b(href)\s*=\s*(["\'])(.*?)\2/is', function (array $m) use ($pageUrl, $baseHost): string {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || str_starts_with($url, '#') || preg_match('#^(mailto:|tel:|sms:|javascript:|data:)#i', $url)) return $m[0];
            $abs = $this->resolveUrl($pageUrl, $url);
            $hp = parse_url($abs);
            if (is_array($hp) && strtolower((string)($hp['host'] ?? '')) === $baseHost) {
                $rawPath = (string)($hp['path'] ?? '/');
                if (preg_match('#/wp-content/uploads/.+\.(?:jpe?g|png|webp|gif|svg|pdf|avif)$#i', $rawPath)) {
                    $localAsset = $this->saveAsset($abs);
                    if ($localAsset !== null) return 'href="' . htmlspecialchars($localAsset, ENT_QUOTES, 'UTF-8') . '"';
                }
                $path = (string)($hp['path'] ?? '/');
                $path = rtrim($path, '/') ?: '/';
                return 'href="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"';
            }
            return $m[0];
        }, $html);
        return trim($html);
    }

    private function balanceCssBraces(string $css): string
    {
        $depth = 0; $inComment = false; $quote = ''; $len = strlen($css);
        for ($i = 0; $i < $len; $i++) {
            $c = $css[$i];
            if ($inComment) {
                if ($c === '*' && $i + 1 < $len && $css[$i + 1] === '/') { $inComment = false; $i++; }
                continue;
            }
            if ($quote !== '') {
                if ($c === '\\') { $i++; continue; }
                if ($c === $quote) $quote = '';
                continue;
            }
            if ($c === '/' && $i + 1 < $len && $css[$i + 1] === '*') { $inComment = true; $i++; continue; }
            if ($c === '"' || $c === "'") { $quote = $c; continue; }
            if ($c === '{') $depth++;
            elseif ($c === '}' && $depth > 0) $depth--;
        }
        if ($depth > 0) $css .= str_repeat('}', $depth);
        return $css;
    }

    private function rewriteCss(string $css, string $cssUrl, bool $allowGoogleFonts = false): string
    {
        return (string)preg_replace_callback('/url\(([^)]+)\)/i', function (array $m) use ($cssUrl, $allowGoogleFonts): string {
            $raw = trim($m[1]);
            $raw = trim($raw, "\"'");
            if ($raw === '' || str_starts_with($raw, 'data:') || str_starts_with($raw, '#')) return $m[0];
            $abs = str_starts_with($raw, '//') ? 'https:' . $raw : $this->resolveUrl($cssUrl, $raw);
            $host = strtolower((string)parse_url($abs, PHP_URL_HOST));
            if ($host === '' || str_contains($host, 'fonts.googleapis.com')) return $m[0];
            if (!$allowGoogleFonts && str_contains($host, 'fonts.gstatic.com')) return $m[0];
            $local = $this->saveAsset($abs);
            return $local !== null ? 'url("' . $local . '")' : $m[0];
        }, $css);
    }

    private function saveAsset(string $url): ?string
    {
        if (isset($this->assetMap[$url])) return $this->assetMap[$url];
        $path = (string)parse_url($url, PHP_URL_PATH);
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $path = (string)preg_replace('#/+#', '/', $path);
        $segs = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '') continue;
            $seg = rawurldecode($seg);
            if (!mb_check_encoding($seg, 'UTF-8')) $seg = (string)@iconv('UTF-8', 'UTF-8//IGNORE', $seg);
            $seg = strtr($seg, ['ç'=>'c','Ç'=>'C','ğ'=>'g','Ğ'=>'G','ı'=>'i','İ'=>'I','ö'=>'o','Ö'=>'O','ş'=>'s','Ş'=>'S','ü'=>'u','Ü'=>'U','â'=>'a','Â'=>'A','î'=>'i','Î'=>'I','û'=>'u','Û'=>'U']);
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $seg);
            if (is_string($ascii) && $ascii !== '') $seg = $ascii;
            $seg = (string)preg_replace('/[^A-Za-z0-9._@-]+/', '-', $seg);
            $seg = trim($seg, '-.');
            if ($seg === '') $seg = '_';
            $segs[] = $seg;
        }
        $path = implode('/', $segs);
        if ($path === '' || str_contains($path, '..')) return null;
        $dest = $this->themeDir() . '/assets/captured/' . $path;
        if (!is_file($dest)) {
            $bytes = ($this->fetcher)($url);
            if (!is_string($bytes) || $bytes === '') { $this->warnings[] = 'Varlik alinamadi: ' . $url; return null; }
            if (strlen($bytes) > self::MAX_ASSET_BYTES) { $this->warnings[] = 'Varlik cok buyuk: ' . $url; return null; }
            $this->downloadedBytes += strlen($bytes);
            // Uzantisiz kaynak (or. Gravatar /avatar/<hash>) icin MIME'dan uzanti turet.
            if (!preg_match('/\.(png|jpe?g|gif|webp|svg|ico|woff2?|ttf|otf|eot|css|js)$/i', $path)) {
                $mime = '';
                $info = @getimagesizefromstring($bytes);
                if (is_array($info) && !empty($info['mime'])) $mime = (string)$info['mime'];
                elseif (function_exists('finfo_open')) {
                    $fi = @finfo_open(FILEINFO_MIME_TYPE);
                    if ($fi !== false) { $mime = (string)@finfo_buffer($fi, $bytes); @finfo_close($fi); }
                }
                $extMap = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/gif' => '.gif', 'image/webp' => '.webp', 'image/svg+xml' => '.svg', 'image/x-icon' => '.ico', 'font/woff2' => '.woff2', 'font/woff' => '.woff', 'font/ttf' => '.ttf', 'font/otf' => '.otf', 'application/font-woff' => '.woff'];
                if (isset($extMap[$mime])) { $path .= $extMap[$mime]; $dest .= $extMap[$mime]; }
            }
            $this->ensureDir(dirname($dest));
            file_put_contents($dest, $bytes);
        }
        return $this->assetMap[$url] = '/assets/captured/' . $path;
    }

    private function domain(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $dom;
    }

    private function resolveUrl(string $base, string $href): string
    {
        $href = trim($href);
        if (str_starts_with($href, '//')) {
            $scheme = (string)(parse_url($base, PHP_URL_SCHEME) ?: 'https');
            return $scheme . ':' . $href;
        }
        if (preg_match('#^https?://#i', $href)) return $href;
        $p = parse_url($base);
        $scheme = (string)($p['scheme'] ?? 'https');
        $host = (string)($p['host'] ?? '');
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        if (str_starts_with($href, '//')) return $scheme . ':' . $href;
        if (str_starts_with($href, '/')) return $scheme . '://' . $host . $port . $href;
        $basePath = (string)($p['path'] ?? '/');
        $dir = substr($basePath, 0, (int)strrpos($basePath, '/') + 1);
        return $scheme . '://' . $host . $port . $this->normalizePath($dir . $href);
    }

    private function normalizePath(string $path): string
    {
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($out); continue; }
            $out[] = $seg;
        }
        return '/' . implode('/', $out);
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dizin olusturulamadi: ' . $dir);
        }
    }

    private function themeDir(): string
    {
        return $this->themeDir;
    }

    private function httpGet(string $url): ?string
    {
        $p = parse_url($url);
        if (!is_array($p) || !in_array(strtolower((string)($p['scheme'] ?? '')), ['http', 'https'], true)) return null;
        if (!$this->allowLocalSource) {
            if (strtolower((string)$p['scheme']) === 'http') {
                $url = 'https://' . substr($url, 7);
                $p = parse_url($url);
                if (!is_array($p)) return null;
            }
            $host = strtolower((string)($p['host'] ?? ''));
            if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) return null;
            $ips = gethostbynamel($host) ?: [];
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
            }
        }
        $ch = curl_init($url);
        if ($ch === false) return null;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 HayOS-ThemeCapture/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ($res !== false && $code === 200) ? (string)$res : null;
    }
}
