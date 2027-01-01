<?php
declare(strict_types=1);

/**
 * Panel ilk yayin kontrol listesi: gercek site durumundan turetilen adimlar.
 * I/O yapmaz; stats_get.php sinyalleri toplar, birim testler evaluate()'i dogrudan cagirir.
 */
final class SiteReadiness
{
    public const STEP_IDS = ['site', 'theme', 'content', 'publish'];

    /**
     * @param array{site_name?:string,domain?:string,active_theme?:bool,content_count?:int,published?:bool,published_at?:?string} $signals
     * @return array{steps:list<array{id:string,done:bool}>,done:int,total:int,published:bool,published_at:?string}
     */
    public static function evaluate(array $signals): array
    {
        $hasName = trim((string)($signals['site_name'] ?? '')) !== '';
        $hasDomain = trim((string)($signals['domain'] ?? '')) !== '';
        $doneMap = [
            'site' => $hasName && $hasDomain,
            'theme' => !empty($signals['active_theme']),
            'content' => (int)($signals['content_count'] ?? 0) > 0,
            'publish' => !empty($signals['published']),
        ];
        $steps = [];
        $done = 0;
        foreach (self::STEP_IDS as $id) {
            $isDone = (bool)($doneMap[$id] ?? false);
            if ($isDone) $done++;
            $steps[] = ['id' => $id, 'done' => $isDone];
        }
        $published = !empty($signals['published']);
        return [
            'steps' => $steps,
            'done' => $done,
            'total' => count(self::STEP_IDS),
            'published' => $published,
            'published_at' => $published ? (($signals['published_at'] ?? null) ?: null) : null,
        ];
    }
}
