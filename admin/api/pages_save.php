<?php
// Sayfa kaydetme (otomatik site yeniden oluşturma)
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
require_once __DIR__ . '/../lib/RedirectService.php';

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'pages_save', 20, 60);

$b = body();
$id = (int)($b['id'] ?? 0);
$title = trim((string)($b['title'] ?? ''));
$slug = trim((string)($b['slug'] ?? ''));
$short = mb_substr(trim((string)($b['short'] ?? '')), 0, 120);
$heroTitle = mb_substr(trim((string)($b['hero_title'] ?? '')), 0, 200);
$heroSubtitle = mb_substr(trim((string)($b['hero_subtitle'] ?? '')), 0, 300);
$category = mb_substr(trim((string)($b['category'] ?? '')), 0, 64);
$categoryId = (int)($b['category_id'] ?? 0) > 0 ? (int)($b['category_id'] ?? 0) : null;
if ($categoryId !== null) {
    $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? LIMIT 1');
    $chk->execute([$categoryId]);
    if (!$chk->fetch()) $categoryId = null;
}
// Sablon: bos/standard/page.html -> NULL (standart); document -> tam belge HTML.
    $templateRaw = strtolower(trim((string)($b['template'] ?? '')));
    if ($templateRaw === '' || $templateRaw === 'standard' || $templateRaw === 'page.html') {
        $template = null;
    } elseif ($templateRaw === 'document') {
        $template = 'document';
    } elseif ($templateRaw === 'blocks') {
        $template = 'blocks';
    } else {
        fail('template', 422);
    }
// Govde: standart/blocks icin yazi editoruyle ayni arindirma (clean_body).
// 'document' tam belge HTML'idir; publisher da aynen yayinlar (ThemePublisher:
// clean_body YASAK, belge iskeleti <head>/CSS/JS sokulmemeli).
$body = (string)($b['body'] ?? '');
if ($template !== 'document') $body = clean_body($body);
$status = (string)($b['status'] ?? 'published');
// Sayfa bolumleri (satir > sutun > oge, WPBakery duzeni): {rows:[{id,
// layout, columns:[[el,...]]}]} (en fazla 20 satir, 4 sutun, satir basina
// 20 oge). HTML iceren alanlar yonetici guven sinirindadir (govde ile ayni).
$blocksJson = null;
$cleanBlock = static function ($blk, int $bi): ?array {
    static $allowedTypes = null;
    if ($allowedTypes === null) $allowedTypes = ['baslik', 'metin', 'gorsel', 'dugme', 'ayrac', 'bosluk', 'sss', 'cta', 'bilgi'];
    if (!is_array($blk)) return null;
    $type = strtolower(trim((string)($blk['type'] ?? '')));
    if (!in_array($type, $allowedTypes, true)) return null;
    $data = is_array($blk['data'] ?? null) ? $blk['data'] : [];
    $clean = [];
    $str = static fn(string $k, int $max): string => mb_substr(trim((string)($data[$k] ?? '')), 0, $max);
    switch ($type) {
        case 'baslik':
            $lvl = (int)($data['seviye'] ?? 2);
            $clean = ['seviye' => min(4, max(2, $lvl)), 'metin' => $str('metin', 200)];
            break;
        case 'metin':
            $clean = ['html' => mb_substr((string)($data['html'] ?? ''), 0, 20000)];
            break;
        case 'gorsel':
            $src = $str('src', 500);
            if ($src !== '' && (str_contains($src, '..') || preg_match('/[<>"\s]/', $src))) return null;
            $clean = ['src' => $src, 'alt' => $str('alt', 200)];
            break;
        case 'dugme':
            $href = $str('href', 255);
            if ($href !== '' && (str_contains($href, '..') || preg_match('/["<>\s]/', $href))) return null;
            $clean = ['metin' => $str('metin', 80), 'href' => $href];
            break;
        case 'bosluk':
            $clean = ['yukseklik' => min(200, max(8, (int)($data['yukseklik'] ?? 32)))];
            break;
        case 'sss':
            $items = [];
            foreach (array_slice(is_array($data['ogeler'] ?? null) ? $data['ogeler'] : [], 0, 10) as $qa) {
                if (!is_array($qa)) continue;
                $q = mb_substr(trim((string)($qa[0] ?? '')), 0, 200);
                $a = mb_substr(trim((string)($qa[1] ?? '')), 0, 2000);
                if ($q !== '' && $a !== '') $items[] = [$q, $a];
            }
            $clean = ['ogeler' => $items];
            break;
        case 'cta':
            $href = $str('href', 255);
            if ($href !== '' && (str_contains($href, '..') || preg_match('/["<>\s]/', $href))) return null;
            $clean = ['baslik' => $str('baslik', 200), 'aciklama' => $str('aciklama', 300), 'dugme' => $str('dugme', 80), 'href' => $href];
            break;
        case 'bilgi':
            $clean = ['baslik' => $str('baslik', 200), 'metin' => $str('metin', 2000)];
            break;
        case 'ayrac':
            $clean = [];
            break;
    }
    $bid = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($blk['id'] ?? '')));
    if ($bid === '') $bid = 'b' . ($bi + 1);
    return ['id' => $bid, 'type' => $type, 'data' => $clean];
};
if (array_key_exists('blocks', $b)) {
    $blocksRaw = $b['blocks'];
    if (is_string($blocksRaw)) $blocksRaw = json_decode($blocksRaw, true);
    // Eski duz liste geriye donuk sarilir: tek satir, tek sutun.
    if (is_array($blocksRaw) && array_is_list($blocksRaw)) $blocksRaw = ['rows' => [['id' => 'r1', 'layout' => '1', 'columns' => [$blocksRaw]]]];
    $rowsRaw = is_array($blocksRaw) && isset($blocksRaw['rows']) && is_array($blocksRaw['rows']) ? $blocksRaw['rows'] : [];
    $allowedLayouts = ['1', '1/2+1/2', '1/3+1/3+1/3', '1/4+1/4+1/4+1/4', '1/3+2/3', '2/3+1/3'];
    $rowsOut = [];
    foreach (array_slice(array_values($rowsRaw), 0, 20) as $ri => $row) {
        if (!is_array($row)) continue;
        $layout = (string)($row['layout'] ?? '1');
        if (!in_array($layout, $allowedLayouts, true)) $layout = '1';
        $colCount = substr_count($layout, '+') + 1;
        $colsRaw = isset($row['columns']) && is_array($row['columns']) ? array_values($row['columns']) : [];
        $colsOut = [];
        for ($ci = 0; $ci < $colCount; $ci++) {
            $elsRaw = isset($colsRaw[$ci]) && is_array($colsRaw[$ci]) ? array_values($colsRaw[$ci]) : [];
            $elsOut = [];
            foreach (array_slice($elsRaw, 0, 20) as $bi => $blk) {
                $el = $cleanBlock($blk, $bi);
                if ($el !== null) $elsOut[] = $el;
            }
            $colsOut[] = $elsOut;
        }
        $rid = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($row['id'] ?? '')));
        if ($rid === '') $rid = 'r' . ($ri + 1);
        $rowsOut[] = ['id' => $rid, 'layout' => $layout, 'columns' => $colsOut];
    }
    $blocksJson = json_encode(['rows' => $rowsOut], JSON_UNESCAPED_UNICODE);
}
// Amac: normal + 6 sabit rol (home/posts/checkout/privacy/terms/distance).
// Sabit roller yayinda tek olur (409); checkout yayinda noindex alir.
$purposeRaw = strtolower(trim((string)($b['purpose'] ?? 'normal')));
if ($purposeRaw === '') $purposeRaw = 'normal';
if (!in_array($purposeRaw, ['normal', 'home', 'posts', 'checkout', 'privacy', 'terms', 'distance'], true)) fail('purpose', 422);
$purpose = $purposeRaw;
if ($status === 'published' && $purpose !== 'normal') {
    $taken = $pdo->prepare("SELECT id FROM pages WHERE purpose = ? AND status = 'published' AND id <> ? LIMIT 1");
    $taken->execute([$purpose, $id]);
    if ($taken->fetch()) fail('purpose_taken', 409, ['role' => $purpose]);
}

if ($title === '' || $slug === '') fail('required', 422);
if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) fail('slug', 422);
if (!in_array($status, ['draft', 'scheduled', 'published', 'archived'], true)) fail('status', 422);
// Kapak: yalnizca guvenli yerel yollar.
$coverImage = trim((string)($b['cover_image'] ?? ''));
if ($coverImage !== '' && (!preg_match('#^(uploads/|assets/)#', $coverImage) || str_contains($coverImage, '..'))) fail('cover', 422);
$coverAlt = mb_substr(trim((string)($b['cover_alt'] ?? '')), 0, 200);
$descr = mb_substr(trim((string)($b['descr'] ?? '')), 0, 200);
$ozet = trim((string)($b['ozet'] ?? ''));
// SSS: yazi editoruyle ayni sinir (en fazla 10, soru 200 / cevap 2000), [soru,cevap] demeti.
$faqRaw = $b['faq'] ?? [];
if (!is_array($faqRaw)) $faqRaw = [];
$faq = array_values(array_filter(array_map(static function ($f) {
    if (!is_array($f)) return null;
    $q = mb_substr(trim((string)($f[0] ?? '')), 0, 200);
    $a = mb_substr(trim((string)($f[1] ?? '')), 0, 2000);
    // Soru yeterli: cevap bos birakilabilir (briften on doldurulan taslak).
    // Sitede basim ve FAQPage semasi yalniz tam ciftleri kullanir.
    return $q !== '' ? [$q, $a] : null;
}, $faqRaw)));
if (count($faq) > 10) fail('faq', 422);
$faqComplete = count(array_filter($faq, static fn(array $f): bool => trim((string)($f[1] ?? '')) !== ''));
// Yayın/planlanan sayfada en az 3 SSS gerekir — ancak yalnız (yeniden) yayın
// geçişlerinde (taslak/arşiv -> yayın/planlı). Zaten yayındaki sayfanın CTA
// gibi ilgisiz düzenlemeleri SSS yok diye kilitlenmemeli.
$storedStatus = 'draft';
if ($id > 0) {
    $st = $pdo->prepare('SELECT status FROM pages WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $storedStatus = (string)($st->fetchColumn() ?: 'draft');
}
if ($status !== 'draft' && in_array($storedStatus, ['draft', 'archived'], true) && $faqComplete < 3 && !in_array($purposeRaw, ['home', 'posts'], true)) fail('faq_min', 422, ['message' => 'Yayın için en az 3 SSS gerekli (soru ve cevabı dolu). Taslak olarak kaydedebilirsiniz.']);
$faqJson = json_encode($faq, JSON_UNESCAPED_UNICODE);
$seoScore = min(100, max(0, (int)($b['seo_score'] ?? 50)));
$scheduledAt = null;
if ($status === 'scheduled') {
    $scheduledAt = trim((string)($b['scheduled_at'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $scheduledAt)) fail('scheduled_at', 422);
    if (strlen($scheduledAt) === 10) $scheduledAt .= ' 09:00:00';
    if (strtotime($scheduledAt) <= time()) fail('scheduled_at_past', 422);
}
$metaTitle = mb_substr(trim((string)($b['meta_title'] ?? '')), 0, 200) ?: null;
$metaDescription = mb_substr(trim((string)($b['meta_description'] ?? '')), 0, 200) ?: null;
$ogImage = trim((string)($b['og_image'] ?? ''));
if ($ogImage !== '' && (!preg_match('#^(uploads/|assets/)#', $ogImage) || str_contains($ogImage, '..'))) $ogImage = null;
$noIndex = !empty($b['no_index']) ? 1 : 0;
// CTA kutusu: gonderilmediyse mevcut degeri koru (eski panel uyumlulugu),
// gonderildiyse 1/0 yaz. Yeni kayitta varsayilan goster (1).
$ctaShowRaw = $b['cta_show'] ?? null;
$ctaShow = $ctaShowRaw === null ? null : (!empty($ctaShowRaw) ? 1 : 0);
// Sayfa bazli CTA icerigi: bos birakilan alan yayinda varsayilan metne duser.
$ctaTitle = mb_substr(trim((string)($b['cta_title'] ?? '')), 0, 200);
$ctaText = mb_substr(trim((string)($b['cta_text'] ?? '')), 0, 300);
$ctaButton = mb_substr(trim((string)($b['cta_button'] ?? '')), 0, 80);
$ctaLink = mb_substr(trim((string)($b['cta_link'] ?? '')), 0, 255);
if ($ctaLink !== '' && (preg_match('/[\s"<>]/', $ctaLink) || str_contains($ctaLink, '..'))) fail('cta_link', 422);
$parentId = (int)($b['parent_id'] ?? 0);
if ($parentId < 0) fail('parent', 422);
$sortOrder = max(-9999, min(9999, (int)($b['sort_order'] ?? 0)));

try {
    \MiniCms\DB\Schema::ensurePages($pdo);
    $pdo->beginTransaction();

    // Ust sayfa: kayitli olmali, kendisi olamaz, dongu kuramaz.
    $parentDb = null;
    if ($parentId > 0) {
        if ($parentId === $id) fail('parent', 422);
        $pchk = $pdo->prepare('SELECT id, parent_id FROM pages WHERE id = ? LIMIT 1');
        $pchk->execute([$parentId]);
        $prow = $pchk->fetch();
        if (!$prow) fail('parent', 422);
        $seen = [$id > 0 ? $id : -1 => true];
        $up = (int)$prow['parent_id'];
        $depth = 0;
        while ($up > 0 && $depth < 10) {
            if (isset($seen[$up])) fail('parent', 422);
            $seen[$up] = true;
            $q = $pdo->prepare('SELECT parent_id FROM pages WHERE id = ? LIMIT 1');
            $q->execute([$up]);
            $r = $q->fetch();
            $up = $r ? (int)$r['parent_id'] : 0;
            $depth++;
        }
        $parentDb = $parentId;
    }
    
    if ($id > 0) {
        // Slug çakışması: başka bir sayfa (id dışı) aynı slug'ı kullanıyorsa
        // 409 slug_taken döner (insert dalı ve pages_autosave ile aynı davranış).
        $hit = $pdo->prepare("SELECT id FROM pages WHERE slug = ? AND id <> ? LIMIT 1");
        $hit->execute([$slug, $id]);
        if ($hit->fetch()) fail('slug_taken', 409, ['message' => 'Bu slug başka bir sayfa tarafından kullanılıyor.']);
        if ($ctaShow === null) {
            $cur = $pdo->prepare('SELECT cta_show FROM pages WHERE id = ?');
            $cur->execute([$id]);
            $ctaShow = (int)($cur->fetchColumn() ?? 1);
        }
        // Eski slug: adres degisirse 301 kaydi acilir (eski baglantilar korunur).
        $oldPg = $pdo->prepare('SELECT slug, parent_id, purpose FROM pages WHERE id = ? LIMIT 1');
        $oldPg->execute([$id]);
        $oldPgRow = $oldPg->fetch(PDO::FETCH_ASSOC) ?: [];
        $stmt = $pdo->prepare("UPDATE pages SET title = ?, short = ?, hero_title = ?, hero_subtitle = ?, slug = ?, body = ?, blocks = ?, status = ?, template = ?, purpose = ?, category = ?, category_id = ?, cover_image = ?, cover_alt = ?, descr = ?, meta_title = ?, meta_description = ?, og_image = ?, no_index = ?, cta_show = ?, cta_title = ?, cta_text = ?, cta_button = ?, cta_link = ?, parent_id = ?, sort_order = ?, ozet = ?, faq = ?, seo_score = ?, scheduled_at = ? WHERE id = ?");
        $stmt->execute([$title, $short, $heroTitle, $heroSubtitle, $slug, $body, $blocksJson, $status, $template, $purpose, $category, $categoryId, ($coverImage !== '' ? $coverImage : null), $coverAlt, $descr, $metaTitle, $metaDescription, $ogImage, $noIndex, $ctaShow, $ctaTitle, $ctaText, $ctaButton, $ctaLink, $parentDb, $sortOrder, ($ozet !== '' ? $ozet : null), $faqJson, $seoScore, $scheduledAt, $id]);
        // Kok seviyesindeki sayfanin slug'i degistiyse eski adres -> yeni adres 301.
        $oldSlug = trim((string)($oldPgRow['slug'] ?? ''));
        if ($oldSlug !== '' && $oldSlug !== $slug
            && (int)($oldPgRow['parent_id'] ?? 0) === 0 && $parentDb === null
            && (string)($oldPgRow['purpose'] ?? '') !== 'home') {
            RedirectService::recordSlugChange($pdo, '/' . $oldSlug, '/' . $slug, 'slug-change');
        }
    } else {
        $check = $pdo->prepare("SELECT id FROM pages WHERE slug = ?");
        $check->execute([$slug]);
        if ($check->fetch()) fail('slug_taken', 409, ['message' => 'Bu slug başka bir sayfa tarafından kullanılıyor.']);
        
        $stmt = $pdo->prepare("INSERT INTO pages (title, short, hero_title, hero_subtitle, slug, body, blocks, status, template, purpose, category, category_id, cover_image, cover_alt, descr, meta_title, meta_description, og_image, no_index, cta_show, cta_title, cta_text, cta_button, cta_link, parent_id, sort_order, ozet, faq, seo_score, scheduled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$title, $short, $heroTitle, $heroSubtitle, $slug, $body, $blocksJson, $status, $template, $purpose, $category, $categoryId, ($coverImage !== '' ? $coverImage : null), $coverAlt, $descr, $metaTitle, $metaDescription, $ogImage, $noIndex, ($ctaShow ?? 1), $ctaTitle, $ctaText, $ctaButton, $ctaLink, $parentDb, $sortOrder, ($ozet !== '' ? $ozet : null), $faqJson, $seoScore, $scheduledAt]);
        $id = (int)$pdo->lastInsertId();
    }
    
    $pdo->commit();

    // Siteyi yeniden oluştur — sonucu yok sayma: yayın patlarsa DB kayıtlı
    // ama site eski kalır, istemci bunu bilmeli (saved:true + publish_failed).
    out_with_publication(['ok' => true, 'id' => $id], site_rebuild());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // Yarış koşulunda bile kırık 500 yerine temiz 409 slug_taken dön.
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') fail('slug_taken', 409, ['message' => 'Bu slug başka bir sayfa tarafından kullanılıyor.']);
    error_log('pages_save: ' . $e->getMessage());
    fail('store', 500);
}
