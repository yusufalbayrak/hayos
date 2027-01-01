<?php
declare(strict_types=1);

namespace MiniCms\DB;

final class Migrations
{
    private \PDO $pdo;
    private string $dir;

    public function __construct(\PDO $pdo, ?string $dir = null)
    {
        $this->pdo = $pdo;
        $this->dir = $dir ?? dirname(__DIR__, 2) . '/database/migrations';
    }

    /** @return list<string> */
    public function pending(): array
    {
        $this->ensureTable();
        $seen = [];
        foreach ($this->pdo->query('SELECT migration FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN) as $m) {
            $seen[$m] = true;
        }
        $files = array_merge(glob($this->dir . '/*.sql') ?: [], glob($this->dir . '/*.php') ?: []);
        sort($files);
        $this->assertNoGaps($files);
        $out = [];
        foreach ($files as $f) {
            if (!isset($seen[basename($f)])) $out[] = $f;
        }
        return $out;
    }

    /**
     * Kasti olarak SILINMIS migration numaralari (prefix boslugu olasi olarak ele alinmaz).
     *
     * Ozellik kaldirmalari geri alinmadigi icin bu numaralar kalici olarak
     * bos kalir ve zincirde delik olusturur. Kayit:
     *   008 -> b18b166 "kaldir: mesajlar/notlar/takvim" (mail_notes)
     *   014 -> b18b166 (subs_calendar)
     *   016 -> b18b166 (notes)
     *   051 -> 3e9e5bd "Gallerya AI kaldirildi" (gallerya_accounts_and_ai_credits)
     * Yeni bir ozellik kaldirilirsa buraya eklenir; boylece "gercekten unutulmus"
     * bir migration ile "bilerek silinmis" bir migration ayirt edilir.
     * `006` burada YOK: hicbir commit'te eklenmemis, yani gercek bir bosluk.
     */
    private const RETIRED = ['008', '014', '016', '051'];

    /**
     * Migration numarasi boslugu (or. 006) gercekten var mi?
     *
     * Once dogrudan "sirali prefix boslugu" olcumu kullaniliyordu; bu, ozellik
     * kaldirma sonrasi kalici bosluklari da sorun sayiyordu ve yalnizca
     * error_log yazdigindan hicbir test onu yakalamiyordu. Artik:
     *   - RETIRED listesindeki numaralar sayilmaz,
     *   - kalan gercek bosluklar `expectedGaps()` ile test edilebilir.
     *
     * @return list<string> eksik numaralar ( orn. ['006'] )
     */
    public function expectedGaps(): array
    {
        $nums = [];
        foreach ($this->migrationFiles() as $f) {
            if (preg_match('/^(\d{3})_/', basename($f), $m)) $nums[(int)$m[1]] = true;
        }
        if ($nums === []) return [];
        $min = min(array_keys($nums));
        $max = max(array_keys($nums));
        $gaps = [];
        for ($n = $min; $n <= $max; $n++) {
            if (isset($nums[$n])) continue;
            if (in_array(sprintf('%03d', $n), self::RETIRED, true)) continue;
            $gaps[] = sprintf('%03d', $n);
        }
        return $gaps;
    }

    /** @return list<string> */
    private function migrationFiles(): array
    {
        $files = array_merge(glob($this->dir . '/*.sql') ?: [], glob($this->dir . '/*.php') ?: []);
        sort($files);
        return $files;
    }

    /** @param list<string> $files */
    private function assertNoGaps(array $files): void
    {
        foreach ($this->expectedGaps() as $gap) {
            error_log(
                'Migration zincirinde GERCEK bosluk: ' . $gap . ' eksik (kasti silinenler: '
                . implode(',', self::RETIRED) . ')'
            );
            return;
        }
    }

    /** @return list<string> uygulananlar */
    public function run(): array
    {
        $done = [];
        foreach ($this->pending() as $f) {
            $name = basename($f);
            if (!$this->pdo->inTransaction()) $this->pdo->beginTransaction();
            try {
                if (str_ends_with($name, '.php')) {
                    $run = require $f;
                    if (!is_callable($run)) throw new \RuntimeException($name . ' callable returned nothing');
                    // Migration'lar yan etki uretir, web yanitina yazmaz; olasi
                    // echo/print ciktisini yut ki kurulum ekrani temiz kalsin.
                    ob_start();
                    try {
                        $run($this->pdo);
                    } finally {
                        if (ob_get_level() > 0) ob_end_clean();
                    }
                } else {
                    $sql = file_get_contents($f);
                    foreach (preg_split('/;\s*\n/', (string)$sql) as $st) {
                        $st = trim((string)$st);
                        if ($st === '') continue;
                        $this->pdo->exec($st);
                    }
                }
                $mark = $this->pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)');
                $mark->execute([$name]);
                if ($this->pdo->inTransaction()) $this->pdo->commit();
                $done[] = $name;
            } catch (\Throwable $e) {
                try {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                } catch (\Throwable $ignored) {
                }
                throw new \RuntimeException($name . ' failed: ' . $e->getMessage(), 0, $e);
            }
        }
        return $done;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
          migration VARCHAR(190) PRIMARY KEY,
          applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB');
    }
}
