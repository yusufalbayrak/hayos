<?php
declare(strict_types=1);

namespace MiniCms\Support;

use MiniCms\Services\WebhookService;

// Tek olay girisi: yerel eklenti dinleyicileri + giden webhooklar.
// Olay katalogu WebhookService::EVENTS ile aynidir (tek kaynak).
final class Events
{
    /** @param array<string,mixed> $payload */
    public static function emit(\PDO $pdo, string $event, array $payload): void
    {
        Hooks::doAction($event, $payload);
        WebhookService::dispatch($pdo, $event, $payload);
    }
}
