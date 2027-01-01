<?php
declare(strict_types=1);

namespace MiniCms\Config;

final class Settings
{
    private \PDO $pdo;
    /** @var array<string,string> */
    private array $cache = [];
    private bool $loaded = false;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function get(string $key, string $default = ''): string
    {
        $this->load();
        return $this->cache[$key] ?? $default;
    }

    /** @return array<string,string> */
    public function brand(): array
    {
        $this->load();
        $defaults = [];
        $f = dirname(__DIR__, 2) . '/config/defaults.php';
        if (is_file($f)) {
            $cfg = require $f;
            $defaults = (array)($cfg['brand_defaults'] ?? []);
        }
        $out = [];
        foreach ($defaults as $k => $v) {
            $cur = trim($this->cache[$k] ?? '');
            $out[$k] = $cur !== '' ? $cur : (string)$v;
        }
        foreach (['site_name', 'domain', 'role', 'email', 'phone', 'location', 'ga_id'] as $k) {
            if (isset($this->cache[$k])) $out[$k] = $this->cache[$k];
        }
        return $out;
    }

    /** @return list<string> */
    public function missingRequired(): array
    {
        $this->load();
        $labels = ['site_name' => 'Site name', 'author_name' => 'Author name', 'domain' => 'Domain'];
        $miss = [];
        foreach ($labels as $k => $lbl) {
            if (trim($this->cache[$k] ?? '') === '') $miss[] = $lbl;
        }
        return $miss;
    }

    public function set(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        $stmt->execute([$key, $value]);
        $this->cache[$key] = $value;
    }

    private function load(): void
    {
        if ($this->loaded) return;
        $this->loaded = true;
        try {
            foreach ($this->pdo->query('SELECT k, v FROM settings')->fetchAll() as $r) {
                $this->cache[(string)$r['k']] = (string)$r['v'];
            }
        } catch (\Throwable $e) {
        }
    }
}
