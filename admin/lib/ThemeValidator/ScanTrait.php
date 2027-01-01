<?php
declare(strict_types=1);

/** ThemeValidator concern: Scan methods. */
trait ThemeValidatorScanTrait
{
    /**
     * Tema dosya editoru icin: disaridan gelen duzenlenmis icerigi tarar.
     * @return array{ok:bool,errors:list<array{code:string,message:string}>}
     */
    public function scanContent(string $relativePath, string $content, bool $scriptsOff = true, bool $phpOff = true): array
    {
        $this->errors = [];
        $this->strictExternal = true;
        $this->scan($relativePath, $content, $scriptsOff, $phpOff);
        return $this->result();
    }

    /** Editor/kayit hatti icin .php guven taramasi. */
    public function scanPhp(string $relativePath, string $content): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->scanPhpCode($content, $relativePath);
        return $this->result();
    }

    private function validateTemplateFile(string $filePath, string $relativePath, bool $scriptsOff = false, bool $phpOff = true): void
    {
        $content = file_get_contents($filePath);
        if ($content === false) return;
        $this->scan($relativePath, $content, $scriptsOff, $phpOff);
    }

    /**
     * Statik metin dosyalari (.xml/.txt): yayinda oldugu gibi sunulur,
     * sunucuda yurutulmez. Sunucu kodu izi tasiyamaz; aksi halde ret.
     */
    private function validateStaticTextFile(string $filePath, string $relativePath): void
    {
        $content = file_get_contents($filePath);
        if ($content === false) return;
        if (preg_match('/<\?php|\<\?\=/i', $content) || preg_match('/<%[\s=]/', $content)) {
            $this->errors[] = [
                'code' => 'FORBIDDEN_EXTENSION',
                'message' => "Statik dosya '$relativePath' içinde sunucu kodu olamaz.",
            ];
        }
    }

    private function scan(string $relativePath, string $content, bool $scriptsOff, bool $phpOff = true): void
    {
        $filePath = $relativePath;

        // 0. Scriptsiz varsayilan: .js dosyasi veya sablon <script>'i ret.
        // Yalnizca <script type="application/ld+json"> JSON-LD serbesttir
        // (sunucu uretimi guvenli veri; post.json_ld beyaz listede).
        if ($scriptsOff) {
            if (str_ends_with(strtolower($filePath), '.js')) {
                $this->errors[] = [
                    'code' => 'SCRIPTS_DISABLED',
                    'message' => "Paket scriptsiz modda (scripts_enabled=false); JS dosyası yasak: '$relativePath'",
                ];
                return;
            }
            if (str_ends_with(strtolower($filePath), '.html') && $this->hasActiveScript($content)) {
                $this->errors[] = [
                    'code' => 'SCRIPTS_DISABLED',
                    'message' => "Paket scriptsiz modda (scripts_enabled=false); şablonda <script> yasak: '$relativePath' (yalnızca JSON-LD serbest)",
                ];
            }
        }

        // 1. Raw degisken: yalnizca beyaz liste.
        if (preg_match_all('/\{\{\{\s*([^}]+)\s*\}\}\}/', $content, $matches)) {
            foreach ($matches[1] as $var) {
                $var = trim((string)$var);
                if (!in_array($var, self::ALLOWED_RAW_VARS, true)) {
                    $this->errors[] = [
                        'code' => 'RAW_VAR_NOT_ALLOWED',
                        'message' => "Şablon '$relativePath' içinde izin verilmeyen raw değişken: {{{ $var }}}. İzinli: " . implode(', ', self::ALLOWED_RAW_VARS),
                    ];
                }
            }
        }

        // 2. Inline event handler / javascript: URL / tehlikeli gomulu nesneler.
        if (preg_match('/\son\w+\s*=/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde inline event handler yasak (on*)"];
        }
        // javascript: semasi HTML icerikte her geciste tehlikelidir; ancak
        // .js dosyalarinda tirnak-ici karsilastirma (or. indexOf) mesru
        // savunma kodudur. JS icinde yalnizca calistirilabilir hedef
        // (atama / window.open) rettir.
        $isJsScan = str_ends_with(strtolower($filePath), '.js');
        if (!$isJsScan && preg_match('/javascript\s*:/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde javascript: URL yasak"];
        }
        if ($isJsScan && preg_match('/(location|href|src|url|action)\s*=\s*[\x22\x27]\s*javascript\s*:|window\.open\(\s*[\x22\x27]\s*javascript\s*:/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde javascript: URL yasak"];
        }
        if (preg_match('/<\s*(iframe|object|embed|base|meta)[\s>]/i', $content, $m)) {
            // meta yalnizca refresh/http-equiv iceriyorsa tehlikeli; diger meta etiketleri serbest.
            if (strtolower($m[1]) === 'meta' && !preg_match('/http-equiv\s*=\s*["\']?refresh/i', $content)) {
                // serbest
            } else {
                $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde yasaklı etiket: " . strtolower($m[1])];
            }
        }
        if (preg_match_all('/<\s*form\b([^>]*)>/i', $content, $forms)) {
            foreach ($forms[1] as $attributes) {
                $allowedContact = preg_match('/\bmethod\s*=\s*["\']post["\']/i', (string)$attributes)
                    && preg_match(\MiniCms\Support\FormPolicy::pattern(), (string)$attributes);
                if (!$allowedContact) {
                    $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' yalnızca method=post action=/api/contact, /api/subscribe veya /api/comments formunu kullanabilir"];
                }
            }
        }
        // srcdoc: script tasiyabilen gomulu belge yuzeyi; sablonlarda yasak.
        if (preg_match('/\ssrcdoc\s*=/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde srcdoc yasak"];
        }
        // data:text/html ve vbscript: ayni tehlike sinifi.
        if (preg_match('/data\s*:\s*text\/html/i', $content) || preg_match('/vbscript\s*:/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde tehlikeli URL semasi (data:text/html, vbscript) yasak"];
        }
        // srcset uzerinden javascript:/data: vektorleri.
        if (preg_match('/\ssrcset\s*=\s*["\'][^"\']*(javascript\s*:|data\s*:\s*text\/html)/i', $content)) {
            $this->errors[] = ['code' => 'XSS_RISK', 'message' => "Şablon '$relativePath' içinde srcset uzerinden tehlikeli URL yasak"];
        }
        // Tema JS dosyasinda eval/new Function/document.write/innerHTML atamasi: ret.
        // NOT: 'function (' anahtar sozcugu eslesmemeli; yalnizca 'new Function('.
        if (str_ends_with(strtolower($filePath), '.js') && $this->hasUnsafeJs($content)) {
            $this->errors[] = ['code' => 'UNSAFE_JS', 'message' => "JS '$relativePath' içinde eval/Function/document.write/innerHTML yasak"];
        }
        // NOT: bu tarama DOM parser degil, derinlik savunmasidir. Asil sinirlar:
        // (a) kayitta Content::clean_body allowlist, (b) renderda MustacheLite
        // varsayilan escape, (c) onizleme/yayin CSP script-src none.

        // 3. Harici kaynaklar.
        // - <img>: yayin CSP'si https'e izinli oldugundan UYARI (calisir;
        //   kaynak kapanirsa kirilir). Vendor gecisi img'ye dokunmaz.
        // - Font allowlist (Google Fonts): serbest.
        // - Diger uzak script/style: strict modda (editor) hata; upload
        //   modunda vendor gecisi (localizeExternalResources) karar verir.
        $this->collectRemoteRefs($relativePath, $content);

        // 4. Sunucu kodu: php_enabled temalarda sablon ici <?php calisir
        // (Faz 2, guvenilir tema); kapaliysa kesin ret.
        if ($phpOff && (preg_match('/<\?php|\<\?\=/i', $content) || preg_match('/<%[\s=]/', $content))) {
            $this->errors[] = [
                'code' => 'FORBIDDEN_EXTENSION',
                'message' => "Şablon '$relativePath' içinde sunucu kodu var; çalıştırmak için manifest php_enabled gerekli.",
            ];
        }

        // 5. Mustache section eşleşmesi: {{#key}}...{{/key}}, {{^key}}...{{/key}}.
        // Açılış/kapanış adı tutmazsa (or. {{#site_ga_id}}...{{/site-ga-id}})
        // motor bloğu ham metin bırakır ve etiketler canlı sitede görünür.
        $this->checkMustacheSections($relativePath, $content);
    }

    /**
     * Section etiketlerini stack ile eşleştirir: kapanışı olmayan açılış,
     * açılışı olmayan kapanış ve ad uyumsuzluğu kesin rettir.
     * Upload + editör (scanContent) hatlarının ikisi de buradan geçer.
     */
    private function checkMustacheSections(string $relativePath, string $content): void
    {
        if (!preg_match_all('/\{\{\s*([#^\/])\s*([^}\s]+)\s*\}\}/', $content, $m, PREG_SET_ORDER)) return;
        $stack = [];
        foreach ($m as $tag) {
            $sigil = $tag[1];
            $key = $tag[2];
            $full = $tag[0];
            if ($sigil === '#' || $sigil === '^') {
                $stack[] = ['key' => $key, 'tag' => $full];
                continue;
            }
            if ($stack === []) {
                $this->errors[] = [
                    'code' => 'TEMPLATE_TAG_MISMATCH',
                    'message' => "Şablon '$relativePath' içinde eşleşmeyen kapanış etiketi: $full (açılışı yok)",
                ];
                return;
            }
            $open = array_pop($stack);
            if ($open['key'] !== $key) {
                $this->errors[] = [
                    'code' => 'TEMPLATE_TAG_MISMATCH',
                    'message' => "Şablon '$relativePath' içinde etiket uyumsuzluğu: {$open['tag']} ... $full (açılış '{$open['key']}', kapanış '$key')",
                ];
                return;
            }
        }
        if ($stack !== []) {
            $open = $stack[count($stack) - 1];
            $this->errors[] = [
                'code' => 'TEMPLATE_TAG_MISMATCH',
                'message' => "Şablon '$relativePath' içinde kapanışı olmayan etiket: {$open['tag']}",
            ];
        }
    }

    /**
     * Tema PHP kodunu tokenize ederek tara: yorum/sicim icleri sayilmaz;
     * metot cagrilari ($x->exec) ve fonksiyon tanimlari atlanir.
     */
    private function scanPhpCode(string $content, string $rel): void
    {
        try {
            $tokens = token_get_all($content);
        } catch (Throwable) {
            $this->errors[] = ['code' => 'INVALID_PHP', 'message' => "PHP dosyası çözümlenemedi: $rel"];
            return;
        }
        $found = [];
        $warn = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if ($t === '`') { $found['backtick-shell'] = true; continue; }
            if (!is_array($t)) continue;
            [$id, $text] = $t;
            if ($id === T_EVAL) { $found['eval'] = true; continue; }
            // Degiskenle fonksiyon cagrisi: $f('system');$f(...) kalibi kara
            // listeyi baypass eder. Statik olarak hangi isleve isaret ettigi
            // bilinemez, bu yuzden tema PHP'sinde kategorik olarak yasak.
            if ($id === T_VARIABLE) {
                $j = $i + 1;
                while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) $j++;
                if ($j < $count && $tokens[$j] === '(') { $found['variable-call'] = true; continue; }
                // Dizi ogesi uzerinden cagri: $f[0]('system'), $f['x'](...) da ayni baypass.
                if ($j < $count && $tokens[$j] === '[') {
                    $end = $j + 1;
                    // Dengeli kapatma: dizi ogesi.
                    $depth = 1;
                    while ($end < $count) {
                        $tk = is_array($tokens[$end]) ? $tokens[$end][0] : $tokens[$end];
                        if ($tk === '[') $depth++;
                        elseif ($tk === ']') { $depth--; if ($depth === 0) { $end++; break; } }
                        $end++;
                    }
                    while ($end < $count && is_array($tokens[$end]) && in_array($tokens[$end][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) $end++;
                    if ($end < $count && $tokens[$end] === '(') $found['variable-call'] = true;
                }
                continue;
            }
            if ($id !== T_STRING) continue;
            $name = strtolower($text);
            if (!in_array($name, self::PHP_DANGEROUS, true) && !in_array($name, self::PHP_SUSPICIOUS, true)) continue;
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) $j++;
            if ($j >= $count || $tokens[$j] !== '(') continue;
            $k = $i - 1;
            while ($k >= 0 && is_array($tokens[$k]) && in_array($tokens[$k][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) $k--;
            if ($k >= 0) {
                $prev = $tokens[$k];
                if ((is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) || $prev === '->' || $prev === '::') continue;
            }
            if (in_array($name, self::PHP_DANGEROUS, true)) $found[$name] = true;
            else $warn[$name] = true;
        }
        foreach (array_keys($found) as $fn) {
            $why = $fn === 'variable-call'
                ? 'değişkenle fonksiyon çağrısı ($var(...)) — yasaklı işlev seçimini gizleyebilir'
                : ($fn === 'backtick-shell' ? 'geritırnak içinde kabuk komutu' : "yasaklı işlev: $fn()");
            $this->errors[] = ['code' => 'UNSAFE_PHP', 'message' => "PHP dosyasında $why: $rel"];
        }
        foreach (array_keys($warn) as $fn) {
            $this->warnings[] = ['code' => 'RISKY_PHP', 'message' => "PHP dosyasında dikkat gerektiren işlev: $rel içinde $fn()"];
        }
    }

    /** JSON-LD disinda aktif <script> var mi? (scriptsiz mod ret karari) */
    private function hasActiveScript(string $content): bool
    {
        if (!preg_match_all('/<\s*script\b([^>]*)>/i', $content, $m)) return false;
        foreach ($m[1] as $attrs) {
            // Yalnizca type=application/ld+json serbest; tip yoksa veya baska ise aktif script.
            if (preg_match('/type\s*=\s*["\']?\s*application\/ld\+json\s*["\']?/i', (string)$attrs)) continue;
            return true;
        }
        return false;
    }

    private function hasUnsafeJs(string $content): bool
    {
        return (bool)preg_match('/\beval\s*\(/i', $content)
            || (bool)preg_match('/\bnew\s+Function\s*\(/i', $content)
            || (bool)preg_match('/document\s*\.\s*write\s*\(/i', $content)
            || (bool)preg_match('/\.innerHTML\s*=/i', $content);
    }

    /**
     * Site KENDI alan adina verilen mutlak link "harici kaynak" degildir.
     * Kanonik/hreflang etiketleri ve ic linkler {{ site.domain }} ile
     * yazildigi icin bu muafiyet sart; aksi halde editorde canli onizleme
     * "EXTERNAL_RESOURCE" diyerek patliyor. Yabanci alan adlari yine yasak.
     */
    private function isSiteHost(string $url): bool
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === '') return false;
        $site = strtolower(trim($this->resolveSiteDomain()));
        if ($site === '') return false;
        $site = preg_replace('~^https?://~i', '', $site);
        $site = trim((string)preg_replace('~/.*$~', '', $site));
        if ($site === '') return false;
        return $host === $site || str_ends_with($host, '.' . $site);
    }

    /**
     * Site alan adini cozumler: once acikca verilen deger, yoksa settings
     * tablosundaki 'domain'. Boylece butun cagiranlar (upload, editor,
     * canli onizleme, paketleyici) tek tek baglanmadan muafiyeti alir.
     */
    private function resolveSiteDomain(): string
    {
        $explicit = trim((string)$this->siteDomain);
        if ($explicit !== '') return $explicit;
        global $pdo;
        if (!($pdo instanceof PDO)) return '';
        static $cache = null;
        if ($cache !== null) return $cache;
        try {
            $v = $pdo->query("SELECT v FROM settings WHERE k = 'domain' LIMIT 1")->fetchColumn();
            $cache = is_string($v) ? trim($v) : '';
        } catch (Throwable $e) {
            $cache = '';
        }
        return $cache;
    }

    private function isFontHost(string $url): bool
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        return in_array($host, self::FONT_HOSTS, true);
    }

    private function warnOnce(string $code, string $message, string $key): void
    {
        if (isset($this->seenRemote[$key])) return;
        $this->seenRemote[$key] = true;
        $this->warnings[] = ['code' => $code, 'message' => $message];
    }

    /**
     * Uzak referans toplama (scan adimi): img -> uyari; font -> serbest;
     * digerleri strict modda hata, upload modunda vendor gecisine birakilir.
     */
    private function collectRemoteRefs(string $relativePath, string $content): void
    {
        if (preg_match_all('/<img\s+[^>]*src\s*=\s*["\']((https?:)?\/\/[^"\']+)/i', $content, $m)) {
            foreach ($m[1] as $url) {
                $this->warnOnce('REMOTE_IMAGE', "Şablon '$relativePath' harici görsel kullanıyor ($url): yayında çalışır, kaynak kapanırsa kırılır.", 'img:' . $url);
            }
        }
        $patterns = [
            '/<script\s+[^>]*src\s*=\s*["\']((https?:)?\/\/[^"\']+)/i',
            '/<link\s+[^>]*href\s*=\s*["\']((https?:)?\/\/[^"\']+)/i',
            '/@import\s+["\']((https?:)?\/\/[^"\']+)/i',
            '/url\s*\(\s*["\']?((https?:)?\/\/[^"\')]+)/i',
        ];
        foreach ($patterns as $pattern) {
            if (!preg_match_all($pattern, $content, $m)) continue;
            foreach ($m[1] as $url) {
                if ($this->isFontHost($url)) continue;
                if ($this->isSiteHost($url)) continue;
                if ($this->strictExternal) {
                    $this->errors[] = ['code' => 'EXTERNAL_RESOURCE', 'message' => "Şablon '$relativePath' içinde harici kaynak yasak: $url"];
                }
            }
        }
    }

    /**
     * AI ciktisindaki iletisim formunu (method=post, relative action=*.php)
     * cekirdek /api/contact ucuna baglar. Mutlak/uzak action'lara dokunmaz.
     * @return array{content:string,rewrote:bool}
     */
    public static function rewritePhpFormAction(string $content): array
    {
        $rewrote = false;
        $content = (string)preg_replace_callback(
            '/<\s*form\b([^>]*)>/i',
            static function (array $m) use (&$rewrote): string {
                if (!preg_match('/\bmethod\s*=\s*["\']post["\']/i', $m[1])) return $m[0];
                if (!preg_match('/\baction\s*=\s*["\']([^"\']*)["\']/i', $m[1], $am)) return $m[0];
                $action = trim($am[1]);
                if (!preg_match('#^(?:\./)?(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.php$#', $action)) return $m[0];
                $rewrote = true;
                return (string)preg_replace('/\baction\s*=\s*["\'][^"\']*["\']/i', 'action="/api/contact"', $m[0]);
            },
            $content
        );
        return ['content' => $content, 'rewrote' => $rewrote];
    }
}
