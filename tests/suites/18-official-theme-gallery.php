<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/admin/lib/OfficialThemes.php';

$__config = ['paths' => ['examples_dir' => dirname(__DIR__, 2) . '/examples']];
$__catalog = OfficialThemes::catalog($__config);
$__slugs = array_column($__catalog, 'slug');

t('galeri: yirmi uc acik kaynak tema listelenir', count($__catalog) === 23 && in_array('devtools', $__slugs, true) && in_array('cocoon', $__slugs, true) && in_array('astrowind', $__slugs, true) && in_array('pulse', $__slugs, true) && in_array('celestial', $__slugs, true) && in_array('lawgroup', $__slugs, true) && in_array('saasai', $__slugs, true) && in_array('chatorigin', $__slugs, true));
$__devtools = null; $__cocoon = null; $__astro = null;
foreach ($__catalog as $__theme) {
    if ($__theme['slug'] === 'devtools') $__devtools = $__theme;
    if ($__theme['slug'] === 'cocoon') $__cocoon = $__theme;
    if ($__theme['slug'] === 'astrowind') $__astro = $__theme;
}
t('galeri: tasarim tokenlari CSSden okunur', is_array($__devtools) && ($__devtools['tokens']['bg'] ?? '') === '#fcfcfd' && ($__devtools['tokens']['ink'] ?? '') === '#1f2328' && is_array($__cocoon) && ($__cocoon['tokens']['bg'] ?? '') === '#0f0f0f' && is_array($__astro));
$__allClean = true; $__catsOk = false;
foreach ($__catalog as $__theme) {
    $__desc = (string)($__theme['description'] ?? '');
    if (preg_match('/Novpix|PaulleDemon|SaaS Design|Start Bootstrap|MIT lisans|onWidget/i', $__desc)) $__allClean = false;
    if ($__theme['slug'] === 'chatorigin' && in_array('Yapay Zekâ', (array)($__theme['categories'] ?? []), true) && in_array('SaaS', (array)($__theme['categories'] ?? []), true)) $__catsOk = true;
}
t('galeri: sektor kategorileri dolu ve aciklamalar lisans/kaynak kalabaligindan temiz', $__catsOk && $__allClean);
t('galeri: resmi olmayan slug reddedilir', OfficialThemes::find('yusuf-v1', $__config) === null && OfficialThemes::find('../etc', $__config) === null);
$__preview = OfficialThemes::previewHtml('devtools', $__config);
t('galeri: onizleme gercek temanin HTMLini ornek icerikle uretir', str_contains($__preview, 'preview_asset=devtools') && str_contains($__preview, 'df-rise') && !str_contains(strtolower($__preview), '<script') && !str_contains($__preview, '{{'));
$__cocoonPreview = OfficialThemes::previewHtml('cocoon', $__config);
$__astroPreview = OfficialThemes::previewHtml('astrowind', $__config);
t('galeri: diger iki tema da kendi tasarimiyla onizlenir', str_contains($__cocoonPreview, 'preview_asset=cocoon') && str_contains($__astroPreview, 'preview_asset=astrowind') && str_contains($__cocoonPreview, 'hero-ring') && str_contains($__astroPreview, 'hero.webp'));

$__api = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_gallery.php');
$__installApi = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_gallery_install.php');
$__galleryTsx = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/themes-gallery.tsx');
$__themesPage = (string)file_get_contents(dirname(__DIR__, 2) . '/src/features/operations/themes-page.tsx');
$__release = (string)file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/release.yml');
t('galeri: uclar admin yetkisi ve kurulum kapisiyla bagli', str_contains($__api, "requireRole('admin')") && str_contains($__api, 'OfficialThemes::withInstallState') && str_contains($__api, 'preview_asset') && str_contains($__api, 'serveAsset') && str_contains($__api, 'previewHtml') && str_contains($__installApi, "requireRole('admin')") && str_contains($__installApi, 'OfficialThemes::install'));
t('galeri: arayuz galeriyi ve tek tik kurulumu baglar', str_contains($__galleryTsx, 'themes_gallery.php') && str_contains($__galleryTsx, 'themes_gallery_install.php') && str_contains($__galleryTsx, 'installedThemes') && str_contains($__galleryTsx, 'preview_url') && str_contains($__themesPage, '<ThemesGallery installedThemes='));
$__themesList = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_list.php');
t('galeri: kurulu tema ayni kart duzeninde listelenir', str_contains($__themesList, 'themes_preview.php?theme=') && str_contains($__themesList, "'engine' =>") && str_contains($__galleryTsx, 'extraInstalled') && str_contains($__galleryTsx, 'allow-same-origin'));
t('galeri: tum kartlarda onizleme butonu ve hizali alt satir var', str_contains($__galleryTsx, 'setGalleryPreview') && str_contains($__galleryTsx, "pt('onizle')") && str_contains($__galleryTsx, 'justify-between gap-2') && str_contains($__galleryTsx, 'truncate text-xs text-muted-foreground') && str_contains($__galleryTsx, 'mt-auto flex items-center justify-between'));
t('galeri: acik kaynak temalar yayin paketine dahil', str_contains($__release, 'examples/devtools') && str_contains($__release, 'examples/astrowind') && str_contains($__release, 'examples/pulse') && str_contains($__release, 'examples/celestial') && str_contains($__release, 'examples/lawgroup') && str_contains($__release, 'examples/amelia-james') && str_contains($__release, 'examples/saasai') && str_contains($__release, 'examples/chatorigin'));

$__previewSrc = (string)file_get_contents(dirname(__DIR__, 2) . '/admin/api/themes_preview.php');
t('onizleme: kok-mutlak asset yollari jetonlu tabana tasinir', str_contains($__previewSrc, 'previewRewriteRootAssets($html, $assetBase)') && str_contains($__previewSrc, 'previewRewriteCss($css, $assetBase)') && str_contains($__previewSrc, 'previewRewriteSrcset'));
t('galeri: tema sayfasi dogal kaydirmali duzen kullanir', str_contains($__themesPage, 'flex flex-col gap-[13px]') && !str_contains($__themesPage, 'grid min-h-0 flex-1 content-start') && !str_contains($__themesPage, 'flex min-h-0 flex-1 flex-col'));
