<?php
// Kotu niyetli tema paketi fixture uretici (Faz 5).
// Kullanim: php tests/fixtures/make-zip-fixtures.php [cikti-dizini]
// Her fixture ayri ZIP uretir; expected: ok=true yalnizca valid pakette.
declare(strict_types=1);

$outDir = $argv[1] ?? __DIR__;
if (!is_dir($outDir)) mkdir($outDir, 0755, true);

function mkzip(string $out, array $files): void
{
    @unlink($out);
    $z = new ZipArchive();
    if ($z->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "zip acilamadi: $out\n");
        exit(1);
    }
    foreach ($files as $name => $content) $z->addFromString($name, $content);
    $z->close();
}

$good = [
    'theme.json' => json_encode(['schema_version' => 1, 'name' => 'T', 'slug' => 'good-theme', 'version' => '1.0.0', 'templates' => ['home' => 'index.html', 'posts' => 'posts.html', 'post' => 'post.html', 'not_found' => '404.html']]),
    'index.html' => '<!doctype html><html><body>{{ site.name }}</body></html>',
    'posts.html' => '<!doctype html><html><body>{{#posts}}{{ title }}{{/posts}}</body></html>',
    'post.html' => '<!doctype html><html><body><h1>{{ post.title }}</h1><div>{{{ post.body }}}</div></body></html>',
    '404.html' => '<!doctype html><html><body>404</body></html>',
    'assets/css/style.css' => 'body{color:#000}',
];

$cases = [
    'valid' => $good,
    'zipslip' => array_merge($good, ['../evil.php' => '<?php evil();']),
    'php-file' => array_merge($good, ['shell.php' => '<?php evil();']),
    'htaccess' => array_merge($good, ['.htaccess' => 'AddType application/x-httpd-php .html']),
    'userini' => array_merge($good, ['.user.ini' => 'auto_prepend_file=x']),
    'double-ext' => array_merge($good, ['img.jpg.php' => 'x']),
    'unknown-ext' => array_merge($good, ['readme.xyz' => 'x']),
    'svg' => array_merge($good, ['icon.svg' => '<svg></svg>']),
    'nested-zip' => array_merge($good, ['inner.zip' => 'PK...']),
    'xss-handler' => array_merge($good, ['index.html' => '<!doctype html><html><body onload="evil()">{{ site.name }}</body></html>']),
    'xss-js-url' => array_merge($good, ['index.html' => '<!doctype html><html><body><a href="javascript:evil()">{{ site.name }}</a></body></html>']),
    'xss-iframe' => array_merge($good, ['index.html' => '<!doctype html><html><body><iframe src="https://evil.example"></iframe></body></html>']),
];

foreach ($cases as $name => $files) {
    mkzip($outDir . '/theme-' . $name . '.zip', $files);
    echo 'yazildi: theme-' . $name . ".zip\n";
}
