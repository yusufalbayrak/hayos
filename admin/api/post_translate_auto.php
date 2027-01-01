<?php
// Otomatik ceviri: post_translate_auto.php (MyMemory ucretsiz katman).
// POST {post_id, lang} -> Turkce alanlari hedef dile cevirir, post_translations'a
// kaydeder, siteyi yeniden uretir. Kalici sonuc: duzenlenebilir taslak ceviri.
// Sinir: MyMemory istek basina ~500 bayt, gunluk kota; parca parca gonderilir.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireRole('editor');
// Otomatik ceviri (dis API + kota) kapaliysa (ayar) calismaz.
if (function_exists('feature_enabled') && !feature_enabled($pdo, 'feature_translate', true)) fail('disabled', 403, ['message' => 'Translation feature is off.']);
$langs = ['en', 'ar', 'es', 'fr', 'it', 'de', 'pt', 'ru'];
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$SITE_TRANSLATE_RUN = false;
// Tek tus istegini isaretle; mm_* tanimlarindan SONRA calisir (asagida).
if (($b['action'] ?? '') === 'site') {
    $tmpLang = strtolower(trim((string)($b['lang'] ?? '')));
    if (!in_array($tmpLang, $langs, true)) fail('required', 422);
    $SITE_TRANSLATE_RUN = true;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 405);
$b = body();
$pid = (int)($b['post_id'] ?? 0);
$lang = strtolower(trim((string)($b['lang'] ?? '')));
// Tekil akis dogrulamasi site isinde calismaz (isaret yukarida).
if (empty($SITE_TRANSLATE_RUN)) {
if ($pid <= 0 || !in_array($lang, $langs, true)) fail('required', 422);
$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ? LIMIT 1');
$stmt->execute([$pid]);
$src = $stmt->fetch();
if (!$src) fail('notfound', 404);
}

if (!function_exists('mm_translate')) {
function mm_translate(string $text, string $lang): string {
    $text = trim($text);
    if ($text === '') return '';
    // HTML govdeyi bloklara bol: etiketler korunur, sadece metin cevrilir.
    if (strpos($text, '<') !== false) {
        $parts = preg_split('/(<[^>]+>)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($parts as $part) {
            if ($part === '') continue;
            if ($part[0] === '<') { $out .= $part; continue; }
            $out .= mm_translate_plain($part, $lang);
        }
        return $out;
    }
    return mm_translate_plain($text, $lang);
}
}
if (!function_exists('mm_get')) {
function mm_get(string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERAGENT => 'panel-auto-translate',
        CURLOPT_HTTPGET => true,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false || $raw === '' || $code !== 200) {
        throw new RuntimeException('ceviri servisine ulasilamadi' . ($err !== '' ? ': ' . mb_substr($err, 0, 60) : ' (kod ' . $code . ')'));
    }
    return $raw;
}
}
if (!function_exists('mm_translate_plain')) {
function mm_translate_plain(string $text, string $lang): string {
    $text = trim($text);
    if ($text === '') return '';
    // MyMemory ~500 bayt siniri: cumlelere bol, tek HTTP istemcisiyle sirali gonder.
    $chunks = [];
    $cur = '';
    foreach (preg_split('/(?<=[.!?])\s+/u', $text) as $sent) {
        if (strlen($cur) + strlen($sent) + 1 > 450) {
            if ($cur !== '') $chunks[] = $cur;
            $cur = $sent;
        } else {
            $cur = $cur === '' ? $sent : $cur . ' ' . $sent;
        }
    }
    if ($cur !== '') $chunks[] = $cur;
    if (!$chunks) $chunks = [$text];
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_USERAGENT => 'panel-auto-translate',
    ]);
    $done = [];
    try {
        foreach ($chunks as $ci => $chTxt) {
            // Oran siniri (429) dusmani: parcalar arasi kisa bekleme + 429'da
            // geri cekilip tekrar dene (en fazla 3). Basarisiz kalirsa atlanir.
            if ($ci > 0) usleep(400000);
            $attempt = 0;
            while (true) {
                $attempt++;
                $q = ['q' => $chTxt, 'langpair' => 'tr|' . $lang];
                // MyMemory e-posta kimligiyle kota yukselir (sitenin kendi iletisim adresi).
                if (!empty($GLOBALS['MM_DE']) && filter_var($GLOBALS['MM_DE'], FILTER_VALIDATE_EMAIL)) $q['de'] = $GLOBALS['MM_DE'];
                $url = 'https://api.mymemory.translated.net/get?' . http_build_query($q);
                curl_setopt($ch, CURLOPT_URL, $url);
                $raw = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code === 429 && $attempt < 3) { sleep(5); continue; }
                break;
            }
            if ($raw === false || $raw === '' || $code !== 200) {
                throw new RuntimeException('ceviri servisine ulasilamadi (kod ' . $code . ')');
            }
            $j = json_decode($raw, true);
            $t = trim((string)($j['responseData']['translatedText'] ?? ''));
            if ($t === '' || strcasecmp($t, 'invalid email') === 0 || stripos($t, 'query length limit exceeded') !== false) {
                throw new RuntimeException('translation failed: ' . mb_substr($t === '' ? 'bos yanit' : $t, 0, 80));
            }
            if (!empty($j['quotaFinished'])) throw new RuntimeException('gunluk ceviri kotasi doldu, yarin tekrar dene.');
            $done[] = $t;
        }
    } finally {
        curl_close($ch);
    }
    return implode(' ', $done);
}
}

// Tek tusla site cevirisi (mm_* tanimlarindan sonra calisir): yayindaki tum
// yazi + sayfalari hedef dile cevirir, taslak ya da yayinli kaydeder
// (publish=1), kota bitince durup rapor doner. Idempotent: kaynaktan yeni
// olmayan ceviri atlanir, tekrar tiklama kalani bitirir.
if (!empty($SITE_TRANSLATE_RUN)) {
    $lang = $tmpLang;
    $publish = !empty($b['publish']);
    @set_time_limit(0);
    // Site iletisim adresi MyMemory kota kimligi olur (ucretsiz katman yukseltir).
    try {
        $em = $pdo->query("SELECT v FROM settings WHERE k = 'email' LIMIT 1")->fetchColumn();
        if (is_string($em) && filter_var(trim($em), FILTER_VALIDATE_EMAIL)) $GLOBALS['MM_DE'] = trim($em);
    } catch (Throwable $e) {
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_translations (
        page_id INT UNSIGNED NOT NULL, lang VARCHAR(8) NOT NULL,
        title VARCHAR(200) NOT NULL DEFAULT '', short VARCHAR(120) NOT NULL DEFAULT '',
        descr VARCHAR(200) NOT NULL DEFAULT '', ozet MEDIUMTEXT NULL,
        body MEDIUMTEXT NULL, faq MEDIUMTEXT NULL, cover_alt VARCHAR(200) NOT NULL DEFAULT '',
        meta_title VARCHAR(200) NULL DEFAULT NULL, meta_description VARCHAR(200) NULL DEFAULT NULL,
        status ENUM('draft','published') NOT NULL DEFAULT 'draft', updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (page_id, lang)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $report = ['translated' => 0, 'skipped' => 0, 'failed' => [], 'quota_hit' => false];
    $trFaq = static function ($faq) use ($lang): string {
        if (is_string($faq)) $faq = json_decode($faq, true) ?: [];
        $out = [];
        foreach ((is_array($faq) ? $faq : []) as $qa) {
            if (!is_array($qa)) continue;
            $q = trim((string)($qa[0] ?? ''));
            $a = trim((string)($qa[1] ?? ''));
            if ($q === '' || $a === '') continue;
            $out[] = [mm_translate_plain($q, $lang), mm_translate_plain($a, $lang)];
        }
        return json_encode($out, JSON_UNESCAPED_UNICODE);
    };
    try {
        // Yazilar.
        $posts = $pdo->query("SELECT id, slug, title, descr, ozet, body, faq, cover_alt, updated_at FROM posts WHERE status = 'published' ORDER BY id")->fetchAll();
        $trCheck = $pdo->prepare('SELECT updated_at FROM post_translations WHERE post_id = ? AND lang = ? LIMIT 1');
        $trUp = $pdo->prepare('INSERT INTO post_translations (post_id, lang, title, descr, ozet, body, faq, cover_alt, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), descr = VALUES(descr), ozet = VALUES(ozet), body = VALUES(body), faq = VALUES(faq), cover_alt = VALUES(cover_alt), status = VALUES(status)');
        foreach ($posts as $src) {
            $trCheck->execute([(int)$src['id'], $lang]);
            $rowTs = $trCheck->fetchColumn();
            if ($rowTs && strtotime((string)$rowTs) >= strtotime((string)$src['updated_at'])) { $report['skipped']++; continue; }
            try {
                $body = clean_body(mm_translate((string)$src['body'], $lang));
                $trUp->execute([(int)$src['id'], $lang, mm_translate_plain((string)$src['title'], $lang), mm_translate_plain((string)$src['descr'], $lang), mm_translate_plain((string)$src['ozet'], $lang), $body, $trFaq($src['faq'] ?? []), mm_translate_plain((string)$src['cover_alt'], $lang), $publish ? 'published' : 'draft']);
                $report['translated']++;
            } catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'kota')) { $report['quota_hit'] = true; break; }
                $report['failed'][] = 'yazi:' . $src['slug'] . '=' . mb_substr($e->getMessage(), 0, 60);
            }
        }
        // Sayfalar (kota dolduysa atlanir, rapor korunur).
        if (!$report['quota_hit']) {
        try {
            $pages = $pdo->query("SELECT id, slug, template, title, short, descr, ozet, body, faq, cover_alt, meta_title, meta_description, updated_at FROM pages WHERE status = 'published' ORDER BY id")->fetchAll();
        } catch (Throwable $e) {
            $pages = [];
        }
        $pgCheck = $pdo->prepare('SELECT updated_at FROM page_translations WHERE page_id = ? AND lang = ? LIMIT 1');
        $pgUp = $pdo->prepare('INSERT INTO page_translations (page_id, lang, title, short, descr, ozet, body, faq, cover_alt, meta_title, meta_description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), short = VALUES(short), descr = VALUES(descr), ozet = VALUES(ozet), body = VALUES(body), faq = VALUES(faq), cover_alt = VALUES(cover_alt), meta_title = VALUES(meta_title), meta_description = VALUES(meta_description), status = VALUES(status)');
        foreach ($pages as $src) {
            $pgCheck->execute([(int)$src['id'], $lang]);
            $rowTs = $pgCheck->fetchColumn();
            if ($rowTs && strtotime((string)$rowTs) >= strtotime((string)$src['updated_at'])) { $report['skipped']++; continue; }
            try {
                $template = (string)($src['template'] ?? '');
                $rawBody = (string)$src['body'];
                $body = $template === 'document' ? $rawBody : clean_body(mm_translate($rawBody, $lang));
                $pgUp->execute([(int)$src['id'], $lang, mm_translate_plain((string)$src['title'], $lang), mm_translate_plain((string)($src['short'] ?? ''), $lang), mm_translate_plain((string)$src['descr'], $lang), mm_translate_plain((string)$src['ozet'], $lang), $body, $trFaq($src['faq'] ?? []), mm_translate_plain((string)$src['cover_alt'], $lang), mm_translate_plain((string)($src['meta_title'] ?? ''), $lang) ?: null, mm_translate_plain((string)($src['meta_description'] ?? ''), $lang) ?: null, $publish ? 'published' : 'draft']);
                $report['translated']++;
            } catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'kota')) { $report['quota_hit'] = true; break; }
                $report['failed'][] = 'sayfa:' . $src['slug'] . '=' . mb_substr($e->getMessage(), 0, 60);
            }
        }
        } // if quota
    } catch (Throwable $e) {
        error_log('site-translate: ' . $e->getMessage());
        fail('translate', 502, ['detail' => 'Site translation was interrupted, try again.']);
    }
    $publication = site_rebuild();
    out_with_publication(['ok' => true, 'lang' => $lang, 'report' => $report], $publication);
}

try {
    $faq = is_array($src['faq']) ? $src['faq'] : (json_decode((string)($src['faq'] ?? '[]'), true) ?: []);
    $faqTr = [];
    foreach ($faq as $qa) {
        if (!is_array($qa)) continue;
        $q = trim((string)($qa[0] ?? ''));
        $a = trim((string)($qa[1] ?? ''));
        if ($q === '' || $a === '') continue;
        $faqTr[] = [mm_translate_plain($q, $lang), mm_translate_plain($a, $lang)];
    }
    $fields = [
        'title' => mm_translate_plain((string)$src['title'], $lang),
        'descr' => mm_translate_plain((string)$src['descr'], $lang),
        'ozet' => mm_translate_plain((string)$src['ozet'], $lang),
        'body' => mm_translate((string)$src['body'], $lang),
        'cover_alt' => mm_translate_plain((string)$src['cover_alt'], $lang),
    ];
    // Harici HTML her zaman temizlenir (XSS riski tasinmaz).
    $fields['body'] = clean_body($fields['body']);
} catch (Throwable $e) {
    error_log('auto-translate: ' . $e->getMessage());
    fail('translate', 502, ['detail' => 'Ceviri servisi yanit vermedi, sonra tekrar dene.']);
}
$fields['faq'] = json_encode($faqTr, JSON_UNESCAPED_UNICODE);
// Otomatik ceviri taslak kalir: gozden gecirilip panelden yayimlanir.
$fields['status'] = 'draft';
$pdo->prepare('INSERT INTO post_translations (post_id, lang, title, descr, ozet, body, faq, cover_alt, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE title = VALUES(title), descr = VALUES(descr), ozet = VALUES(ozet), body = VALUES(body), faq = VALUES(faq), cover_alt = VALUES(cover_alt), status = VALUES(status)')
    ->execute([$pid, $lang, $fields['title'], $fields['descr'], $fields['ozet'], $fields['body'], $fields['faq'], $fields['cover_alt'], $fields['status']]);
out(['ok' => true, 'post_id' => $pid, 'lang' => $lang, 'auto' => true, 'status' => 'draft']);
