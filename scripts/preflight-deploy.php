<?php
// Canliya cikis oncesi yerel on kontrol. Salt okunur; hicbir dosyaya yazmaz.
// Kullanim: php scripts/preflight-deploy.php [--site=<dizin|kisa-ad>] [--domain=https://ornek.com] [--with-tests] [--json]
//
// --site verilmezse public/site'in canonical alan adi algilanir ve kapilar o
// alan adiyla calistirilir (yanlis site karsilastirmasi olmaz). --site bir yol
// (mutlak ya da depo kokune gore) ya da ~/hayos-local altindaki kisa ad olabilir;
// --domain verilmezse ayni sekilde canonical'dan okunur.
declare(strict_types=1);

$root = dirname(__DIR__);
$opts = getopt('', ['with-tests', 'json', 'site:', 'domain:']);
$asJson = array_key_exists('json', $opts);
$siteOpt = isset($opts['site']) && is_string($opts['site']) ? trim($opts['site']) : '';
$domainOpt = isset($opts['domain']) && is_string($opts['domain']) ? trim($opts['domain']) : '';
$results = []; // [level, group, message]  level: ok|warn|fail

// Dizindeki index.html'den canonical (ya da og:url) alan adini okur.
$detectDomain = static function (string $dir): string {
    $index = $dir . '/index.html';
    if (!is_file($index)) return '';
    $html = (string)@file_get_contents($index);
    if (preg_match('#<link\b[^>]*\brel=["\']canonical["\'][^>]*\bhref=["\'](https?://[^/"\']+)#i', $html, $m)) return rtrim($m[1], '/');
    if (preg_match('#<meta\b[^>]*property=["\']og:url["\'][^>]*content=["\'](https?://[^/"\']+)#i', $html, $m)) return rtrim($m[1], '/');
    return '';
};
// --site degeri: mutlak yol, depo kokune gore yol ya da ~/hayos-local/<ad>.
$resolveSite = static function (string $s) use ($root): string {
    if ($s === '') return '';
    if (is_dir($s)) return rtrim($s, '/');
    $cand = $root . '/' . ltrim($s, '/');
    if (is_dir($cand)) return rtrim($cand, '/');
    $local = rtrim((string)getenv('HOME'), '/') . '/hayos-local/' . $s;
    if (is_dir($local)) return rtrim($local, '/');
    return '';
};

$add = static function (string $level, string $group, string $msg) use (&$results): void {
    $results[] = ['level' => $level, 'group' => $group, 'message' => $msg];
};
$sh = static function (string $cmd) use ($root): array {
    $out = []; $code = 0;
    exec('cd ' . escapeshellarg($root) . ' && ' . $cmd . ' 2>&1', $out, $code);
    return [$code, trim(implode("\n", $out))];
};

// 1) Ortam
$add(PHP_VERSION_ID >= 80100 ? 'ok' : 'fail', 'php', 'PHP ' . PHP_VERSION . ' (>= 8.1 gerekli)');
foreach (['pdo_mysql', 'mbstring', 'zip', 'gd'] as $ext) {
    $add(extension_loaded($ext) ? 'ok' : 'fail', 'php', "uzanti $ext" . (extension_loaded($ext) ? '' : ' YOK'));
}

// 2) Git durumu
[$c, $head] = $sh('git log -1 --format="%h %s"');
$add($c === 0 ? 'ok' : 'fail', 'git', 'HEAD: ' . ($head !== '' ? mb_substr($head, 0, 90) : 'okunamadi'));
[$c, $dirty] = $sh('git status --porcelain');
$dirtyLines = array_values(array_filter(explode("\n", $dirty)));
if ($dirtyLines === []) {
    $add('ok', 'git', 'calisma agaci temiz');
} else {
    $add('warn', 'git', count($dirtyLines) . ' degisiklik commit disi: ' . implode(', ', array_map(static fn($l) => ltrim(substr($l, 2)), array_slice($dirtyLines, 0, 6))));
}

// 3) Admin build
$manifest = $root . '/public/admin/assets/manifest.json';
if (is_file($manifest)) {
    $assets = is_dir($root . '/public/admin/assets') ? count(glob($root . '/public/admin/assets/*')) : 0;
    $newestSrc = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if ($f->isFile()) $newestSrc = max($newestSrc, $f->getMTime()); }
    $stale = $newestSrc > filemtime($manifest);
    $add($stale ? 'warn' : 'ok', 'build', "manifest var, $assets varlik" . ($stale ? '; src bundan yeni, npm run build:admin calistir' : ''));
} else {
    $add('fail', 'build', 'public/admin/assets/manifest.json yok (npm run build:admin)');
}

// 4) Migration sayisi
$migs = glob($root . '/database/migrations/*.php') ?: [];
$add(count($migs) > 0 ? 'ok' : 'fail', 'db', count($migs) . ' migration dosyasi; en yeniler: ' . implode(', ', array_map('basename', array_slice($migs, -4))));

// 5) Yayin ciktilari + kapilar
require_once $root . '/admin/lib/SchemaService.php';
require_once $root . '/admin/lib/SeoGate.php';
require_once $root . '/admin/lib/PerfGate.php';
require_once $root . '/admin/lib/LinkChecker.php';
// Denetlenecek site(lar): --site verildiyse yalniz o; verilmezse public/site
// (alan adi canonical'dan algilanir) + varsa example-site test dizini.
$sites = [];
$artDir = $root . '/public/site';
if ($siteOpt !== '') {
    $resolved = $resolveSite($siteOpt);
    if ($resolved === '') {
        $add('fail', 'site', '--site yolu bulunamadi: ' . $siteOpt . ' (mutlak yol, depo koku ya da ~/hayos-local/<ad>)');
        $artDir = '';
    } else {
        $artDir = $resolved;
        $dom = $domainOpt !== '' ? rtrim($domainOpt, '/') : $detectDomain($resolved);
        if ($dom === '') {
            $add('fail', 'site', 'alan adi belirlenemedi: ' . $resolved . ' icin --domain=https://ornek.com verin (canonical yok)');
        } else {
            $sites[] = ['ad' => (string)preg_replace('#^https?://#', '', $dom), 'dir' => $resolved, 'domain' => $dom, 'opts' => ['has_org' => true, 'noindex_allowed' => ['404.html' => true, 'tesekkurler.html' => true]]];
        }
    }
} else {
    $pubDomain = $detectDomain($artDir);
    if ($pubDomain !== '') {
        $sites[] = ['ad' => (string)preg_replace('#^https?://#', '', $pubDomain), 'dir' => $artDir, 'domain' => $pubDomain, 'opts' => ['has_org' => true, 'noindex_allowed' => ['404.html' => true, 'tesekkurler.html' => true]]];
    } else {
        $add('warn', 'site', 'public/site alan adi okunamadi (canonical/og:url yok); --site=... --domain=... verin');
    }
    $exampleSite = dirname($root) . '/example-site/hayos-goc/site_test';
    if (is_dir($exampleSite) && realpath($exampleSite) !== realpath($artDir)) {
        $sites[] = ['ad' => 'example.org', 'dir' => $exampleSite, 'domain' => 'https://example.org', 'opts' => ['has_org' => true]];
    }
}
foreach ($sites as $s) {
    if (!is_dir($s['dir'])) { $add('warn', 'site', $s['ad'] . ': yayin dizini yok (' . $s['dir'] . ')'); continue; }
    try {
        $g = SeoGate::checkRelease($s['dir'], $s['domain'], $s['opts']);
        $p = PerfGate::checkRelease($s['dir'], $s['domain']);
        $l = LinkChecker::checkRelease($s['dir'], $s['domain']);
        $gf = ($g['summary']['errors'] ?? -1) === 0 && ($g['summary']['warnings'] ?? -1) === 0;
        $pf2 = ($p['summary']['warnings'] ?? -1) === 0;
        $lf = ($l['summary']['broken_links'] ?? -1) === 0 && ($l['summary']['broken_assets'] ?? -1) === 0 && ($l['summary']['redirected'] ?? -1) === 0;
        $add($gf ? 'ok' : 'fail', 'gate', $s['ad'] . ' SEO: ' . json_encode($g['summary']));
        $add($pf2 ? 'ok' : 'fail', 'gate', $s['ad'] . ' perf: ' . json_encode($p['summary']));
        $add($lf ? 'ok' : 'fail', 'gate', $s['ad'] . ' link: broken=' . ($l['summary']['broken_links'] + $l['summary']['broken_assets']) . ' redirected=' . $l['summary']['redirected']);
    } catch (Throwable $e) {
        $add('fail', 'gate', $s['ad'] . ': ' . $e->getMessage());
    }
}

// 6) Yayin artefaktlari (--site verildiyse o dizin, degilse public/site)
$site = $artDir;
$siteLabel = $site !== '' && str_starts_with($site, $root . '/') ? substr($site, strlen($root) + 1) : $site;
if ($site !== '') {
    foreach (['.htaccess', 'robots.txt', 'sitemap.xml', 'rss.xml', '404.html', 'index.html'] as $f) {
        $add(is_file($site . '/' . $f) ? 'ok' : 'fail', 'artefakt', $siteLabel . '/' . $f);
    }
}
if ($site !== '' && is_file($site . '/.htaccess')) {
    $ht = (string)file_get_contents($site . '/.htaccess');
    foreach (['RewriteEngine On' => 'temiz URL', 'sitemap.xml' => 'sitemap' ] as $needle => $label) {
        // sitemap.xml .htaccess icinde gecmeyebilir; sadece varlik kontrolu bilgi amacli
    }
    $add(str_contains($ht, 'RewriteEngine On') ? 'ok' : 'warn', 'artefakt', '.htaccess rewrite kurali var');
    $keyFiles = array_values(array_filter(array_map('basename', glob($site . '/*.txt') ?: []), static fn($n) => preg_match('/^[a-f0-9]{32}\.txt$/', $n) === 1));
    $add($keyFiles !== [] ? 'ok' : 'warn', 'artefakt', 'IndexNow anahtari: ' . ($keyFiles !== [] ? $keyFiles[0] : 'yok'));
} elseif ($site !== '') {
    $add('fail', 'artefakt', $siteLabel . '/.htaccess yok (publish calistir)');
}

// 7) Istege bagli: testler
if (array_key_exists('with-tests', $opts)) {
    $php = PHP_BINARY;
    $env = 'PANEL_DB_HOST=' . escapeshellarg(getenv('PANEL_DB_HOST') ?: '127.0.0.1') . ' PANEL_DB_NAME=' . escapeshellarg(getenv('PANEL_DB_NAME') ?: 'hayos_smoke')
        . ' PANEL_DB_USER=' . escapeshellarg(getenv('PANEL_DB_USER') ?: 'hayos_smoke') . ' PANEL_DB_PASS=' . escapeshellarg(getenv('PANEL_DB_PASS') ?: 'smoke-parola');
    [$tc, $tout] = $sh("$env " . escapeshellarg($php) . ' tests/run.php');
    $last = implode(' | ', array_slice(array_filter(explode("\n", $tout)), -1));
    $add($tc === 0 ? 'ok' : 'fail', 'test', 'tests/run.php: ' . mb_substr($last, 0, 120));
}

$fails = count(array_filter($results, static fn($r) => $r['level'] === 'fail'));
$warns = count(array_filter($results, static fn($r) => $r['level'] === 'warn'));
if ($asJson) {
    echo json_encode(['ok' => $fails === 0, 'fails' => $fails, 'warns' => $warns, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    $sym = ['ok' => 'OK  ', 'warn' => '!   ', 'fail' => 'FAIL'];
    $cur = '';
    foreach ($results as $r) {
        if ($r['group'] !== $cur) { echo "\n[" . strtoupper($r['group']) . "]\n"; $cur = $r['group']; }
        printf("  %s %s\n", $sym[$r['level']], $r['message']);
    }
    echo "\nSonuc: " . ($fails === 0 ? 'HAZIR' : 'ENGELLI') . " - $fails hata, $warns uyari\n";
}
exit($fails === 0 ? 0 : 1);
