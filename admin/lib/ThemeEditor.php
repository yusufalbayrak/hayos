<?php
/**
 * ThemeEditor - Aktif tema dosyalarini guvenli duzenleme icin ortak mantik.
 * - Sadece tema kokunun icindeki mevcut .html/.css/.js/.php dosyalari duzenlenebilir
 *   (.js yalnizca manifest scripts_enabled olan temalarda anlamlidir;
 *   .php yalnizca manifest php_enabled olan temalarda; kayit
 *   sirasinda ThemeValidator ayni kurallari uygular).
 * - Kaydetmeden once: ThemeValidator taramasi + Mustache duzeyi + HTML etiket dengesi.
 */
declare(strict_types=1);

require_once __DIR__ . '/ThemeValidator.php';

class ThemeEditor
{
    /** @return list<string> */
    public static function listEditableFiles(string $themePath, array $manifest): array
    {
        $root = realpath($themePath);
        if ($root === false) return [];
        $templates = array_values(array_filter((array)($manifest['templates'] ?? []), 'is_string'));
        $out = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if ($f->isLink() || !$f->isFile()) continue;
            $rel = substr($f->getPathname(), strlen($root) + 1);
            if ($rel === false || $rel === '') continue;
            if (str_starts_with(basename($rel), '.')) continue;
            if (strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)) !== 'html'
                && strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)) !== 'css'
                && strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)) !== 'js'
                && strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            $order = in_array($rel, $templates, true) ? 0 : 1;
            $out[] = ['path' => $rel, 'order' => $order];
        }
        usort($out, static fn (array $a, array $b): int => [$a['order'], $a['path']] <=> [$b['order'], $b['path']]);
        return array_column($out, 'path');
    }

    public static function resolveSafePath(string $themePath, string $path): string
    {
        if ($path === '') return '';
        if (str_contains($path, "\0") || str_contains($path, '\\')) return '';
        if (str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path)) return '';
        $parts = explode('/', $path);
        foreach ($parts as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || (str_starts_with($seg, '.') && $seg !== '.')) return '';
        }
        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['html', 'css', 'js', 'php'], true)) return '';
        $base = realpath($themePath);
        if ($base === false) return '';
        $full = $base . '/' . $path;
        $real = realpath($full);
        if ($real === false || !is_file($real) || is_link($real)) return '';
        if (strpos($real, $base . '/') !== 0) return '';
        return $real;
    }

    /**
     * Kapak/logo/avatar icin ortak guvenli yol kontrolu.
     * Kurallar: bos olmamali, `..` icermemeli, `uploads/` veya `assets/`
     * veya `/` ile baslamali. Gecerliyse kirpilmis yolu, degilse null doner.
     */
    public static function safeAssetPath(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') return null;
        if (str_contains($v, '..') || str_contains($v, "\0")) return null;
        if (!preg_match('#^(uploads/|assets/|/)#', $v)) return null;
        return $v;
    }

    /**
     * AI ciktisindaki iletisim formunu (method=post, action=*.php) cekirdek
     * /api/contact ucuna baglar. Diger formlara dokunmaz.
     * @return array{content:string,rewrote:bool}
     */
    public static function rewritePhpFormAction(string $content): array
    {
        return ThemeValidator::rewritePhpFormAction($content);
    }

    /**
     * @return array{ok:bool,errors:list<string>}
     */
    public static function validateContent(string $relPath, string $content, bool $scriptsOff, bool $phpOff = true, string $siteDomain = ''): array
    {
        $errors = [];
        $ext = strtolower((string)pathinfo($relPath, PATHINFO_EXTENSION));

        $validator = new ThemeValidator();
        $validator->siteDomain = $siteDomain;
        $scan = $validator->scanContent($relPath, $content, $scriptsOff, $phpOff);
        foreach ($scan['errors'] ?? [] as $err) {
            $msg = (string)($err['message'] ?? '');
            $code = (string)($err['code'] ?? '');
            $errors[] = $code !== '' ? trim($msg . ' (' . $code . ')') : trim($msg);
        }

        // PHP dosyalari: php kapaliysa ret; aciksa kod-calistirma taramasi.
        if (in_array($ext, ['php', 'php3', 'php4', 'php5', 'phtml', 'phar'], true)) {
            if ($phpOff) {
                $errors[] = 'Bu temada PHP kapalı (manifest php_enabled gerekli).';
            } else {
                $phpScan = $validator->scanPhp($relPath, $content);
                foreach ($phpScan['errors'] ?? [] as $err) {
                    $msg = (string)($err['message'] ?? '');
                    $code = (string)($err['code'] ?? '');
                    $errors[] = $code !== '' ? trim($msg . ' (' . $code . ')') : trim($msg);
                }
            }
        }

        // Mustache davranisi: acilis == kapanis (yalnizca HTML sablonlarinda;
        // CSS dosyalarinda {{ }} gecerli bir surmen deyimi degildir ve ic ice
        // kapanislar (ornegin @keyframes ... }} ) yanlis pozitife yol acar).
        // Govde disi susluler sayilmaz: JSON-LD / betik / stil icindeki { }
        // Mustache degildir (e-kitaplar 422 davasi).
        if ($ext === 'html') {
            $countSrc = (string)preg_replace('/<script\b[^>]*>[\s\S]*?<\/script\s*>/i', '<script></script>', $content);
            $countSrc = (string)preg_replace('/<style\b[^>]*>[\s\S]*?<\/style\s*>/i', '<style></style>', $countSrc);
            $openTriple = substr_count($countSrc, '{{{');
            $closeTriple = substr_count($countSrc, '}}}');
            $openDouble = substr_count($countSrc, '{{') - $openTriple;
            $closeDouble = substr_count($countSrc, '}}') - $closeTriple;
            if ($openDouble !== $closeDouble || $openTriple !== $closeTriple) {
                $errors[] = 'Eşleşmeyen Mustache tutamacı ({{ }}) var; etiketleri dengeleyin.';
            }
        }

        // HTML etiket dengesi (yalnizca html dosyalarinda).
        if ($ext === 'html') {
            $balance = self::checkHtmlBalance($content);
            if ($balance !== '') $errors[] = $balance;
        }

        if ($errors !== []) return ['ok' => false, 'errors' => $errors];
        return ['ok' => true, 'errors' => []];
    }

    private static function checkHtmlBalance(string $content): string
    {
        static $void = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
        $stack = [];
        $i = 0;
        $len = strlen($content);
        while ($i < $len - 1) {
            if ($content[$i] !== '<') { $i++; continue; }
            if (substr($content, $i, 4) === '<!--') {
                $end = strpos($content, '-->', $i + 4);
                $i = $end === false ? $len : $end + 3;
                continue;
            }
            if (substr($content, $i, 2) === '<!' || substr($content, $i, 2) === '<?' || $content[$i + 1] === '?') { $i++; continue; }
            $j = $i + 1;
            if ($j < $len && $content[$j] === '/') $j++;
            while ($j < $len && preg_match('/[a-zA-Z]/', $content[$j])) $j++;
            if ($j === $i + 1) { $i++; continue; }
            $name = strtolower(substr($content, $i + (($content[$i + 1] ?? '') === '/' ? 2 : 1), $j - ($i + (($content[$i + 1] ?? '') === '/' ? 2 : 1))));
            // Etiket sonuna kadar tara (tirnak korumali).
            $k = $j;
            $quote = '';
            while ($k < $len) {
                $ch = $content[$k];
                if ($quote !== '') { if ($ch === $quote) $quote = ''; }
                elseif ($ch === '"' || $ch === "'") $quote = $ch;
                elseif ($ch === '>') break;
                $k++;
            }
            if ($k >= $len) break;
            $closing = ($content[$i + 1] ?? '') === '/';
            $selfClosing = ($content[$k - 1] ?? '') === '/';
            $isVoid = in_array($name, $void, true);
            if (!$closing && !$selfClosing && !$isVoid) {
                $stack[] = $name;
            } elseif ($closing) {
                $open = array_pop($stack);
                if ($open === null) return "Kapanış etiketi</$name> eşleşmesiz (açılış yok).";
                if ($open !== $name) return "Etiket uyumsuz: açılan <$open> kapatıldı </$name>.";
            }
            $i = $k + 1;
        }
        if ($stack !== []) {
            $names = array_count_values($stack);
            $list = [];
            foreach ($names as $n => $c) $list[] = "<$n> ($c)";
            return 'Kapanmamış etiketler: ' . implode(', ', $list) . '.';
        }
        return '';
    }

    public static function checksum(string $dir): string
    {
        $hashes = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && !$file->isLink()) $hashes[] = hash_file('sha256', $file->getPathname());
        }
        sort($hashes);
        return hash('sha256', implode('', $hashes));
    }

    /**
     * Bir tema dosyasi, DB'de ayni slug'da bir sayfaya karsi mi?
     *
     * Yayin, sayfalari `page.html` sablonu + `pages.body` uzerinden basar ve
     * temadaki ayni adli statik dosyayi BILINCLI olarak atlar
     * (ThemePublisher::publishExtraPages -> pageBases). Bu yuzden editorde
     * o dosyayi duzenlemek yayini degistirmez; sessizce kaybolur.
     * Yayin kaynaginin gercekten DB oldugunu bildiren sayfayi dondururuz.
     *
     * @return array{id:int,slug:string,file:string,body:string}|null
     */
    public static function backingPage(PDO $pdo, string $themePath, string $relPath): ?array
    {
        $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
        if (!preg_match('/^([A-Za-z0-9._-]+)\.html$/', $relPath, $m)) return null;
        $stem = $m[1];
        // index.html = anasayfa; digerleri yalnizca kok seviye sayfa dosyalari.
        if ($stem === 'index') return null;
        $manifest = [];
        $mf = $themePath . '/theme.json';
        if (is_file($mf)) {
            $decoded = json_decode((string)file_get_contents($mf), true);
            if (is_array($decoded)) $manifest = $decoded;
        }
        foreach ((array)($manifest['templates'] ?? []) as $roleFile) {
            if (is_string($roleFile) && basename($roleFile) === $relPath) return null; // rol sablonu
        }
        $slug = strtolower($stem);
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) return null;
        try {
            $st = $pdo->prepare('SELECT id, slug, path, body FROM pages WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($row) || $row === []) return null;
        return [
            'id' => (int)$row['id'],
            'slug' => (string)$row['slug'],
            'file' => (string)($row['path'] ?? ($slug . '.html')),
            'body' => (string)($row['body'] ?? ''),
        ];
    }

    /**
     * Tema dosyasindan yayinlanan govdeyi ayikla: roller arasindaki govde
     * (`<main id="main">` gibi). Basarisizsa null -> dosya hicbir seye dokunulmaz.
     */
    public static function extractBody(string $html): ?string
    {
        if (preg_match('#<main\b[^>]*>(.*?)</main\s*>#is', $html, $m)) {
            $body = trim($m[1]);
            return $body === '' ? null : $body;
        }
        return null;
    }

    public static function snapshot(PDO $pdo, int $themeId, string $path, string $before, int $maxPerFile = 20): void
    {
        $path = mb_substr($path, 0, 255);
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO theme_edits (theme_id, path, content_before) VALUES (?, ?, ?)');
            $stmt->execute([$themeId, $path, $before]);
            // Tek sorguda buda: son N disindakileri sil (COUNT-then-DELETE yarisi yok).
            $prune = $pdo->prepare('DELETE FROM theme_edits WHERE theme_id = ? AND path = ? AND id NOT IN (SELECT id FROM (SELECT id FROM theme_edits WHERE theme_id = ? AND path = ? ORDER BY id DESC LIMIT ' . (int)$maxPerFile . ') t)');
            $prune->execute([$themeId, $path, $themeId, $path]);
            if ($ownTx) $pdo->commit();
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Bir dosyanin kayit gecmisini (en yeni basta) listeler.
     * @return list<array{id:int,created_at:string,size:int}>
     */
    public static function listSnapshots(PDO $pdo, int $themeId, string $path): array
    {
        $stmt = $pdo->prepare('SELECT id, created_at, LENGTH(content_before) AS size FROM theme_edits WHERE theme_id = ? AND path = ? ORDER BY id DESC');
        $stmt->execute([$themeId, mb_substr($path, 0, 255)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['id' => (int)$row['id'], 'created_at' => (string)$row['created_at'], 'size' => (int)$row['size']];
        }
        return $out;
    }
}