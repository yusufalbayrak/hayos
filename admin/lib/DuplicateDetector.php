<?php
/**
 * DuplicateDetector - ayni title + ayni icerik hash'ine sahip sayfa/yazilari
 * gruplar. Amac: kopya sayfalari yayinda yakalamak ve panelden tek tikla
 * 301 ile kanonik olana yonlendirmek (kaynak RedirectService / redirects).
 *
 * Kural (SEO plani): iki kayit "kopya" sayilir ancak hem baslik normalize
 * hali ayniysa hem de govde metni normalize edilip hash'lendiginde ayniysa.
 * Kisa govdeler (minLen alti) karsilastirilmaz: bos/placholder sayfalar
 * yanlis pozitif uretir.
 */
declare(strict_types=1);

class DuplicateDetector
{
    /** Govde metnini karsilastirma icin normalize eder (etiket/bosluk/kucuk harf). */
    public static function normalizeText(string $html): string
    {
        // Shortcode ve yorum kalintilari metne karismasin.
        $s = (string)preg_replace('#<!--.*?-->#s', ' ', $html);
        $s = (string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $s);
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = mb_strtolower($s);
        return trim((string)preg_replace('/\s+/u', ' ', $s));
    }

    /** Normalize govde metninin kisa SHA1'i. */
    public static function contentHash(string $body): string
    {
        return substr(sha1(self::normalizeText($body)), 0, 16);
    }

    /**
     * Kopya gruplarini bulur.
     *
     * @param list<array<string,mixed>> $pages her biri: id, title, body, path ('/slug'), status, purpose?, updated_at?
     * @param list<array<string,mixed>> $posts her biri: id, title, body, path ('/article-x'), status, category?, published_at?, updated_at?
     * @param int $minLen normalize govde en az bu kadar karakter olmali
     * @param array<string,bool> $excludePaths zaten 301 kaynagi olan normalize yollar (kucuk harf, sonda / yok)
     * @return list<array{key:string,title:string,body_hash:string,keep_path:string,items:list<array<string,mixed>>}>
     */
    public static function findGroups(array $pages, array $posts, int $minLen = 120, array $excludePaths = []): array
    {
        $items = [];
        $collect = static function (array $rows, string $type) use (&$items, $minLen, $excludePaths): void {
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $status = (string)($row['status'] ?? 'published');
                if ($status !== 'published') continue;
                if (($row['purpose'] ?? '') === 'home' || ($row['purpose'] ?? '') === 'checkout') continue;
                if (!empty($row['no_index']) || !empty($row['noindex'])) continue;
                if (($row['category'] ?? '') === 'Sistem') continue;
                $title = trim((string)($row['title'] ?? ''));
                $path = trim((string)($row['path'] ?? ''));
                if ($title === '' || $path === '' || $path === '/') continue;
                // Zaten baska bir adrese 301 ile bagli sayfa artik kopya degil.
                if (isset($excludePaths[rtrim(strtolower($path), '/')])) continue;
                $norm = self::normalizeText((string)($row['body'] ?? ''));
                if (mb_strlen($norm) < $minLen) continue;
                $titleKey = trim((string)preg_replace('/\s+/u', ' ', mb_strtolower($title)));
                $hash = self::contentHash((string)($row['body'] ?? ''));
                $date = (string)($row['published_at'] ?? $row['updated_at'] ?? '');
                $items[] = [
                    'type' => $type,
                    'id' => (int)($row['id'] ?? 0),
                    'title' => $title,
                    'path' => $path,
                    'updated_at' => $date,
                    'key' => $titleKey . '|' . $hash,
                    'body_hash' => $hash,
                ];
            }
        };
        $collect($pages, 'page');
        $collect($posts, 'post');

        $byKey = [];
        foreach ($items as $it) $byKey[$it['key']][] = $it;

        $groups = [];
        foreach ($byKey as $key => $list) {
            if (count($list) < 2) continue;
            // Kanonik aday: en eski tarihli, esitlikte sayfa once, sonra alfabetik yol.
            usort($list, static function (array $a, array $b): int {
                $da = $a['updated_at'] !== '' ? $a['updated_at'] : '9999';
                $db = $b['updated_at'] !== '' ? $b['updated_at'] : '9999';
                if ($da !== $db) return strcmp($da, $db);
                if ($a['type'] !== $b['type']) return $a['type'] === 'page' ? -1 : 1;
                return strcmp($a['path'], $b['path']);
            });
            $cleanItems = [];
            $title = (string)$list[0]['title'];
            foreach ($list as $it) {
                $cleanItems[] = [
                    'type' => $it['type'],
                    'id' => $it['id'],
                    'title' => $it['title'],
                    'path' => $it['path'],
                    'updated_at' => $it['updated_at'],
                ];
            }
            $groups[] = [
                'key' => (string)$key,
                'title' => $title,
                'body_hash' => (string)$list[0]['body_hash'],
                'keep_path' => $cleanItems[0]['path'],
                'items' => $cleanItems,
            ];
        }
        usort($groups, static fn(array $a, array $b): int => count($b['items']) <=> count($a['items']));
        return $groups;
    }
}
