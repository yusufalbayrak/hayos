<?php
declare(strict_types=1);

namespace MiniCms\Support;

// Olay veriyolu: addAction/doAction + addFilter/applyFilters (oncelik sirali).
// Ucuncu parti dagitim YOK; dinleyiciler yalniz site sahibinin storage/plugins
// dosyalarindan gelir (Plugins::load). Agir is burada yapilmaz.
final class Hooks
{
    /** @var array<string,list<array{cb:callable,pri:int}>> */
    private static array $actions = [];
    /** @var array{slug:string,caps:list<string>}|null Yqklenmekte olan eklenti baglami */
    private static ?array $context = null;
    /** @var array<string,list<array{cb:callable,pri:int}>> */
    private static array $filters = [];

    /**
     * Eklenti yuklenirken baglami kurar: manifest 'capabilities' listesinde
     * 'hooks' yoksa dinleyici kaydi sessizce atlanir (yetki sozlesmesi).
     * @param list<string>|null $caps
     */
    public static function setContext(?string $slug, ?array $caps): void
    {
        self::$context = $slug === null ? null : ['slug' => $slug, 'caps' => $caps ?? []];
    }

    public static function contextSlug(): ?string
    {
        return self::$context['slug'] ?? null;
    }

    /** @return bool true = bu baglamda kayit serbest */
    private static function mayRegister(string $kind): bool
    {
        if (self::$context === null) return true; // site sahibinin kendi kodu / site eklentisi
        if (in_array('hooks', self::$context['caps'], true)) return true;
        error_log('plugin ' . self::$context['slug'] . ': ' . $kind . ' not permitted (manifest capabilities: hooks)');
        return false;
    }

    /** @param callable(mixed...):void $cb */
    public static function addAction(string $event, callable $cb, int $pri = 10): void
    {
        if (!self::mayRegister('addAction')) return;
        self::$actions[$event][] = ['cb' => $cb, 'pri' => $pri];
    }

    /** @param mixed ...$args */
    public static function doAction(string $event, mixed ...$args): void
    {
        $list = self::$actions[$event] ?? [];
        usort($list, static function ($a, $b): int { return $a['pri'] <=> $b['pri']; });
        foreach ($list as $h) {
            try {
                ($h['cb'])(...$args);
            } catch (\Throwable $e) {
                error_log('hook failed ' . $event . ': ' . $e->getMessage());
            }
        }
    }

    /** @param callable(mixed):mixed $cb */
    public static function addFilter(string $name, callable $cb, int $pri = 10): void
    {
        if (!self::mayRegister('addFilter')) return;
        self::$filters[$name][] = ['cb' => $cb, 'pri' => $pri];
    }

    public static function applyFilters(string $name, mixed $value): mixed
    {
        $list = self::$filters[$name] ?? [];
        usort($list, static function ($a, $b): int { return $a['pri'] <=> $b['pri']; });
        foreach ($list as $h) {
            try {
                $value = ($h['cb'])($value);
            } catch (\Throwable $e) {
                error_log('filter failed ' . $name . ': ' . $e->getMessage());
            }
        }
        return $value;
    }

    /** Test izolasyonu: kayitli dinleyicileri sifirlar. */
    public static function reset(): void
    {
        self::$actions = [];
        self::$filters = [];
        self::$context = null;
    }
}
