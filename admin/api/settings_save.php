<?php
// Site settings: validate first, persist atomically, then rebuild the active theme.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireRole('admin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
require_once __DIR__ . '/../lib/ThemeEditor.php';
require_once __DIR__ . '/../lib/RobotsPolicy.php';
require_once __DIR__ . '/../lib/RedirectService.php';
require_once __DIR__ . '/../lib/PostsArchive.php';

$body = body();
$allowed = [
    'site_name', 'site_desc', 'domain', 'role', 'email', 'phone', 'location', 'ga_id',
    'author_name', 'author_bio', 'author_avatar', 'logo', 'favicon',
    'default_lang', 'timezone',
    'social_x', 'social_linkedin', 'social_instagram',
    'newsletter_provider', 'newsletter_webhook',
    'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_from',
    'feature_translate', 'feature_newsletter', 'feature_analytics', 'feature_contact_form', 'feature_scheduled_publish', 'feature_comments',
    'seo_robots', 'seo_default_image', 'seo_gate_mode', 'seo_score_min', 'perf_gate_mode', 'seo_ai_disallow', 'indexnow_enabled',
    'gsc_property',
    // Yerel is schema.org dugumu: adres, koordinat, calisma saatleri.
    // Hepsi opsiyonel; bos deger dugumden alan olarak cikmaz.
    'address_street', 'address_locality', 'address_region', 'postal_code', 'address_country',
    'geo_lat', 'geo_lng', 'opening_hours', 'price_range', 'area_served',
    'static_page_home', 'static_page_posts', 'static_page_checkout', 'static_page_privacy', 'static_page_terms', 'static_page_distance',
    // Yazı arşivi (/notlar) başlık, alt başlık ve meta açıklaması.
    'posts_page_title', 'posts_page_subtitle', 'posts_page_description', 'posts_page_slug',
    // Panel paketi: Core / Pro / Commerce modul kapsamini belirler.
    'panel_edition',
];
$validated = [];
$purposeAssign = [];
foreach ($allowed as $key) {
    if (!array_key_exists($key, $body)) continue;
    $value = trim((string)$body[$key]);
    if (preg_match('/[\x00-\x08\x0A\x0B\x0C\x0D\x0E-\x1F\x7F]/', $value)) fail('invalid_value', 422, ['field' => $key]);
    if (in_array($key, ['site_name', 'author_name'], true) && $value === '') fail('required', 422, ['field' => $key]);
    if ($key === 'role' && !in_array($value, ['Marka Danışmanı', 'SEO Danışmanı', 'Web Stratejisti', 'Dijital Pazarlama Danışmanı', 'İçerik Stratejisti', 'Yönetici'], true)) fail('role', 422, ['field' => $key, 'message' => 'Select a valid title.']);
    if ($key === 'domain') {
        $host = strtolower((string)(parse_url(str_contains($value, '://') ? $value : 'https://' . $value, PHP_URL_HOST) ?: ''));
        if ($host === '' || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host)) {
            fail('domain', 422, ['field' => $key]);
        }
        $value = $host;
    }
    if ($key === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) fail('email', 422, ['field' => $key]);
    // Telefon/konum tema ciktisinda href ve JSON-LD'ye gomulur: tirnak ve
    // kose parantez tasinamaz (cikti butunlugu).
    if (in_array($key, ['phone', 'location'], true) && preg_match('/["<>]/', $value)) fail('invalid_value', 422, ['field' => $key, 'message' => 'Quotation marks cannot be used.']);
    if (in_array($key, ['social_x', 'social_linkedin', 'social_instagram', 'newsletter_webhook'], true)
        && $value !== '' && (!preg_match('#^https://#i', $value) || !filter_var($value, FILTER_VALIDATE_URL))) fail('url', 422, ['field' => $key]);
    // Davranis: logo/avatar/favicon icin `..` reddedilir; yerel yollar ortak
    // ThemeEditor::safeAssetPath ile, uzak URL'ler https sarti ile dogrulanir.
    if (in_array($key, ['author_avatar', 'logo', 'favicon', 'seo_default_image'], true) && $value !== '') {
        if (str_starts_with(strtolower($value), 'https://')) {
            if (str_contains($value, '..') || !preg_match('#^https://[A-Za-z0-9._~!$&()*+,;=:@%/-]+$#', $value)) fail('asset_url', 422, ['field' => $key]);
        } elseif (ThemeEditor::safeAssetPath($value) === null) {
            fail('asset_url', 422, ['field' => $key]);
        }
    }
    if ($key === 'default_lang' && !in_array($value, ['tr', 'en'], true)) fail('lang', 422, ['field' => $key]);
    if ($key === 'timezone' && !in_array($value, timezone_identifiers_list(), true)) fail('timezone', 422, ['field' => $key]);
    if ($key === 'panel_edition' && !in_array($value, ['core', 'pro', 'commerce'], true)) {
        fail('edition', 422, ['field' => $key, 'message' => 'Select a valid package (core, pro, commerce).']);
    }
    // Yerel is schema.org: ulke kodu iki harf, koordinatlar gecerli aralikta.
    if ($key === 'address_country' && $value !== '' && !preg_match('/^[A-Za-z]{2}$/', $value)) {
        fail('country', 422, ['field' => $key, 'message' => 'Country code must be two letters (TR, DE...).']);
    }
    if (in_array($key, ['geo_lat', 'geo_lng'], true) && $value !== '') {
        if (!is_numeric($value)) fail('geo', 422, ['field' => $key, 'message' => 'Coordinates must be numbers.']);
        $lim = $key === 'geo_lat' ? 90.0 : 180.0;
        if ((float)$value < -$lim || (float)$value > $lim) {
            fail('geo', 422, ['field' => $key, 'message' => 'Coordinates are outside the valid range.']);
        }
    }
    // Anasayfa secimi: bos (tema varsayilani) ya da kayitli sayfa id'si.
    if ($key === 'static_page_home' && $value !== '') {
        if (!ctype_digit($value)) fail('static_page_home', 422, ['field' => $key, 'message' => 'Select a valid page.']);
        $chk = $pdo->prepare('SELECT 1 FROM pages WHERE id = ? LIMIT 1');
        $chk->execute([(int)$value]);
        if (!$chk->fetchColumn()) fail('static_page_home', 422, ['field' => $key, 'message' => 'Selected page not found.']);
    }
    if ($key === 'newsletter_provider' && $value !== '' && !in_array($value, ['mailchimp', 'brevo', 'custom'], true)) fail('provider', 422, ['field' => $key]);
    if ($key === 'smtp_port' && $value !== '' && (!ctype_digit($value) || (int)$value < 1 || (int)$value > 65535)) fail('smtp_port', 422, ['field' => $key]);
    if ($key === 'posts_page_slug') {
        $value = strtolower(trim($value));
        if ($value !== '') {
            if (mb_strlen($value) > 80 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) || PostsArchive::reserved($value)) {
                fail('invalid_value', 422, ['field' => $key, 'message' => 'The address must use lowercase letters, digits and hyphens (e.g. posts).']);
            }
            $chk = $pdo->prepare("SELECT 1 FROM pages WHERE slug = ? AND status <> 'archived' LIMIT 1");
            $chk->execute([$value]);
            if ($chk->fetchColumn()) fail('invalid_value', 422, ['field' => $key, 'message' => 'This address is used by another page.']);
        }
    }
    if ($key === 'posts_page_title' && mb_strlen($value) > 120) fail('too_long', 422, ['field' => $key, 'message' => 'Archive title can be at most 120 characters.']);
    if ($key === 'posts_page_subtitle' && mb_strlen($value) > 200) fail('too_long', 422, ['field' => $key, 'message' => 'Archive subtitle can be at most 200 characters.']);
    if ($key === 'posts_page_description' && mb_strlen($value) > 300) fail('too_long', 422, ['field' => $key, 'message' => 'Archive description can be at most 300 characters.']);
    if (in_array($key, ['smtp_user', 'smtp_host'], true) && mb_strlen($value) > 255) fail('too_long', 422, ['field' => $key]);
    if ($key === 'smtp_from' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) fail('email', 422, ['field' => $key]);
    if ($key === 'smtp_pass') {
        if (mb_strlen($value) > 500) fail('too_long', 422, ['field' => $key]);
        if ($value === '') continue;
        try {
            \MiniCms\Services\Mailer::storePass($value);
        } catch (\Throwable $e) {
            error_log('smtp secret store FAILED');
            fail('store', 500, ['field' => $key]);
        }
        continue;
    }
    if (str_starts_with($key, 'static_page_')) {
        if ($value !== '' && !ctype_digit($value)) fail('invalid_value', 422, ['field' => $key]);
        if ($value !== '' && ((int)$value < 1 || (int)$value > 999999)) fail('invalid_value', 422, ['field' => $key]);
        // Yazilar sayfasi opsiyoneldir: bos birakilirsa yayinci tema varsayilan
        // yazi arsivine (/notlar + settings.posts_page_title) duser. Doluysa
        // kayitli bir sayfa olmalidir; silinmis bir id nav baglantisini
        // sessizce dusurur.
        if ($key === 'static_page_posts' && $value !== '') {
            $chk = $pdo->prepare('SELECT 1 FROM pages WHERE id = ? LIMIT 1');
            $chk->execute([(int)$value]);
            if (!$chk->fetchColumn()) fail('static_page_posts', 422, ['field' => $key, 'message' => 'Selected page not found.']);
        }
        // checkout/privacy/terms/distance: ayar anahtari degil sayfa amaci
        // yazilir (tek kaynak pages.purpose; yayinci buradan okur).
        $purpose = substr($key, 12);
        if (in_array($purpose, ['checkout', 'privacy', 'terms', 'distance'], true)) {
            $pid = $value === '' ? 0 : (int)$value;
            if ($pid > 0) {
                $chk = $pdo->prepare('SELECT 1 FROM pages WHERE id = ? LIMIT 1');
                $chk->execute([$pid]);
                if (!$chk->fetchColumn()) fail('static_page', 422, ['field' => $key, 'message' => 'Selected page not found.']);
            }
            $purposeAssign[$purpose] = $pid;
            continue;
        }
        $validated[$key] = $value;
        continue;
    }
    if (str_starts_with($key, 'feature_') && !in_array($value, ['0', '1', ''], true)) fail('feature', 422, ['field' => $key]);
    if ($key === 'seo_robots' && !in_array($value, ['0', '1', ''], true)) fail('feature', 422, ['field' => $key]);
    if ($key === 'indexnow_enabled' && !in_array($value, ['0', '1', ''], true)) fail('feature', 422, ['field' => $key]);
    // Search Console property: bos (varsayilan https://alan/), sc-domain:alan
    // ya da https:// ile baslayan property adresi.
    if ($key === 'gsc_property' && $value !== '') {
        $okGsc = str_starts_with($value, 'sc-domain:')
            ? (bool)preg_match('/^sc-domain:[a-z0-9.-]+\.[a-z]{2,}$/i', $value)
            : (bool)preg_match('#^https?://[^\s"\'<>]+$#i', $value);
        if (!$okGsc || mb_strlen($value) > 200) fail('invalid_value', 422, ['field' => $key, 'message' => 'Enter in sc-domain:example.com or https://example.com/ form.']);
    }
    if ($key === 'seo_gate_mode' && !in_array($value, ['off', 'warn', 'strict', ''], true)) fail('invalid_value', 422, ['field' => $key]);
    if ($key === 'perf_gate_mode' && !in_array($value, ['off', 'warn', 'strict', ''], true)) fail('invalid_value', 422, ['field' => $key]);
    // SEO skor esigi: 0 (kapali) - 100 arasi tam sayi.
    if ($key === 'seo_score_min') {
        $value = trim($value);
        if ($value === '') $value = '0';
        if (!preg_match('/^\d{1,3}$/', $value) || (int)$value > 100) fail('invalid_value', 422, ['field' => $key, 'message' => 'SEO score threshold must be a number between 0 and 100.']);
        $value = (string)(int)$value;
    }
    // AI tarayici politikasi: yalniz bilinen bot anahtarlari, normalize CSV.
    if ($key === 'seo_ai_disallow') {
        if (!RobotsPolicy::isValidDisallow($value)) fail('invalid_value', 422, ['field' => $key, 'message' => 'Bilinmeyen AI botu.']);
        $value = RobotsPolicy::toCsv(RobotsPolicy::parseDisallow($value));
    }
    // Davranis: sessiz kesme yok; limit asimi 422 doner (frontend zod ile birebir).
    $limit = $key === 'site_desc' ? 300 : 500;
    if (mb_strlen($value) > $limit) fail('too_long', 422, ['field' => $key]);
    $validated[$key] = $value;
}

$__archiveSlug = static fn(string $slug, string $title): string => PostsArchive::slug($slug, $title);
$__oldArchive = ['posts_page_slug' => '', 'posts_page_title' => ''];
try {
    $stOld = $pdo->query("SELECT k, v FROM settings WHERE k IN ('posts_page_slug', 'posts_page_title')");
    foreach ($stOld->fetchAll() as $row) $__oldArchive[(string)$row['k']] = (string)$row['v'];
} catch (Throwable $e) {
}
$__newSlugEffPreview = $__archiveSlug(
    array_key_exists('posts_page_slug', $validated) ? (string)$validated['posts_page_slug'] : (string)$__oldArchive['posts_page_slug'],
    array_key_exists('posts_page_title', $validated) ? (string)$validated['posts_page_title'] : (string)$__oldArchive['posts_page_title']
);
try {
    $chkSlug = $pdo->prepare("SELECT 1 FROM pages WHERE slug = ? AND status <> 'archived' LIMIT 1");
    $chkSlug->execute([$__newSlugEffPreview]);
    $__slugConflict = (bool)$chkSlug->fetchColumn();
} catch (Throwable $e) {
    $__slugConflict = false;
}
if ($__slugConflict && $__newSlugEffPreview !== PostsArchive::DEFAULT_SLUG) {
    fail('invalid_value', 422, ['field' => 'posts_page_slug', 'message' => 'The posts page address is used by another page; enter a different address.']);
}
$__oldSlugEff = $__archiveSlug((string)$__oldArchive['posts_page_slug'], (string)$__oldArchive['posts_page_title']);
$__newSlugEff = $__archiveSlug(
    array_key_exists('posts_page_slug', $validated) ? (string)$validated['posts_page_slug'] : (string)$__oldArchive['posts_page_slug'],
    array_key_exists('posts_page_title', $validated) ? (string)$validated['posts_page_title'] : (string)$__oldArchive['posts_page_title']
);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($validated as $key => $value) $stmt->execute([$key, $value]);
    // Sabit sayfa amac atamalari (checkout/privacy/terms/distance).
    if ($purposeAssign !== []) {
        \MiniCms\DB\Schema::ensurePages($pdo);
        $clear = $pdo->prepare('UPDATE pages SET purpose = ? WHERE purpose = ?');
        $set = $pdo->prepare('UPDATE pages SET purpose = ? WHERE id = ?');
        foreach ($purposeAssign as $purpose => $pid) {
            $clear->execute(['normal', $purpose]);
            if ($pid > 0) $set->execute([$purpose, $pid]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('settings_save: ' . $e->getMessage());
    fail('store', 500);
}

try {
    require_once __DIR__ . '/../lib/Onboarding.php';
    \Onboarding::markSiteIfReady($pdo);
} catch (Throwable $e) {
    error_log('settings onboarding: ' . $e->getMessage());
}

if ($__oldSlugEff !== $__newSlugEff) {
    try {
        // Yeni guncel adres eski bir 301 kuralinin kaynagi olmasin (slug ileri-geri
        // degisince /gunluk-notlar -> /notlar gibi ters kural dongu yapiyordu).
        $del = $pdo->prepare('DELETE FROM redirects WHERE from_path = ?');
        $del->execute(['/' . $__newSlugEff]);
        $perDel = (int)($pdo->query("SELECT v FROM settings WHERE k = 'posts_per_page' LIMIT 1")->fetchColumn() ?: 12);
        if ($perDel > 0) {
            $totalDel = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
            for ($n = 2; $n <= (int)ceil($totalDel / $perDel); $n++) $del->execute(['/' . $__newSlugEff . '-' . $n]);
        }
        RedirectService::recordSlugChange($pdo, '/' . $__oldSlugEff, '/' . $__newSlugEff, 'posts-slug-change');
        // Sayfali eski adresler de yeni slug'in sayfalarina gitsin.
        $per = (int)($pdo->query("SELECT v FROM settings WHERE k = 'posts_per_page' LIMIT 1")->fetchColumn() ?: 12);
        if ($per > 0) {
            $total = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn();
            $pages = (int)ceil($total / $per);
            for ($n = 2; $n <= $pages; $n++) {
                RedirectService::recordSlugChange($pdo, '/' . $__oldSlugEff . '-' . $n, '/' . $__newSlugEff . '-' . $n, 'posts-slug-change');
            }
        }
    } catch (Throwable $e) {
        error_log('settings_save archive redirect: ' . $e->getMessage());
    }
}

$publication = site_rebuild();
audit('settings_save');
out_with_publication(['saved_count' => count($validated)], $publication);
