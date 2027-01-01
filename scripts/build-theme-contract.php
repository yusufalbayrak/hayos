#!/usr/bin/env php
<?php
declare(strict_types=1);

// HayOS tema sözleşmesini tek kaynaktan üretir.
// Kullanım: php scripts/build-theme-contract.php [--check]
// --check: dosyalar güncel değilse yazmadan 1 döner (CI/test için).

require_once dirname(__DIR__) . '/app/autoload.php';
require_once dirname(__DIR__) . '/admin/lib/ThemeContract.php';

$root = dirname(__DIR__);
$check = in_array('--check', $argv ?? [], true);

$targets = [
    'docs/theme-contract.json' => ThemeContract::json(),
    'docs/llms.txt' => ThemeContract::llms(),
];
// Panel prompt modulu yalniz gelistirme kaynaginda uretilir; release
// artefaktinda src/ bulunmaz, orada yalnizca docs sozlesmesi dogrulanir.
if (is_dir($root . '/src/features/operations')) {
    $targets['src/features/operations/themes-prompts.ts'] = ThemeContract::tsPromptsModule();
}

$stale = [];
foreach ($targets as $rel => $content) {
    $path = $root . '/' . $rel;
    $current = is_file($path) ? (string)file_get_contents($path) : '';
    if ($current === $content) {
        echo "ok: $rel\n";
        continue;
    }
    $stale[] = $rel;
    if ($check) {
        echo "stale: $rel\n";
        continue;
    }
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
    echo "wrote: $rel (" . strlen($content) . " bytes)\n";
}

if ($check && $stale !== []) {
    fwrite(STDERR, "Tema sözleşmesi güncel değil. Çalıştır: php scripts/build-theme-contract.php\n");
    exit(1);
}

echo "Contract v" . ThemeContract::CONTRACT_VERSION . " tamam.\n";
