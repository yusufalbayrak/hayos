<?php
declare(strict_types=1);

namespace MiniCms\Repositories;

use MiniCms\Support\Str;

final class PostRepository
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function find(int $id): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
        $s->execute([$id]);
        $r = $s->fetch();
        return $r ?: null;
    }

    /** @return list<array> */
    public function published(): array
    {
        $rows = $this->pdo->query("SELECT * FROM posts WHERE status = 'published' ORDER BY published_at DESC, id DESC")->fetchAll();
        if ($rows === []) return [];
        // N+1 onlemi: tum diller tek sorguda cekilir.
        try {
            $ids = array_map(static fn($r) => (int)$r['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $s = $this->pdo->prepare("SELECT post_id, lang FROM post_translations WHERE post_id IN ($placeholders) AND status = 'published'");
            $s->execute($ids);
            $byPost = [];
            foreach ($s->fetchAll() as $t) {
                $byPost[(int)$t['post_id']][] = (string)$t['lang'];
            }
            foreach ($rows as &$r) {
                $r['tr_langs'] = array_values(array_filter($byPost[(int)$r['id']] ?? []));
            }
            unset($r);
        } catch (\Throwable $e) {
            error_log('PostRepository::published langs: ' . $e->getMessage());
            foreach ($rows as &$r) {
                $r['tr_langs'] = [];
            }
            unset($r);
        }
        return $rows;
    }

    /** @return list<string> */
    public function publishedLangs(int $postId): array
    {
        try {
            $s = $this->pdo->prepare("SELECT lang FROM post_translations WHERE post_id = ? AND status = 'published'");
            $s->execute([$postId]);
            return array_values(array_filter(array_map(fn($r) => (string)$r['lang'], $s->fetchAll())));
        } catch (\Throwable $e) {
            error_log('PostRepository::publishedLangs: ' . $e->getMessage());
            return [];
        }
    }

    public function translation(int $postId, string $lang): ?array
    {
        $s = $this->pdo->prepare("SELECT * FROM post_translations WHERE post_id = ? AND lang = ? AND status = 'published' LIMIT 1");
        $s->execute([$postId, $lang]);
        $r = $s->fetch();
        return $r ?: null;
    }

    /**
     * JSON kolonlara (posts.faq, post_revisions.faq) yazilacak guvenli deger.
     * Eski/ice aktarilmis satirlarda faq NULL veya bos string olabilir; MySQL JSON
     * kolonu bos metni reddeder (3140 Invalid JSON text). Bu durumda '[]' doner.
     */
    public static function faqJson(mixed $value): string
    {
        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
            return $encoded === false ? '[]' : $encoded;
        }
        if (is_string($value) && trim($value) !== '') {
            json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) return $value;
        }
        return '[]';
    }

    public function save(array $data, ?int $id = null): int
    {
        $slug = (string)($data['slug'] ?? '');
        if (!\MiniCms\Support\Validator::slug($slug)) throw new \InvalidArgumentException('slug');
        $status = (string)($data['status'] ?? 'draft');
        if (!in_array($status, ['draft', 'published', 'scheduled', 'archived'], true)) throw new \InvalidArgumentException('status');
        $body = (string)($data['body'] ?? '');
        $words = Str::words(trim(strip_tags($body)) . ' ' . ($data['ozet'] ?? ''));
        $row = [
            'slug' => $slug, 'file' => $data['file'] ?? ($slug . '.html'),
            'title' => $data['title'], 'short' => $data['short'] ?? '', 'descr' => $data['descr'] ?? '',
            'category' => $data['category'] ?? '', 'status' => $status,
            'published_at' => $data['published_at'] ?? null, 'cover_alt' => $data['cover_alt'] ?? '',
            'cover_image' => $data['cover_image'] ?? null, 'ozet' => $data['ozet'] ?? '',
            'body' => $body, 'faq' => self::faqJson($data['faq'] ?? []),
            'words' => $words, 'reading_min' => Str::readingMin($body, (string)($data['ozet'] ?? '')),
            'seo_score' => (int)($data['seo_score'] ?? 0),
        ];
        if ($id === null) {
            // Sahiplik degismez kural: yalniz ilk yazimda atanir, guncelleme dokunmaz.
            if (isset($data['owner_admin_id']) && (int)$data['owner_admin_id'] > 0) $row['owner_admin_id'] = (int)$data['owner_admin_id'];
            $cols = implode(', ', array_keys($row));
            $ph = implode(', ', array_map(fn($k) => ':' . $k, array_keys($row)));
            $this->pdo->prepare("INSERT INTO posts ($cols) VALUES ($ph)")->execute($row);
            return (int)$this->pdo->lastInsertId();
        }
        $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($row)));
        $row['id'] = $id;
        $this->pdo->prepare("UPDATE posts SET $set WHERE id = :id")->execute($row);
        return $id;
    }
}
