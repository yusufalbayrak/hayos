<?php
declare(strict_types=1);

namespace MiniCms\Services;

// Tasinabilir icerik aktarimi: disari JSON indir, baska HayOS'a yukle.
// Kapsam: posts, pages, categories, content_templates, menus,
// menu_items, media (meta), post_translations, settings (guvenli alt kume).
// DISARIDA: admins, audit_log, trash, revisions, rate/login kayitlari, aboneler,
// bulten/gizli ayarlar (smtp_pass, newsletter_webhook). Medya DOSYALARI dahil
// degil; storage/uploads ayrıca kopyalanir (yedek/geri yukleme konvansiyonu).
// Semantik: dogal anahtar tutarsa SATIR ATLANIR (uzerine yazılmaz), FK'lar
// yeni id'lere eslenir, tum import tek transaction'dadir.
final class TransferService
{
    public const FORMAT = 'hayos-transfer';
    public const VERSION = 1;
    /** @var list<string> */
    public const TABLES = ['posts', 'pages', 'categories', 'content_templates', 'menus', 'menu_items', 'media', 'post_translations', 'settings', 'authors', 'comments'];
    /** @var list<string> DB'ye bile yazilmayacak gizli ayarlar */
    private const SECRET_SETTINGS = ['smtp_pass', 'newsletter_webhook'];

    /** @return array{format:string,version:int,exported_at:string,tables:array<string,list<array<string,mixed>>>,notes:array<string,mixed>} */
    public static function export(\PDO $pdo): array
    {
        $tables = [];
        foreach (self::TABLES as $t) {
            try {
                $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                $rows = [];
            }
            if ($t === 'settings') {
                $rows = array_values(array_filter(
                    (array)$rows,
                    static function ($r): bool { return !in_array((string)($r['k'] ?? ''), self::SECRET_SETTINGS, true); }
                ));
            }
            $tables[$t] = $rows;
        }
        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => date('c'),
            'tables' => $tables,
            'notes' => ['media_files_not_included' => true, 'uploads_path' => 'storage/uploads'],
        ];
    }

    /** @return list<string> hata listesi (bos = gecerli) */
    public static function validate(mixed $data): array
    {
        if (!is_array($data)) return ['not_object'];
        if (($data['format'] ?? '') !== self::FORMAT) return ['format'];
        if ((int)($data['version'] ?? 0) !== self::VERSION) return ['version'];
        if (!isset($data['tables']) || !is_array($data['tables'])) return ['tables'];
        $errors = [];
        foreach ($data['tables'] as $t => $rows) {
            if (!in_array($t, self::TABLES, true)) { $errors[] = 'table:' . $t; continue; }
            if (!is_array($rows)) { $errors[] = 'rows:' . $t; continue; }
            if (count($rows) > 20000) { $errors[] = 'too_many:' . $t; continue; }
            foreach ($rows as $i => $r) {
                if (!is_array($r)) { $errors[] = "row:$t#$i"; break; }
            }
        }
        return $errors;
    }

    /** @return array<string,array{insert:string,skip:string}> yazmadan sayim */
    public static function preview(\PDO $pdo, array $data): array
    {
        $out = [];
        $t = $data['tables'];
        $out['posts'] = self::countBy($pdo, 'posts', 'slug', $t['posts'] ?? []);
        $out['pages'] = self::countBy($pdo, 'pages', 'slug', $t['pages'] ?? []);
        $out['categories'] = self::countBy($pdo, 'categories', 'slug', $t['categories'] ?? []);
        $out['menus'] = self::countBy($pdo, 'menus', 'slug', $t['menus'] ?? []);
        $out['media'] = self::countBy($pdo, 'media', 'filename', $t['media'] ?? []);
        $tpl = $t['content_templates'] ?? [];
        $ins = 0;
        foreach ($tpl as $r) {
            $ex = $pdo->prepare('SELECT id FROM content_templates WHERE type = ? AND name = ? LIMIT 1');
            $ex->execute([(string)($r['type'] ?? ''), (string)($r['name'] ?? '')]);
            $ex->fetch() ? $out['content_templates']['skip'] = ($out['content_templates']['skip'] ?? 0) + 1 : $ins++;
        }
        $out['content_templates']['insert'] = $ins;
        foreach (['menu_items', 'post_translations', 'settings'] as $k) {
            $out[$k] = ['insert' => count($t[$k] ?? []), 'skip' => 0];
        }
        $out['authors'] = self::countBy($pdo, 'admins', 'username', $t['authors'] ?? []);
        $out['comments'] = ['insert' => count($t['comments'] ?? []), 'skip' => 0];
        return $out;
    }

    /** @return array<string,array{insert:int,skip:int}> */
    public static function apply(\PDO $pdo, array $data): array
    {
        $errors = self::validate($data);
        if ($errors !== []) throw new \RuntimeException('invalid:' . $errors[0]);
        $t = $data['tables'];
        $counts = [];
        $pdo->beginTransaction();
        try {
            $postMap = self::importPosts($pdo, $t['posts'] ?? [], $counts);
            $pageMap = self::importPages($pdo, $t['pages'] ?? [], $counts);
            $catMap = self::importCategories($pdo, $t['categories'] ?? [], $counts);
            self::importTemplates($pdo, $t['content_templates'] ?? [], $counts);
            $menuMap = self::importMenus($pdo, $t['menus'] ?? [], $counts);
            self::importMenuItems($pdo, $t['menu_items'] ?? [], $menuMap, $counts);
            self::importMedia($pdo, $t['media'] ?? [], $counts);
            self::importTranslations($pdo, $t['post_translations'] ?? [], $postMap, $counts);
            self::importAuthors($pdo, $t['authors'] ?? [], $counts);
            self::importComments($pdo, $t['comments'] ?? [], $postMap, $counts);
            self::importSettings($pdo, $t['settings'] ?? [], $counts);
            unset($pageMap, $catMap);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return $counts;
    }

    /** @param list<array<string,mixed>> $rows @return array{insert:int,skip:int} */
    private static function countBy(\PDO $pdo, string $table, string $col, array $rows): array
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $v = (string)($r[$col] ?? '');
            if ($v === '') { $skip++; continue; }
            try {
                $ex = $pdo->prepare("SELECT id FROM `$table` WHERE `$col` = ? LIMIT 1");
                $ex->execute([$v]);
                $ex->fetch() ? $skip++ : $ins++;
            } catch (\Throwable $e) {
                $skip++;
            }
        }
        return ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows @return array<int,int> eski id -> yeni id */
    /** Kusurlu import JSON'indan gelen sutun adlarini canli sekemayle sinirla (SQLi onlemi). */
    private static function tableColumns(\PDO $pdo, string $table): array
    {
        $cols = [];
        try {
            $st = $pdo->query('SELECT * FROM `' . $table . '` LIMIT 0');
            $n = $st->columnCount();
            for ($i = 0; $i < $n; $i++) {
                $meta = $st->getColumnMeta($i);
                if (isset($meta['name'])) $cols[] = $meta['name'];
            }
        } catch (\Throwable $e) { /* sekema alinamadi -> bos whitelist, satir atlanir */ }
        return $cols;
    }

    /** @param list<array<string,mixed>> $r @param list<string> $whitelist @return array<string,mixed> */
    private static function stripToColumns(array $r, array $whitelist): array
    {
        return array_intersect_key($r, array_flip($whitelist));
    }
    /**
     * Slug dogrulamasi: slug'lar yayinda dosya yolu olusturur (ThemePublisher
     * chain ile parent/child.html, article-{slug}.html vb.). Import bu kontrolu
     * yapmazsa "../../x" gibi slug'lar release dizini disina dosya yazabilir.
     */
    private static function isValidSlug(string $slug): bool
    {
        return (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 100;
    }
    private static function importPosts(\PDO $pdo, array $rows, array &$counts): array
    {
        $map = []; $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $slug = (string)($r['slug'] ?? '');
            if ($slug === '' || !self::isValidSlug($slug)) { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
            $ex->execute([$slug]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'posts'));
            $old = (int)($r['id'] ?? 0);
            unset($r['id']);
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO posts (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            if ($old > 0) $map[$old] = (int)$pdo->lastInsertId();
            $ins++;
        }
        $counts['posts'] = ['insert' => $ins, 'skip' => $skip];
        return $map;
    }

    /** @param list<array<string,mixed>> $rows @return array<int,int> */
    private static function importPages(\PDO $pdo, array $rows, array &$counts): array
    {
        $map = []; $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $slug = (string)($r['slug'] ?? '');
            if ($slug === '' || !self::isValidSlug($slug)) { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM pages WHERE slug = ? LIMIT 1');
            $ex->execute([$slug]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'pages'));
            $old = (int)($r['id'] ?? 0);
            unset($r['id'], $r['parent_id'], $r['path']);
            if ($r === []) { $skip++; continue; }
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO pages (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            if ($old > 0) $map[$old] = (int)$pdo->lastInsertId();
            $ins++;
        }
        $counts['pages'] = ['insert' => $ins, 'skip' => $skip];
        return $map;
    }

    /** @param list<array<string,mixed>> $rows @return array<int,int> */
    private static function importCategories(\PDO $pdo, array $rows, array &$counts): array
    {
        $map = []; $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $slug = (string)($r['slug'] ?? '');
            if ($slug === '' || !self::isValidSlug($slug)) { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
            $ex->execute([$slug]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'categories'));
            $old = (int)($r['id'] ?? 0);
            unset($r['id']);
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO categories (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            if ($old > 0) $map[$old] = (int)$pdo->lastInsertId();
            $ins++;
        }
        $counts['categories'] = ['insert' => $ins, 'skip' => $skip];
        return $map;
    }

    /** @param list<array<string,mixed>> $rows */
    private static function importTemplates(\PDO $pdo, array $rows, array &$counts): void
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $ex = $pdo->prepare('SELECT id FROM content_templates WHERE type = ? AND name = ? LIMIT 1');
            $ex->execute([(string)($r['type'] ?? ''), (string)($r['name'] ?? '')]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'content_templates'));
            unset($r['id']);
            $r['created_by'] = 0;
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO content_templates (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            $ins++;
        }
        $counts['content_templates'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows @return array<int,int> */
    private static function importMenus(\PDO $pdo, array $rows, array &$counts): array
    {
        $map = []; $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $slug = (string)($r['slug'] ?? '');
            if ($slug === '' || !self::isValidSlug($slug)) { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM menus WHERE slug = ? LIMIT 1');
            $ex->execute([$slug]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'menus'));
            $old = (int)($r['id'] ?? 0);
            unset($r['id']);
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO menus (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            if ($old > 0) $map[$old] = (int)$pdo->lastInsertId();
            $ins++;
        }
        $counts['menus'] = ['insert' => $ins, 'skip' => $skip];
        return $map;
    }

    /** @param list<array<string,mixed>> $rows @param array<int,int> $menuMap */
    private static function importMenuItems(\PDO $pdo, array $rows, array $menuMap, array &$counts): void
    {
        $ins = 0; $skip = 0;
        $staged = [];
        foreach ($rows as $r) {
            $mid = $menuMap[(int)($r['menu_id'] ?? 0)] ?? 0;
            if ($mid <= 0) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'menu_items'));
            $old = (int)($r['id'] ?? 0);
            $oldParent = isset($r['parent_id']) && $r['parent_id'] !== null ? (int)$r['parent_id'] : null;
            unset($r['id']);
            $r['menu_id'] = $mid;
            $r['parent_id'] = null;
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO menu_items (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            $new = (int)$pdo->lastInsertId();
            if ($old > 0) $staged[$old] = [$new, $oldParent];
            $ins++;
        }
        foreach ($staged as [$new, $oldParent]) {
            if ($oldParent !== null && isset($staged[$oldParent])) {
                $pdo->prepare('UPDATE menu_items SET parent_id = ? WHERE id = ?')->execute([$staged[$oldParent][0], $new]);
            }
        }
        $counts['menu_items'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows */
    private static function importAuthors(\PDO $pdo, array $rows, array &$counts): void
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $username = strtolower(trim((string)($r['username'] ?? '')));
            $email = trim((string)($r['email'] ?? ''));
            if ($username === '' || !preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $username)) { $skip++; continue; }
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM admins WHERE username = ? OR email = ? LIMIT 1');
            $ex->execute([$username, $email]);
            if ($ex->fetch()) { $skip++; continue; }
            $role = in_array((string)($r['role'] ?? 'author'), ['admin', 'editor', 'author'], true) ? (string)$r['role'] : 'author';
            $status = in_array((string)($r['status'] ?? 'active'), ['active', 'disabled'], true) ? (string)$r['status'] : 'active';
            $hash = trim((string)($r['pass_hash'] ?? ''));
            if ($hash === '') $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            try {
                $pdo->prepare('INSERT INTO admins (username, email, pass_hash, role, status) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$username, $email, $hash, $role, $status]);
                $ins++;
            } catch (\Throwable $e) {
                $skip++;
            }
        }
        $counts['authors'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows @param array<int,int> $postMap */
    private static function importComments(\PDO $pdo, array $rows, array $postMap, array &$counts): void
    {
        $ins = 0; $skip = 0; $staged = [];
        foreach ($rows as $r) {
            $newPost = $postMap[(int)($r['post_id'] ?? 0)] ?? 0;
            if ($newPost <= 0) { $skip++; continue; }
            $body = trim((string)($r['body'] ?? ''));
            if ($body === '') { $skip++; continue; }
            $name = mb_substr(trim((string)($r['author_name'] ?? '')), 0, 80);
            if ($name === '') $name = 'Misafir';
            $email = mb_substr(trim((string)($r['author_email'] ?? '')), 0, 160);
            $status = (string)($r['status'] ?? 'bekliyor');
            if (!in_array($status, ['bekliyor', 'onayli', 'spam'], true)) $status = 'bekliyor';
            $oldId = (int)($r['old_id'] ?? 0);
            $oldParent = (int)($r['parent_id'] ?? 0);
            $row = [
                'post_id' => $newPost,
                'parent_id' => null,
                'admin_reply' => 0,
                'author_name' => $name,
                'author_email' => $email,
                'body' => $body,
                'status' => $status,
            ];
            $created = trim((string)($r['created_at'] ?? ''));
            if ($created !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $created)) $row['created_at'] = $created;
            $cols = array_keys($row);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO comments (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($row));
            $newId = (int)$pdo->lastInsertId();
            if ($oldId > 0) $staged[$oldId] = [$newId, $oldParent];
            $ins++;
        }
        foreach ($staged as [$newId, $oldParent]) {
            if ($oldParent > 0 && isset($staged[$oldParent])) {
                $pdo->prepare('UPDATE comments SET parent_id = ? WHERE id = ?')->execute([$staged[$oldParent][0], $newId]);
            }
        }
        $counts['comments'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows */
    private static function importMedia(\PDO $pdo, array $rows, array &$counts): void
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $fn = (string)($r['filename'] ?? '');
            if ($fn === '') { $skip++; continue; }
            $ex = $pdo->prepare('SELECT id FROM media WHERE filename = ? LIMIT 1');
            $ex->execute([$fn]);
            if ($ex->fetch()) { $skip++; continue; }
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'media'));
            unset($r['id']);
            if ($r === []) { $skip++; continue; }
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO media (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
            $ins++;
        }
        $counts['media'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows @param array<int,int> $postMap */
    private static function importTranslations(\PDO $pdo, array $rows, array $postMap, array &$counts): void
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $nid = $postMap[(int)($r['post_id'] ?? 0)] ?? 0;
            if ($nid <= 0) { $skip++; continue; }
            $r['post_id'] = $nid;
            $r = self::stripToColumns($r, self::tableColumns($pdo, 'post_translations'));
            if ($r === []) { $skip++; continue; }
            $cols = array_keys($r);
            $ph = implode(',', array_fill(0, count($cols), '?'));
            try {
                $pdo->prepare('INSERT INTO post_translations (`' . implode('`,`', $cols) . "`) VALUES ($ph)")->execute(array_values($r));
                $ins++;
            } catch (\Throwable $e) {
                $skip++;
            }
        }
        $counts['post_translations'] = ['insert' => $ins, 'skip' => $skip];
    }

    /** @param list<array<string,mixed>> $rows */
    private static function importSettings(\PDO $pdo, array $rows, array &$counts): void
    {
        $ins = 0; $skip = 0;
        foreach ($rows as $r) {
            $k = (string)($r['k'] ?? '');
            if ($k === '' || in_array($k, self::SECRET_SETTINGS, true)) { $skip++; continue; }
            // Marka karari hedefte kalir: site kimligi ezilmez.
            if (in_array($k, ['site_name', 'domain', 'author_name'], true)) { $skip++; continue; }
            // Dokumante sozlesme (satir atlanir, uzerine yazilmaz): mevcut
            // ayarlar hedefte kalir, yalnizca eksik olanlar import edilir.
            $ex = $pdo->prepare('SELECT 1 FROM settings WHERE k = ? LIMIT 1');
            $ex->execute([$k]);
            if ($ex->fetch()) { $skip++; continue; }
            $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, (string)($r['v'] ?? '')]);
            $ins++;
        }
        $counts['settings'] = ['insert' => $ins, 'skip' => $skip];
    }
}
