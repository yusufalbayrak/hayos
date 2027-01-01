<?php
declare(strict_types=1);

// Release artefaktı temiz-dizin smoke testi.
// Kullanım: php tests/release-smoke.php [/path/to/extracted/release]
$root = rtrim((string)($argv[1] ?? dirname(__DIR__)), '/');
$fail = static function (string $message) use ($root): never {
    fwrite(STDERR, "release-smoke HATA ($root): $message\n");
    exit(1);
};

foreach ([
    'admin/install.php',
    'admin/lib/ThemeContract.php',
    'admin/lib/ThemeExample.php',
    'admin/api/health.php',
    'examples/theme-author-starter/theme.json',
    'examples/theme-author-starter/page.html',
    'examples/clean-blog/theme.json',
    'examples/clean-blog/LICENSE.txt',
    'examples/agency/theme.json',
    'examples/agency/LICENSE.txt',
    'examples/business-casual/theme.json',
    'examples/business-casual/LICENSE.txt',
    'examples/devtools/theme.json',
    'examples/devtools/LICENSE.txt',
    'examples/cocoon/theme.json',
    'examples/cocoon/LICENSE.txt',
    'examples/astrowind/theme.json',
    'examples/astrowind/LICENSE.txt',
    'examples/pulse/theme.json',
    'examples/pulse/LICENSE.txt',
    'examples/sprout/theme.json',
    'examples/sprout/LICENSE.txt',
    'examples/ember-olive/theme.json',
    'examples/ember-olive/LICENSE.txt',
    'examples/meridian/theme.json',
    'examples/meridian/LICENSE.txt',
    'examples/volt/theme.json',
    'examples/volt/LICENSE.txt',
    'examples/wildcard/theme.json',
    'examples/wildcard/LICENSE.txt',
    'examples/iris/theme.json',
    'examples/iris/LICENSE.txt',
    'examples/shift/theme.json',
    'examples/shift/LICENSE.txt',
    'examples/amelia-james/theme.json',
    'examples/amelia-james/LICENSE.txt',
    'examples/mara-lind/theme.json',
    'examples/mara-lind/LICENSE.txt',
    'examples/celestial/theme.json',
    'examples/celestial/LICENSE.txt',
    'examples/lawgroup/theme.json',
    'examples/lawgroup/LICENSE.txt',
    'examples/saasai/theme.json',
    'examples/saasai/LICENSE.txt',
    'examples/saasydark/theme.json',
    'examples/saasydark/LICENSE.txt',
    'examples/brickproperty/theme.json',
    'examples/brickproperty/LICENSE.txt',
    'examples/bistro/theme.json',
    'examples/bistro/LICENSE.txt',
    'examples/nutrio/theme.json',
    'examples/nutrio/LICENSE.txt',
    'examples/jrdev/theme.json',
    'examples/jrdev/LICENSE.txt',
    'examples/project-africa/theme.json',
    'examples/project-africa/LICENSE.txt',
    'examples/chatorigin/theme.json',
    'examples/chatorigin/LICENSE.txt',
    'docs/theme-contract.json',
    'docs/llms.txt',
    'docs/AI-THEME-GUIDE.md',
    'scripts/build-theme-contract.php',
    'public/router.php',
    'public/admin/assets/manifest.json',
] as $required) {
    if (!is_file($root . '/' . $required)) $fail("eksik dosya: $required");
}

require_once $root . '/app/autoload.php';
require_once $root . '/admin/lib/ThemeValidator.php';
require_once $root . '/admin/lib/ThemeExample.php';
require_once $root . '/admin/lib/ThemeContract.php';

if ((string)file_get_contents($root . '/docs/theme-contract.json') !== ThemeContract::json()) {
    $fail('docs/theme-contract.json ThemeContract ile uyumsuz');
}
if ((string)file_get_contents($root . '/docs/llms.txt') !== ThemeContract::llms()) {
    $fail('docs/llms.txt ThemeContract ile uyumsuz');
}
$router = (string)file_get_contents($root . '/public/router.php');
foreach (['/theme-contract.json', '/theme-llms.txt', '/theme-example.zip'] as $route) {
    if (!str_contains($router, "'$route'")) $fail("router public uc eksik: $route");
}

$zip = ThemeExample::createZip();
try {
    $validator = new ThemeValidator();
    $result = $validator->validate($zip, 'hayos-ornek-tema.zip');
    $validator->cleanup();
    if (($result['ok'] ?? false) !== true
        || ($result['errors'] ?? []) !== []
        || ($result['warnings'] ?? []) !== []) {
        $fail('ornek tema validator hatasi: ' . json_encode($result['errors'] ?? [], JSON_UNESCAPED_UNICODE));
    }
} catch (Throwable $e) {
    $fail('ornek tema zip hatasi: ' . $e->getMessage());
} finally {
    if (is_file($zip)) @unlink($zip);
}

echo "release-smoke ok: contract v" . ThemeContract::CONTRACT_VERSION . ", ornek tema dogrulandi\n";
