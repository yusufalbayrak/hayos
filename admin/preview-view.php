<?php
// Unsaved editor preview rendered by the single active uploaded theme.
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
requireAuth();
require_once __DIR__ . '/lib/ThemeRepository.php';
require_once __DIR__ . '/lib/ThemeRenderer.php';
require_once __DIR__ . '/lib/ThemePublisher.php';

$preview = basename((string)($_GET['p'] ?? ''));
if (!preg_match('/^preview-([a-f0-9]{24})\.html$/', $preview, $match)) {
    http_response_code(404);
    exit('Önizleme bulunamadı.');
}
$previewToken = $preview;
$path = (string)$config['paths']['storage'] . '/cache/previews/' . $match[1] . '.json';
if (!is_file($path) || filemtime($path) < time() - 15 * 60) {
    http_response_code(404);
    exit('Önizlemenin süresi dolmuş.');
}
$draft = json_decode((string)file_get_contents($path), true);
if (!is_array($draft)) {
    http_response_code(500);
    exit('Önizleme verisi bozuk.');
}

$repo = new ThemeRepository($pdo, (string)$config['paths']['themes_dir']);
$theme = $repo->getActive();
if (!$theme || !is_dir((string)$theme['storage_path'])) {
    http_response_code(409);
    exit('Önizleme için etkin tema yok.');
}
$manifest = json_decode((string)$theme['manifest_json'], true);
if (!is_array($manifest) || empty($manifest['templates']['post'])) {
    http_response_code(500);
    exit('Etkin temanın yazı şablonu yok.');
}

$renderer = new ThemeRenderer((string)$theme['storage_path']);
$renderer->setPhpEnabled(!empty($manifest['php_enabled']) && ($config['features']['theme_php'] ?? false));
$publisher = new ThemePublisher($pdo, (string)$config['paths']['public'], (string)$config['paths']['releases_dir'], $renderer, $repo, $config);
$data = $publisher->collectSiteData();
$domain = (string)$data['site']['domain'];

// Cerceve ici gezinme (?p=JETON&f=sayfa.html): taslak icindeki menuye tiklaninca
// theme-assets 404'une (beyaz ekran) degil, etkin temanin ilgili dosyasina gidilir.
// Ornek veriyle sunucu-render (canli cerceve f= deseni); jeton + yol korumali.
$navFile = (string)($_GET['f'] ?? '');
$navFile = (string)explode('#', (string)explode('?', $navFile, 2)[0], 2)[0];
if ($navFile !== '') {
    $navOk = !str_contains($navFile, '..') && !str_starts_with($navFile, '/')
        && preg_match('#^[A-Za-z0-9._/-]{1,120}$#', $navFile) === 1
        && strtolower(substr($navFile, -5)) === '.html';
    $navHtml = '';
    if ($navOk) {
        try {
            $navRenderer = new ThemeRenderer((string)$theme['storage_path']);
            $navRenderer->setPhpEnabled(!empty($manifest['php_enabled']) && ($config['features']['theme_php'] ?? false));
            $navRenderer->setData(ThemeRenderer::sampleData());
            $navHtml = $navRenderer->render($navFile);
        } catch (Throwable $e) {
            $navHtml = '';
        }
    }
    if ($navHtml === '') {
        http_response_code(404);
        exit('Bulunamadı.');
    }
    outputPreviewDoc(previewRewriteDocLinks($navHtml, $previewToken), $theme);
}

// Sayfa onizleme: standart sayfa page.html ile, tam belge govdenin kendisiyle.
if (($draft['kind'] ?? 'post') === 'page') {
    if (empty($manifest['templates']['page'])) {
        http_response_code(500);
        exit('Etkin temanın sayfa şablonu yok.');
    }
    $slug = (string)($draft['slug'] ?? 'taslak-sayfa-onizleme');
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) $slug = 'taslak-sayfa-onizleme';
    $pageTitle = (string)($draft['title'] ?? 'Taslak önizleme');
    $pageDesc = (string)($draft['descr'] ?? '');
    $data['page'] = array_merge((array)$data['page'], [
        'title' => $pageTitle,
        'description' => $pageDesc,
        'canonical' => $domain . '/' . $slug . '.html',
        'body' => (string)($draft['body'] ?? ''),
        'cover_image' => (string)($draft['cover_image'] ?? ''),
        'cover_alt' => (string)($draft['cover_alt'] ?? ''),
    ]);
    $renderer->setData($data);
    try {
        if (($draft['template'] ?? 'standard') === 'document') {
            $html = $renderer->renderString((string)($draft['body'] ?? ''));
        } else {
            $html = $renderer->render((string)$manifest['templates']['page']);
        }
    } catch (Throwable $e) {
        error_log('page preview: ' . $e->getMessage());
        http_response_code(500);
        exit('Önizleme oluşturulamadı.');
    }
    $base = '/admin/theme-assets/' . rawurlencode((string)$theme['slug']) . '/' . rawurlencode((string)$theme['version']) . '/';
    $html = (string)preg_replace('/<base\b[^>]*>/i', '', $html);
    $html = (string)preg_replace('/<head(\s[^>]*)?>/i', '$0<base href="' . htmlspecialchars($base, ENT_QUOTES, 'UTF-8') . '">', $html, 1);
    outputPreviewDoc(previewRewriteDocLinks($html, $previewToken), $theme);
}

$post = $publisher->enrichPost([
    'id' => 0,
    'slug' => 'taslak-onizleme',
    'file' => 'article-taslak-onizleme.html',
    'title' => (string)($draft['title'] ?? 'Taslak önizleme'),
    'descr' => (string)($draft['descr'] ?? ''),
    'ozet' => (string)($draft['ozet'] ?? ''),
    'body' => (string)($draft['body'] ?? ''),
    'faq' => $draft['faq'] ?? [],
    'category' => (string)($draft['category'] ?? 'Genel'),
    'cover_alt' => (string)($draft['cover_alt'] ?? ''),
    'cover_image' => (string)($draft['cover_image'] ?? ''),
    'published_at' => date('Y-m-d H:i:s'),
    'reading_min' => 1,
], $domain);
$data['post'] = $post;
$data['related_posts'] = array_slice((array)$data['posts'], 0, 3);
$data['page'] = array_merge((array)$data['page'], [
    'title' => $post['title'],
    'description' => $post['description'],
    'canonical' => $post['url'],
]);
$renderer->setData($data);

try {
    $html = $renderer->render((string)$manifest['templates']['post']);
} catch (Throwable $e) {
    error_log('draft preview: ' . $e->getMessage());
    http_response_code(500);
    exit('Önizleme oluşturulamadı.');
}

$base = '/admin/theme-assets/' . rawurlencode((string)$theme['slug']) . '/' . rawurlencode((string)$theme['version']) . '/';
$html = (string)preg_replace('/<base\b[^>]*>/i', '', $html);
$html = (string)preg_replace('/<head(\s[^>]*)?>/i', '$0<base href="' . htmlspecialchars($base, ENT_QUOTES, 'UTF-8') . '">', $html, 1);
outputPreviewDoc(previewRewriteDocLinks($html, $previewToken), $theme);

/**
 * Onizleme belgesini guvenli basliklarla gonderir (tek cikti hatti).
 */
function outputPreviewDoc(string $html, array $theme): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Security-Policy: default-src \'none\'; img-src \'self\' data: https:; style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com; font-src \'self\' data: https://fonts.gstatic.com; script-src \'none\'; connect-src \'none\'; form-action \'none\'; object-src \'none\'; base-uri \'self\'; frame-ancestors \'self\'');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    echo $html;
    exit;
}

/**
 * Belge ici gezinme baglanti donusumu (beyaz 404 korumasi): site-ici .html
 * baglantilar ayni onizleme jetonuna ?p=&f= ile yazilir; harici baglantilar
 * yeni sekmede acilir.
 */
function previewRewriteDocLinks(string $html, string $previewToken): string
{
    $base = '/admin/preview-view.php?p=' . $previewToken . '&f=';
    $html = (string)preg_replace_callback(
        '/<a\b[^>]*\bhref\s*=\s*(["\'])(\/{0,2})([A-Za-z0-9._\/-]+\.html)((?:\?[^"\']*)?)((?:#[^"\']*)?)\1[^>]*>/i',
        static function (array $m) use ($base): string {
            // Gruplar: 1=tirnak, 2=egik cizgi one, 3=dosya, 4=sorgu, 5=parca.
            if ($m[2] === '//' || str_contains($m[3], '..')) return $m[0];
            $url = $base . $m[3] . $m[5];
            return (string)preg_replace('/\bhref\s*=\s*(["\']).*?\1/i', 'href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"', $m[0], 1);
        },
        $html
    );
    $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqHost = (string)preg_replace('/:\d+$/', '', $reqHost);
    $html = (string)preg_replace_callback(
        '/<a\b[^>]*\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1[^>]*>/i',
        static function (array $m) use ($reqHost): string {
            $tag = $m[0];
            $host = strtolower((string)(parse_url($m[2], PHP_URL_HOST) ?? ''));
            if ($host === '' || ($reqHost !== '' && hash_equals($reqHost, $host))) return $tag;
            if (stripos($tag, 'target=') === false) $tag = (string)preg_replace('/<a\b/i', '<a target="_blank"', $tag, 1);
            if (stripos($tag, 'rel=') === false) $tag = (string)preg_replace('/<a\b/i', '<a rel="noopener"', $tag, 1);
            return $tag;
        },
        $html
    );
    return $html;
}
