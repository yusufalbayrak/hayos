<?php
// Yorum moderasyonu: liste + onayla/spam/sil (editor+).
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');

use MiniCms\Security\RateLimit;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $status = (string)($_GET['status'] ?? 'bekliyor');
    if (!in_array($status, ['bekliyor', 'onayli', 'spam'], true)) $status = 'bekliyor';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 50)));
    $where = 'c.status = ?';
    $args = [$status];
    if (isset($_GET['post_id']) && (int)$_GET['post_id'] > 0) {
        $where .= ' AND c.post_id = ?';
        $args[] = (int)$_GET['post_id'];
    }
    $countSt = $pdo->prepare("SELECT COUNT(*) FROM comments c WHERE $where");
    $countSt->execute($args);
    $total = (int)$countSt->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $st = $pdo->prepare("SELECT c.id, c.post_id, c.parent_id, c.admin_reply, c.author_name, c.author_email, c.body, c.status, c.created_at, p.slug AS post_slug, p.title AS post_title, par.author_name AS parent_author FROM comments c JOIN posts p ON p.id = c.post_id LEFT JOIN comments par ON par.id = c.parent_id WHERE $where ORDER BY c.id DESC LIMIT $perPage OFFSET $offset");
    $st->execute($args);
    $comments = $st->fetchAll();
    $counts = [];
    foreach ($pdo->query('SELECT status, COUNT(*) n FROM comments GROUP BY status')->fetchAll() as $r) {
        $counts[(string)$r['status']] = (int)$r['n'];
    }
    out(['ok' => true, 'comments' => $comments, 'counts' => $counts, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => (int)ceil($total / max(1, $perPage))]]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
RateLimit::check($pdo, 'comments:mod', 60, 600);
$b = body();
$action = (string)($b['action'] ?? '');
$id = (int)($b['id'] ?? 0);
if ($id <= 0 || !in_array($action, ['approve', 'spam', 'delete', 'reply'], true)) fail('required', 422);
if ($action === 'reply') {
    $text = trim(strip_tags((string)($b['body'] ?? '')));
    if ($text === '' || mb_strlen($text) > 2000) fail('required', 422);
    $target = $pdo->prepare('SELECT post_id, parent_id FROM comments WHERE id = ? LIMIT 1');
    $target->execute([$id]);
    $row = $target->fetch();
    if (!$row) fail('not_found', 404);
    // Yanitin yaniti -> kok yanitin altina (2 seviye sabit, on-yuzle uyumlu).
    $rootId = (int)($row['parent_id'] ?? 0);
    $parentId = $rootId > 0 ? $rootId : $id;
    $pdo->prepare('INSERT INTO comments (post_id, parent_id, admin_reply, author_name, author_email, body, status) VALUES (?, ?, 1, ?, ?, ?, ?)')
        ->execute([(int)$row['post_id'], $parentId, (string)($b['author'] ?? 'Yönetici'), (string)($b['email'] ?? ''), $text, 'onayli']);
    audit('comment_reply', 'id=' . $id);
    out_with_publication(['ok' => true], site_rebuild());
}
if ($action === 'delete') {
    $pdo->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
    audit('comment_delete', 'id=' . $id);
    out_with_publication(['ok' => true], site_rebuild());
}
$pdo->prepare('UPDATE comments SET status = ? WHERE id = ?')->execute([$action === 'approve' ? 'onayli' : 'spam', $id]);
audit('comment_' . $action, 'id=' . $id);
// Yayin statik oldugundan moderasyon aninda yeniden derlenir (yorum sitede aninda gorunur).
out_with_publication(['ok' => true], site_rebuild());
