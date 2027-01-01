<?php
// GEO varliklari: yayin cikitisindan llms.txt ve llms-full.txt uretir.
// AI asistanlari/arama motorlari icin makine okunur site ozeti:
// site adi + aciklama + sayfa baglantilari (llms.txt) ve tam metin (llms-full.txt).
declare(strict_types=1);

final class GeoAssets
{
    public const MAX_PAGE_TEXT = 4000;
    public const MAX_FULL_BYTES = 200000;

    /**
     * Release klasorundeki tam HTML belgelerinden llms iceriklerini uretir.
     * 404.html, noindex sayfalar ve tema parcalari dahil edilmez.
     * @return array{llms:string,full:string,pages:int}
     */
    public static function build(string $releasePath, string $domain, string $siteName = '', string $siteDesc = ''): array
    {
        $root = realpath($releasePath);
        if ($root === false || !is_dir($root)) return ['llms' => '', 'full' => '', 'pages' => 0];
        $base = rtrim(trim($domain), '/');
        $name = trim($siteName) !== '' ? trim($siteName) : (string)(parse_url($base, PHP_URL_HOST) ?: 'Site');
        $desc = trim($siteDesc);

        $items = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#(^|/)(assets|blocks|\.)#', $rel) || $rel === '404.html') continue;
            $html = (string)@file_get_contents($file->getPathname());
            if (!preg_match('/<html[\s>]/i', $html)) continue;
            $meta = self::pageMeta($html);
            if ($meta['noindex']) continue;
            $path = self::urlPath($rel);
            $items[] = [
                'rel' => $rel,
                'path' => $path,
                'url' => $base !== '' ? $base . $path : $path,
                'title' => $meta['title'] !== '' ? $meta['title'] : $path,
                'desc' => $meta['desc'],
                'text' => $meta['text'],
            ];
        }
        usort($items, static function (array $a, array $b): int {
            if ($a['rel'] === 'index.html') return -1;
            if ($b['rel'] === 'index.html') return 1;
            return strcmp($a['path'], $b['path']);
        });

        $md = static fn(string $s): string => trim((string)preg_replace('/[\r\n]+/', ' ', $s));
        $llms = '# ' . $md($name) . "\n";
        if ($desc !== '') $llms .= '> ' . $md($desc) . "\n";
        $llms .= "\n## Sayfalar\n";
        $full = '# ' . $md($name) . "\n";
        if ($desc !== '') $full .= '> ' . $md($desc) . "\n";
        $full .= "\n---\n";
        foreach ($items as $i) {
            $line = '- [' . Str_replace([']', '['], [')', '('], $md($i['title'])) . '](' . $i['url'] . ')';
            if ($i['desc'] !== '') $line .= ': ' . $md($i['desc']);
            $llms .= $line . "\n";
            if (strlen($full) < self::MAX_FULL_BYTES) {
                $text = $i['text'];
                if (mb_strlen($text) > self::MAX_PAGE_TEXT) $text = mb_substr($text, 0, self::MAX_PAGE_TEXT) . '…';
                $full .= "\n## " . $md($i['title']) . "\nURL: " . $i['url'] . "\n";
                if ($i['desc'] !== '') $full .= $md($i['desc']) . "\n";
                if ($text !== '') $full .= "\n" . $text . "\n";
            }
        }
        return ['llms' => $llms, 'full' => $full, 'pages' => count($items)];
    }

    /**
     * Release klasorune llms.txt + llms-full.txt yazar. Site arama
     * motorlarina kapaliysa (closed) yazilmaz.
     * @return array{written:bool,pages:int,llms_bytes:int,full_bytes:int}
     */
    public static function write(string $releasePath, string $domain, string $siteName = '', string $siteDesc = '', bool $closed = false): array
    {
        if ($closed) return ['written' => false, 'pages' => 0, 'llms_bytes' => 0, 'full_bytes' => 0];
        $built = self::build($releasePath, $domain, $siteName, $siteDesc);
        if ($built['pages'] === 0 || $built['llms'] === '') return ['written' => false, 'pages' => 0, 'llms_bytes' => 0, 'full_bytes' => 0];
        $r = rtrim($releasePath, '/');
        @file_put_contents($r . '/llms.txt', $built['llms'], LOCK_EX);
        @file_put_contents($r . '/llms-full.txt', $built['full'], LOCK_EX);
        return ['written' => true, 'pages' => $built['pages'], 'llms_bytes' => strlen($built['llms']), 'full_bytes' => strlen($built['full'])];
    }

    public static function urlPath(string $rel): string
    {
        $rel = ltrim($rel, '/');
        $noext = (string)preg_replace('/\.html?$/i', '', $rel);
        if ($noext === 'index') return '/';
        if (str_ends_with($noext, '/index')) return '/' . substr($noext, 0, -6);
        return '/' . $noext;
    }

    /** @return array{title:string,desc:string,noindex:bool,text:string} */
    private static function pageMeta(string $html): array
    {
        $title = '';
        $desc = '';
        $noindex = false;
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        if (@$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET)) {
            $xp = new DOMXPath($dom);
            $t = $xp->query('//head/title');
            if ($t && $t->length > 0) $title = trim((string)preg_replace('/\s+/u', ' ', (string)$t->item(0)->textContent));
            foreach ($xp->query('//head/meta') as $m) {
                if (strtolower(trim((string)$m->getAttribute('name'))) === 'description') {
                    $desc = trim((string)preg_replace('/\s+/u', ' ', (string)$m->getAttribute('content')));
                }
                if (strtolower(trim((string)$m->getAttribute('name'))) === 'robots' && stripos((string)$m->getAttribute('content'), 'noindex') !== false) $noindex = true;
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($title === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) $title = trim((string)preg_replace('/\s+/u', ' ', strip_tags($m[1])));
        $body = preg_match('#<body\b[^>]*>(.*?)</body>#is', $html, $bm) ? $bm[1] : $html;
        $body = (string)preg_replace('#<(script|style|noscript|svg|nav|header|footer|aside)\b[^>]*>.*?</\1>#is', ' ', $body);
        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        return ['title' => $title, 'desc' => $desc, 'noindex' => $noindex, 'text' => $text];
    }
}
