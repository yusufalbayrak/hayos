<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class The7ThemeAdapter extends ThemeAdapter
{
    public function family(): string { return 'the7'; }
    public function bodyAttributes(): string { return ' id="the7-body"'; }
    public function snapshotHtmlFromRow(array $row): string { return (string)($row['the7_page_html'] ?? ''); }

    public function wrapperHtml(string $kind, string $slot, string $mainClass, array $defaults): string
    {
        $mc = $mainClass !== '' ? $mainClass : (string)($defaults[$kind] ?? '');
        if ($mc === '') $mc = 'sidebar-none sidebar-divider-off';
        return '<div id="main" class="' . htmlspecialchars($mc, ENT_QUOTES, 'UTF-8') . '">' . $slot . '</div>';
    }

    public function headerOverride(\DOMDocument $dom, callable $clean): ?string
    {
        $out = '';
        foreach ($dom->getElementsByTagName('div') as $div) {
            if (!($div instanceof \DOMElement)) continue;
            $cls = ' ' . $div->getAttribute('class') . ' ';
            if (preg_match('/\bmasthead\b/', $cls) || preg_match('/\bdt-mobile-header\b/', $cls)) {
                $out .= $clean((string)$dom->saveHTML($div)) . "\n";
            }
        }
        return trim($out) !== '' ? trim($out) : null;
    }

    public function postsTemplate(string $bodyClass, string $headLinks): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        return '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ page.title }}</title>
<link rel="canonical" href="{{ page.canonical }}">
' . $headLinks . '<link rel="stylesheet" href="assets/css/site.css">
<link rel="stylesheet" href="assets/css/capture-fix.css">
<link rel="stylesheet" href="assets/css/snapshot.css">
</head>
<body id="the7-body" class="' . $cls . '">
<div id="page">
<div class="masthead inline-header center widgets full-height full-width shadow-decoration shadow-mobile-header-decoration small-mobile-menu-icon dt-parent-menu-clickable show-sub-menu-on-hover show-device-logo show-mobile-logo">{{{ blocks.header }}}</div>
<div id="main" class="sidebar-none sidebar-divider-off">
<div class="wf-wrap"><div class="wf-container-main"><div id="content" class="content">
<div class="hayos-archive-hero"><h1>{{ page.title }}</h1></div>
<div class="hayos-archive-list">{{#posts}}<article class="hayos-archive-card"><h2><a href="{{ link }}">{{ title }}</a></h2><p>{{ description }}</p><a class="hayos-archive-more" href="{{ link }}">Devamını oku</a></article>{{/posts}}</div>
</div></div></div></div>
{{{ blocks.footer }}}
</div>
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
<script src="assets/js/hayos-fix.js" defer></script>
</body>
</html>
';
    }

    public function pageTemplate(string $bodyClass, string $headLinks, string $mainClass = '', array $mainClasses = []): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        return '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ page.title }}</title>
<meta name="description" content="{{ page.description }}">
<link rel="canonical" href="{{ page.canonical }}">
' . $headLinks . '<link rel="stylesheet" href="assets/css/site.css">
<link rel="stylesheet" href="assets/css/capture-fix.css">
<link rel="stylesheet" href="assets/css/snapshot.css">
</head>
<body id="the7-body" class="' . $cls . '">
<div id="page">{{{ page.body }}}</div>
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
<script src="assets/js/hayos-fix.js" defer></script>
</body>
</html>
';
    }

    public function postTemplate(string $bodyClass, string $headLinks, string $mainClass = '', array $mainClasses = []): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        return '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ post.title }} - {{ site.name }}</title>
<meta name="description" content="{{ post.description }}">
<link rel="canonical" href="{{ page.canonical }}">
' . $headLinks . '<link rel="stylesheet" href="assets/css/site.css">
<link rel="stylesheet" href="assets/css/capture-fix.css">
<link rel="stylesheet" href="assets/css/snapshot.css">
</head>
<body id="the7-body" class="' . $cls . '">
<div id="page">{{{ post.body_html }}}</div>
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
<script src="assets/js/hayos-fix.js" defer></script>
</body>
</html>
';
    }
}
