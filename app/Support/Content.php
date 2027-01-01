<?php
// İçerik yardımcıları: temiz HTML + yayın kuralları + slug. Tek kaynak.
// Eski admin/api/bootstrap.php içindeki fonksiyonların çekirdek karşılığı.
declare(strict_types=1);

if (!function_exists('clean_body')) {
    function clean_body(string $h, bool $allowExternalImages = false, bool $preserveClasses = false, bool $allowEmbeds = false, bool $preserveIds = false, bool $allowStyleUrls = false): string
    {
        $allow = ['h1' => [], 'h2' => ['id'], 'h3' => ['id'], 'h4' => [], 'h5' => [], 'h6' => [], 'p' => [], 'ul' => [], 'ol' => [], 'li' => [],
            'nav' => ['class', 'aria-label'],
            'blockquote' => [], 'pre' => [], 'a' => ['href', 'class'],
            'header' => ['class'], 'footer' => ['class'], 'aside' => ['class'], 'main' => ['class'],
            'time' => ['class', 'datetime'], 'mark' => ['class'],
            'table' => ['class'], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'th' => ['class', 'colspan', 'rowspan'], 'td' => ['class', 'colspan', 'rowspan'],
            'picture' => [], 'source' => ['srcset', 'media', 'type'],
            'section' => ['class', 'id', 'aria-label', 'data-vc-full-width', 'data-vc-full-width-temp', 'data-vc-stretch-content', 'data-vc-full-width-init', 'data-vc-content', 'data-vc-parallax', 'data-vc-parallax-image'], 'article' => ['class', 'data-delay', 'data-spotlight'],
            'div' => ['class', 'data-delay', 'data-spotlight', 'data-vc-full-width', 'data-vc-full-width-temp', 'data-vc-full-width-init', 'data-vc-stretch-content', 'data-vc-content', 'data-vc-parallax', 'data-vc-parallax-image', 'data-vc-video-bg', 'data-vc-unmock'],
            'span' => [], 'br' => [], 'hr' => [], 'strong' => [], 'em' => [],
            'rs-module-wrap' => ['class', 'style', 'id'], 'rs-module' => ['class', 'style', 'id'],
            'rs-slides' => ['class', 'style', 'id'], 'rs-slide' => ['class', 'style', 'id'],
            'rs-zone' => ['class', 'style', 'id'], 'rs-row' => ['class', 'style', 'id'],
            'rs-column' => ['class', 'style', 'id'], 'rs-layer' => ['class', 'style', 'id'],
            'rs-layer-wrap' => ['class', 'style', 'id'], 'rs-layer-content' => ['class', 'style', 'id'],
            'rs-column-wrap' => ['class', 'style', 'id'], 'rs-row-wrap' => ['class', 'style', 'id'],
            'rs-sbg-wrap' => ['class', 'style', 'id'], 'rs-sbg' => ['class', 'style', 'id'],
            'rs-bgvideo' => ['class', 'style', 'id'], 'rs-progress' => ['class', 'style', 'id'],
            'rs-arrow' => ['class', 'style', 'id'], 'rs-bullets' => ['class', 'style', 'id'],
            'rs-bullet' => ['class', 'style', 'id'], 'rs-nav' => ['class', 'style', 'id'],
            'u' => [], 's' => [], 'code' => [], 'i' => ['class'], 'small' => ['class'], 'img' => ['src', 'alt', 'loading', 'width', 'height', 'sizes', 'srcset'],
            'figure' => [], 'figcaption' => [],
            // Icerik akordiyonu (SSS): blog/kaynak iceriklerinde details+summary kullanilir.
            'details' => ['class', 'open'], 'summary' => ['class'],
            'svg' => ['class', 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'xmlns', 'aria-hidden'],
            'g' => ['fill', 'stroke', 'stroke-linecap', 'stroke-linejoin'],
            'path' => ['d', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin'],
            // Iletisim formu: yalnizca /api/contact'a POST (native, JS'siz calisir).
            'form' => ['action', 'method'],
            'label' => ['for'], 'input' => ['type', 'name', 'value', 'placeholder', 'required', 'maxlength'],
            'textarea' => ['name', 'rows', 'placeholder', 'required', 'maxlength'],
            'select' => ['name', 'required'], 'option' => ['value'],
            'style' => [],
            'button' => ['type', 'class', 'aria-expanded', 'aria-label', 'aria-controls']];
        if ($preserveClasses) {
            // Goc eden HTML (UAGB/Elementor vb.) tasarim siniflarini class
            // ozniteliginde tasir; class guvenli bir ozellik, stil/script degil.
            foreach ($allow as $tag => $attrs) {
                if (!in_array('class', $attrs, true)) $allow[$tag][] = 'class';
            }
        }
        if ($preserveIds) {
            // Goc eden sayfa yapicilar (WPBakery/WoodMart) blok stillerini
            // #wd-... / #slide-... ID'lerine baglar; ID guvenli bir ozelliktir.
            foreach ($allow as $tag => $attrs) {
                if (!in_array('id', $attrs, true)) $allow[$tag][] = 'id';
            }
        }
        if ($allowEmbeds) {
            // Goc icin yalniz harita/video gomme izni; kaynak whitelist'e bagli.
            $allow['iframe'] = ['class', 'title', 'src', 'width', 'height', 'loading', 'allowfullscreen', 'frameborder'];
        }
        $dropAll = ['script', 'iframe', 'object', 'embed', 'link', 'meta', 'title', 'head'];
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $h . '</div>');
        libxml_clear_errors();
        $xp = new DOMXPath($doc);
        foreach ($xp->query('//comment()') as $c) {
            if ($c->parentNode) $c->parentNode->removeChild($c);
        }
        $els = [];
        foreach ($xp->query('//*') as $el) $els[] = $el;
        for ($i = count($els) - 1; $i >= 0; $i--) {
            $el = $els[$i];
            $tag = strtolower($el->nodeName);
            if ($tag === 'html' || $tag === 'body') continue;
            if (!isset($allow[$tag])) {
                if (!$el->parentNode) continue;
                if (in_array($tag, $dropAll, true)) {
                    $el->parentNode->removeChild($el);
                } else {
                    $frag = $doc->createDocumentFragment();
                    while ($el->firstChild) $frag->appendChild($el->firstChild);
                    $el->parentNode->replaceChild($frag, $el);
                }
                continue;
            }
            if ($tag === 'style') {
                $cssText = (string)$el->textContent;
                if (preg_match('~(expression\s*\(|@import|behavior\s*:|-moz-binding|javascript:)~i', $cssText)) {
                    if ($el->parentNode) $el->parentNode->removeChild($el);
                    continue;
                }
            }
            $drop = [];
            foreach ($el->attributes as $a) {
                $n = strtolower($a->nodeName);
                // style: icerik bloklarinin (lead/kutu/kart) yerlesik tasarimi icin gerekli.
                // Tehlikeli degerler (url(), expression(), @import, behavior, javascript:) reddedilir.
                if ($n === 'style') {
                    $sv = (string)$a->nodeValue;
                    if ($allowStyleUrls) {
                        $okUrls = true;
                        $check = (string)preg_replace_callback('/url\(\s*([\x22\x27]?)(.*?)\1\s*\)/i', function (array $um) use (&$okUrls): string {
                            $u = trim((string)$um[2]);
                            if ($u === '' || str_starts_with($u, '//') || str_contains($u, '..') || !preg_match('#^(/assets/|/uploads/|assets/|uploads/|data:image/)#i', $u)) $okUrls = false;
                            return 'url()';
                        }, $sv);
                        if (!$okUrls || preg_match('~(expression\s*\(|@import|behavior\s*:|-moz-binding|javascript:|<|>)~i', $check)) $drop[] = $n;
                    } elseif (preg_match('~(url\s*\(|expression\s*\(|@import|behavior\s*:|-moz-binding|javascript:|<|>)~i', $sv)) $drop[] = $n;
                    continue;
                }
                // Tema bilesenleri (Ultimate VC sayac/ilerleme cubugu, The7 filtre,
                // owl carousel) degerlerini data-* ozniteliklerinde tasir. Veri
                // oznitelikleri kod calistirmaz; capture sirasinda korunmazsa
                // bilesenler 0/bos kalir ve sayfa basina yama gerekir.
                if (str_starts_with($n, 'data-')) {
                    continue;
                }
                if (strpos($n, 'on') === 0 || !in_array($n, $allow[$tag], true)) {
                    $drop[] = $n;
                    continue;
                }
                if ($tag === 'a' && $n === 'href') {
                    $v = strtolower(trim($a->nodeValue));
                    // Ters bolu tarayicida '/' gibi yorumlanir (/\evil.com -> //evil.com);
                    // protocol-relative dis kaynagi ve internal referanslari olur.
                    // Protokol-goreli (//evil.com) gecmez: / on-eki https:// icin
                    // taninir, cift ayirac dis kaynak cekici olarak kabul edilmez.
                    if ($v === '' || str_contains($v, '\\') || str_starts_with($v, '//') || !preg_match('~^(https?://[^/]|mailto:|tel:|sms:|#|/)~', $v)) $drop[] = $n;
                }
                if ($tag === 'iframe' && $n === 'src') {
                    $v = trim((string)$a->nodeValue);
                    if (!preg_match('#^https://(maps\.google\.com|www\.google\.com/maps|www\.youtube\.com|www\.youtube-nocookie\.com|player\.vimeo\.com)/#i', $v)) $drop[] = $n;
                }
                if ($tag === 'img' && $n === 'src') {
                    $v = trim($a->nodeValue);
                    $srcRe = $allowExternalImages ? '#^(https?://|uploads/|assets/|/)#' : '#^(uploads/|assets/|/)#';
                    if ($v === '' || str_starts_with($v, '//') || str_starts_with($v, '/\\') || !preg_match($srcRe, $v) || strpos($v, '..') !== false) {
                        $drop[] = $n;
                    }
                }
                if ($tag === 'form') {
                    // Yalnizca cekirdek uclara POST (iletisim/bulten/yorum); baska action/hedef yok.
                    // Liste TEK KAYNAK: MiniCms\Support\FormPolicy.
                    if ($n === 'action') {
                        if (!\MiniCms\Support\FormPolicy::allows((string)$a->nodeValue)) $drop[] = $n;
                    }
                    if ($n === 'method') {
                        if (strtolower(trim($a->nodeValue)) !== 'post') $drop[] = $n;
                    }
                }
                if ($tag === 'input' && $n === 'type') {
                    if (!in_array(strtolower(trim($a->nodeValue)), ['text', 'email', 'tel', 'url', 'hidden', 'checkbox'], true)) $drop[] = $n;
                }
                if ($tag === 'input' && $n === 'name') {
                    if (!in_array(trim($a->nodeValue), ['name', 'phone', 'email', 'need', 'message', 'website', 'interest', 'redirect_ok', 'redirect_fail'], true)) $drop[] = $n;
                }
                if (($tag === 'textarea' || $tag === 'select') && $n === 'name') {
                    if (!in_array(trim($a->nodeValue), ['need', 'message', 'interest'], true)) $drop[] = $n;
                }
            }
            foreach ($drop as $n) $el->removeAttribute($n);
            if ($tag === 'img') {
                if (!$el->hasAttribute('alt')) $el->setAttribute('alt', '');
                if (!$el->hasAttribute('loading')) $el->setAttribute('loading', 'lazy');
            }
        }
        $out = '';
        $root = $doc->getElementsByTagName('div')->item(0);
        if ($root) foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
        // DOMDocument nitelik adlarini kucultur (viewBox -> viewbox); SVG
        // duzgun olceklensin diye kanonik yazima geri cevir. Allowlist kucuk
        // yazar, cikti kanonik yazima cevrilir; ikisi birlikte degisir.
        $out = str_replace(' viewbox=', ' viewBox=', $out);
        // Gorsel kaynaklarini kok-mutlak tut: goreceli `uploads/...` / `assets/...`
        // alt-dizin dili sayfalarda (ornegin /kategori/sayfa) kirik cozunurdu.
        // Kok-mutlak /uploads/* router uzerinden, /assets/* site/assets'ten sunulur.
        $out = (string)preg_replace_callback(
            '/<img\b([^>]*\bsrc\s*=\s*["\'])(uploads|assets)\//i',
            static fn(array $m): string => '<img' . $m[1] . '/' . $m[2] . '/',
            $out
        );
        return $out;
    }
}

// [form=slug] kisa kodunu yayin aninda DB form HTML'ine cevir.
// Cikti tamamen server-side uretilir (hepsi htmlspecialchars); bulunamayan
// slug'in kisa kodu silinir (Bossa bos). file alanlari submit destegi
// olmadigi icin render edilmez.
if (!function_exists('render_form_shortcodes')) {
    function render_form_shortcodes(string $html, PDO $pdo): string
    {
        if (!str_contains($html, '[form=')) return $html;
        if (!preg_match_all('/\[form=([a-z0-9][a-z0-9-]{0,79})\]/', $html, $mm)) return $html;
        $slugs = array_values(array_unique($mm[1]));
        $forms = [];
        try {
            $in = implode(',', array_fill(0, count($slugs), '?'));
            $st = $pdo->prepare("SELECT slug, fields FROM forms WHERE slug IN ($in)");
            $st->execute($slugs);
            foreach ($st->fetchAll() as $r) $forms[(string)$r['slug']] = (string)$r['fields'];
        } catch (Throwable $e) {
            return $html;
        }
        foreach ($slugs as $slug) {
            $html = str_replace('[form=' . $slug . ']', cms_form_html($slug, $forms[$slug] ?? null), $html);
        }
        // Kisa kod tek basina bir <p> icindeyse form blok oldugu icin p'yi kir.
        $html = preg_replace('#<p>(\s*<form class="kg-form".*?</form>)\s*</p>#s', '$1', $html) ?? $html;
        return $html;
    }
}

if (!function_exists('cms_form_html')) {
    // Tek bir formun statik HTML'i (tema kg-form yapisina uygun; JS yoksa
    // native POST + 303 redirect ile de calisir).
    function cms_form_html(string $slug, ?string $fieldsJson): string
    {
        $fields = $fieldsJson === null ? null : json_decode($fieldsJson, true);
        if (!is_array($fields)) return '';
        $e = static fn(mixed $s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $out = '<form class="kg-form" data-cms-form="' . $e($slug) . '" action="/api/forms?slug=' . $e($slug) . '" method="post">';
        foreach ($fields as $f) {
            if (!is_array($f)) continue;
            $key = (string)($f['key'] ?? '');
            $type = (string)($f['type'] ?? 'text');
            if ($key === '' || !preg_match('/^[a-z0-9_]{1,32}$/', $key) || $type === 'file') continue;
            $label = trim((string)($f['label'] ?? ''));
            $req = !empty($f['required']);
            $ph = (string)($f['placeholder'] ?? '');
            $help = trim((string)($f['helpText'] ?? ''));
            $id = 'cmsf-' . preg_replace('/[^a-z0-9-]/', '-', $slug) . '-' . $key;
            $name = 'values[' . $key . ']';
            $reqAttr = $req ? ' required' : '';
            $minmax = '';
            if (isset($f['min'])) $minmax .= ' min="' . (int)$f['min'] . '"';
            if (isset($f['max'])) $minmax .= ' max="' . (int)$f['max'] . '"';
            $out .= '<div class="kg-form-group">';
            if ($type === 'checkbox') {
                $out .= '<label class="cms-check" for="' . $e($id) . '"><input id="' . $e($id) . '" type="checkbox" name="' . $e($name) . '" value="1"' . $reqAttr . '><span>' . $e($label) . ($req ? ' *' : '') . '</span></label>';
                if ($help !== '') $out .= '<small class="kg-help">' . $e($help) . '</small>';
            } elseif ($type === 'radio') {
                $out .= '<span class="cms-field-label">' . $e($label) . ($req ? ' *' : '') . '</span>';
                if ($help !== '') $out .= '<small class="kg-help">' . $e($help) . '</small>';
                $out .= '<div class="cms-radios">';
                foreach ((array)($f['options'] ?? []) as $i => $o) {
                    if (!is_string($o) || trim($o) === '') continue;
                    $rid = $id . '-' . $i;
                    $out .= '<label for="' . $e($rid) . '"><input id="' . $e($rid) . '" type="radio" name="' . $e($name) . '" value="' . $e($o) . '"' . ($req && $i === 0 ? ' required' : '') . '><span>' . $e($o) . '</span></label>';
                }
                $out .= '</div>';
            } elseif ($type === 'select') {
                $out .= '<label for="' . $e($id) . '">' . $e($label) . ($req ? ' *' : '') . '</label>';
                if ($help !== '') $out .= '<small class="kg-help">' . $e($help) . '</small>';
                $out .= '<select id="' . $e($id) . '" name="' . $e($name) . '"' . $reqAttr . '>';
                foreach ((array)($f['options'] ?? []) as $o) {
                    if (!is_string($o) || trim($o) === '') continue;
                    $out .= '<option value="' . $e($o) . '">' . $e($o) . '</option>';
                }
                $out .= '</select>';
            } elseif ($type === 'textarea') {
                $out .= '<label for="' . $e($id) . '">' . $e($label) . ($req ? ' *' : '') . '</label>';
                if ($help !== '') $out .= '<small class="kg-help">' . $e($help) . '</small>';
                $out .= '<textarea id="' . $e($id) . '" name="' . $e($name) . '" rows="4" maxlength="2000" placeholder="' . $e($ph) . '"' . $reqAttr . '></textarea>';
            } else {
                $inputType = match ($type) {
                    'email' => 'email',
                    'phone' => 'tel',
                    'number' => 'number',
                    'date' => 'date',
                    'url' => 'url',
                    default => 'text',
                };
                $out .= '<label for="' . $e($id) . '">' . $e($label) . ($req ? ' *' : '') . '</label>';
                if ($help !== '') $out .= '<small class="kg-help">' . $e($help) . '</small>';
                $extra = $type === 'number' ? $minmax : '';
                $out .= '<input id="' . $e($id) . '" type="' . $inputType . '" name="' . $e($name) . '" maxlength="' . ($inputType === 'text' || $inputType === 'tel' ? '200' : '2000') . '" placeholder="' . $e($ph) . '"' . $reqAttr . $extra . '>';
            }
            $out .= '</div>';
        }
        $out .= '<input type="hidden" name="website" value="">';
        $out .= '<div class="kg-form-submit"><button class="btn btn--dark" type="submit">Send</button></div>';
        $out .= '<div class="kg-form-note" data-cms-form-note hidden></div>';
        $out .= '</form>';
        return $out;
    }
}

// Onaylanmis yorumlari 2 seviyeli agaca dizer: kok yorumlar + replies.
// Yanitin yaniti, kokunun replies'ina eklenir (derinlik sabit kalir).
// Girdi satirlari id, author_name, body, created_at, parent_id tasir.
// Tarih formatlanir; metinler {{ }} ile escape edilecegi icin ham bırakılır.
if (!function_exists('comment_tree')) {
    /** @return list<array{id:int,author_name:string,body:string,date:string,replies:list<array{id:int,author_name:string,body:string,date:string}>}> */
    function comment_tree(array $rows, string $dateFormat = 'd M Y H:i'): array
    {
        $roots = [];
        $ch = [];
        $byId = [];
        $fmt = static function ($ts) use ($dateFormat): string {
            $ts = is_numeric($ts) ? (int)$ts : strtotime((string)$ts);
            return $ts ? date($dateFormat, (int)$ts) : '';
        };
        foreach ($rows as $r) {
            $byId[(int)$r['id']] = $r;
        }
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $pid = (int)($r['parent_id'] ?? 0);
            $parent = ($pid > 0) ? ($byId[$pid] ?? null) : null;
            $email = trim((string)($r['author_email'] ?? ''));
            $avatar = $email !== '' ? 'https://secure.gravatar.com/avatar/' . md5(strtolower($email)) . '?s=50&d=mm&r=g' : '';
            $bodyText = (string)$r['body'];
            $node = ['id' => $id, 'author_name' => (string)$r['author_name'], 'body' => $bodyText, 'body_html' => nl2br(htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8')), 'date' => $fmt($r['created_at'] ?? null), 'avatar_url' => $avatar, 'replies' => []];
            if (!$parent) {
                $roots[] = $node;
                continue;
            }
            // Yanitin yaniti -> kok yanitin replies'ina (derinlik 2'de sabit).
            $ppid = (int)($parent['parent_id'] ?? 0);
            $rootId = ($ppid > 0) ? (int)$parent['parent_id'] : $pid;
            $ch[$rootId][] = $node;
        }
        foreach ($roots as &$root) {
            $root['replies'] = $ch[$root['id']] ?? [];
        }
        unset($root);
        return $roots;
    }
}

if (!function_exists('media_caption_map')) {
    // Govdede gecen gorselin basligini bul: `uploads/<dosya>` ve tema
    // yoluyla eslesir. Bos basliklar yayinlanmaz.
    /** @return array<string,string> */
    function media_caption_map(PDO $pdo): array
    {
        $map = [];
        try {
            $rows = $pdo->query('SELECT filename, theme_path, caption FROM media WHERE caption <> \'\'')->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
        foreach ($rows as $r) {
            $cap = trim((string)($r['caption'] ?? ''));
            if ($cap === '') continue;
            $fn = strtolower(basename((string)($r['filename'] ?? '')));
            if ($fn !== '') $map['uploads/' . $fn] = $cap;
            $tp = strtolower(ltrim(trim((string)($r['theme_path'] ?? '')), '/'));
            if ($tp !== '') $map[$tp] = $cap;
        }
        return $map;
    }
}

if (!function_exists('wrap_media_captions')) {
    // Basligi olan govde gorsellerini figure/figcaption ile sarar.
    // Zaten figure icindekine ve basligi olmayana dokunulmaz; baslik
    // metin olarak eklenir (XSS sizintisi yok). Sinif eklenmez:
    // gorunumu tema stiller.
    function wrap_media_captions(string $html, array $map): string
    {
        if ($html === '' || $map === [] || !str_contains($html, '<img')) return $html;
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>');
        libxml_clear_errors();
        $imgs = [];
        foreach ((new DOMXPath($doc))->query('//img') as $img) $imgs[] = $img;
        foreach ($imgs as $img) {
            $parent = $img->parentNode;
            if ($parent && strtolower($parent->nodeName) === 'figure') continue;
            $src = strtolower((string)preg_split('/[?#]/', ltrim(trim((string)$img->getAttribute('src')), '/'), 2)[0]);
            if ($src === '' || !isset($map[$src])) continue;
            $figure = $doc->createElement('figure');
            $parent->replaceChild($figure, $img);
            $figure->appendChild($img);
            $fc = $doc->createElement('figcaption');
            $fc->appendChild($doc->createTextNode($map[$src]));
            $figure->appendChild($fc);
        }
        $out = '';
        $root = $doc->getElementsByTagName('div')->item(0);
        if ($root) foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
        return $out;
    }
}

if (!function_exists('publish_rules')) {
    // Yayın onayı kuralları: TEK KAYNAK. Panel seoLive() ile aynı eşikler.
    function publish_rules_labels(?array $codes = null): array
    {
        $all = [
            'title' => 'Title must be 30-60 characters',
            'slug' => 'Slug must use lowercase letters/digits and hyphens',
            'descr' => 'Meta description must be 120-160 characters',
            'ozet' => 'Summary must be at least 15 words',
            'body' => 'The post (with summary) must be at least 200 words',
            'h2' => 'At least 3 section headings (## or H2) required',
            'faq' => 'An FAQ with at least 3 question-answer pairs is required',
            'category' => 'Category must be filled in',
            'cover_alt' => 'Cover alt text must be at least 10 characters',
        ];
        if ($codes === null) return $all;
        $out = [];
        foreach ($codes as $code) {
            if (isset($all[$code])) $out[] = $all[$code];
        }
        return $out;
    }

    function publish_rules(array $f): array
    {
        $bad = [];
        $t = trim((string)($f['title'] ?? ''));
        if (mb_strlen($t) < 30 || mb_strlen($t) > 60) $bad[] = 'title';
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', (string)($f['slug'] ?? ''))) $bad[] = 'slug';
        $d = trim((string)($f['descr'] ?? ''));
        if (mb_strlen($d) < 120 || mb_strlen($d) > 160) $bad[] = 'descr';
        $ow = preg_split('/\s+/u', trim((string)($f['ozet'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($ow) < 15) $bad[] = 'ozet';
        $body = (string)($f['body'] ?? '');
        $bw = preg_split('/\s+/u', trim(strip_tags($body) . ' ' . ($f['ozet'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (count(array_filter($bw)) < 200) $bad[] = 'body';
        $h2 = preg_match_all('/<h2[\s>]/i', $body) + preg_match_all('/^## .+/m', strip_tags($body));
        if ($h2 < 3) $bad[] = 'h2';
        $fq = $f['faq'] ?? [];
        if (is_string($fq)) $fq = json_decode($fq, true);
        $n = 0;
        if (is_array($fq)) foreach ($fq as $q) {
            if (is_array($q) && trim((string)($q[0] ?? '')) !== '' && trim((string)($q[1] ?? '')) !== '') $n++;
        }
        if ($n < 3) $bad[] = 'faq';
        if (trim((string)($f['category'] ?? '')) === '') $bad[] = 'category';
        if (mb_strlen(trim((string)($f['cover_alt'] ?? ''))) < 10) $bad[] = 'cover_alt';
        return $bad;
    }
}

if (!function_exists('slugify')) {
    function slugify(string $t): string
    {
        return \MiniCms\Support\Str::slugify($t);
    }
}

if (!function_exists('setting_value')) {
    /** Ayar degeri (settings tablosu). Kayit yoksa varsayilan doner. */
    function setting_value(PDO $pdo, string $key, string $default = ''): string
    {
        try {
            $st = $pdo->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false || $v === null ? $default : (string)$v;
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('feature_enabled')) {
    /** Ozellik bayragi: '1' acik, '0' kapali, kayit yoksa varsayilan. */
    function feature_enabled(PDO $pdo, string $key, bool $default = true): bool
    {
        $v = setting_value($pdo, $key, '');
        if ($v === '') return $default;
        return $v === '1';
    }
}

if (!function_exists('apply_timezone')) {
    /**
     * Saat dilimi ayari (settings.timezone): PHP varsayilani + MySQL oturumu
     * ayni duvara hizalanir. Gecerli kimlik yoksa dokunulmaz (UTC kalir).
     * Planlama karsilastirmalari (NOW() vs girilen duvar saati) ancak
     * ikisi ayni dildeyken dogrudur.
     */
    function apply_timezone(PDO $pdo): void
    {
        $tz = trim(setting_value($pdo, 'timezone', ''));
        if ($tz === '' || !in_array($tz, timezone_identifiers_list(), true)) return;
        date_default_timezone_set($tz);
        try {
            $off = (new DateTime('now', new DateTimeZone($tz)))->format('P');
            if (preg_match('/^[+-]\d{2}:\d{2}$/', $off)) $pdo->exec("SET time_zone = '$off'");
        } catch (Throwable $e) {
        }
    }
}


