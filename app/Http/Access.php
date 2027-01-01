<?php
declare(strict_types=1);

namespace MiniCms\Http;

// Rol hiyerarsisi: admin (3) > editor (2) > author (1). Bilinmeyen rol = 0 (her sey reddedilir).
final class Access
{
    /** @var array<string,int> */
    private const LEVEL = ['author' => 1, 'editor' => 2, 'admin' => 3];

    public static function allows(string $have, string $need): bool
    {
        $h = self::LEVEL[$have] ?? 0;
        $n = self::LEVEL[$need] ?? 0;
        if ($n <= 0) return false;
        return $h >= $n;
    }

    // Yazi duzenleme: admin/editor her satira, yazar yalniz kendininkine.
    public static function canEditPost(\PDO $pdo, int $postId, int $adminId, string $role): bool
    {
        if (self::allows($role, 'editor')) return true;
        if ($postId <= 0 || $adminId <= 0) return false;
        $st = $pdo->prepare('SELECT owner_admin_id FROM posts WHERE id = ? LIMIT 1');
        $st->execute([$postId]);
        $owner = $st->fetchColumn();
        return $owner !== false && (int)$owner === $adminId;
    }
}
