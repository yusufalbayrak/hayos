<?php
declare(strict_types=1);

namespace MiniCms\Services;

require_once dirname(__DIR__) . '/Support/Content.php';

/**
 * WordPress WXR (.xml) -> HayOS transfer JSON donusturucusu.
 *
 * Kapsam v1: post, page, category, attachment/image.
 * Ozel post tipleri, yorumlar, kullanicilar, eklentiler ve kisa kodlar
 * tasinmaz; raporlanir. HTML clean_body() allowlist'inden gecer.
 */
final class WordPressWxrImporter
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    public const MAX_MEDIA_FILES = 60;
    public const MAX_MEDIA_BYTES = 40 * 1024 * 1024;
    private const MAX_ONE_MEDIA = 6 * 1024 * 1024;

    public static function isWxr(string $raw): bool
    {
        if ($raw === '' || strlen($raw) > self::MAX_BYTES + 1024) return false;
        return str_contains($raw, '<wp:wxr_version') || (str_contains($raw, '<rss') && str_contains($raw, '<wp:post_type'));
    }

    /**
     * WXR XML'ini HayOS transfer verisine cevirir.
     *
     * @param callable(string,string):array{url:string,row:array<string,mixed>}|string|null $mediaResolver
     * @return array<string,mixed>
     */
    public static function toTransfer(string $raw, ?callable $mediaResolver = null): array
    {
        if (strlen($raw) > self::MAX_BYTES) throw new \RuntimeException('too_large');
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($xml === false || !isset($xml->channel)) throw new \RuntimeException('bad_xml');

        $ns = $xml->getNamespaces(true);
        $wpNs = (string)($ns['wp'] ?? 'http://wordpress.org/export/1.2/');
        $contentNs = (string)($ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/');
        $excerptNs = (string)($ns['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/');

        $channel = $xml->channel;
        $channelWp = $channel->children($wpNs);
        $siteTitle = self::text((string)$channel->title);
        $siteLink = rtrim(trim((string)$channel->link), '/');
        $baseSite = rtrim(trim((string)$channelWp->base_site_url), '/');
        if ($baseSite === '') $baseSite = $siteLink;

        $items = [];
        $attachments = [];
        $skippedTypes = [];
        $warnings = [];
        $authors = [];
        $authorSeen = [];
        foreach ($channelWp->author as $anode) {
            $a = $anode->children($wpNs);
            $login = strtolower(trim((string)$a->author_login));
            $email = trim((string)$a->author_email);
            if ($login === '' || !preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $login)) {
                $warnings[] = 'Invalid WordPress username skipped: ' . $login;
                continue;
            }
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            if (isset($authorSeen[$login]) || isset($authorSeen['email:' . strtolower($email)])) continue;
            $authorSeen[$login] = true;
            $authorSeen['email:' . strtolower($email)] = true;
            $authors[] = [
                'username' => $login,
                'email' => $email,
                'role' => 'author',
                'status' => 'active',
                'pass_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            ];
        }
        $menuTerms = [];
        foreach ($channelWp->term as $tnode) {
            $t = $tnode->children($wpNs);
            if ((string)$t->term_taxonomy !== 'nav_menu') continue;
            $tid = (int)$t->term_id;
            $tslug = trim((string)$t->term_slug);
            if ($tid <= 0 || $tslug === '') continue;
            $menuTerms[] = ['id' => $tid, 'slug' => $tslug, 'label' => self::text((string)$t->term_name)];
        }
        $comments = [];
        $menuItemsRaw = [];
        $pageCommentsSkipped = 0;
        foreach ($channel->item as $item) {
            $wp = $item->children($wpNs);
            $type = trim((string)$wp->post_type);
            $status = trim((string)$wp->status);
            if ($type === 'attachment') {
                $url = trim((string)$wp->attachment_url);
                if ($url === '') $url = trim((string)$item->guid);
                if ($url !== '') $attachments[$url] = self::text((string)$item->title);
                continue;
            }
            if ($type === 'nav_menu_item') {
                $meta = [];
                foreach ($wp->postmeta as $pm) {
                    $pmeta = $pm->children($wpNs);
                    $mk = trim((string)$pmeta->meta_key);
                    if ($mk !== '') $meta[$mk] = (string)$pmeta->meta_value;
                }
                $mCats = [];
                foreach ($item->category as $cat) {
                    $attrs = $cat->attributes();
                    if ((string)($attrs['domain'] ?? '') !== 'nav_menu') continue;
                    $mCats[] = ['slug' => rawurldecode((string)($attrs['nicename'] ?? ''))];
                }
                $menuItemsRaw[] = [
                    'id' => (int)$wp->post_id,
                    'title' => self::text((string)$item->title),
                    'order' => (int)$wp->menu_order,
                    'meta' => $meta,
                    'menus' => $mCats,
                ];
                continue;
            }
            $isPortfolioType = in_array($type, ['dt_portfolio', 'portfolio'], true);
            if (!in_array($type, ['post', 'page'], true) && !$isPortfolioType) {
                $key = $type !== '' ? $type : 'other';
                $skippedTypes[$key] = ($skippedTypes[$key] ?? 0) + 1;
                continue;
            }
            if (in_array($status, ['trash', 'auto-draft', 'inherit'], true)) continue;
            $content = $item->children($contentNs);
            $excerpt = $item->children($excerptNs);
            $cats = [];
            foreach ($item->category as $cat) {
                $attrs = $cat->attributes();
                if ((string)($attrs['domain'] ?? '') !== 'category') continue;
                $cn = self::text((string)$cat);
                if ($cn === '') continue;
                $cats[] = ['name' => $cn, 'nicename' => rawurldecode((string)($attrs['nicename'] ?? ''))];
            }
            $postId = (int)$wp->post_id;
            foreach ($wp->comment as $cnode) {
                $c = $cnode->children($wpNs);
                $cid = (int)$c->comment_id;
                $approved = trim((string)$c->comment_approved);
                if ($approved === 'trash') continue;
                if ($type !== 'post') { $pageCommentsSkipped++; continue; }
                $body = self::commentBody((string)$c->comment_content);
                if ($body === '') continue;
                $cstatus = $approved === '1' ? 'onayli' : ($approved === 'spam' ? 'spam' : 'bekliyor');
                $comments[] = [
                    'old_id' => $cid,
                    'post_id' => $postId,
                    'parent_id' => (int)$c->comment_parent,
                    'author_name' => self::text((string)$c->comment_author),
                    'author_email' => trim((string)$c->comment_author_email),
                    'body' => $body,
                    'status' => $cstatus,
                    'created_at' => self::date((string)$c->comment_date),
                ];
            }
            $items[] = [
                'id' => $postId,
                'title' => self::text((string)$item->title),
                'post_name' => rawurldecode(trim((string)$wp->post_name)),
                'post_date' => trim((string)$wp->post_date),
                'post_modified' => trim((string)$wp->post_modified),
                'link' => trim((string)$item->link),
                'guid' => trim((string)$item->guid),
                'content' => (string)$content->encoded,
                'description' => (string)$item->description,
                'excerpt' => (string)$excerpt->encoded,
                'cats' => $cats,
                'type' => $isPortfolioType ? 'page' : $type,
                'source_type' => $type,
                'status' => $status,
            ];
        }

        $usedSlugs = [];
        $linkMap = [];
        // Site kokunu toptan degistirmeyiz: /wp-content/uploads gibi tum
        // dosya URL'leri kok-goreli yanlis yola donerdi. Yalnizca gercek
        // yazi/sayfa permalinkleri yeni slug'lara eslenir.
        $idToUrl = [];
        $idToTitle = [];
        foreach ($items as &$it) {
            $postId = (int)$it['id'];
            $title = self::text((string)$it['title']);
            if ($title === '') $title = $it['type'] === 'page' ? 'Page' : 'Post';
            $rawSlug = (string)$it['post_name'];
            $slug = self::slug($rawSlug !== '' ? $rawSlug : $title, $postId, $usedSlugs);
            $it['slug'] = $slug;
            $it['title'] = $title;
            $idToUrl[$postId] = '/' . $slug;
            $idToTitle[$postId] = $title;
            $it['links'] = [];
            $rootLinks = array_values(array_filter([rtrim($siteLink, '/'), rtrim($baseSite, '/')]));
            foreach ([$it['link'], $it['guid']] as $u) {
                $u = trim((string)$u);
                if ($u !== '' && preg_match('#^https?://#i', $u)) {
                    $u = rtrim($u, '/');
                    $it['links'][] = $u;
                    // Site kok linkini esleme: tum medya/gorsel URL'lerinin on eki
                    // oldugu icin icerigi /home/wp-content... gibi bozardi.
                    if (in_array($u, $rootLinks, true)) continue;
                    $linkMap[$u] = '/' . $slug;
                    $linkMap[$u . '/'] = '/' . $slug;
                    if (str_starts_with($u, 'https://')) $linkMap['http://' . substr($u, 8)] = '/' . $slug;
                }
            }
        }
        unset($it);
        uksort($linkMap, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        $menus = [];
        $menuIdsBySlug = [];
        foreach ($menuTerms as $mt) {
            $mUsed = [];
            $mslug = self::slug((string)$mt['slug'], (int)$mt['id'], $mUsed);
            $menus[] = [
                'id' => (int)$mt['id'],
                'slug' => $mslug,
                'location' => mb_substr($mslug, 0, 32),
                'label' => mb_substr((string)$mt['label'] !== '' ? (string)$mt['label'] : $mslug, 0, 64),
                'columns' => 4,
            ];
            $menuIdsBySlug[(string)$mt['slug']] = (int)$mt['id'];
            $menuIdsBySlug[$mslug] = (int)$mt['id'];
        }
        $menuItemRows = [];
        $unresolvedMenuItems = 0;
        foreach ($menuItemsRaw as $mi) {
            $cats = $mi['menus'] ?? [];
            if ($cats === []) continue;
            $menuId = 0;
            foreach ($cats as $c) {
                $sl = (string)($c['slug'] ?? '');
                if ($sl !== '' && isset($menuIdsBySlug[$sl])) { $menuId = $menuIdsBySlug[$sl]; break; }
            }
            if ($menuId <= 0) { $unresolvedMenuItems++; continue; }
            $meta = $mi['meta'] ?? [];
            $type = (string)($meta['_menu_item_type'] ?? '');
            $object = (string)($meta['_menu_item_object'] ?? '');
            $objectId = (int)($meta['_menu_item_object_id'] ?? 0);
            $url = '';
            if ($type === 'post_type' && isset($idToUrl[$objectId])) $url = $idToUrl[$objectId];
            elseif (!empty($meta['_menu_item_url'])) $url = trim((string)$meta['_menu_item_url']);
            elseif (isset($idToUrl[$objectId])) $url = $idToUrl[$objectId];
            $label = (string)($mi['title'] ?? '');
            if ($label === '' && isset($idToTitle[$objectId])) $label = $idToTitle[$objectId];
            if ($label === '') $label = 'Menu Item';
            if ($url === '') { $unresolvedMenuItems++; continue; }
            $target = (string)($meta['_menu_item_target'] ?? '_self');
            if (!in_array($target, ['_self', '_blank'], true)) $target = '_self';
            $parent = (int)($meta['_menu_item_menu_item_parent'] ?? 0);
            $menuItemRows[] = [
                'id' => (int)$mi['id'],
                'menu_id' => $menuId,
                'parent_id' => $parent > 0 ? $parent : null,
                'label' => mb_substr($label, 0, 120),
                'url' => mb_substr($url, 0, 500),
                'target' => $target,
                'sort_order' => (int)($mi['order'] ?? 0),
                'icon' => null,
                'object_type' => mb_substr($object, 0, 16),
                'object_id' => null,
            ];
        }

        $mediaUrls = [];
        $mediaRows = [];
        $resolved = [];
        $resolve = static function (string $url, string $alt = '') use (&$mediaResolver, &$resolved, &$mediaRows, &$warnings, &$mediaUrls): ?string {
            $url = trim($url);
            if ($url === '') return null;
            if (array_key_exists($url, $resolved)) return $resolved[$url];
            $mediaUrls[$url] = true;
            if ($mediaResolver === null) return $resolved[$url] = null;
            try {
                $res = $mediaResolver($url, $alt);
                if (is_array($res) && isset($res['url']) && is_string($res['url']) && $res['url'] !== '') {
                    if (isset($res['row']) && is_array($res['row'])) $mediaRows[] = $res['row'];
                    return $resolved[$url] = $res['url'];
                }
                if (is_string($res) && $res !== '') return $resolved[$url] = $res;
                throw new \RuntimeException('media_fail');
            } catch (\Throwable $e) {
                $warnings[] = 'Image could not be downloaded: ' . $url;
                return $resolved[$url] = null;
            }
        };

        $posts = [];
        $pages = [];
        $categories = [];
        $shortcodes = 0;
        foreach ($items as $it) {
            $postId = (int)$it['id'];
            $slug = $it['slug'];
            $title = self::text(self::rewriteLinks($it['title'], $linkMap));
            $rawHtml = (string)$it['content'];
            if ($rawHtml === '') $rawHtml = (string)$it['description'];
            $rawHtml = self::stripShortcodes($rawHtml, $shortcodes);
            $rawHtml = self::expandUagbMaps($rawHtml);
            $rawHtml = self::rewriteLinks($rawHtml, $linkMap);
            $rawHtml = self::rewriteImages($rawHtml, $resolve, $baseSite);
            $body = \clean_body($rawHtml, true, true, true, true, true);
            $excerpt = self::text(self::stripShortcodes((string)$it['excerpt'], $shortcodes));
            $descr = mb_substr($excerpt, 0, 200);
            $date = self::date((string)$it['post_date']);
            $modified = self::date((string)$it['post_modified']);
            $status = $it['status'] === 'publish' ? 'published' : 'draft';

            $catName = '';
            foreach (($it['cats'] ?? []) as $cat) {
                $catName = (string)($cat['name'] ?? '');
                $nicename = (string)($cat['nicename'] ?? '');
                if ($catName === '') continue;
                $catUsed = [];
                $catSlug = self::slug($nicename !== '' ? $nicename : $catName, 0, $catUsed);
                $categories[$catSlug] ??= ['slug' => $catSlug, 'name' => $catName];
                break;
            }

            if ($it['type'] === 'post') {
                $row = [
                    'id' => $postId,
                    'slug' => $slug,
                    'title' => mb_substr($title, 0, 200),
                    'descr' => mb_substr($descr, 0, 200),
                    'ozet' => $excerpt,
                    'body' => $body,
                    'category' => mb_substr($catName, 0, 64),
                    'status' => $status,
                ];
                if ($date !== '') $row['published_at'] = $date;
                if ($modified !== '') $row['updated_at'] = $modified;
                $posts[] = $row;
            } else {
                $row = [
                    'id' => $postId,
                    'slug' => $slug,
                    'title' => mb_substr($title, 0, 200),
                    'short' => mb_substr($descr, 0, 120),
                    'hero_title' => mb_substr($title, 0, 200),
                    'hero_subtitle' => mb_substr($excerpt, 0, 300),
                    'descr' => mb_substr($descr, 0, 200),
                    'body' => $body,
                    'status' => $status,
                    'template' => 'default',
                    'purpose' => 'normal',
                    'show_in_menu' => 0,
                    'no_index' => 0,
                ];
                if ($modified !== '') $row['updated_at'] = $modified;
                $pages[] = $row;
            }
        }

        if ($shortcodes > 0) $warnings[] = $shortcodes . ' WordPress shortcode stripped.';
        if ($skippedTypes !== []) {
            $parts = [];
            foreach ($skippedTypes as $k => $n) $parts[] = $k . ':' . $n;
            $warnings[] = 'Unsupported post types skipped: ' . implode(', ', $parts);
        }
        if ($mediaUrls !== [] && $mediaResolver === null) {
            $warnings[] = count($mediaUrls) . 'media link will be downloaded during import.';
        }
        if ($authors !== []) {
            $warnings[] = count($authors) . ' WordPress user will be created with the author role; WXR carries no password, a password reset is required.';
        }
        if ($pageCommentsSkipped > 0) {
            $warnings[] = $pageCommentsSkipped . ' page comment skipped (HayOS comments attach to posts only).';
        }
        if ($unresolvedMenuItems > 0) {
            $warnings[] = $unresolvedMenuItems . 'menu item skipped because its target was not found.';
        }
        if ($siteTitle !== '' && $siteTitle !== '') {
            // Baslik sadece rapor/not olarak tasinir; hedef site adini ezmez.
        }

        return [
            'format' => 'hayos-transfer',
            'version' => 1,
            'exported_at' => date('c'),
            'tables' => [
                'posts' => $posts,
                'pages' => $pages,
                'categories' => array_values($categories),
                'content_templates' => [],
                'menus' => $menus,
                'menu_items' => $menuItemRows,
                'media' => $mediaRows,
                'post_translations' => [],
                'settings' => [],
                'authors' => $authors,
                'comments' => $comments,
            ],
            'notes' => [
                'source' => 'wordpress-wxr',
                'source_site' => $siteTitle,
                'source_url' => $baseSite,
                'warnings' => array_values(array_unique($warnings)),
                'media_urls' => array_keys($mediaUrls),
                'attachments' => count($attachments),
                'authors' => count($authors),
                'comments' => count($comments),
                'menus' => count($menus),
                'menu_items' => count($menuItemRows),
            ],
        ];
    }

    /**
     * Guvenli medya indirici: public host, https/http, boyut/adet siniri.
     * Her basarili indirme MediaService::import ile storage/uploads'a alinir.
     *
     * @return callable(string,string):array{url:string,row:array<string,mixed>}
     */
    public static function mediaResolver(string $uploadsDir): callable
    {
        $service = new MediaService($uploadsDir);
        $count = 0;
        $bytes = 0;
        return static function (string $url, string $alt = '') use ($service, &$count, &$bytes): array {
            if ($count >= self::MAX_MEDIA_FILES) throw new \RuntimeException('media_limit');
            $parts = parse_url($url);
            if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
                throw new \RuntimeException('bad_url');
            }
            // Eski WordPress site'larinda medya URL'leri http olabilir; ayni
            // host'un https karsiligini dene (301 takip etmeden, SSRF siniri korunur).
            if (strtolower((string)$parts['scheme']) === 'http') {
                $url = 'https://' . substr($url, 7);
                $parts = parse_url($url);
            }
            $host = strtolower((string)($parts['host'] ?? ''));
            if ($host === '' || str_ends_with($host, '.local') || $host === 'localhost') throw new \RuntimeException('bad_host');
            $ips = gethostbynamel($host) ?: [];
            if ($ips === []) throw new \RuntimeException('dns');
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    throw new \RuntimeException('private_host');
                }
            }
            $path = (string)($parts['path'] ?? '');
            $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) throw new \RuntimeException('type');
            $tmp = tempnam(sys_get_temp_dir(), 'hayos-wxr-');
            if ($tmp === false) throw new \RuntimeException('tmp');
            $fp = fopen($tmp, 'wb');
            if ($fp === false) { @unlink($tmp); throw new \RuntimeException('tmp'); }
            $received = 0;
            $ch = curl_init($url);
            if ($ch === false) { fclose($fp); @unlink($tmp); throw new \RuntimeException('curl'); }
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_USERAGENT => 'HayOS-Migrator/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_MAXFILESIZE => self::MAX_ONE_MEDIA,
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($fp, &$received): int {
                    $received += strlen($chunk);
                    if ($received > self::MAX_ONE_MEDIA) return 0;
                    return fwrite($fp, $chunk) ?: 0;
                },
            ]);
            $ok = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            fclose($fp);
            if ($ok === false || $code !== 200 || $received <= 0) {
                @unlink($tmp);
                throw new \RuntimeException('download');
            }
            $bytes += $received;
            if ($bytes > self::MAX_MEDIA_BYTES) { @unlink($tmp); throw new \RuntimeException('media_total_limit'); }
            $baseUsed = [];
            $base = self::slug((string)pathinfo($path, PATHINFO_FILENAME), 0, $baseUsed);
            if ($base === '') $base = 'medya';
            try {
                $stored = $service->import($tmp, mb_substr($base, 0, 80));
            } finally {
                @unlink($tmp);
            }
            $count++;
            $filename = (string)$stored['filename'];
            $origName = basename($path);
            if (!mb_check_encoding($origName, 'UTF-8')) $origName = (string)@iconv('UTF-8', 'UTF-8//IGNORE', $origName);
            $origName = trim((string)preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $origName), '_');
            if ($origName === '') $origName = $filename;
            return [
                'url' => '/uploads/' . $filename,
                'row' => [
                    'filename' => $filename,
                    'orig_name' => mb_substr($origName, 0, 180),
                    'folder' => '',
                    'mime' => (string)$stored['mime'],
                    'size_kb' => (int)$stored['size_kb'],
                    'width' => (int)$stored['width'],
                    'height' => (int)$stored['height'],
                    'variants' => json_encode($stored['variants'] ?? [], JSON_UNESCAPED_SLASHES),
                    'alt' => mb_substr(self::text($alt), 0, 200),
                ],
            ];
        };
    }

    /** Dinamik UAGB harita bloklarini statik HayOS gommesine cevirir. */
    private static function expandUagbMaps(string $html): string
    {
        if (!str_contains($html, 'uagb/google-map')) return $html;
        return (string)preg_replace_callback('#<!--\s*wp:uagb/google-map\s+(\{.*?\})\s*/?-->#s', static function (array $m): string {
            $a = json_decode($m[1], true);
            if (!is_array($a)) return '';
            $id = preg_replace('/[^a-z0-9_-]/i', '', (string)($a['block_id'] ?? 'map'));
            $address = trim((string)($a['address'] ?? ''));
            if ($address === '') return '';
            $h = (int)($a['height'] ?? 475); if ($h < 120 || $h > 1200) $h = 475;
            $z = (int)($a['zoom'] ?? 17); if ($z < 1 || $z > 21) $z = 17;
            $src = 'https://maps.google.com/maps?q=' . rawurlencode($address) . '&z=' . $z . '&hl=en&t=m&output=embed&iwloc=near';
            return '<div class="wp-block-uagb-google-map uagb-google-map__wrap uagb-block-' . $id . '"><iframe class="uagb-google-map__iframe" title="Google Map" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" width="640" height="' . $h . '" loading="lazy" frameborder="0"></iframe></div>';
        }, $html);
    }

    /** @param array<string,string> $linkMap */
    private static function rewriteLinks(string $html, array $linkMap): string
    {
        if ($html === '' || $linkMap === []) return $html;
        foreach ($linkMap as $old => $new) {
            if ($old === '') continue;
            $pattern = '#' . preg_quote($old, '#') . '(?![A-Za-z0-9_-])#';
            $html = (string)preg_replace($pattern, $new, $html);
        }
        return $html;
    }

    /** @param callable(string,string):?string $resolve */
    private static function rewriteImages(string $html, callable $resolve, string $baseSite = ''): string
    {
        if ($html === '' || stripos($html, '<img') === false) return $html;
        return (string)preg_replace_callback('/<img\b[^>]*>/is', static function (array $m) use ($resolve, $baseSite): string {
            $tag = $m[0];
            if (!preg_match('/\bsrc\s*=\s*(["\'])([^"\']*)\1/is', $tag, $sm)) return $tag;
            $src = html_entity_decode(trim($sm[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($src === '' || str_starts_with($src, 'data:')) return $tag;
            if (str_starts_with($src, '/') && !str_starts_with($src, '//')) {
                $src = rtrim($baseSite, '/') . $src;
            } elseif (!preg_match('#^https?://#i', $src)) {
                $src = rtrim($baseSite, '/') . '/' . ltrim($src, '/');
            }
            if (!preg_match('#^https?://#i', $src)) return $tag;
            $alt = '';
            if (preg_match('/\balt\s*=\s*(["\'])([^"\']*)\1/is', $tag, $am)) $alt = html_entity_decode($am[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $new = $resolve($src, $alt);
            if (!is_string($new) || $new === '') return $tag;
            $tag = (string)preg_replace('/\bsrc\s*=\s*(["\'])([^"\']*)\1/is', 'src="' . htmlspecialchars($new, ENT_QUOTES, 'UTF-8') . '"', $tag, 1);
            $tag = (string)preg_replace('/\s+srcset\s*=\s*(["\']).*?\1/is', '', $tag);
            return $tag;
        }, $html);
    }

    private static function stripShortcodes(string $html, int &$count): string
    {
        if ($html === '' || !str_contains($html, '[')) return $html;
        $html = (string)preg_replace('#\[(?:caption|wp_caption)[^\]]*\](.*?)\[/(?:caption|wp_caption)\]#is', '$1', $html);
        $html = (string)preg_replace_callback('#\[/?[a-zA-Z][a-zA-Z0-9_-]*(?:\s[^\]]*?)?/?\]#', static function (array $m) use (&$count): string {
            $count++;
            return '';
        }, $html);
        return $html;
    }

    /** @param array<string,bool> $used */
    private static function slug(string $text, int $fallbackId, array &$used): string
    {
        $text = rawurldecode(trim($text));
        $map = ['ğ'=>'g','Ğ'=>'g','ü'=>'u','Ü'=>'u','ş'=>'s','Ş'=>'s','ı'=>'i','İ'=>'i','ö'=>'o','Ö'=>'o','ç'=>'c','Ç'=>'c'];
        $text = strtr($text, $map);
        $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $lower));
        $slug = trim((string)preg_replace('/-+/', '-', $slug), '-');
        $slug = mb_substr($slug, 0, 90);
        if ($slug === '') $slug = $fallbackId > 0 ? 'item-' . $fallbackId : 'item';
        $base = $slug;
        $i = 2;
        while (isset($used[$slug])) { $slug = $base . '-' . $i; $i++; }
        $used[$slug] = true;
        return $slug;
    }

    private static function commentBody(string $html): string
    {
        $s = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = preg_replace('/[ \t]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\n{3,}/', "\n\n", $s) ?? $s;
        return mb_substr(trim($s), 0, 4000);
    }

    private static function text(string $s): string
    {
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    private static function date(string $s): string
    {
        $s = trim($s);
        if ($s === '' || str_starts_with($s, '0000-00-00')) return '';
        $ts = strtotime($s);
        return $ts === false ? '' : date('Y-m-d H:i:s', $ts);
    }
}
