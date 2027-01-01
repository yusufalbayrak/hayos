<?php
// GEO motoru: yayinlanmis site uzerinde AI alintilanabilirlik denetimi
// (cevap-once yapi, FAQ, yapisal veri, kanit, kaynak, guncellik) + llms.txt
// ve AI bot politikasi durumu. GET son rapor; POST tarama.
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
requireAuth();
require_once __DIR__ . '/../lib/GeoAudit.php';

use MiniCms\Security\RateLimit;

header('Content-Type: application/json; charset=utf-8');
global $pdo, $config;
$storage = rtrim((string)($config['paths']['storage'] ?? dirname(__DIR__, 2) . '/storage'), '/');
$siteDir = (string)($config['paths']['public'] ?? dirname(__DIR__, 2) . '/public') . '/site';
$envSite = (string)getenv('HAYOS_SITE_DIR');
if ($envSite !== '') $siteDir = rtrim($envSite, '/');

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'GET') {
    $homePage = null;
    try {
        $hid = (int)$pdo->query("SELECT v FROM settings WHERE k = 'static_page_home' LIMIT 1")->fetchColumn();
        if ($hid > 0) {
            $hst = $pdo->prepare('SELECT id, title, slug, status FROM pages WHERE id = ? LIMIT 1');
            $hst->execute([$hid]);
            $hr = $hst->fetch(PDO::FETCH_ASSOC);
            if ($hr) $homePage = ['id' => (int)$hr['id'], 'title' => (string)$hr['title'], 'slug' => (string)$hr['slug'], 'status' => (string)$hr['status']];
        }
    } catch (Throwable $e) {
    }
    out([
        'ok' => true,
        'report' => GeoAudit::load($storage),
        'labels' => array_map(static fn(array $v): string => (string)$v[0], GeoAudit::ISSUE_LABELS)
            + array_map(static fn(array $v): string => (string)$v[0], GeoAudit::SITE_ISSUE_LABELS),
        'fixes' => GeoAudit::ISSUE_FIXES,
        'home_page' => $homePage,
    ]);
}
if ($method !== 'POST') fail('method', 405);

$action = trim((string)(body()['action'] ?? ''));
if ($action === 'brief_draft') {
    // GEO icerik brifini sayfa taslagi olarak acar (status=draft, yayinlanmaz).
    requireRole('editor');
    require_once __DIR__ . '/../lib/ContentBrief.php';
    require_once __DIR__ . '/../lib/PageDraft.php';
    $b = body();
    $path = '/' . ltrim(trim((string)($b['path'] ?? '')), '/');
    if ($path === '/') {
        $hid = 0;
        try { $hid = (int)$pdo->query("SELECT v FROM settings WHERE k = 'static_page_home' LIMIT 1")->fetchColumn(); } catch (Throwable $e) {}
        fail('home_page', 422, ['message' => 'Homepage FAQ is edited from the existing home page; no new draft is opened.', 'home_id' => $hid]);
    }
    $rep = GeoAudit::load($storage);
    $brief = null;
    foreach ((array)($rep['content_briefs'] ?? []) as $item) {
        if (is_array($item) && (string)($item['path'] ?? '') === $path) { $brief = $item; break; }
    }
    if (!is_array($brief)) fail('brief_not_found', 404, ['message' => 'GEO content brief not found; refresh the GEO audit first.']);
    $res = PageDraft::fromBrief($pdo, $brief, 'geo');
    if (empty($res['ok'])) fail('draft_failed', 422, ['message' => (string)($res['error'] ?? 'Draft could not be created')]);
    audit('geo_brief_draft', $path . ' -> page#' . (int)$res['id'] . ' ' . (string)$res['slug']);
    out(['ok' => true, 'id' => (int)$res['id'], 'slug' => (string)$res['slug'], 'path' => $path]);
}
if ($action === 'brief_drafts_bulk') {
    requireRole('editor');
    require_once __DIR__ . '/../lib/ContentBrief.php';
    require_once __DIR__ . '/../lib/PageDraft.php';
    $rep = GeoAudit::load($storage);
    $created = [];
    $skipped = [];
    foreach ((array)($rep['content_briefs'] ?? []) as $brief) {
        if (!is_array($brief)) continue;
        if (!empty($brief['home']) || (string)($brief['path'] ?? '') === '/') { $skipped[] = '/'; continue; }
        $title = trim((string)($brief['title'] ?? ''));
        if ($title === '') continue;
        $st = $pdo->prepare("SELECT 1 FROM pages WHERE title = ? AND status = 'draft' LIMIT 1");
        $st->execute([$title]);
        if ($st->fetch()) { $skipped[] = (string)($brief['path'] ?? ''); continue; }
        $res = PageDraft::fromBrief($pdo, $brief, 'geo');
        if (!empty($res['ok'])) $created[] = ['id' => (int)$res['id'], 'slug' => (string)$res['slug'], 'path' => (string)($brief['path'] ?? '')];
    }
    audit('geo_brief_drafts_bulk', 'created=' . count($created) . ' skipped=' . count($skipped));
    out(['ok' => true, 'created' => $created, 'skipped' => $skipped]);
}

RateLimit::check($pdo, 'geo_audit', 10, 60);
try {
    $report = GeoAudit::run($siteDir);
    GeoAudit::save($report, $storage);
    $sum = $report['summary'];
    audit('geo_audit_run', 'pages=' . $sum['pages'] . ' score=' . $sum['score'] . ' llms=' . (!empty($sum['llms']['exists']) ? 'var' : 'yok'));
    out(['ok' => true, 'report' => $report]);
} catch (RuntimeException $e) {
    fail('not_published', 409, ['message' => $e->getMessage()]);
}
