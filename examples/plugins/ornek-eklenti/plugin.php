<?php
declare(strict_types=1);

MiniCms\Support\Hooks::addAction('post.published', function (array $payload): void {
    error_log('ornek-eklenti: yayinlanan yazi ' . ($payload['slug'] ?? '?'));
});
