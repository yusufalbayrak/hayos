<?php
// Kopya sayfa tespiti + tek tikla 301.
// GET  -> {ok, groups:[{key,title,body_hash,keep_path,items:[{type,id,title,path,url,updated_at}]}], scanned:{pages,posts}}
// POST {pairs:[{from,to}]} (veya tek {from,to}) -> dogrula, elle yonlendirme
//      listesine ekle (settings.redirects_json), siteyi yeniden uret.
// Tespit kurali: ayni title + ayni normalize govde hash'i (DuplicateDetector).
// Yonlendirilen URL sitemap'ten duser ve SeoGate'te yok sayilir; kanonik
// sayfa tek kalir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('admin');
require_once __DIR__ . '/../lib/DuplicateDetector.php';
require_once __DIR__ . '/../lib/RedirectService.php';

global $pdo;

$domain = '';
try {
    $domain = (string)$pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn();
} catch (Throwable $e) {
    $domain = '';
}
if ($domain !== '' && !preg_match('#^https?://#i', $domain)) $domain = 'https://' . $domain;
$domain = rtrim($domain, '/');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $pageRows = [];
    $postRows = [];
    try {
        $pageRows = $pdo->query("SELECT id, slug, parent_id, title, body, status, purpose, no_index, updated_at FROM pages")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $pageRows = [];
    }
    try {
        $postRows = $pdo->query("SELECT id, slug, title, body, file, status, category, no_index, published_at, updated_at FROM posts")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $postRows = [];
    }

    // Sayfa yollarini yayinciyla ayni kuraldan turet (ebeveyn zinciri + slug).
    $byId = [];
    foreach ($pageRows as $r) $byId[(int)$r['id']] = $r;
    $pages = [];
    foreach ($pageRows as $r) {
        $chain = [(string)$r['slug']];
        $up = (int)($r['parent_id'] ?? 0);
        $seen = [(int)$r['id'] => true];
        $depth = 0;
        while ($up > 0 && $depth < 5 && isset($byId[$up]) && !isset($seen[$up])) {
            $seen[$up] = true;
            array_unshift($chain, (string)$byId[$up]['slug']);
            $up = (int)($byId[$up]['parent_id'] ?? 0);
            $depth++;
        }
        $path = '/' . implode('/', $chain);
        if (isset($chain[1]) && in_array($chain[0], ['assets', 'blocks'], true)) $path = '/' . $r['slug'];
        $pages[] = [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'body' => (string)$r['body'],
            'path' => $path,
            'status' => (string)($r['status'] ?? 'published'),
            'purpose' => (string)($r['purpose'] ?? 'normal'),
            'no_index' => (int)($r['no_index'] ?? 0),
            'updated_at' => (string)($r['updated_at'] ?? ''),
        ];
    }
    $posts = [];
    foreach ($postRows as $r) {
        $file = trim((string)($r['file'] ?? '')) !== '' ? basename((string)$r['file']) : ('article-' . $r['slug'] . '.html');
        $posts[] = [
            'id' => (int)$r['id'],
            'title' => (string)$r['title'],
            'body' => (string)$r['body'],
            'path' => '/' . preg_replace('/\.html$/i', '', $file),
            'status' => (string)($r['status'] ?? 'published'),
            'category' => (string)($r['category'] ?? ''),
            'no_index' => (int)($r['no_index'] ?? 0),
            'published_at' => (string)($r['published_at'] ?? ''),
            'updated_at' => (string)($r['updated_at'] ?? ''),
        ];
    }

    $groups = DuplicateDetector::findGroups($pages, $posts, 120, RedirectService::sourceSet(RedirectService::allRules($pdo)));
    foreach ($groups as &$g) {
        foreach ($g['items'] as &$it) {
            $it['url'] = $domain . $it['path'];
        }
        unset($it);
    }
    unset($g);

    out([
        'ok' => true,
        'groups' => $groups,
        'scanned' => ['pages' => count($pages), 'posts' => count($posts)],
    ]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$pairs = $b['pairs'] ?? null;
if (!is_array($pairs)) {
    if (isset($b['from'], $b['to'])) $pairs = [['from' => $b['from'], 'to' => $b['to']]];
    else fail('invalid', 422, ['message' => 'pairs dizisi zorunlu.']);
}
if ($pairs === []) fail('invalid', 422, ['message' => 'At least one pair is required.']);
if (count($pairs) > 200) fail('too_many', 422);

// Mevcut elle listeyi oku; yeni ciftleri ekle/guncelle (from anahtari, kucuk harf).
$raw = '';
try {
    $raw = (string)$pdo->query("SELECT v FROM settings WHERE k = 'redirects_json' LIMIT 1")->fetchColumn();
} catch (Throwable $e) {
    $raw = '';
}
$list = $raw !== '' ? json_decode($raw, true) : [];
if (!is_array($list)) $list = [];
$map = [];
foreach ($list as $r) {
    if (!is_array($r)) continue;
    $from = trim((string)($r['from'] ?? ''));
    $to = trim((string)($r['to'] ?? ''));
    if ($from === '' || $to === '') continue;
    $map[strtolower($from)] = ['from' => $from, 'to' => $to];
}

$added = 0;
foreach ($pairs as $pair) {
    if (!is_array($pair)) fail('invalid', 422);
    $from = trim((string)($pair['from'] ?? ''));
    $to = trim((string)($pair['to'] ?? ''));
    // Kopya yonlendirmesi yalniz site-ici yol hedefler.
    if (!preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{1,180}$#', $from)) fail('invalid_from', 422, ['message' => "Invalid source: $from"]);
    if ($from === '/' || !preg_match('#^/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$#', $to)) fail('invalid_to', 422, ['message' => "Invalid target: $to"]);
    if (strcasecmp($from, $to) === 0) fail('invalid', 422, ['message' => "Kaynak=hedef: $from"]);
    $map[strtolower($from)] = ['from' => $from, 'to' => $to];
    $added++;
}
if (count($map) > 2000) fail('too_many', 422);

try {
    $stmt = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $stmt->execute(['redirects_json', json_encode(array_values($map), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
} catch (Throwable $e) {
    error_log('duplicates redirects save: ' . $e->getMessage());
    fail('store', 500);
}

$publication = site_rebuild();
audit('duplicate_redirect', $added . ' kopya yonlendirildi');
out_with_publication(['ok' => true, 'saved_count' => $added, 'redirects' => array_values($map)], $publication);
