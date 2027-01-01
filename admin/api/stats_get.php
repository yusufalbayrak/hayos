<?php
// Panel ozeti: gercek sayilar + aylik/gunluk/saatlik uretim serileri.
// `range` ile zaman araligina gore `period` verisi de doner: 24h, 7d, month,
// 3m, 1y, all ve custom (from/to YYYY-MM-DD) secenekleri.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$me = requireAuth();
use MiniCms\Security\RateLimit;
RateLimit::check($pdo, 'stats', 90, 60);
// Yazar yalniz kendi iceriginin metriklerini gorur; site geneli kaynaklar
// (abone, medya, goruntulenme) paylasimli kaldigi icin yazara da acik kalir.
$mine = currentRole() === 'author' ? (int)$me : 0;
$scopeWhere = $mine > 0 ? ' WHERE owner_admin_id = ' . $mine : '';
$scopeAnd = $mine > 0 ? ' AND owner_admin_id = ' . $mine : '';
$posts = (int)$pdo->query("SELECT COUNT(*) c FROM posts" . $scopeWhere)->fetch()['c'];
$pub = (int)$pdo->query("SELECT COUNT(*) c FROM posts WHERE status = 'published'" . $scopeAnd)->fetch()['c'];
$drafts = (int)$pdo->query("SELECT COUNT(*) c FROM posts WHERE status = 'draft'" . $scopeAnd)->fetch()['c'];
$scheduled = (int)$pdo->query("SELECT COUNT(*) c FROM posts WHERE status = 'scheduled'" . $scopeAnd)->fetch()['c'];
$archived = (int)$pdo->query("SELECT COUNT(*) c FROM posts WHERE status = 'archived'" . $scopeAnd)->fetch()['c'];
$subs = (int)$pdo->query('SELECT COUNT(*) c FROM subscribers')->fetch()['c'];
$media = (int)$pdo->query('SELECT COUNT(*) c FROM media')->fetch()['c'];
$views = (int)$pdo->query('SELECT COUNT(*) c FROM pageviews')->fetch()['c'];
$avg = $pdo->query('SELECT AVG(seo_score) a FROM posts' . $scopeWhere)->fetch()['a'];
$TR = [1 => 'Oca', 'Feb', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Aug', 'Eyl', 'Eki', 'Kas', 'Ara'];
$months = [];
$firstYm = null;
$r = $pdo->query('SELECT DATE_FORMAT(MIN(created_at), \'%Y-%m\') m FROM posts' . $scopeWhere)->fetch();
if ($r && $r['m']) $firstYm = $r['m'];
for ($i = 11; $i >= 0; $i--) {
    $t = strtotime("-$i months");
    $ym = date('Y-m', $t);
    $lbl = $TR[(int)date('n', $t)];
    $p = $pdo->prepare("SELECT COUNT(*) c FROM posts WHERE DATE_FORMAT(created_at, '%Y-%m') = ?" . $scopeAnd);
    $p->execute([$ym]);
    $s = $pdo->prepare("SELECT COUNT(*) c FROM subscribers WHERE DATE_FORMAT(created_at, '%Y-%m') = ?");
    $s->execute([$ym]);
    $months[] = ['m' => $lbl, 'posts' => (int)$p->fetch()['c'], 'subs' => (int)$s->fetch()['c']];
}
$allMonths = [];
if ($firstYm) {
    $t = strtotime($firstYm . '-01');
    $end = strtotime(date('Y-m-01'));
    while ($t <= $end) {
        $ym = date('Y-m', $t);
        $lbl = $TR[(int)date('n', $t)] . ' ' . date('y', $t);
        $p = $pdo->prepare("SELECT COUNT(*) c FROM posts WHERE DATE_FORMAT(created_at, '%Y-%m') = ?" . $scopeAnd);
        $p->execute([$ym]);
        $s = $pdo->prepare("SELECT COUNT(*) c FROM subscribers WHERE DATE_FORMAT(created_at, '%Y-%m') = ?");
        $s->execute([$ym]);
        $allMonths[] = ['m' => $lbl, 'posts' => (int)$p->fetch()['c'], 'subs' => (int)$s->fetch()['c']];
        $t = strtotime('+1 month', $t);
    }
}
$daily = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $lbl = date('d', strtotime($d)) . ' ' . $TR[(int)date('n', strtotime($d))];
    $p = $pdo->prepare('SELECT COUNT(*) c FROM posts WHERE DATE(created_at) = ?' . $scopeAnd);
    $p->execute([$d]);
    $s = $pdo->prepare('SELECT COUNT(*) c FROM subscribers WHERE DATE(created_at) = ?');
    $s->execute([$d]);
    $v = $pdo->prepare('SELECT COUNT(*) c FROM pageviews WHERE DATE(viewed_at) = ?');
    $v->execute([$d]);
    $daily[] = ['m' => $lbl, 'posts' => (int)$p->fetch()['c'], 'subs' => (int)$s->fetch()['c'], 'views' => (int)$v->fetch()['c']];
}
$hourly = [];
for ($i = 23; $i >= 0; $i--) {
    $h = date('Y-m-d H:00:00', strtotime("-$i hours"));
    $lbl = date('H:00', strtotime($h));
    $v = $pdo->prepare('SELECT COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND viewed_at < ?');
    $v->execute([$h, date('Y-m-d H:00:00', strtotime($h . ' +1 hour'))]);
    $hourly[] = ['m' => $lbl, 'views' => (int)$v->fetch()['c']];
}
$cats = $pdo->query('SELECT category, COUNT(*) c FROM posts' . $scopeWhere . ' GROUP BY category')->fetchAll();
$catMap = [];
foreach ($cats as $c) $catMap[$c['category']] = (int)$c['c'];
// Okunma eslestirmesi: makale dosyasi -> sayfa yolu -> goruntulenme sayisi.
$viewsBySlug = [];
try {
    $pub2 = $pdo->query("SELECT slug, file FROM posts WHERE status = 'published'" . $scopeAnd)->fetchAll();
    $slug2paths = [];
    foreach ($pub2 as $p) {
        $f = !empty($p['file']) ? (string)$p['file'] : ($p['slug'] . '.html');
        $slug2paths[$p['slug']][] = '/' . $f;
    }
    $vc = $pdo->query('SELECT path, COUNT(*) c FROM pageviews GROUP BY path')->fetchAll();
    foreach ($vc as $row) {
        $path = (string)$row['path'];
        $file = basename($path);
        foreach ($slug2paths as $slug => $paths) {
            foreach ($paths as $pp) {
                if (basename($pp) === $file) $viewsBySlug[$slug] = ($viewsBySlug[$slug] ?? 0) + (int)$row['c'];
            }
        }
    }
} catch (Throwable $e) { /* sayac tablosu yoksa sessiz gec */ }
// Goruntulenme gosterimi onumuzdeki ayardir: sayi toplanir ama sekil
// (analitik kart) yalnizca kapatanin actigi durumda dashboard'da durur.
$analyticsSetting = '';
try {
    $analyticsSetting = (string)$pdo->query("SELECT v FROM settings WHERE k = 'feature_analytics'")->fetchColumn();
} catch (Throwable $e) {
}

// --- Analiz periyodu: zaman araligi secimi + kova boyutlandirma ---
$range = strtolower(trim((string)($_GET['range'] ?? '7d')));
$fromRaw = trim((string)($_GET['from'] ?? ''));
$toRaw = trim((string)($_GET['to'] ?? ''));
$validRanges = ['24h', '7d', 'month', '3m', '1y', 'all', 'custom'];
if (!in_array($range, $validRanges, true)) fail('invalid_range', 422);
if ($range === 'custom') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromRaw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toRaw)) fail('invalid_range', 422);
    if ($fromRaw > $toRaw) fail('invalid_range', 422);
    $dStart = $fromRaw . ' 00:00:00';
    $dEnd = $toRaw . ' 23:59:59';
} else {
    switch ($range) {
        case '24h':
            $dStart = date('Y-m-d H:i:s', strtotime('-24 hours'));
            $dEnd = date('Y-m-d H:i:s');
            break;
        case '7d':
            $dStart = date('Y-m-d', strtotime('-6 days')) . ' 00:00:00';
            $dEnd = date('Y-m-d') . ' 23:59:59';
            break;
        case 'month':
            $dStart = date('Y-m-01') . ' 00:00:00';
            $dEnd = date('Y-m-d H:i:s');
            break;
        case '3m':
            $dStart = date('Y-m-01', strtotime('-2 months')) . ' 00:00:00';
            $dEnd = date('Y-m-d H:i:s');
            break;
        case '1y':
            $dStart = date('Y-m-01', strtotime('-11 months')) . ' 00:00:00';
            $dEnd = date('Y-m-d H:i:s');
            break;
        default: // all
            $mn = $pdo->query('SELECT MIN(viewed_at) m FROM pageviews')->fetch();
            $dStart = ($mn && $mn['m']) ? date('Y-m-d 00:00:00', strtotime((string)$mn['m'])) : '2000-01-01 00:00:00';
            $dEnd = date('Y-m-d H:i:s');
    }
}
$dStartEpoch = (int)strtotime($dStart);
$dEndEpoch = (int)strtotime($dEnd);
$spanDays = max(0, ($dEndEpoch - $dStartEpoch) / 86400);
// Kova boyutu: 2 gune kadar saatlik, 62 gune kadar gunluk, 186 gune kadar
// haftalik, sonrasi aylik. Grafik nokta sayisini sinirli tutar.
$mode = $spanDays <= 2 ? 'hourly' : ($spanDays <= 62 ? 'daily' : ($spanDays <= 186 ? 'weekly' : 'monthly'));

$series = [];
if ($mode === 'hourly') {
    $q = $pdo->prepare("SELECT DATE_FORMAT(viewed_at, '%Y-%m-%d %H:00') g, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND viewed_at <= ? GROUP BY g");
    $q->execute([$dStart, $dEnd]);
    $byKey = [];
    foreach ($q->fetchAll() as $r) $byKey[(string)$r['g']] = (int)$r['c'];
    $cap = (int)$spanDays * 24 + 24;
    if ($cap > 96) $cap = 96;
    for ($i = 0; $i < $cap; $i++) {
        $ts = $dStartEpoch + $i * 3600;
        if ($ts > $dEndEpoch) break;
        $series[] = ['m' => date('d H:00', $ts), 'views' => $byKey[date('Y-m-d H:00', $ts)] ?? 0];
    }
} else {
    $q = $pdo->prepare('SELECT DATE(viewed_at) g, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND viewed_at <= ? GROUP BY g');
    $q->execute([$dStart, $dEnd]);
    $byDay = [];
    foreach ($q->fetchAll() as $r) $byDay[(string)$r['g']] = (int)$r['c'];
    if ($mode === 'daily' || $mode === 'weekly') {
        $step = $mode === 'weekly' ? 7 : 1;
        $min = (int)floor($dStartEpoch / 86400);
        $max = (int)floor(($dEndEpoch + 7200) / 86400);
        for ($i = $min; $i <= $max; $i += $step) {
            $acc = 0;
            for ($j = 0; $j < $step && count($series) < 480; $j++) {
                $acc += $byDay[date('Y-m-d', ($i + $j) * 86400)] ?? 0;
            }
            $ts = $i * 86400;
            $series[] = ['m' => date('d', $ts) . ' ' . $TR[(int)date('n', $ts)], 'views' => $acc];
        }
    } else { // monthly
        $ymk = [];
        foreach ($byDay as $day => $c) $ymk[substr((string)$day, 0, 7)] = ($ymk[substr((string)$day, 0, 7)] ?? 0) + (int)$c;
        $endYm = date('Y-m', $dEndEpoch);
        $t = $dStartEpoch;
        while (date('Y-m', $t) <= $endYm && count($series) < 480) {
            $series[] = ['m' => $TR[(int)date('n', $t)] . ' ' . date('y', $t), 'views' => $ymk[date('Y-m', $t)] ?? 0];
            $t = strtotime('+1 month', $t);
        }
    }
}
$periodTotal = 0;
foreach ($series as $s) $periodTotal += (int)$s['views'];
$periodAvg = $spanDays >= 1 ? (int)round($periodTotal / $spanDays) : $periodTotal;
// Aralikta en cok okunan icerik (slug eslestirmesi; sayfa goruntulenmeleri haric).
$top = [];
$slug2paths = $slug2paths ?? [];
if ($slug2paths !== []) {
    $qv = $pdo->prepare('SELECT path, COUNT(*) c FROM pageviews WHERE viewed_at >= ? AND viewed_at <= ? GROUP BY path ORDER BY c DESC LIMIT 240');
    $qv->execute([$dStart, $dEnd]);
    $acc = [];
    foreach ($qv->fetchAll() as $row) {
        $file = basename((string)$row['path']);
        foreach ($slug2paths as $slug => $paths) {
            foreach ($paths as $pp) {
                if (basename($pp) === $file) $acc[$slug] = ($acc[$slug] ?? 0) + (int)$row['c'];
            }
        }
    }
    arsort($acc);
    foreach (array_slice($acc, 0, 6, true) as $slug => $count) $top[] = ['slug' => $slug, 'views' => $count];
}
$rangeLabels = ['24h' => 'Son 24 saat', '7d' => 'Last 7 days', 'month' => 'Bu ay', '3m' => 'Son 3 ay', '1y' => 'Last 1 year', 'all' => 'All time', 'custom' => 'Custom'];

// Ilk yayin kontrol listesi: gercek ayar + tema + icerik + yayin hedefi durumu.
$siteName = '';
$siteDomain = '';
try {
    foreach ($pdo->query("SELECT k, v FROM settings WHERE k IN ('site_name', 'domain')") as $row) {
        if ($row['k'] === 'site_name') $siteName = trim((string)$row['v']);
        if ($row['k'] === 'domain') $siteDomain = trim((string)$row['v']);
    }
} catch (Throwable $e) {
    // Eski/eksik semada kontrol listesi bos gunlerle devam eder.
}
$activeThemeExists = false;
try {
    $activeThemeExists = (bool)$pdo->query("SELECT 1 FROM themes WHERE status = 'active' LIMIT 1")->fetchColumn();
} catch (Throwable $e) {
}
$pageCount = 0;
try {
    $pageCount = (int)$pdo->query('SELECT COUNT(*) c FROM pages')->fetchColumn();
} catch (Throwable $e) {
}
$siteDir = getenv('HAYOS_SITE_DIR');
if ($siteDir === false || trim((string)$siteDir) === '') {
    $siteDirFile = dirname(__DIR__, 2) . '/app/site_dir.txt';
    if (is_file($siteDirFile)) $siteDir = trim((string)@file_get_contents($siteDirFile));
}
$siteDir = trim((string)$siteDir);
if ($siteDir !== '' && $siteDir[0] !== '/') $siteDir = dirname(__DIR__, 2) . '/' . $siteDir;
if ($siteDir === '') $siteDir = dirname(__DIR__, 2) . '/public/site';
$siteIndex = rtrim($siteDir, '/') . '/index.html';
$isPublished = is_file($siteIndex);
require_once __DIR__ . '/../lib/SiteReadiness.php';
require_once __DIR__ . '/../lib/Onboarding.php';
require_once __DIR__ . '/../lib/FirstRunMetrics.php';
$onboarding = SiteReadiness::evaluate(Onboarding::signals($pdo));
$onboarding['has_active_theme'] = $activeThemeExists;
$firstRun = \FirstRunMetrics::report($pdo);

out(['ok' => true, 'stats' => [
    'posts' => $posts, 'published' => $pub, 'drafts' => $drafts,
    'scheduled' => $scheduled, 'archived' => $archived, 'subs' => $subs, 'media' => $media,
    'views' => $views, 'avgSeo' => $avg === null ? 0 : (int)round((float)$avg),
    'analytics' => $analyticsSetting === '1',
    'onboarding' => $onboarding,
    'first_run' => $firstRun,
    'months' => $months, 'allMonths' => $allMonths, 'daily' => $daily, 'hourly' => $hourly,
    'cats' => $catMap, 'viewsBySlug' => $viewsBySlug,
    'period' => [
        'key' => $range,
        'label' => $rangeLabels[$range],
        'start' => date('Y-m-d', $dStartEpoch),
        'end' => date('Y-m-d', $dEndEpoch),
        'mode' => $mode,
        'total' => $periodTotal,
        'avgPerDay' => $periodAvg,
        'series' => $series,
        'top' => $top,
    ],
]]);
