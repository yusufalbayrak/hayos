<?php
declare(strict_types=1);
namespace MiniCms\Controllers;
use MiniCms\Http\Request;
use MiniCms\Http\Response;

final class MenuController {
    public static function list(\PDO $pdo): void {
        $menus = $pdo->query('SELECT * FROM menus ORDER BY id')->fetchAll();
        $items = $pdo->query('SELECT * FROM menu_items ORDER BY menu_id, sort_order')->fetchAll();
        $result = [];
        foreach ($menus as $m) {
            $m['items'] = self::buildTree($items, (int)$m['id']);
            $result[] = $m;
        }
        Response::json(['ok' => true, 'menus' => $result]);
    }

    public static function save(\PDO $pdo): void {
        $b = Request::body();
        $menuId = (int)($b['menu_id'] ?? 0);
        $items = $b['items'] ?? [];
        if ($menuId <= 0) Response::fail('menu_id', 422);
        if (!is_array($items)) Response::fail('items', 422);

        $pdo->beginTransaction();
        try {
            // Menü etiketi ve footer kolon düzeni (4/3/1) panelden güncellenebilir.
            $label = trim((string)($b['label'] ?? ''));
            if ($label !== '') {
                $pdo->prepare('UPDATE menus SET label = ? WHERE id = ?')->execute([mb_substr($label, 0, 64), $menuId]);
            }
            if (isset($b['columns']) && in_array((int)$b['columns'], [1, 3, 4], true)) {
                $pdo->prepare('UPDATE menus SET columns = ? WHERE id = ?')->execute([(int)$b['columns'], $menuId]);
            }
            $pdo->prepare('DELETE FROM menu_items WHERE menu_id = ?')->execute([$menuId]);
            self::insertItems($pdo, $menuId, $items);
            $pdo->commit();
            // Cache'i yeniden üret (silme değil): yayın ve {{menu:...}} DB menüsünü kullanır.
            require_once dirname(__DIR__, 2) . '/admin/lib/menu-cache.php';
            write_menu_cache($pdo);
            // Canli statik sitenin menusu yayin aninda gomulur; duzenleme hemen
            // yansisin diye sitede yeniden uretim baslatilir.
            $publication = [];
            if (function_exists('site_rebuild')) {
                try {
                    $publication = site_rebuild();
                } catch (\Throwable $e) {
                    error_log('menu_save site_rebuild: ' . $e->getMessage());
                }
            }
            audit('menu_save', (string)$menuId);
            Response::json(['ok' => true] + ($publication !== [] ? ['publication' => $publication] : []));
        } catch (\Throwable $e) {
            $pdo->rollBack();
            error_log('menu_save: ' . $e->getMessage());
            Response::fail('store', 500);
        }
    }

    public static function create(\PDO $pdo): void {
        $b = Request::body();
        $label = trim((string)($b['label'] ?? ''));
        if ($label === '') Response::fail('label', 422);
        $columns = in_array((int)($b['columns'] ?? 4), [1, 3, 4], true) ? (int)$b['columns'] : 4;
        // Konum tahsisi: header/footer/mobile alanlarına yeni kayıt; tek rare
        // konum slug tasarımı kullanır. Konum listesi teması yönlendirir.
        $suggested = ['slug' => null, 'location' => null];
        $taken = [];
        try {
            foreach ($pdo->query('SELECT slug, location FROM menus')->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $taken[(string)$m['location']] = true;
            }
        } catch (Throwable $e) {
            Response::fail('store', 500);
        }
        foreach ([['header', 'primary'], ['footer', 'footer'], ['mobile', 'mobile']] as [$slug, $loc]) {
            if (!isset($taken[$loc])) { $suggested = ['slug' => $slug, 'location' => $loc]; break; }
        }
        if ($suggested['slug'] === null) Response::fail('locations', 422);
        try {
            $pdo->prepare('INSERT INTO menus (slug, location, label, columns) VALUES (?, ?, ?, ?)')
                ->execute([$suggested['slug'], $suggested['location'], mb_substr($label, 0, 64), $columns]);
            $menuId = (int)$pdo->lastInsertId();
            require_once dirname(__DIR__, 2) . '/admin/lib/menu-cache.php';
            write_menu_cache($pdo);
            audit('menu_create', (string)$menuId);
            Response::json(['ok' => true, 'menu' => ['id' => $menuId, 'slug' => $suggested['slug'], 'location' => $suggested['location'], 'label' => $label, 'columns' => $columns, 'items' => []]]);
        } catch (\Throwable $e) {
            error_log('menu_create: ' . $e->getMessage());
            Response::fail('store', 500);
        }
    }

    private static function insertItems(\PDO $pdo, int $menuId, array $items, ?int $parentId = null, int $depth = 0): void {
        if ($depth > 2) return;
        $ins = $pdo->prepare('INSERT INTO menu_items (menu_id, parent_id, label, url, target, sort_order, icon, object_type, object_id) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($items as $i => $item) {
            // URL sema whitelist'i: javascript:/data:/vbscript: menuden sitede
            // stored XSS uretemez. Kontrol karakteri disinda kalan gecemez.
            $url = trim((string)($item['url'] ?? ''));
            if ($url !== '' && preg_match('/[\x00-\x1F\x7F]/', $url)) $url = '';
            if ($url !== '' && !preg_match('~^(?:https?://|//|/|#|mailto:|tel:)[^\x00-\x1F\x7F]*$~i', $url)) $url = '#';
            $ins->execute([
                $menuId,
                $parentId,
                mb_substr(trim((string)($item['label'] ?? '')), 0, 120),
                mb_substr($url, 0, 500),
                ($item['target'] ?? '_self') === '_blank' ? '_blank' : '_self',
                $i,
                $item['icon'] ?? null,
                $item['object_type'] ?? null,
                $item['object_id'] ?? null,
            ]);
            $newParent = (int)$pdo->lastInsertId();
            if (!empty($item['children'])) {
                self::insertItems($pdo, $menuId, $item['children'], $newParent, $depth + 1);
            }
        }
    }

    private static function buildTree(array $items, int $menuId, ?int $parentId = null): array {
        $branch = [];
        foreach ($items as $item) {
            if ((int)$item['menu_id'] !== $menuId) continue;
            if ((int)($item['parent_id'] ?? 0) !== ($parentId ?? 0)) continue;
            $children = self::buildTree($items, $menuId, (int)$item['id']);
            if ($children) $item['children'] = $children;
            $branch[] = $item;
        }
        return $branch;
    }
}
