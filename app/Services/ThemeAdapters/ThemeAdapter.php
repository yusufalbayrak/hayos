<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

/** Tema ailesine ozel sablon/dom davranislarini tasiyan taban adaptor. */
abstract class ThemeAdapter
{
    abstract public function family(): string;

    public function isAstra(): bool { return $this->family() === 'astra'; }

    /** Body etiketine eklenecek ek nitelikler (or. The7 id="the7-body"). */
    public function bodyAttributes(): string { return ''; }

    /** Sayfa/post kapsayicisinin disindaki acilis kabi (or. Avada #wrapper). */
    public function pageOpen(): string { return ''; }

    /** Sayfa/post kapsayicisinin disindaki kapanis kabi. */
    public function pageClose(): string { return ''; }

    /** Footer blok yer tutucusunu tema kabina sarar. */
    public function footerSlot(string $slot): string { return $slot; }

    /** Post govde class'ini tema gereksinimine gore duzenler. */
    public function postBodyClass(string $bodyClass): string { return $bodyClass; }

    /** Node snapshot satirindan hangi HTML parcasinin kullanilacagini secer. */
    public function snapshotHtmlFromRow(array $row): string
    {
        return (string)($row['main_html'] ?? '');
    }

    /** @param array<string,string> $defaults */
    public function wrapperHtml(string $kind, string $slot, string $mainClass, array $defaults): string
    {
        return '<main id="main" class="site-main">' . $slot . '</main>';
    }

    /**
     * Header cikarimi icin tema ozel kural. null donerse genel kural kullanilir.
     * @param callable(string):string $clean
     */
    public function headerOverride(\DOMDocument $dom, callable $clean): ?string
    {
        return null;
    }

    /** @param array<string,string> $mainClasses */
    public function pageTemplate(string $bodyClass, string $headLinks, string $mainClass = '', array $mainClasses = []): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        $wrapper = $this->wrapperHtml('page', '{{{ page.body }}}', $mainClass, $mainClasses);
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
<body' . $this->bodyAttributes() . ' class="' . $cls . '">
' . $this->pageOpen() . '
{{{ blocks.header }}}
' . $wrapper . '
' . $this->footerSlot('{{{ blocks.footer }}}') . '
' . $this->pageClose() . '
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
</body>
</html>
';
    }

    /** @param array<string,string> $mainClasses */
    public function postTemplate(string $bodyClass, string $headLinks, string $mainClass = '', array $mainClasses = []): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        $wrapper = $this->wrapperHtml('post', '{{{ post.body_html }}}', $mainClass, $mainClasses);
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
<body' . $this->bodyAttributes() . ' class="' . $cls . '">
' . $this->pageOpen() . '
{{{ blocks.header }}}
' . $wrapper . '
' . $this->footerSlot('{{{ blocks.footer }}}') . '
' . $this->pageClose() . '
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
</body>
</html>
';
    }

    public function postsTemplate(string $bodyClass, string $headLinks): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ page.title }}</title><link rel="canonical" href="{{ page.canonical }}">' . $headLinks . '<link rel="stylesheet" href="assets/css/site.css"><link rel="stylesheet" href="assets/css/capture-fix.css">
<link rel="stylesheet" href="assets/css/snapshot.css"></head><body' . $this->bodyAttributes() . ' class="' . $cls . '">{{{ blocks.header }}}<div id="content" class="site-content"><div class="ast-container"><div id="primary" class="content-area primary"><main id="main" class="site-main"><h1 class="page-title">{{ page.title }}</h1>{{#posts}}<article class="post ast-article-single"><h2><a href="{{ link }}">{{ title }}</a></h2><div class="entry-summary">{{ description }}</div></article>{{/posts}}</main></div></div></div>{{{ blocks.footer }}}</body></html>';
    }

    public function notFoundTemplate(string $bodyClass, string $headLinks): string
    {
        $cls = htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sayfa bulunamadi</title>' . $headLinks . '<link rel="stylesheet" href="assets/css/site.css"><link rel="stylesheet" href="assets/css/capture-fix.css">
<link rel="stylesheet" href="assets/css/snapshot.css"></head><body' . $this->bodyAttributes() . ' class="' . $cls . '">{{{ blocks.header }}}<main class="site-main"><h1>Sayfa bulunamadi</h1></main>{{{ blocks.footer }}}</body></html>';
    }
}
