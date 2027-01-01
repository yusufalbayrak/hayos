<?php
// SEO motoru denetimi: yayinlanmis site uzerinde icerik + ic baglanti grafigi
// taramasi (skor, yetim sayfa, ince icerik, yinelenen meta, ic link onerisi).
// GET: son rapor; POST: taramayi calistir ve kaydet.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/SeoAudit.php';

use MiniCms\Security\RateLimit;

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$siteDir = (string)($config['paths']['public'] ?? dirname(__DIR__, 2) . '/public') . '/site';
$envSite = (string)getenv('HAYOS_SITE_DIR');
if ($envSite !== '') $siteDir = rtrim($envSite, '/');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
    require_once __DIR__ . '/../lib/MissingUrls.php';
    // Tek catidaki icerik brifleri: sayfa denetimi brifleri + GEO dusen sorulari.
    $briefsAll = [];
    try {
        require_once __DIR__ . '/../lib/ContentBrief.php';
        require_once __DIR__ . '/../lib/GeoStore.php';
        $repNow = SeoAudit::load($storage);
        $siteBrand = '';
        try {
            $siteBrand = (string)$pdo->query("SELECT v FROM settings WHERE k = 'site_name' LIMIT 1")->fetchColumn();
        } catch (Throwable $e) {
        }
        $briefsAll = ContentBrief::unified((array)($repNow['briefs'] ?? []), GeoStore::dropped($pdo), $siteBrand);
    } catch (Throwable $e) {
        $briefsAll = [];
    }
    out([
        'ok' => true,
        'report' => SeoAudit::load($storage),
        'briefs_all' => $briefsAll,
        'labels' => array_map(static fn(array $v): string => (string)$v[0], SeoAudit::ISSUE_LABELS),
        // Kayip URL'ler (404 bildirimleri): SEO Denetimi sayfasinda listelenir.
        'missing' => MissingUrls::listOpen($pdo),
        'missing_counts' => MissingUrls::counts($pdo),
    ]);
}
if ($method !== 'POST') fail('method', 405);

// Kayip URL aksiyonlari (tarama degil): yoksay | yonlendir.
$action = trim((string)(body()['action'] ?? ''));
if ($action === 'brief_draft') {
    // Icerik brifini sayfa taslagi olarak acar (status=draft, yayinlanmaz).
    requireRole('editor');
    require_once __DIR__ . '/../lib/ContentBrief.php';
    require_once __DIR__ . '/../lib/GeoStore.php';
    require_once __DIR__ . '/../lib/PageDraft.php';
    $b = body();
    $source = (string)($b['source'] ?? 'seo') === 'geo' ? 'geo' : 'seo';
    $brief = null;
    if ($source === 'geo') {
        // key: geo-<id> ya da dogrudan id
        $rawKey = (string)($b['key'] ?? ($b['id'] ?? ''));
        $gid = (int)preg_replace('/^geo-/', '', $rawKey);
        $brand = '';
        try {
            $brand = (string)$pdo->query("SELECT v FROM settings WHERE k = 'site_name' LIMIT 1")->fetchColumn();
        } catch (Throwable $e) {
        }
        $drop = GeoStore::dropped($pdo, 50);
        $one = ['prev' => $drop['prev'] ?? '', 'latest' => $drop['latest'] ?? '', 'items' => []];
        foreach ((array)($drop['items'] ?? []) as $it) {
            if ((int)($it['id'] ?? 0) === $gid) $one['items'][] = $it;
        }
        $mapped = ContentBrief::fromGeoDropped($one, $brand);
        $brief = $mapped[0] ?? null;
        if ($brief === null) fail('brief_not_found', 404, ['message' => 'Dropped question not found (the period may have changed; run the audit again).']);
    } else {
        $path = (string)($b['path'] ?? '');
        $rep = SeoAudit::load($storage);
        $brief = $rep['briefs'][$path] ?? null;
        if (!is_array($brief)) fail('brief_not_found', 404, ['message' => 'Brief not found; run the audit again first.']);
    }
    $res = PageDraft::fromBrief($pdo, (array)$brief, $source);
    if (empty($res['ok'])) fail('draft_failed', 422, ['message' => (string)($res['error'] ?? 'Draft could not be created')]);
    audit('seo_brief_draft', $source . ' -> page#' . (int)$res['id'] . ' ' . (string)$res['slug']);
    out(['ok' => true, 'id' => (int)$res['id'], 'slug' => (string)$res['slug'], 'source' => $source]);
}
if ($action === 'allow_index') {
    // "Indekslenebilir yap": DB'de no_index=1 olan sayfayi/yuaziyi acar ve
    // siteyi yeniden yayinlar. Utility slug / ince kategori gibi politika
    // geregi noindex sayfalar reddedilir (yayinda yine noindex alirlar).
    require_once __DIR__ . '/../lib/IndexPolicy.php';
    $b = body();
    $path = '/' . ltrim(trim((string)($b['path'] ?? '')), '/');
    if ($path === '/') fail('invalid_path', 422, ['message' => 'The home page cannot be opened this way']);
    if (IndexPolicy::isUtilitySlug($path) || str_starts_with(ltrim($path, '/'), 'kategori/')) {
        fail('policy_locked', 422, ['message' => 'This page is noindex by policy (helper page or thin archive); it cannot be made indexable.']);
    }
    $rep = SeoAudit::load($storage);
    $rel = '';
    $isNo = false;
    foreach ((array)($rep['pages'] ?? []) as $row) {
        if (($row['path'] ?? '') === $path) {
            $rel = (string)($row['file'] ?? '');
            $isNo = in_array('noindex', (array)($row['issues'] ?? []), true);
            break;
        }
    }
    if ($rel === '') fail('not_found', 404, ['message' => 'Page is not in the report; run the audit again.']);
    if (!$isNo) fail('not_noindex', 422, ['message' => 'This page is already indexable.']);
    $slug = trim($path, '/');
    $changed = 0;
    try {
        $st = $pdo->prepare('UPDATE pages SET no_index = 0 WHERE slug = ? AND no_index = 1');
        $st->execute([$slug]);
        $changed += $st->rowCount();
    } catch (Throwable $e) {
    }
    try {
        $st = $pdo->prepare('UPDATE posts SET no_index = 0 WHERE (file = ? OR slug = ?) AND no_index = 1');
        $st->execute([$rel, $slug]);
        $changed += $st->rowCount();
    } catch (Throwable $e) {
    }
    if ($changed === 0) fail('not_found', 404, ['message' => 'Page not found in the database as no_index=1 (it may be auto-tagged).']);
    audit('seo_allow_index', $path);
    $publication = site_rebuild();
    out_with_publication(['ok' => true, 'path' => $path, 'changed' => $changed]);
}
if ($action === 'ignore' || $action === 'redirect') {
    require_once __DIR__ . '/../lib/MissingUrls.php';
    $b = body();
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('invalid_id', 422);
    if ($action === 'ignore') {
        if (!MissingUrls::setStatus($pdo, $id, 'ignored')) fail('not_found', 404);
        audit('missing_url_ignore', 'id=' . $id);
        out(['ok' => true, 'missing' => MissingUrls::listOpen($pdo), 'missing_counts' => MissingUrls::counts($pdo)]);
    }
    $to = trim((string)($b['to'] ?? ''));
    $st = $pdo->prepare('SELECT path FROM missing_urls WHERE id = ?');
    $st->execute([$id]);
    $from = (string)$st->fetchColumn();
    if ($from === '') fail('not_found', 404);
    if (!MissingUrls::addRedirect($pdo, $from, $to)) fail('invalid_to', 422, ['message' => 'Invalid target address (must be an in-site /path or a https:// address).']);
    MissingUrls::setStatus($pdo, $id, 'redirected');
    audit('missing_url_redirect', $from . ' -> ' . $to);
    $publication = site_rebuild();
    out_with_publication([
        'ok' => true,
        'from' => $from,
        'to' => $to,
        'missing' => MissingUrls::listOpen($pdo),
        'missing_counts' => MissingUrls::counts($pdo),
    ], $publication);
}

RateLimit::check($pdo, 'seo_audit', 10, 60);
$domain = '';
try {
    $st = $pdo->prepare("SELECT v FROM settings WHERE k='domain' LIMIT 1");
    $st->execute();
    $domain = trim((string)$st->fetchColumn());
} catch (Throwable $e) {
}
if ($domain !== '' && !preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;

try {
    $report = SeoAudit::run($siteDir, $domain);
    SeoAudit::save($report, $storage);
    $sum = $report['summary'];
    audit('seo_audit_run', 'pages=' . $sum['pages'] . ' score=' . $sum['score'] . ' orphans=' . $sum['orphans']);
    out(['ok' => true, 'report' => $report]);
} catch (RuntimeException $e) {
    fail('not_published', 409, ['message' => $e->getMessage()]);
}
