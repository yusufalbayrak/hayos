<?php
declare(strict_types=1);

namespace MiniCms\Services\ThemeAdapters;

final class AstraThemeAdapter extends ThemeAdapter
{
    public function family(): string { return 'astra'; }

    public function postBodyClass(string $bodyClass): string
    {
        return 'wp-singular post-template-default single single-post postid-1 single-format-standard wp-custom-logo wp-theme-astra theme-astra woocommerce-no-js ast-desktop ast-separate-container ast-two-container ast-no-sidebar astra-4.8.9 ast-blog-single-style-1 ast-single-post ast-replace-site-logo-transparent ast-inherit-site-logo-transparent ast-hfb-header ast-normal-title-enabled';
    }

    public function wrapperHtml(string $kind, string $slot, string $mainClass, array $defaults): string
    {
        if ($kind === 'post') {
            return '<div id="content" class="site-content"><div class="ast-container"><div id="primary" class="content-area primary"><main id="main" class="site-main"><article class="post type-post status-publish format-standard hentry ast-article-single"><div class="ast-post-format- ast-no-thumb single-layout-1"><div class="entry-content clear" data-ast-blocks-layout="true" itemprop="text">' . $slot . '</div></div></article></main></div></div></div>';
        }
        return '<div id="content" class="site-content"><div class="ast-container"><div id="primary" class="content-area primary"><main id="main" class="site-main"><article class="page type-page ast-article-single"><div class="entry-content clear" data-ast-blocks-layout="true">' . $slot . '</div></article></main></div></div></div>';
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
<body class="' . $cls . '">
{{{ blocks.header }}}
<div id="content" class="site-content"><div class="ast-container"><div id="primary" class="content-area primary"><main id="main" class="site-main">
<article class="post type-post status-publish format-standard hentry ast-article-single"><div class="ast-post-format- ast-no-thumb single-layout-1">
<header class="entry-header ast-no-thumbnail"><h1 class="entry-title" itemprop="headline">{{ post.title }}</h1><div class="entry-meta"><span class="comments-link"><a href="#comments">{{ post.comments_count }} Comments</a></span>{{#post.category}} / <span class="ast-terms-link">{{ post.category }}</span>{{/post.category}}</div></header>
<div class="entry-content clear" data-ast-blocks-layout="true" itemprop="text">{{{ post.body_html }}}</div>
</div></article>
{{#post.has_comments}}<div id="comments" class="comments-area comment-form-position-below"><h3 class="comments-title">&ldquo;{{ post.title }}&rdquo; has {{ post.comments_count }} comments</h3><ol class="ast-comment-list">{{#post.comments}}<li class="comment even thread-even depth-1" id="li-comment-{{ id }}"><article id="comment-{{ id }}" class="ast-comment"><div class="ast-comment-info"><div class="ast-comment-avatar-wrap">{{#avatar_url}}<img alt="" src="{{ avatar_url }}" class="avatar avatar-50 photo" height="50" width="50" loading="lazy">{{/avatar_url}}</div><header class="ast-comment-meta ast-row ast-comment-author capitalize"><div class="ast-comment-cite-wrap"><cite><b class="fn">{{ author_name }}</b></cite></div><div class="ast-comment-time"><span class="timendate">{{ date }}</span></div></header></div><section class="ast-comment-content comment"><p>{{ body }}</p></section></article></li>{{/post.comments}}</ol><div id="respond" class="comment-respond"><h3 id="reply-title" class="comment-reply-title">Leave a comment</h3><p class="comment-notes">Your e-mail address will not be published. Required fields are marked <span class="required" aria-hidden="true">*</span></p><form action="/api/comments" method="post" id="commentform" class="comment-form"><p class="comment-form-comment"><label for="comment">Comment <span class="required" aria-hidden="true">*</span></label><textarea id="comment" name="body" cols="45" rows="8" required="required" placeholder="Write here.."></textarea></p><p class="form-submit"><input name="submit" type="submit" id="submit" class="submit" value="Post comment"></p></form></div></div>{{/post.has_comments}}
</main></div></div></div>
{{{ blocks.footer }}}
<script src="assets/js/capture.js" defer></script>
<script src="assets/js/slider.js" defer></script>
</body>
</html>
';
    }
}
