<?php
// Menü önbelleği (storage/cache/menus.json): DB menü ağacını yayın ve menü
// kaydı sırasında yeniden üretir. MustacheLite ({{menu:location}}) ve
// ThemePublisher bu dosyayı okur; önceden hiçbir kod yazmıyordu ve düzenlenen
// menülerin yayına yansımamasına, taze kurulumlarda varsayılan menüye dönülmesine
// neden oluyordu.
declare(strict_types=1);

require_once __DIR__ . '/../../app/Support/LogDir.php';

function menu_cache_file(): string
{
    return hayos_storage_dir() . '/cache/menus.json';
}

/**
 * DB menülerini location -> ağaç biçiminde döndürür (MustacheLite yapısı).
 * Tablo yoksa veya hata olursa boş dizi (kayıt sessizce geçilir).
 *
 * @return array<string, list<array<string, mixed>>>
 */
function menus_from_db(PDO $pdo): array
{
    try {
        $menus = $pdo->query('SELECT id, location FROM menus')->fetchAll(PDO::FETCH_ASSOC);
        $items = $pdo->query('SELECT * FROM menu_items ORDER BY menu_id, sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    if (!$menus) return [];
    $byMenu = [];
    foreach ($menus as $m) $byMenu[(int)$m['id']] = [];
    foreach ($items as $it) {
        $mid = (int)$it['menu_id'];
        if (!isset($byMenu[$mid])) continue;
        $byMenu[$mid][] = $it;
    }
    $result = [];
    foreach ($menus as $m) {
        $tree = menu_build_tree($byMenu[(int)$m['id']]);
        if ($tree !== []) $result[(string)$m['location']] = $tree;
    }
    return $result;
}

/** @param list<array<string, mixed>> $flat */
function menu_build_tree(array $flat): array
{
    $nodes = [];
    foreach ($flat as $it) $nodes[(int)$it['id']] = $it;
    $roots = [];
    foreach ($flat as $it) {
        $pid = (int)($it['parent_id'] ?? 0);
        if ($pid > 0 && isset($nodes[$pid])) {
            if (!isset($nodes[$pid]['children'])) $nodes[$pid]['children'] = [];
            $nodes[$pid]['children'][] = &$nodes[(int)$it['id']];
            continue;
        }
        $roots[] = &$nodes[(int)$it['id']];
    }
    return $roots;
}

/** Menü önbelleğini DB'den atomik biçimde yeniden üretir. */
function write_menu_cache(PDO $pdo): void
{
    $data = menus_from_db($pdo);
    $file = menu_cache_file();
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return;
    $tmp = @tempnam($dir, 'menus');
    if ($tmp === false) return;
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        return;
    }
    @rename($tmp, $file);
    @chmod($file, 0644);
}