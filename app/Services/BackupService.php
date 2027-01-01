<?php
declare(strict_types=1);

namespace MiniCms\Services;

// Yedek: mysqldump (yoksa PHP ile tablo dökümü) + uploads tgz. Geri yükleme: sql içe aktar + uploads geri koy.
final class BackupService
{
    public function __construct(private \PDO $pdo, private string $root, private string $backupDir = '')
    {
    }

    private function dir(): string
    {
        if ($this->backupDir !== '') return rtrim($this->backupDir, '/');
        $d = $this->root . '/storage/backups';
        if (!is_dir($d)) @mkdir($d, 0755, true);
        return $d;
    }

    public function run(): string
    {
        $dir = $this->dir();
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $stamp = date('Ymd-His');
        $sqlPath = $dir . '/' . $stamp . '.sql';
        $dumped = false;
        $cfg = $this->dbConfig();
        if ($cfg && $this->which('mysqldump')) {
            $opt = $this->writePrivateOptions($cfg);
            // --skip-add-drop-table: restore'da DROP TABLE atlanamadigi senaryoda
            // geri yukleme mevcut tablolari yok etmesin (A12 guvenlik yedegi).
            $cmd = 'mysqldump --defaults-file=' . escapeshellarg($opt) . ' --single-transaction --skip-lock-tables --skip-add-drop-table ' . escapeshellarg($cfg['name']) . ' > ' . escapeshellarg($sqlPath) . ' 2>/dev/null';
            try {
                exec($cmd, $o, $code);
            } finally {
                @unlink($opt);
            }
            $dumped = ($code === 0 && is_file($sqlPath) && filesize($sqlPath) > 0);
        }
        if (!$dumped) {
            file_put_contents($sqlPath, $this->phpDump());
        }
        $up = $this->uploadDir();
        if (is_dir($up)) {
            if ($this->tarReady()) {
                exec('tar -czf ' . escapeshellarg($dir . '/' . $stamp . '-uploads.tgz') . ' -C ' . escapeshellarg(dirname($up)) . ' ' . escapeshellarg(basename($up)) . ' 2>/dev/null');
            } elseif (class_exists('ZipArchive')) {
                // tar/exec kapali hostinglerde uploads yedegi ZIP fallback ile alinir.
                $this->zipUploads($up, $dir . '/' . $stamp . '-uploads.zip');
            }
        }
        // 30 günden eski yedekleri temizle
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 30 * 86400) @unlink($f);
        }
        return $stamp;
    }

    /** @return list<string> */
    public function list(): array
    {
        $dir = $this->dir();
        if (!is_dir($dir)) return [];
        $out = [];
        foreach (glob($dir . '/*.sql') ?: [] as $f) $out[] = basename($f);
        rsort($out);
        return array_slice($out, 0, 20);
    }

    public function restore(string $stamp): void
    {
        $dir = $this->dir();
        if (!preg_match('/^\d{8}-\d{6}$/', $stamp)) throw new \RuntimeException('bad stamp');
        $sql = $dir . '/' . $stamp . '.sql';
        if (!is_file($sql)) throw new \RuntimeException('notfound');
        $raw = file_get_contents($sql);
        if ($raw === false) throw new \RuntimeException('read');
        // Restore oncesi otomatik guvenlik yedegi (A12): yarim restore'da donus noktasi.
        try {
            $this->run();
        } catch (\Throwable $e) {
            error_log('backup pre-restore snapshot: ' . $e->getMessage());
        }
        // Tum ifade tek transaction'da: yarim restore birakilmaz (hata -> rollback).
        // NOT: SET FOREIGN_KEY_CHECKS session degiskeni oldugu icin transaction
        // DISINDA tutulur (MariaDB 1694: transaction icinde SET yasak).
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $fkOff = true;
        $this->pdo->beginTransaction();
        try {
            $statements = self::splitStatements($raw);
            if (trim($raw) !== '' && $statements === []) {
                throw new \RuntimeException('Yedek dosyasi desteklenmeyen icerik (DELIMITER/prosedur) iceriyor, restore durduruldu');
            }
            foreach ($statements as $st) {
                $st = self::stripSqlComments((string)$st);
                if ($st === '') continue;
                if (preg_match('/^CREATE TABLE/i', $st)) continue;
                // DROP TABLE'lar geri yuklemede calistirilmaz: mevcut tablolari
                // (orn. admins) yok etmek veri kaybidir; CREATE'ler de atlandigi
                // icin tablolar silinmis + ise yaramaz hale gelir. Eski yedeklerde
                // DROP kalmis olsa bile (--skip-add-drop-table oncesi) sigortadir.
                if (preg_match('/^DROP\s+(TEMPORARY\s+)?TABLE/i', $st)) continue;
                // mysqldump SET/LOCK/UNLOCK satirlari transaction icinde calismaz; atla
                // (FK zaten kapali, karakter seti baglantida utf8mb4).
                if (preg_match('/^(SET\s|LOCK\s|UNLOCK\s|START\s+TRANSACTION|COMMIT)/i', $st)) continue;
                if (preg_match('/^INSERT INTO `(\w+)`/', $st, $m)) {
                    $pk = $this->pdo->query("SHOW KEYS FROM `{$m[1]}` WHERE Key_name = 'PRIMARY'")->fetch();
                    if ($pk) {
                        $st = preg_replace('/^INSERT INTO/', 'REPLACE INTO', $st, 1);
                    }
                }
                $this->pdo->exec($st);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        $tgz = $dir . '/' . $stamp . '-uploads.tgz';
        $zip = $dir . '/' . $stamp . '-uploads.zip';
        if (is_file($tgz)) {
            // Davranis: cikarmadan once icerik listelenir; storage/uploads
            // disina cikan girdi varsa restore durdurulur (zip-slip tarzi sizma onlenir).
            exec('tar -tzf ' . escapeshellarg($tgz) . ' 2>/dev/null', $entries, $listCode);
            if ($listCode !== 0) {
                error_log('backup restore: arsiv listelenemedi (' . $tgz . ')');
                throw new \RuntimeException('Backup archive could not be read, restore stopped');
            }
            foreach ($entries as $entry) {
                $e = trim((string)$entry);
                $e = preg_replace('#^(\\./)+#', '', $e);
                if ($e === '' || $e === '.' || $e === './') continue;
                // Mutlak yol, surucu harfi, ust dizin ve ayirac kacislarina izin yok.
                if (str_starts_with($e, '/') || preg_match('/^[a-zA-Z]:/', $e) || str_contains($e, '..') || str_contains($e, "\0")) {
                    error_log('backup restore: arsivde guvensiz girdi (' . $e . '), restore durduruldu');
                    throw new \RuntimeException('Yedek arsivi guvenli degil (yol disina cikis), restore durduruldu');
                }
                // Yalnizca uploads alani: arsiv `uploads/...` koklu olmali
                // (run() -C storage + `uploads` girdisiyle uretir).
                if ($e !== 'uploads' && !str_starts_with($e, 'uploads/')) {
                    error_log('backup restore: arsiv uploads disina cikiyor (' . $e . '), restore durduruldu');
                    throw new \RuntimeException('Yedek arsivi uploads disina cikiyor, restore durduruldu');
                }
            }
            // Arsiv `-C <root>/storage` ile uretilir; ayni yere acilir ki
            // cikti <root>/storage/uploads altina dussun (run ile simetrik).
            exec('tar -xzf ' . escapeshellarg($tgz) . ' -C ' . escapeshellarg($this->root . '/storage') . ' 2>/dev/null', $out, $code);
            if ($code !== 0) {
                error_log('backup restore: arsiv cikarilamadi (' . $tgz . ', kod ' . $code . ')');
                throw new \RuntimeException('Yedek arsivi cikarilamadi, restore durduruldu');
            }
        } elseif (is_file($zip)) {
            $this->restoreZipUploads($zip);
        }
    }

    private function tarReady(): bool
    {
        if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return false;
        $out = [];
        $code = 1;
        @exec('command -v tar 2>/dev/null', $out, $code);
        return $code === 0 && $out !== [];
    }

    private function zipUploads(string $upDir, string $zipPath): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) return false;
        $base = rtrim($upDir, '/') . '/';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($upDir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $file) {
            if ($file->isDir() || $file->isLink()) continue;
            $rel = 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($base)));
            if (str_contains($rel, '..') || str_starts_with($rel, '/')) continue;
            $zip->addFile($file->getPathname(), $rel);
        }
        return $zip->close();
    }

    private function restoreZipUploads(string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            error_log('backup restore: ZIP arsivi acilamadi (' . $zipPath . ')');
            throw new \RuntimeException('Backup archive could not be read, restore stopped');
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $e = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                $e = (string)preg_replace('#^(\./)+#', '', $e);
                if ($e === '' || $e === '.' || $e === './') continue;
                if (str_starts_with($e, '/') || preg_match('/^[a-zA-Z]:/', $e) || str_contains($e, '..') || str_contains($e, "\0") || ($e !== 'uploads' && !str_starts_with($e, 'uploads/'))) {
                    error_log('backup restore: ZIP arsivinde guvensiz girdi (' . $e . ')');
                    throw new \RuntimeException('Yedek arsivi guvenli degil (yol disina cikis), restore durduruldu');
                }
            }
            if (!$zip->extractTo($this->root . '/storage')) {
                throw new \RuntimeException('Yedek arsivi cikarilamadi, restore durduruldu');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Yedek provasi: SQL yapisini dogrular, uploads arsivini guvenlik taramasindan
     * gecirir ve yetki varsa gecici veritabaninda gercek restore denemesi yapar
     * (gonullu DB sifir kalir; gecici DB her durumda silinir).
     * @return array<string,mixed>
     */
    public function rehearse(string $stamp = ''): array
    {
        $dir = $this->dir();
        if ($stamp === '') {
            $stamps = array_map(static fn(string $f): string => basename($f, '.sql'), glob($dir . '/*.sql') ?: []);
            rsort($stamps);
            $stamp = (string)($stamps[0] ?? '');
        }
        if ($stamp === '' || !preg_match('/^\d{8}-\d{6}$/', $stamp)) return ['ok' => false, 'error' => 'notfound'];
        $sqlPath = $dir . '/' . $stamp . '.sql';
        if (!is_file($sqlPath)) return ['ok' => false, 'error' => 'notfound'];
        $raw = (string)file_get_contents($sqlPath);
        $statements = self::splitStatements($raw);
        if (trim($raw) !== '' && $statements === []) return ['ok' => false, 'error' => 'unsupported'];
        $tables = [];
        $inserts = 0;
        foreach ($statements as $st) {
            $st = self::stripSqlComments((string)$st);
            if (preg_match('/^CREATE TABLE(?: IF NOT EXISTS)?\s+`?([A-Za-z0-9_]+)`?/i', $st, $m)) $tables[] = $m[1];
            if (preg_match('/^INSERT INTO\s+`?([A-Za-z0-9_]+)`?/i', $st, $m)) { $tables[] = $m[1]; $inserts++; }
        }
        $tables = array_values(array_unique($tables));
        $required = array_values(array_diff(['settings', 'admins'], $tables));
        $uploads = ['ok' => true, 'mode' => 'none'];
        $tgz = $dir . '/' . $stamp . '-uploads.tgz';
        $zip = $dir . '/' . $stamp . '-uploads.zip';
        if (is_file($zip)) {
            $z = new \ZipArchive();
            if ($z->open($zip) === true) {
                $unsafe = false;
                for ($i = 0; $i < $z->numFiles; $i++) {
                    $e = str_replace('\\', '/', (string)$z->getNameIndex($i));
                    if (str_starts_with($e, '/') || str_contains($e, '..') || ($e !== 'uploads' && !str_starts_with($e, 'uploads/'))) $unsafe = true;
                }
                $z->close();
                $uploads = ['ok' => !$unsafe, 'mode' => 'zip'];
            } else {
                $uploads = ['ok' => false, 'mode' => 'zip'];
            }
        } elseif (is_file($tgz)) {
            if ($this->tarReady()) {
                $entries = [];
                $code = 1;
                @exec('tar -tzf ' . escapeshellarg($tgz) . ' 2>/dev/null', $entries, $code);
                $unsafe = false;
                foreach ($entries as $e) {
                    $e = (string)preg_replace('#^(\./)+#', '', trim((string)$e));
                    if ($e !== '' && (str_starts_with($e, '/') || str_contains($e, '..') || ($e !== 'uploads' && !str_starts_with($e, 'uploads/')))) $unsafe = true;
                }
                $uploads = ['ok' => $code === 0 && !$unsafe, 'mode' => 'tgz'];
            } else {
                $uploads = ['ok' => false, 'mode' => 'tgz · no tar'];
            }
        }

        $mode = 'structural';
        $scratchTables = 0;
        $scratchError = '';
        $createdDb = false;
        $adminPdo = null;
        $tmpDb = 'hayos_rehearsal_' . bin2hex(random_bytes(4));
        $cfg = $this->dbConfig();
        if ($cfg) {
            try {
                $adminPdo = new \PDO('mysql:host=' . $cfg['host'] . ';charset=utf8mb4', $cfg['user'], $cfg['pass'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                $adminPdo->exec("CREATE DATABASE `{$tmpDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $createdDb = true;
                $adminPdo->exec("USE `{$tmpDb}`");
                $adminPdo->exec('SET FOREIGN_KEY_CHECKS=0');
                foreach ($statements as $st) {
                    $st = self::stripSqlComments((string)$st);
                    if ($st === '') continue;
                    if (preg_match('/^(SET\s|LOCK\s|UNLOCK\s|START\s+TRANSACTION|COMMIT|DROP\s+(TEMPORARY\s+)?TABLE)/i', $st)) continue;
                    $adminPdo->exec($st);
                }
                $scratchTables = (int)$adminPdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $adminPdo->quote($tmpDb))->fetchColumn();
                $mode = 'scratch_db';
            } catch (\Throwable $e) {
                $scratchError = $e->getMessage();
            } finally {
                if ($adminPdo !== null && $createdDb) {
                    try { $adminPdo->exec("DROP DATABASE IF EXISTS `{$tmpDb}`"); } catch (\Throwable $e) {
                    }
                }
            }
        }
        return [
            'ok' => $required === [] && $uploads['ok'],
            'stamp' => $stamp,
            'mode' => $mode,
            'tables' => count($tables),
            'inserts' => $inserts,
            'required_missing' => $required,
            'uploads' => $uploads,
            'scratch_tables' => $scratchTables,
            'scratch_error' => $scratchError,
        ];
    }

    private static function stripSqlComments(string $statement): string
    {
        $s = (string)preg_replace('~^(?:\s*(?:--[^\n]*\n|#[^\n]*\n|/\*.*?\*/))*\s*~s', '', $statement);
        return trim($s);
    }

    /**
     * SQL'i ifadelere boler; string literal / quoted identifier / line-block
     * comment icindeki `;` karakterlerinde bolmez. DELIMITER degisimi
     * (prosedur/trigger) iceren dosyalar desteklenmez -> bos dizi doner
     * (cagiran taraf hata vermeli, yarim restore yapilmamali).
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        if (preg_match('/^\s*DELIMITER\b/mi', $sql)) return [];
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $quote = null; // ', ", `
        $lineComment = false;
        $blockComment = false;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';
            if ($lineComment) {
                $buf .= $ch;
                if ($ch === "\n") $lineComment = false;
                continue;
            }
            if ($blockComment) {
                $buf .= $ch;
                if ($ch === '*' && $next === '/') {
                    $buf .= $next;
                    $i++;
                    $blockComment = false;
                }
                continue;
            }
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $next !== '') {
                    $buf .= $next;
                    $i++;
                    continue;
                }
                if ($ch === $quote) {
                    if ($next === $quote) {
                        $buf .= $next;
                        $i++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t")) {
                $lineComment = true;
                $buf .= $ch;
                continue;
            }
            if ($ch === '#') {
                $lineComment = true;
                $buf .= $ch;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $blockComment = true;
                $buf .= $ch;
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === ';') {
                $out[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') $out[] = $buf;
        return $out;
    }

    private function phpDump(): string
    {
        $out = '-- MiniCMS PHP dump ' . date('c') . "\n";
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $t) {
            $t = (string)$t;
            $create = $this->pdo->query("SHOW CREATE TABLE `$t`")->fetch();
            $out .= ($create['Create Table'] ?? '') . ";\n";
            foreach ($this->pdo->query("SELECT * FROM `$t`")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $this->pdo->quote((string)$v), array_values($row));
                $out .= "INSERT INTO `$t` VALUES (" . implode(', ', $vals) . ");\n";
            }
        }
        return $out;
    }

    /**
     * mysqldump icin gecici options dosyasi (DB parolasi icerir).
     *
     * Once `tempnam(sys_get_temp_dir(), ...)` + `file_put_contents` +
     * `chmod(0600)` kullaniliyordu. Bu sirali yazma sirasinda dosya umask'e
     * gore 0644 kalir ve TEK KIRACILI (multi tenant) hostta baska bir yerel
     * kullanici tarafindan okunabilir; ayrica exec() senkron oldugu icin
     * unlink geciktiginde parola surekli diskte durur.
     *
     * Burada dosya once `fopen(..., 'x')` ile ATOMIK olusturulup 0600'e
     * cekiliyor, sonra yaziliyor: hicbir pencerede okunabilir degil.
     * Tercih sirasi: gizli dizin (storage/tmp) > sys_get_temp_dir().
     *
     * @return string dosya yolu
     */
    private function writePrivateOptions(array $cfg): string
    {
        $dirs = [];
        $secretDir = function_exists('hayos_storage_dir') ? hayos_storage_dir() . '/tmp' : null;
        if ($secretDir !== null) $dirs[] = $secretDir;
        $dirs[] = sys_get_temp_dir();
        foreach ($dirs as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0700, true)) continue;
            // Dizin zaten varsa izinleri genis olabilir (paylasimli hostta 0777);
            // dosya 0600 olsa bile tum dizin yazilabilirligi bir baska yuzey.
            @chmod($dir, 0700);
            $path = $dir . '/mcms-dump-' . bin2hex(random_bytes(8)) . '.cnf';
            // 'x' = yalnizca yoksa olustur; yarisi yazilmis bir dosyayi asla acmaz.
            $fh = @fopen($path, 'x');
            if ($fh === false) continue;
            @chmod($path, 0600);
            $body = "[client]\nhost={$cfg['host']}\nuser={$cfg['user']}\npassword={$cfg['pass']}\n";
            $written = @fwrite($fh, $body) === strlen($body);
            fclose($fh);
            if ($written) return $path;
            @unlink($path);
        }
        throw new \RuntimeException('dump_options');
    }

    private function dbConfig(): ?array
    {
        // NOT: BackupService $pdo ile ayni DB'yi yedeklemeli. panel_config()
        // farkli bir DB'ye isaret edebilir (yerel HOME config); o yuzden once
        // aktif baglantinin DATABASE()'ini kullan, yoksa config'e dus.
        try {
            $db = (string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        } catch (\Throwable $e) {
            $db = '';
        }
        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $c = panel_config();
        if (!$c) return null;
        if ($db !== '') $c['db_name'] = $db;
        return ['host' => $c['db_host'], 'name' => $c['db_name'], 'user' => $c['db_user'], 'pass' => $c['db_pass']];
    }

    private function uploadDir(): string
    {
        return $this->root . '/storage/uploads';
    }

    private function which(string $bin): bool
    {
        if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return false;
        $out = [];
        $code = 1;
        @exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $out, $code);
        return $code === 0;
    }
}
