<?php
declare(strict_types=1);

namespace MiniCms\Services;

final class PublicationService
{
    public function __construct(private \PDO $pdo, private array $config)
    {
    }

    public function rebuild(): array
    {
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRepository.php';
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemeRenderer.php';
        require_once dirname(__DIR__, 2) . '/admin/lib/ThemePublisher.php';

        $paths = (array)($this->config['paths'] ?? []);
        $repo = new \ThemeRepository($this->pdo, (string)$paths['themes_dir']);
        $active = $repo->getActive();
        if (!$active) {
            return ['ok' => false, 'error' => 'NO_ACTIVE_THEME', 'message' => 'No active theme; content saved but the site was not built.'];
        }
        $renderer = new \ThemeRenderer((string)$active['storage_path']);
        $publisher = new \ThemePublisher(
            $this->pdo,
            (string)$paths['public'],
            (string)$paths['releases_dir'],
            $renderer,
            $repo,
            $this->config
        );
        try {
            return $publisher->publish((string)$active['slug'], (string)$active['version']);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'PUBLISH_FAILED', 'message' => 'Publish error: ' . $e->getMessage()];
        }
    }
}
