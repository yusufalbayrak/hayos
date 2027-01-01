<?php
declare(strict_types=1);

/** @return array{file:string,css?:list<string>,imports?:list<string>} */
function admin_asset_entry(string $entry): array
{
    static $manifest = null;
    if ($manifest === null) {
        $file = __DIR__ . '/assets/manifest.json';
        $decoded = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        $manifest = is_array($decoded) ? $decoded : [];
    }

    $asset = $manifest[$entry] ?? null;
    if (!is_array($asset) || !is_string($asset['file'] ?? null)) {
        http_response_code(503);
        exit('Admin varlıkları bulunamadı. Release paketi yeniden derlenmelidir.');
    }

    return $asset;
}

function admin_asset_tags(string $entry): string
{
    $asset = admin_asset_entry($entry);
    $file = __DIR__ . '/assets/manifest.json';
    $manifest = json_decode((string)file_get_contents($file), true);
    $css = [];
    $seen = [];
    $collectCss = static function (array $item) use (&$collectCss, &$css, &$seen, $manifest): void {
        foreach (($item['imports'] ?? []) as $import) {
            if (is_string($import) && !isset($seen[$import]) && isset($manifest[$import]) && is_array($manifest[$import])) {
                $seen[$import] = true;
                $collectCss($manifest[$import]);
            }
        }
        foreach (($item['css'] ?? []) as $stylesheet) {
            if (is_string($stylesheet)) $css[$stylesheet] = true;
        }
    };
    $collectCss($asset);
    $assetBase = defined('HAYOS_ADMIN_ASSET_BASE') ? (string)HAYOS_ADMIN_ASSET_BASE : '/admin/assets/';
    $tags = '';
    foreach (array_keys($css) as $stylesheet) {
        $tags .= '<link rel="stylesheet" href="' . $assetBase . htmlspecialchars($stylesheet, ENT_QUOTES, 'UTF-8') . '">';
    }
    $tags .= '<script type="module" src="' . $assetBase . htmlspecialchars($asset['file'], ENT_QUOTES, 'UTF-8') . '"></script>';
    return $tags;
}
