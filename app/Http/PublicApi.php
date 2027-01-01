<?php
declare(strict_types=1);

namespace MiniCms\Http;

use MiniCms\Security\RateLimit;
use MiniCms\Support\Validator;

final class PublicApi
{
    public static function contact(): never
    {
        self::headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::json(['ok' => false, 'error' => 'method'], 405);
        $isJson = str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json');
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 65536) self::json(['ok' => false, 'error' => 'too_large'], 413);
        if ($isJson) {
            $raw = file_get_contents('php://input') ?: '';
            $input = json_decode($raw, true);
            if (!is_array($input)) self::json(['ok' => false, 'error' => 'json'], 400);
        } else {
            $input = $_POST;
        }

        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            if (!RateLimit::hit($pdo, 'contact', 5, 3600, RateLimit::trustedProxies())) self::respond($isJson, false, 'rate_limit', 429);
            if (trim((string)($input['website'] ?? '')) !== '') self::respond($isJson, false, 'spam', 422);
            // Iletisim formu kapaliysa (ayar) gonderim kabul edilmez.
            // FAIL-CLOSED: ayar okunamazsa sessizce ACIK kalmamali. Once bos
            // catch DB hatasi yutuyordu: kapatilmis form bir hata sonrasi
            // "acik" davraniyor, kullanici 200 aliyor ve gonderim kayboluydu.
            try {
                $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_contact_form' LIMIT 1")->fetchColumn();
                if ($cf === '0') self::respond($isJson, false, 'disabled', 403);
            } catch (\Throwable $e) {
                error_log('contact feature gate: ' . $e->getMessage());
                self::respond($isJson, false, 'unavailable', 503);
            }
            $name = trim((string)($input['name'] ?? ''));
            $phone = trim((string)($input['phone'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $need = trim((string)($input['need'] ?? ''));
            $message = trim((string)($input['message'] ?? ''));
            if (!Validator::text($name, 120, 2)
                || ($phone !== '' && !Validator::text($phone, 32, 7))
                || !Validator::email($email) || !Validator::text($need, 80, 2)
                || !Validator::text($message, 5000, 10)) {
                self::respond($isJson, false, 'required', 422);
            }
            $subject = mb_substr($need . ' - ' . $name, 0, 200);
            // Randevu formundan gelen ek alanlar (opsiyonel): sirket, secilen tarih/saat.
            $company = mb_substr(trim((string)($input['company'] ?? '')), 0, 120);
            $datePref = mb_substr(trim((string)($input['date'] ?? '')), 0, 20);
            $slotPref = mb_substr(trim((string)($input['slot'] ?? '')), 0, 20);
            $text = "Telefon: {$phone}\nİhtiyaç: {$need}\n";
            if ($company !== '') $text .= "Şirket: {$company}\n";
            if ($datePref !== '' || $slotPref !== '') $text .= 'İstenen görüşme: ' . trim($datePref . ' ' . $slotPref) . "\n";
            $text .= "\n{$message}";
            $pdo->prepare("INSERT INTO mails (sender_name,sender_email,subject,body,folder,status,unread) VALUES (?,?,?,?,'Gelen Kutusu','yeni',1)")
                ->execute([$name, $email, $subject, $text]);
            \MiniCms\Support\Events::emit($pdo, 'contact.received', ['name' => $name, 'email' => $email, 'need' => $need]);
        } catch (\MiniCms\Support\DbConnectionException $e) {
            if ($isJson) header('Retry-After: 1');
            self::respond($isJson, false, 'db', 503);
        } catch (\Throwable $e) {
            error_log('public contact: ' . $e->getMessage());
            self::respond($isJson, false, 'store', 500);
        }
        self::respond($isJson, true, '', 201);
    }

    /**
     * Randevu talebi: POST /api/appointment
     * {name, phone, branch?, preferred_date? (YYYY-MM-DD), preferred_time?, note?, email?, website?}
     * Takvim değildir; talep 'Gelen Kutusu' klasörüne mail olarak düşer.
     * Ayar: feature_appointment_form = '0' ise gönderim kabul edilmez.
     */
    public static function appointment(): never
    {
        self::headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::json(['ok' => false, 'error' => 'method'], 405);
        $isJson = str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json');
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 65536) self::json(['ok' => false, 'error' => 'too_large'], 413);
        if ($isJson) {
            $raw = file_get_contents('php://input') ?: '';
            $input = json_decode($raw, true);
            if (!is_array($input)) self::json(['ok' => false, 'error' => 'json'], 400);
        } else {
            $input = $_POST;
        }

        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            if (!RateLimit::hit($pdo, 'appointment', 5, 3600, RateLimit::trustedProxies())) self::respond($isJson, false, 'rate_limit', 429, 'appointment');
            if (trim((string)($input['website'] ?? '')) !== '') self::respond($isJson, false, 'spam', 422, 'appointment');
            try {
                $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_appointment_form' LIMIT 1")->fetchColumn();
                if ($cf === '0') self::respond($isJson, false, 'disabled', 403, 'appointment');
            } catch (\Throwable $e) {
                error_log('appointment feature gate: ' . $e->getMessage());
                self::respond($isJson, false, 'unavailable', 503, 'appointment');
            }
            $name = trim((string)($input['name'] ?? ''));
            $phone = trim((string)($input['phone'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $branch = trim((string)($input['branch'] ?? ''));
            $date = trim((string)($input['preferred_date'] ?? ''));
            $time = trim((string)($input['preferred_time'] ?? ''));
            $note = trim((string)($input['note'] ?? ''));
            $dateOk = $date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
            if ($dateOk && $date !== '') {
                [$y, $m, $d] = array_map('intval', explode('-', $date));
                $dateOk = checkdate($m, $d, $y);
            }
            if (!Validator::text($name, 120, 2)
                || !Validator::text($phone, 32, 7)
                || ($email !== '' && !Validator::email($email))
                || !Validator::text($branch, 80, 0)
                || !$dateOk
                || !Validator::text($time, 20, 0)
                || !Validator::text($note, 2000, 0)) {
                self::respond($isJson, false, 'required', 422, 'appointment');
            }
            $subject = mb_substr('Randevu Talebi - ' . $name, 0, 200);
            $text = 'Telefon: ' . $phone;
            if ($branch !== '') $text .= "\nŞube: " . $branch;
            if ($date !== '') $text .= "\nTarih tercihi: " . $date;
            if ($time !== '') $text .= "\nSaat tercihi: " . $time;
            if ($note !== '') $text .= "\n\n" . $note;
            $pdo->prepare("INSERT INTO mails (sender_name,sender_email,subject,body,folder,status,unread) VALUES (?,?,?,?,'Gelen Kutusu','yeni',1)")
                ->execute([$name, $email, $subject, $text]);
            \MiniCms\Support\Events::emit($pdo, 'appointment.received', ['name' => $name, 'phone' => $phone, 'branch' => $branch, 'date' => $date]);
        } catch (\MiniCms\Support\DbConnectionException $e) {
            if ($isJson) header('Retry-After: 1');
            self::respond($isJson, false, 'db', 503, 'appointment');
        } catch (\Throwable $e) {
            error_log('public appointment: ' . $e->getMessage());
            self::respond($isJson, false, 'store', 500, 'appointment');
        }
        self::respond($isJson, true, '', 201, 'appointment');
    }

    private static function headers(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
    }

    private static function respond(bool $json, bool $ok, string $error, int $status, string $param = 'contact'): never
    {
        if ($json) self::json($ok ? ['ok' => true] : ['ok' => false, 'error' => $error], $status);
        // Native form gonderimi: ayni-origin sayfaya 303 (acik yonlendirme yok).
        // SEO dostu URL'ler uzantisizdir (/tesekkurler); eski .html hedefler
        // de kabul edilir (geriye donuk uyumluluk).
        $key = $ok ? 'redirect_ok' : 'redirect_fail';
        $target = trim((string)($_POST[$key] ?? ''));
        if (!preg_match('#^/[a-z0-9-]+(\.html)?(\?[a-z0-9=&_-]*)?$#', $target)) $target = '/?' . $param . '=' . ($ok ? 'sent' : 'error');
        header('Location: ' . $target, true, 303);
        exit;
    }

    /** @param array<string,mixed> $payload */
    private static function json(array $payload, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Ziyaretci yorumu: POST /api/comments {post, name, email, body, website?}.
     * Her zaman beklemede acar; yayin moderasyonladir. GET /api/comments?post=slug
     * yalniz onaylilari doner (sablonlar icin).
     */
    public static function comments(): never
    {
        self::headers();
        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
                $slug = trim((string)($_GET['post'] ?? ''));
                if ($slug === '') self::json(['ok' => false, 'error' => 'required'], 422);
                $p = $pdo->prepare("SELECT id FROM posts WHERE slug = ? AND status = 'published' LIMIT 1");
                $p->execute([$slug]);
                $post = $p->fetch();
                if (!$post) self::json(['ok' => false, 'error' => 'notfound'], 404);
                $st = $pdo->prepare("SELECT id, parent_id, admin_reply, author_name, body, created_at FROM comments WHERE post_id = ? AND status = 'onayli' ORDER BY id ASC LIMIT 100");
                $st->execute([(int)$post['id']]);
                $rows = $st->fetchAll();
                // Depolanmış içerik metin olarak temizlendi; yine de çıktıda
                // escape (sablonlarin ham {{{ }}} ile render etmesine karsi).
                foreach ($rows as &$row) {
                    $row['author_name'] = htmlspecialchars((string)$row['author_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $row['body'] = htmlspecialchars((string)$row['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
                self::json(['ok' => true, 'comments' => $rows], 200);
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::json(['ok' => false, 'error' => 'method'], 405);
            if (!RateLimit::hit($pdo, 'comments', 5, 3600, RateLimit::trustedProxies())) {
                self::json(['ok' => false, 'error' => 'rate_limit'], 429);
            }
            $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($length > 65536) self::json(['ok' => false, 'error' => 'too_large'], 413);
            $raw = file_get_contents('php://input') ?: '';
            $input = json_decode($raw, true);
            if (!is_array($input)) $input = $_POST;
            // Yorumlar kapatildiysa (ayar feature_comments=0) kabul edilmez.
            // FAIL-CLOSED: bos catch kapatilmis yorumu DB hatasinda acik birakiyordu.
            try {
                $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_comments' LIMIT 1")->fetchColumn();
                if ($cf === '0') self::json(['ok' => false, 'error' => 'disabled'], 403);
            } catch (\Throwable $e) {
                error_log('comments feature gate: ' . $e->getMessage());
                self::json(['ok' => false, 'error' => 'unavailable'], 503);
            }
            if (trim((string)($input['website'] ?? '')) !== '') self::json(['ok' => false, 'error' => 'spam'], 422);
            $slug = trim((string)($input['post'] ?? ''));
            $name = trim((string)($input['name'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $body = trim((string)($input['body'] ?? ''));
            if ($slug === '' || !Validator::text($name, 80, 2) || !Validator::email($email) || !Validator::text($body, 2000, 2)) {
                self::json(['ok' => false, 'error' => 'required'], 422);
            }
            // Baglanti yigmaciligi: govdede 3+ URL varsa dogrudan spam.
            if (preg_match_all('#https?://#i', $body) > 2) {
                self::json(['ok' => false, 'error' => 'spam'], 422);
            }
            $p = $pdo->prepare("SELECT id FROM posts WHERE slug = ? AND status = 'published' LIMIT 1");
            $p->execute([$slug]);
            $post = $p->fetch();
            if (!$post) self::json(['ok' => false, 'error' => 'notfound'], 404);
            $parentId = (int)($input['parent'] ?? 0);
            if ($parentId > 0) {
                $pp = $pdo->prepare("SELECT parent_id FROM comments WHERE id = ? AND post_id = ? AND status = 'onayli' LIMIT 1");
                $pp->execute([$parentId, (int)$post['id']]);
                $parent = $pp->fetch();
                if (!$parent) self::json(['ok' => false, 'error' => 'bad_parent'], 422);
                // Yanitin yaniti -> kok yanitin altina (2 seviye sabit).
                $rootId = (int)($parent['parent_id'] ?? 0);
                if ($rootId > 0) $parentId = $rootId;
            }
            $pdo->prepare('INSERT INTO comments (post_id, parent_id, author_name, author_email, body) VALUES (?, ?, ?, ?, ?)')
                ->execute([(int)$post['id'], $parentId > 0 ? $parentId : null, mb_substr(strip_tags($name), 0, 80), mb_substr($email, 0, 160), strip_tags($body)]);
            \MiniCms\Support\Events::emit($pdo, 'comment.received', ['post' => $slug, 'name' => $name]);
            self::json(['ok' => true], 201);
        } catch (\MiniCms\Support\DbConnectionException $e) {
            header('Retry-After: 1');
            self::json(['ok' => false, 'error' => 'db', 'retryable' => true], 503);
        } catch (\PDOException $e) {
            error_log('public comments db: ' . $e->getMessage());
            self::json(['ok' => false, 'error' => 'store'], 500);
        }
    }

    /** Bülten kaydı: POST /api/subscribe {name?, email, website?}. */
    public static function subscribe(): never
    {
        self::headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::json(['ok' => false, 'error' => 'method'], 405);
        $isJson = str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json');
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 16384) self::json(['ok' => false, 'error' => 'too_large'], 413);
        if ($isJson) {
            $raw = file_get_contents('php://input') ?: '';
            $input = json_decode($raw, true);
            if (!is_array($input)) self::json(['ok' => false, 'error' => 'json'], 400);
        } else {
            $input = $_POST;
        }
        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            if (!RateLimit::hit($pdo, 'newsletter', 10, 3600, RateLimit::trustedProxies())) {
                self::respond($isJson, false, 'rate_limit', 429);
            }
            if (trim((string)($input['website'] ?? '')) !== '') self::respond($isJson, false, 'spam', 422);
            // Bulten kapaliysa (ayar) kayit kabul edilmez.
            // FAIL-CLOSED: bos catch kapatilmis bulteni DB hatasinda acik birakiyordu.
            try {
                $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_newsletter' LIMIT 1")->fetchColumn();
                if ($cf === '0') self::respond($isJson, false, 'disabled', 403);
            } catch (\Throwable $e) {
                error_log('newsletter feature gate: ' . $e->getMessage());
                self::respond($isJson, false, 'unavailable', 503);
            }
            $name = trim((string)($input['name'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            if (!Validator::email($email)) self::respond($isJson, false, 'email', 422);
            // İlgi alanı consent_source'a gömülür (64 karakter sınırı).
            $source = 'site';
            $interest = trim((string)($input['interest'] ?? ''));
            if ($interest !== '' && preg_match('/^[a-z0-9_-]{1,40}$/', $interest)) {
                $source = 'site/' . $interest;
            }
            $svc = new \MiniCms\Services\NewsletterService($pdo);
            try {
                $svc->subscribe($email, $source, $name);
            } catch (\RuntimeException $e) {
                self::respond($isJson, false, 'store', 500);
            }
            \MiniCms\Support\Events::emit($pdo, 'newsletter.subscribed', ['email' => $email, 'interest' => $interest]);
        } catch (\MiniCms\Support\DbConnectionException $e) {
            header('Retry-After: 1');
            self::json(['ok' => false, 'error' => 'db', 'retryable' => true], 503);
        } catch (\PDOException $e) {
            error_log('public subscribe: ' . $e->getMessage());
            self::respond($isJson, false, 'store', 500);
        }
        self::respond($isJson, true, '', 201);
    }

    /**
     * Herkese acik salt-okunur v1: GET /api/v1/posts, /api/v1/pages.
     * Kimlik: Authorization: Bearer hayos_... (api_keys). Yalniz yayindakiler.
     * @param 'posts'|'pages' $resource
     */
    public static function v1(string $resource): never
    {
        self::headers();
        header('Access-Control-Allow-Origin: *');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') self::json(['ok' => false, 'error' => 'method'], 405);
        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            $key = \MiniCms\Security\ApiKey::fromHeader();
            if (!\MiniCms\Security\ApiKey::validFormat($key)) self::json(['ok' => false, 'error' => 'auth'], 401);
            $st = $pdo->prepare('SELECT k.id, k.admin_id, a.status FROM api_keys k JOIN admins a ON a.id = k.admin_id WHERE k.key_hash = ? LIMIT 1');
            $st->execute([hash('sha256', $key)]);
            $row = $st->fetch();
            if (!$row || ($row['status'] ?? '') !== 'active') self::json(['ok' => false, 'error' => 'auth'], 401);
            if (!RateLimit::hit($pdo, 'v1:' . substr(hash('sha256', $key), 0, 16), 60, 60, RateLimit::trustedProxies())) {
                self::json(['ok' => false, 'error' => 'rate_limit'], 429);
            }
            $page = max(1, (int)($_GET['page'] ?? 1));
            $per = min(50, max(1, (int)($_GET['per_page'] ?? 20)));
            $off = ($page - 1) * $per;
            if ($resource === 'posts') {
                $stmt = $pdo->prepare("SELECT slug, title, short, descr, category, cover_image, cover_alt, published_at FROM posts WHERE status = 'published' ORDER BY published_at DESC LIMIT $per OFFSET $off");
                $stmt->execute();
            } else {
                $stmt = $pdo->prepare("SELECT slug, title, descr, cover_image, cover_alt, updated_at FROM pages WHERE status = 'published' ORDER BY updated_at DESC LIMIT $per OFFSET $off");
                $stmt->execute();
            }
            try {
                $pdo->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([(int)$row['id']]);
            } catch (\Throwable $e) {
            }
            self::json(['ok' => true, 'data' => $stmt->fetchAll(), 'page' => $page, 'per_page' => $per], 200);
        } catch (\MiniCms\Support\DbConnectionException $e) {
            header('Retry-After: 1');
            self::json(['ok' => false, 'error' => 'db', 'retryable' => true], 503);
        } catch (\PDOException $e) {
            error_log('public v1 db: ' . $e->getMessage());
            self::json(['ok' => false, 'error' => 'store'], 500);
        }
    }

    /**
     * Ozel formlar: GET /api/forms?slug= (alan tanimlari),
     * POST /api/forms {slug, values, website?} (honeypot + hiz siniri).
     */
    public static function forms(): never
    {
        self::headers();
        require_once dirname(__DIR__, 2) . '/admin/lib/config-loader.php';
        $config = panel_config();
        if (!$config) self::json(['ok' => false, 'error' => 'unavailable'], 503);
        try {
            $pdo = \MiniCms\Support\DbConnection::connect($config, 'public-api');
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
                $slug = trim((string)($_GET['slug'] ?? ''));
                if ($slug === '') self::json(['ok' => false, 'error' => 'required'], 422);
                // Formlar kapatildiysa (ayar feature_contact_form=0) alan tanimlari da servis edilmez.
                try {
                    $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_contact_form' LIMIT 1")->fetchColumn();
                    if ($cf === '0') self::json(['ok' => false, 'error' => 'disabled'], 403);
                } catch (\Throwable $e) {
                }
                $f = $pdo->prepare('SELECT id, name, slug, fields FROM forms WHERE slug = ? LIMIT 1');
                $f->execute([$slug]);
                $form = $f->fetch();
                if (!$form) self::json(['ok' => false, 'error' => 'notfound'], 404);
                $fields = json_decode((string)$form['fields'], true);
                if (!is_array($fields)) $fields = [];
                self::json(['ok' => true, 'form' => ['name' => $form['name'], 'slug' => $form['slug'], 'fields' => $fields]], 200);
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::json(['ok' => false, 'error' => 'method'], 405);
            // Native gonderimde slug form action'indaki ?slug= query'inden gelir.
            $isJson = str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json');
            if (!RateLimit::hit($pdo, 'forms', 5, 3600, RateLimit::trustedProxies())) {
                self::respond($isJson, false, 'rate_limit', 429, 'form');
            }
            $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($length > 65536) self::respond($isJson, false, 'too_large', 413, 'form');
            $raw = file_get_contents('php://input') ?: '';
            $input = json_decode($raw, true);
            if (!is_array($input)) $input = $_POST;
            if (trim((string)($input['website'] ?? '')) !== '') self::respond($isJson, false, 'spam', 422, 'form');
            // Formlar kapatildiysa (ayar feature_contact_form=0) gonderim kabul edilmez.
            try {
                $cf = $pdo->query("SELECT v FROM settings WHERE k = 'feature_contact_form' LIMIT 1")->fetchColumn();
                if ($cf === '0') self::respond($isJson, false, 'disabled', 403, 'form');
            } catch (\Throwable $e) {
            }
            $slug = trim((string)($input['slug'] ?? ''));
            if ($slug === '') $slug = trim((string)($_GET['slug'] ?? ''));
            $values = $input['values'] ?? null;
            if ($slug === '' || !is_array($values)) self::respond($isJson, false, 'required', 422, 'form');
            $f = $pdo->prepare('SELECT id, fields FROM forms WHERE slug = ? LIMIT 1');
            $f->execute([$slug]);
            $form = $f->fetch();
            if (!$form) self::respond($isJson, false, 'notfound', 404, 'form');
            $fields = json_decode((string)$form['fields'], true);
            if (!is_array($fields)) self::respond($isJson, false, 'store', 500, 'form');
            $check = \MiniCms\Services\FormService::validateSubmission($fields, $values);
            if ($check['errors'] !== []) self::respond($isJson, false, 'invalid', 422, 'form');
            $pdo->prepare('INSERT INTO form_submissions (form_id, data) VALUES (?, ?)')
                ->execute([(int)$form['id'], json_encode($check['clean'], JSON_UNESCAPED_UNICODE)]);
            \MiniCms\Support\Events::emit($pdo, 'form.submitted', ['form' => $slug, 'fields' => array_keys($check['clean'])]);
            self::respond($isJson, true, '', 201, 'form');
        } catch (\MiniCms\Support\DbConnectionException $e) {
            header('Retry-After: 1');
            self::json(['ok' => false, 'error' => 'db', 'retryable' => true], 503);
        } catch (\PDOException $e) {
            error_log('public forms db: ' . $e->getMessage());
            self::json(['ok' => false, 'error' => 'store'], 500);
        }
    }
}
