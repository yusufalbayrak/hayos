<?php
/**
 * AIThemeAdaptor - Tek-dosya AI temasini gecerli bir HayOS paketine donusturur.
 *
 * Girdi: tek bir .html dosyasi (AI tarafindan uretilmis tam statik sayfa).
 * Cikti: gecerli HayOS tema paketi dizini:
 *   - theme.json (schema v1, templates/blocks/assets haritali)
 *   - index.html / posts.html / post.html / 404.html / page.html
 *     (ISKELET KURALINA uyar: tam dokuman; tekrar eden bolumleri
 *      {{{ blocks.* }}} cagrisiyla cagirir)
 *   - blocks/{header,hero,features,content,cta,testimonials,contact,footer}.html
 *     (yalnizca govdede algilanan roller; iskelet icermez)
 *   - assets/css/style.css (head icindeki <style> govdesi birlesimi)
 *   - assets/js/main.js (yayin sonuna eklenecek script govdesi)
 *
 * Bolumleme DOM tabanlidir (guvenilmez girdi yine de ThemeValidator ile
 * yeniden taranir; bu sinif kendi dogrulamasini yapmaz).
 */
declare(strict_types=1);

class AIThemeAdaptor
{
    public const BLOCK_ORDER = ['header', 'hero', 'features', 'content', 'cta', 'testimonials', 'contact', 'footer'];

    /** Rol => class/id/isim desenleri (ilk eslesen rol kazanir). */
    private const ROLE_PATTERNS = [
        'header' => [
            '/^(header|head|top-?bar|navbar|navigation|nav)$/i',
            '/(^|[\s\-_])(header|top-?bar|navbar|navigation)([\s\-_]|$)/i',
        ],
        'footer' => [
            '/^(footer|foot|colophon|bottom)$/i',
            '/(^|[\s\-_])(footer|colophon)([\s\-_]|$)/i',
        ],
        'hero' => [
            '/^(hero|banner|intro|welcome|landing|jumbotron|main-visual)$/i',
            '/(^|[\s\-_])(hero|banner|hero-?section)([\s\-_]|$)/i',
        ],
        'features' => [
            '/^(features|services|capabilities|offerings|grid|products|benefits)$/i',
            '/(^|[\s\-_])(features|services|offerings|benefits)([\s\-_]|$)/i',
        ],
        'cta' => [
            '/^(cta|call[- ]?to[- ]?action|newsletter|subscribe|join)$/i',
            '/(^|[\s\-_])(cta|call[- ]?to[- ]?action|newsletter|subscribe)([\s\-_]|$)/i',
        ],
        'testimonials' => [
            '/^(testimonials?|reviews?|quotes|wall[- ]?of[- ]?love|feedback)$/i',
            '/(^|[\s\-_])(testimonials?|reviews?|feedback)([\s\-_]|$)/i',
        ],
        'contact' => [
            '/^(contact|iletisim|reach|location|map|address|form)$/i',
            '/(^|[\s\-_])(contact|iletisim|reach|location|form)([\s\-_]|$)/i',
        ],
        'content' => [
            '/^(content|about|hakkimda|about-?me|story|info|main|body|section)$/i',
            '/(^|[\s\-_])(content|about|hakkimda|about-?me|story)([\s\-_]|$)/i',
        ],
    ];

    private string $outDir = '';
    /** @var array<string,string> role => html */
    private array $blocks = [];
    private string $css = '';
    private string $js = '';
    private bool $hasScript = false;
    /** @var array<int,bool> rol kesilen DOM elementlerinin spl_object_id'leri */
    private array $roleRootIds = [];
    /** @var list<string> uyari mesajlari */
    private array $warnings = [];

    /**
     * @return array{ok:bool, dir?:string, slug?:string, manifest?:array, warnings?:list<string>, error?:string}
     */
    public function convert(string $html, string $originalName = ''): array
    {
        $this->warnings = [];
        $this->roleRootIds = [];
        if (trim($html) === '') {
            return ['ok' => false, 'error' => 'EMPTY_HTML', 'warnings' => []];
        }

        $this->outDir = sys_get_temp_dir() . '/ai_adaptor_' . bin2hex(random_bytes(8));
        mkdir($this->outDir, 0700, true);

        $hex = preg_match('/<meta[^>]+charset=(["\']?)utf-?8\1/i', $html) || preg_match('/<meta[^>]+content=["\'][^"\']*charset=utf-?8/i', $html);
        if (!$hex) {
            // DOMDocument 8-bit varsayiyor; UTF-8 BOM benzeri vekil basligayla zorla.
            $html = '<?xml encoding="utf-8"?>' . $html;
        }
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML($html, LIBXML_HTML_NODEFDTD | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            $this->cleanup();
            return ['ok' => false, 'error' => 'HTML_PARSE_FAILED', 'warnings' => $this->warnings];
        }

        // xml BOM saticisini kaldir.
        foreach ($dom->childNodes as $c) {
            if ($c instanceof DOMProcessingInstruction) {
                $dom->removeChild($c);
                break;
            }
        }

        // 1) Head: <style> -> css, title/meta korunur.
        $head = $dom->getElementsByTagName('head')->item(0);
        $headCss = '';
        if ($head instanceof DOMElement) {
            foreach (iterator_to_array($head->getElementsByTagName('style')) as $styleEl) {
                $headCss .= "\n" . $this->textOrInner($styleEl);
                $styleEl->parentNode?->removeChild($styleEl);
            }
            // Dis stil baglantilari bos kalmis olabilir; kalani koru.
        }
        $this->css = trim($headCss);

        // 2) Govde bolumleme.
        $body = $dom->getElementsByTagName('body')->item(0);
        $content = '';
        if ($body instanceof DOMElement) {
            // main/body fark etmez: walk() icinde <main> elementi recurslanir,
            // header/footer body seviyesinde kaldigi icin root DAIma body olur.
            $content = $this->walk($dom, $body);
            // Root elementin kendi disindaki script'leri topla/paketle.
            $this->collectScripts($dom, $body);
        } elseif ($dom->documentElement) {
            $content = $this->walk($dom, $dom->documentElement);
        }

        if ($this->blocks === [] && trim($content) === '') {
            $this->cleanup();
            return ['ok' => false, 'error' => 'NO_SECTIONS', 'warnings' => $this->warnings];
        }

        // Mebi/content rolune dusen govde.
        if (trim($content) !== '') {
            $this->blocks['content'] = trim((string)($this->blocks['content'] ?? '')) . $content;
        }

        foreach (self::BLOCK_ORDER as $role) {
            if (isset($this->blocks[$role]) && trim($this->blocks[$role]) !== '') {
                $this->blocks[$role] = trim($this->blocks[$role]);
            } else {
                unset($this->blocks[$role]);
            }
        }

        // 3) Assets.
        if ($this->css !== '') {
            mkdir($this->outDir . '/assets/css', 0755, true);
            file_put_contents($this->outDir . '/assets/css/style.css', $this->css, LOCK_EX);
        }
        if ($this->hasScript && $this->js !== '') {
            mkdir($this->outDir . '/assets/js', 0755, true);
            file_put_contents($this->outDir . '/assets/js/main.js', $this->js, LOCK_EX);
        }

        // 4) Bloklar.
        mkdir($this->outDir . '/blocks', 0755, true);
        foreach ($this->blocks as $role => $html) {
            file_put_contents($this->outDir . '/blocks/' . $role . '.html', $html, LOCK_EX);
        }

        // 5) Sablonlar.
        $this->writeSkeletons();

        // 6) Manifest.
        $slug = $this->slugOf($originalName);
        $templateOrder = ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html', 'page' => 'page.html'];
        $blocksMap = [];
        foreach ($this->blocks as $role => $_) {
            $blocksMap[$role] = 'blocks/' . $role . '.html';
        }
        $manifest = [
            'schema_version' => 1,
            'name' => ucwords(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'version' => '1.0.0',
            'author' => '',
            'description' => 'AI tek-dosya temadan uyarlanmistir.',
            'engine' => 'mustache',
            'templates' => $templateOrder,
            'blocks' => $blocksMap,
            'scripts_enabled' => $this->hasScript,
            'php_enabled' => false,
        ];
        if ($this->css !== '') {
            $manifest['assets'] = ['assets/css/style.css'];
            if ($this->hasScript) $manifest['assets'][] = 'assets/js/main.js';
        } elseif ($this->hasScript) {
            $manifest['assets'] = ['assets/js/main.js'];
        }
        file_put_contents(
            $this->outDir . '/theme.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        return [
            'ok' => true,
            'dir' => $this->outDir,
            'slug' => $slug,
            'manifest' => $manifest,
            'warnings' => $this->warnings,
        ];
    }

    public function cleanup(): void
    {
        if ($this->outDir === '' || !is_dir($this->outDir)) return;
        if (str_starts_with($this->outDir, sys_get_temp_dir()) === false) return;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->outDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            if ($f->isLink() || $f->isFile() || $f->isDir()) {
                @unlink($f->getPathname());
            }
        }
        @rmdir($this->outDir);
        $this->outDir = '';
    }

    /** Govde agacini yurur, elementleri rollere dagitir; ayrisamayan saptir. */
    private function walk(DOMDocument $dom, DOMElement $scope): string
    {
        $leftover = '';
        foreach ($scope->childNodes as $node) {
            if ($node instanceof DOMText) {
                $t = preg_replace('/\s+/u', ' ', $node->nodeValue ?? '');
                if ($t !== null && trim($t) !== '') $leftover .= htmlspecialchars(trim($t), ENT_QUOTES, 'UTF-8');
                continue;
            }
            if (!($node instanceof DOMElement)) continue;
            $tag = strtolower((string)$node->tagName);
            if ($tag === 'script' || $tag === 'style' || $tag === 'noscript') continue;
            if ($tag === 'main' && $node !== $scope) {
                $leftover .= $this->walk($dom, $node);
                continue;
            }
            $role = $this->roleOf($node);
            // Thema form kurali: sablon formlari yalnizca
            // method=post action=/api/contact kullanabilir. AI tek-dosya
            // temalarinin relative .html action'lari validator'den gelir
            // (XSS_RISK); adaptor cikisini her zaman gecerli uca baglar.
            if ($tag === 'form' || $role === 'contact') {
                foreach ($node->getElementsByTagName('form') as $form) {
                    $form->setAttribute('method', 'post');
                    $form->setAttribute('action', '/api/contact');
                }
            }
            $html = $this->nodeHtml($dom, $node);
            if ($role !== null) {
                // Rol kesilen elementin GOVDESINDEKI script'ler blok HTML'inde
                // satir icidir; main.js'e tekrarlanmasin diye izlenir (cift calisma).
                $this->roleRootIds[spl_object_id($node)] = true;
                $this->blocks[$role] = trim((string)($this->blocks[$role] ?? '')) . "\n" . $html;
                continue;
            }
            // Sariici kapsayicilar (container/wrapper/section) icini recurse et.
            if (in_array($tag, ['div', 'section', 'article', 'header', 'footer'], true) && $this->hasElementChildren($node)) {
                $inner = $this->walk($dom, $node);
                if ($inner !== '') {
                    $leftover .= $inner;
                }
                continue;
            }
            // Anlamsiz <h1>/<p>/<img> vs govde saptiri.
            $leftover .= "\n" . $html;
        }
        return $leftover;
    }

    private function roleOf(DOMElement $node): ?string
    {
        $tag = strtolower((string)$node->tagName);
        $id = strtolower((string)$node->getAttribute('id'));
        $class = strtolower((string)$node->getAttribute('class'));
        $data = strtolower((string)$node->getAttribute('data-section'));
        $probe = trim($tag . ' ' . $id . ' ' . $class . ' ' . $data);

        // Etiket kisa devresi: <header> / <footer> kesin roldur.
        if ($tag === 'header') return 'header';
        if ($tag === 'footer') return 'footer';
        if ($tag === 'nav') return 'header';
        if ($tag === 'form') return 'contact';

        foreach (self::ROLE_PATTERNS as $role => $patterns) {
            foreach ($patterns as $re) {
                if (preg_match($re, $probe)) return $role;
            }
        }
        return null;
    }

    private function nodeHtml(DOMDocument $dom, DOMElement $node): string
    {
        $html = $dom->saveHTML($node);
        return is_string($html) ? trim($html) : '';
    }

    private function textOrInner(DOMElement $el): string
    {
        return (string)$el->nodeValue;
    }

    private function hasElementChildren(DOMElement $node): bool
    {
        foreach ($node->childNodes as $c) {
            if ($c instanceof DOMElement) return true;
        }
        return false;
    }

    /** Body'deki script iceriklerini /assets/js/main.js icin topla. */
    private function collectScripts(DOMDocument $dom, DOMElement $body): void
    {
        foreach (iterator_to_array($body->getElementsByTagName('script')) as $s) {
            $type = (string)$s->getAttribute('type');
            if ($type !== '' && strtolower($type) !== 'text/javascript' && strtolower($type) !== 'module') {
                continue; // JSON-LD vb. govdeyle birlikte ciktiya gecer; ayri tutulmaz.
            }
            // Rol kesilen blok GOVDESINDEKI script'ler o blok html'inde satir icidir.
            // Burada main.js'e ABC tekrarlanirsa ayni kod iki kez calisir; atlanir.
            $ancestor = $s->parentNode;
            $insideBlock = false;
            while ($ancestor instanceof DOMElement) {
                if (isset($this->roleRootIds[spl_object_id($ancestor)])) {
                    $insideBlock = true;
                    break;
                }
                $ancestor = $ancestor->parentNode;
            }
            if ($insideBlock) continue;
            $src = (string)$s->getAttribute('src');
            if ($src !== '') {
                $this->hasScript = true;
                $this->warnings[] = 'Harici script baglantisi korundu: ' . $src;
                continue;
            }
            $code = (string)$s->nodeValue;
            if (trim($code) !== '') {
                $this->js .= "\n" . trim($code);
                $this->hasScript = true;
            }
        }
        $this->js = trim($this->js);
    }

    private function writeSkeletons(): void
    {
        $cssLink = $this->css !== '' ? '<link rel="stylesheet" href="assets/css/style.css">' : '';
        $jsScript = $this->hasScript && $this->js !== '' ? '<script src="assets/js/main.js" defer></script>' : '';

        $head = static fn(string $title): string =>
            "<!doctype html>\n<html lang=\"tr\">\n<head>\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n"
            . '<title>' . $title . '</title>' . "\n"
            . $cssLink . "\n"
            . "<meta name=\"description\" content=\"{{ site.description }}\">\n"
            . "</head>\n";

        $blockCalls = function (): string {
            $acc = '';
            foreach (self::BLOCK_ORDER as $role) {
                if (isset($this->blocks[$role])) $acc .= "{{{ blocks.$role }}}\n";
            }
            return $acc;
        };

        $jsScriptAtEnd = $jsScript !== '' ? "\n" . $jsScript : '';

        // index.html - blog anasayfasi: bolumler + yazi listesi.
        $index = $head('{{ site.name }}') . "<body>\n"
            . $blockCalls()
            . '<section class="posts-list" aria-label="Yazilar">' . "\n"
            . "{{#posts}}\n<article>\n<h2><a href=\"{{ url }}\">{{ title }}</a></h2>\n<p>{{ description }}</p>\n</article>\n{{/posts}}\n"
            . "{{^posts}}\n<p>Hen&uuml;z yaz&#305; yok.</p>\n{{/posts}}\n"
            . "</section>\n"
            . $jsScriptAtEnd
            . "</body>\n</html>\n";

        // posts.html - yazi listesi sayfasi (yayinda notlar.html).
        $posts = $head('{{ site.name }}') . "<body>\n"
            . $blockCalls()
            . '<main>' . "\n"
            . '<h1>{{ page.title }}</h1>' . "\n"
            . '<p>{{ page.description }}</p>' . "\n"
            . "{{#posts}}\n<article>\n<h2><a href=\"{{ url }}\">{{ title }}</a></h2>\n<p>{{ description }}</p>\n</article>\n{{/posts}}\n"
            . "{{^posts}}\n<p>Hen&uuml;z yaz&#305; yok.</p>\n{{/posts}}\n"
            . "</main>\n"
            . $jsScriptAtEnd
            . "</body>\n</html>\n";

        // post.html - tek yazi detayi.
        $post = $head('{{ post.title }}') . "<body>\n"
            . $blockCalls()
            . '<main>' . "\n"
            . '<h1>{{ post.title }}</h1>' . "\n"
            . '<time datetime="{{ post.published_at_formatted }}">{{ post.published_at_formatted }}</time>' . "\n"
            . '<div class="post-body">{{{ post.body_html }}}</div>' . "\n"
            . '<script type="application/ld+json">{{{ post.json_ld }}}</script>' . "\n"
            . "</main>\n"
            . $jsScriptAtEnd
            . "</body>\n</html>\n";

        // page.html - CMS statik sayfalari.
        $page = $head('{{ page.title }}') . "<body>\n"
            . $blockCalls()
            . '<main>' . "\n"
            . '<h1>{{ page.title }}</h1>' . "\n"
            . '<div class="page-body">{{{ page.body }}}</div>' . "\n"
            . "</main>\n"
            . $jsScriptAtEnd
            . "</body>\n</html>\n";

        // 404.html - statik.
        $nf = "<!doctype html>\n<html lang=\"tr\">\n<head>\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n"
            . '<title>404</title>' . "\n"
            . $cssLink . "\n"
            . "</head>\n<body>\n"
            . $blockCalls()
            . '<main><h1>404</h1><p>Sayfa bulunamad&#305;.</p><p><a href="/">Anasayfa</a></p></main>' . "\n"
            . $jsScriptAtEnd
            . "</body>\n</html>\n";

        file_put_contents($this->outDir . '/index.html', $index, LOCK_EX);
        file_put_contents($this->outDir . '/posts.html', $posts, LOCK_EX);
        file_put_contents($this->outDir . '/post.html', $post, LOCK_EX);
        file_put_contents($this->outDir . '/page.html', $page, LOCK_EX);
        file_put_contents($this->outDir . '/404.html', $nf, LOCK_EX);
    }

    private function slugOf(string $originalName): string
    {
        $base = strtolower((string)pathinfo($originalName !== '' ? $originalName : 'imported-theme', PATHINFO_FILENAME));
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
        return $slug === '' ? 'imported-theme' : $slug;
    }
}