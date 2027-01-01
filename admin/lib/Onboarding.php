<?php
declare(strict_types=1);

/**
 * Ilk yayin kontrol listesi isaretleri: her adim kullanicinin gercek bir
 * eylemiyle (ayar kaydi, tema secimi, icerik kaydi, yayinla) isaretlenir.
 * Kurulumun otomatik tema yayini bu isaretleri koymaz.
 */
final class Onboarding
{
    public const STEPS = ['site', 'theme', 'content', 'publish'];
    private const PREFIX = 'onboarding_';
    private const SUFFIX = '_done';

    private static function key(string $step): string
    {
        return self::PREFIX . $step . self::SUFFIX;
    }

    public static function mark(PDO $pdo, string $step): void
    {
        if (!in_array($step, self::STEPS, true)) return;
        try {
            $k = self::key($step);
            $check = $pdo->prepare('SELECT 1 FROM settings WHERE k = ? LIMIT 1');
            $check->execute([$k]);
            if (!$check->fetchColumn()) {
                $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, gmdate('c')]);
            }
        } catch (Throwable $e) {
            error_log('onboarding mark ' . $step . ': ' . $e->getMessage());
        }
    }

    public static function doneAt(PDO $pdo, string $step): ?string
    {
        if (!in_array($step, self::STEPS, true)) return null;
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([self::key($step)]);
            $v = $st->fetchColumn();
            return ($v === false || trim((string)$v) === '') ? null : trim((string)$v);
        } catch (Throwable $e) {
            return null;
        }
    }

    public static function done(PDO $pdo, string $step): bool
    {
        return self::doneAt($pdo, $step) !== null;
    }

    /** Site bilgileri ayardan kaydedildiyse site adimini isaretle. */
    public static function markSiteIfReady(PDO $pdo): void
    {
        try {
            $rows = $pdo->query("SELECT k, v FROM settings WHERE k IN ('site_name','domain')")->fetchAll(PDO::FETCH_KEY_PAIR);
            $name = trim((string)($rows['site_name'] ?? ''));
            $domain = trim((string)($rows['domain'] ?? ''));
            if ($name !== '' && $domain !== '') self::mark($pdo, 'site');
        } catch (Throwable $e) {
            error_log('onboarding site: ' . $e->getMessage());
        }
    }

    /**
     * SiteReadiness::evaluate() sinyallerine cevir. Yalnizca acik kullanici
     * eylemleri sayilir; icerik/tema/yayin otomatik uretimden gelmez.
     *
     * @return array{site_name:string,domain:string,active_theme:bool,content_count:int,published:bool,published_at:?string}
     */
    public static function signals(PDO $pdo): array
    {
        $site = self::done($pdo, 'site');
        $publishAt = self::doneAt($pdo, 'publish');
        return [
            'site_name' => $site ? '1' : '',
            'domain' => $site ? '1' : '',
            'active_theme' => self::done($pdo, 'theme'),
            'content_count' => self::done($pdo, 'content') ? 1 : 0,
            'published' => $publishAt !== null,
            'published_at' => $publishAt,
        ];
    }
}
