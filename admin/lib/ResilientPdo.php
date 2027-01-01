<?php
/**
 * ResilientPdo - uzun sureli yayin islerinde (CPU agirlikli 10+ dakikalik
 * adimlar) sunucu MySQL baglantisini kesebilir ("MySQL server has gone away",
 * 2006/2013). Bu sinif query/prepare/exec sirasinda bu hatayi yakalar,
 * ayni DSN + kimlik bilgileriyle yeniden baglanir ve islemi tekrar dener.
 *
 * PDO'nun alt sinifi oldugu icin mevcut PDO tip ipuclarinin yerine gecer.
 */
declare(strict_types=1);

final class ResilientPdo extends PDO
{
    /** @var array{0:string,1:?string,2:?string,3:array<int,mixed>} */
    private array $connectArgs;
    private bool $reconnecting = false;

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        $this->connectArgs = [$dsn, $username, $password, $options ?? []];
        parent::__construct($dsn, $username, $password, $options ?? []);
    }

    private static function isGone(Throwable $e): bool
    {
        $m = $e->getMessage();
        return str_contains($m, '2006') || stripos($m, 'gone away') !== false
            || str_contains($m, '2013') || stripos($m, 'Lost connection') !== false
            || stripos($m, 'Broken pipe') !== false;
    }

    private function reconnect(): void
    {
        if ($this->reconnecting) return;
        $this->reconnecting = true;
        try {
            parent::__construct(...$this->connectArgs);
        } finally {
            $this->reconnecting = false;
        }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        try {
            return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
        } catch (Throwable $e) {
            if (!self::isGone($e)) throw $e;
            $this->reconnect();
            return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
        }
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        try {
            return parent::prepare($query, $options);
        } catch (Throwable $e) {
            if (!self::isGone($e)) throw $e;
            $this->reconnect();
            return parent::prepare($query, $options);
        }
    }

    public function exec(string $statement): int|false
    {
        try {
            return parent::exec($statement);
        } catch (Throwable $e) {
            if (!self::isGone($e)) throw $e;
            $this->reconnect();
            return parent::exec($statement);
        }
    }

    public function beginTransaction(): bool
    {
        try {
            return parent::beginTransaction();
        } catch (Throwable $e) {
            if (!self::isGone($e)) throw $e;
            $this->reconnect();
            return parent::beginTransaction();
        }
    }
}
