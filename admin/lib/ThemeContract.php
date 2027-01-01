<?php
declare(strict_types=1);

require_once __DIR__ . '/ThemeValidator.php';
require_once dirname(__DIR__, 2) . '/app/Support/FormPolicy.php';

/**
 * HayOS tema sözleşmesinin tek kaynağı.
 *
 * Sınırlar, izinli uzantılar, manifest anahtarları, raw değişkenler, blok rolleri
 * ve form uçları doğrudan ThemeValidator / FormPolicy sabitlerinden okunur.
 * scripts/build-theme-contract.php bu sınıfı JSON, llms.txt ve panel prompt
 * modülüne yazar; testler dosyaların sınıfla aynı kaldığını doğrular.
 */
final class ThemeContract
{
    public const CONTRACT_VERSION = 1;

    /** @return array<string,mixed> */
    public static function build(): array
    {
        $exampleManifest = [
            'schema_version' => 1,
            'name' => 'Tema Adı',
            'slug' => 'tema-adi',
            'version' => '1.0.0',
            'author' => 'Geliştirici',
            'description' => 'Kısa tema açıklaması',
            'preview_image' => 'preview.png',
            'engine' => 'mustache',
            'supports' => ['home', 'pages', 'posts', 'categories'],
            'templates' => [
                'home' => 'index.html',
                'posts' => 'posts.html',
                'post' => 'post.html',
                'not_found' => '404.html',
                'page' => 'page.html',
            ],
            'blocks' => [
                'header' => 'blocks/header.html',
                'hero' => 'blocks/hero.html',
                'features' => 'blocks/features.html',
                'content' => 'blocks/content.html',
                'cta' => 'blocks/cta.html',
                'testimonials' => 'blocks/testimonials.html',
                'contact' => 'blocks/contact.html',
                'footer' => 'blocks/footer.html',
            ],
            'assets' => ['assets/css/style.css'],
            'scripts_enabled' => false,
            'php_enabled' => false,
        ];

        return [
            'contract' => 'hayos-theme',
            'contract_version' => self::CONTRACT_VERSION,
            'source_of_truth' => 'ThemeValidator + FormPolicy + ThemePublisher output rules',
            'schema_versions' => ThemeValidator::SUPPORTED_SCHEMA_VERSIONS,
            'engines' => ThemeValidator::ALLOWED_ENGINES,
            'limits' => [
                'zip_bytes' => ThemeValidator::MAX_ZIP_BYTES,
                'expanded_bytes' => ThemeValidator::MAX_TOTAL_SIZE,
                'single_file_bytes' => ThemeValidator::MAX_FILE_SIZE,
                'file_count' => ThemeValidator::MAX_FILE_COUNT,
                'compression_ratio' => ThemeValidator::MAX_RATIO,
                'remote_vendor_file_bytes' => ThemeValidator::VENDOR_MAX_BYTES,
                'remote_vendor_total_bytes' => ThemeValidator::VENDOR_MAX_TOTAL,
                'remote_vendor_redirects' => ThemeValidator::VENDOR_MAX_REDIRECTS,
            ],
            'files' => [
                'required' => ThemeValidator::REQUIRED_FILES,
                'allowed_extensions' => ThemeValidator::ALLOWED_EXTENSIONS,
                'php_extensions' => ThemeValidator::PHP_EXTENSIONS,
                'forbidden_extensions' => ThemeValidator::FORBIDDEN_EXTENSIONS,
                'forbidden_basenames' => ThemeValidator::FORBIDDEN_BASENAMES,
            ],
            'manifest' => [
                'allowed_keys' => ThemeValidator::ALLOWED_MANIFEST_KEYS,
                'required_keys' => ['schema_version', 'name', 'slug', 'version', 'templates'],
                'required_template_roles' => ThemeValidator::REQUIRED_TEMPLATES,
                'optional_template_roles' => ['page'],
                'block_roles' => ThemeValidator::BLOCK_ROLES,
                'allowed_supports' => ThemeValidator::ALLOWED_SUPPORTS,
                'flags' => [
                    'scripts_enabled' => 'true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır',
                    'php_enabled' => 'engine=php için true; engine=raw için false; varsayılan false',
                ],
                'appearance' => [
                    'keys' => ['cookie', 'attr', 'values'],
                    'attr_pattern' => 'data-[a-z0-9-]{1,32}',
                    'cookie_pattern' => '[A-Za-z0-9_]{1,32}',
                ],
                'example' => $exampleManifest,
            ],
            'variables' => [
                'site' => [
                    'site.name', 'site.description', 'site.domain', 'site.language',
                    'site.logo', 'site.favicon', 'site.theme_color',
                    'site.author.name', 'site.author.bio', 'site.author.avatar',
                    'site.email', 'site.phone', 'site.location',
                    'site.social.x', 'site.social.linkedin', 'site.social.instagram', 'site.ga_id',
                    'site.posts_page_title', 'site.posts_page_subtitle', 'site.posts_page_description',
                    'site.posts_path', 'site.posts_url',
                ],
                'page' => [
                    'page.title', 'page.h1', 'page.subtitle', 'page.description', 'page.canonical',
                    'page.language', 'page.slug', 'page.body', 'page.intro',
                    'page.faq_html', 'page.json_ld',
                ],
                'post' => [
                    'post.id', 'post.slug', 'post.url', 'post.title', 'post.description',
                    'post.summary', 'post.cover_image', 'post.cover_alt', 'post.category',
                    'post.published_at', 'post.published_at_formatted', 'post.reading_minutes',
                    'post.body_html', 'post.faq_html', 'post.json_ld', 'post.prev_post', 'post.next_post',
                ],
                'lists' => [
                    'posts', 'categories', 'navigation', 'related_posts', 'category_pages',
                    'assets', 'pagination', 'breadcrumb', 'menu:<location>',
                ],
            ],
            'raw_vars' => ThemeValidator::ALLOWED_RAW_VARS,
            'security' => [
                'allowed_external_hosts' => ThemeValidator::FONT_HOSTS,
                'allowed_form_actions' => \MiniCms\Support\FormPolicy::allowed(),
                'forbidden_template_tags' => ['iframe', 'object', 'embed', 'base', 'meta refresh'],
                'forbidden_url_schemes' => ['javascript:', 'vbscript:', 'data:text/html'],
                'unsafe_js' => ['eval(', 'new Function(', 'document.write(', '.innerHTML ='],
                'php' => 'Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.',
                'scripts' => 'scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.',
                'forms' => 'Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.',
                'svg' => 'SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.',
                'remote_assets' => 'Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın.',
            ],
            'output' => [
                'home' => 'index.html',
                'posts_listing' => 'notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)',
                'post' => '<slug>.html',
                'category' => 'kategori/<slug>.html',
                'not_found' => '404.html',
                'generated' => ['sitemap.xml', 'robots.txt'],
                'pages' => [
                    'theme_root_html' => 'Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.',
                    'template_document' => 'Tam HTML belge gövdesi; page.html gerektirmez.',
                    'template_page' => 'page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur.',
                ],
            ],
            'rules' => [
                'templates_own_document_skeleton' => true,
                'blocks_no_document_skeleton' => true,
                'blocks_db_first' => true,
                'raw_blocks_syntax' => '{{{ blocks.<rol> }}}',
                'mustache' => [
                    'escaped' => '{{ var }}',
                    'raw' => '{{{ var }}}',
                    'loop' => '{{#key}}...{{/key}}',
                    'inverted' => '{{^key}}...{{/key}}',
                ],
                'page_title_is_seo_title' => true,
                'h1_variable' => 'page.h1',
                'links_only_to_generated_targets' => true,
                'asset_paths_relative' => true,
                'preview_js_disabled' => true,
                'prev_post_semantics' => 'prev_post = daha eski yazı; next_post = daha yeni yazı',
                'pagination' => 'posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır',
            ],
            'checklist' => [
                'ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.',
                'theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.',
                'Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.',
                'Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.',
                'Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.',
                'Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.',
                'Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.',
                'Limitler: ZIP <= ' . self::mb(ThemeValidator::MAX_ZIP_BYTES) . ', açılmış toplam <= ' . self::mb(ThemeValidator::MAX_TOTAL_SIZE) . ', tek dosya <= ' . self::mb(ThemeValidator::MAX_FILE_SIZE) . ', en fazla ' . ThemeValidator::MAX_FILE_COUNT . ' dosya, sıkıştırma oranı <= ' . ThemeValidator::MAX_RATIO . '.',
                'Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun.',
            ],
        ];
    }

    public static function json(): string
    {
        return json_encode(self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /** Kısa, modelin ve geliştiricinin okuyabileceği tek bakışta sözleşme özeti. */
    public static function llms(): string
    {
        $c = self::build();
        $lim = $c['limits'];
        $lines = [
            '# HayOS Theme Contract',
            '',
            '> HayOS mini-CMS tema ZIP sözleşmesi. Sürüm: v' . self::CONTRACT_VERSION . '. Kaynak: ThemeValidator + FormPolicy + ThemePublisher.',
            '',
            '## Zorunlu dosyalar',
            '- ' . implode(', ', $c['files']['required']),
            '- İsteğe bağlı: `page.html`, `blocks/*.html` (' . implode(', ', $c['manifest']['block_roles']) . '), `assets/*`, `preview.png`.',
            '',
            '## Limitler',
            '- ZIP <= ' . self::mb($lim['zip_bytes']) . '; açılmış toplam <= ' . self::mb($lim['expanded_bytes']) . '; tek dosya <= ' . self::mb($lim['single_file_bytes']) . '; <= ' . $lim['file_count'] . ' dosya; sıkıştırma oranı <= ' . $lim['compression_ratio'] . '.',
            '',
            '## theme.json',
            '- Zorunlu alanlar: `' . implode('`, `', $c['manifest']['required_keys']) . '`.',
            '- İzinli anahtarlar: `' . implode('`, `', $c['manifest']['allowed_keys']) . '`.',
            '- Motorlar: `' . implode('`, `', $c['engines']) . '`. `engine=php` için `php_enabled:true`, `engine=raw` için `php_enabled:false`.',
            '- Zorunlu şablon rolleri: `' . implode('`, `', $c['manifest']['required_template_roles']) . '`; isteğe bağlı: `' . implode('`, `', $c['manifest']['optional_template_roles']) . '`.',
            '- `supports`: `' . implode('`, `', $c['manifest']['allowed_supports']) . '`.',
            '- Blok rolleri: `' . implode('`, `', $c['manifest']['block_roles']) . '`.',
            '',
            '## Şablon kuralları',
            '- Şablonlar tam HTML iskeleti taşır; bloklar yalnızca bölüm içeriğidir ve `{{{ blocks.<rol> }}}` ile çağrılır.',
            '- Escape: `{{ var }}`; izinli raw değişkenler: `' . implode('`, `', $c['raw_vars']) . '`.',
            '- SEO başlığı `page.title`, görünür başlık `page.h1`; `page.title` H1 olarak kullanılmaz.',
            '- Yalnızca gerçekten üretilecek hedeflere bağlantı ver: `index.html`, `notlar.html` (varsayılan arşiv adresi; `{{ site.posts_url }}` güncel adresi verir), `{{ url }}`, `kategori/<slug>.html` ve panelde kayıtlı sayfalar.',
            '',
            '## Güvenlik',
            '- Harici CDN/JS/CSS yok; istisna: Google Fonts (`' . implode('`, `', $c['security']['allowed_external_hosts']) . '`).',
            '- Formlar: `method="post"` ve yalnızca `' . implode('`, `', $c['security']['allowed_form_actions']) . '`.',
            '- `scripts_enabled:false` iken `.js` ve aktif `<script>` yasak (JSON-LD serbest).',
            '- JS içinde yasak: `' . implode('`, `', $c['security']['unsafe_js']) . '`.',
            '- SVG dosyası ve `' . implode('`, `', $c['files']['forbidden_extensions']) . '` uzantıları yasak.',
            '- PHP yalnızca `engine=php` + `php_enabled:true` ile kabul edilir.',
            '',
            '## Çıktı',
            '- Ana sayfa `index.html`; yazı listesi `notlar.html` (varsayılan; `settings.posts_page_slug` veya başlıktan türetilir); yazı `<slug>.html`; kategori `kategori/<slug>.html`; `404.html`, `sitemap.xml`, `robots.txt`.',
            '- Ek sayfalar: tema kökü `.html` (document olarak içe alınır) veya `template=page` + `page.html`.',
            '',
            '## AI kontrol listesi',
            ...array_map(static fn(string $item): string => '- ' . $item, $c['checklist']),
            '',
            'Tam makine okunur sözleşme: `theme-contract.json` (sürüm v' . self::CONTRACT_VERSION . ').',
            '',
        ];
        return implode("\n", $lines);
    }

    private static function mb(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / (1024 * 1024), 1, '.', ''), '0'), '.') . ' MB';
    }

    public static function roadmapPrompt(): string
    {
        $contract = self::json();
        $version = self::CONTRACT_VERSION;
        return <<<PROMPT
Sen bir HayOS mini-CMS tema geliştiricisisin. Benim için HayOS altyapısına uyumlu, sıfırdan, modern, responsive ve hızlı bir site teması tasarlayacaksın.

Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tasarım yönü: <istediğin estetik; boş bırakırsan modern ve temiz bir konsept seç>
Tema motoru: <mustache / raw / php>
Dil: <tr / en / diğer>
Logo/favicon: <kullanıcı sağladıysa yolu veya "panelden gelecek">
Sayfalar: <üretilecek ek sayfalar; yoksa boş>

## Bağlayıcı sözleşme (theme-contract.json v{$version})
Aşağıdaki JSON, HayOS ThemeValidator'dan üretilmiştir. Bir çelişki olursa bu sözleşme ve validator kazanır; sözleşmede olmayan manifest alanı, uzantı veya raw değişken kullanma.

```json
{$contract}
```

## Çalışma sırası
1. Konsept: renk paleti, tipografi, layout ve boşluk düzenini CSS custom properties ile belirle.
2. Dosya yapısını kur: theme.json, şablonlar, blocks/, assets/, preview.png.
3. theme.json'u sözleşmedeki şemayla doldur; motor, zorunlu şablonlar ve blokları doğru yaz.
4. Şablonları tam HTML belge iskeletiyle yaz: index.html, posts.html, post.html, 404.html; gerekiyorsa page.html ve templates.page.
5. Tekrar eden bölümleri blocks/ altına al: header, hero, features, content, cta, testimonials, contact, footer. Blok dosyalarında DOCTYPE, html, head, body veya main iskeleti olmaz; bloklar şablonda `{{{ blocks.<rol> }}}` ile çağrılır.
6. CSS, font ve görselleri assets/ altına koy; sayfada referans verdiğin her dosyanın ZIP içinde gerçekten bulunduğundan emin ol.
7. Mustache değişkenlerini sözleşmeye göre kullan; SEO başlığı için `page.title`, görünür H1 için `page.h1` kullan. Raw çıktıyı yalnızca izinli raw değişkenlerde kullan.
8. Menü ve footer'da yalnızca gerçekten üretilecek hedeflere link ver: `index.html`, `notlar.html` (varsayılan arşiv adresi; `{{ site.posts_url }}` güncel adresi verir), `{{ url }}` yazıları, `kategori/<slug>.html` ve panelde içeriği kayıtlı ek sayfalar.
9. Güvenlik ve boyut sözleşmesini kontrol et: harici CDN/JS/CSS yok (Google Fonts istisna), formlar yalnızca izinli /api uçlarına POST, PHP yalnızca engine=php + php_enabled, SVG dosyası yok.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver. Açıklama yerine dosyaları eksiksiz üret; build scripti, node_modules, README, .env veya yalan görsel yolu ekleme.

## Yayın davranışı
- posts.html -> posts_page_slug (varsayılan notlar.html) olarak yayınlanır; yazılar <slug>.html; kategoriler kategori/<slug>.html olur.
- Bloklar DB-first çalışır: panelde düzenlenen blok içeriği tema dosyasındaki varsayılanı geçersiz kılmaz, önce DB okunur. Tema dosyaları sadece başlangıç varsayılanıdır.
- Önizleme JavaScript kapalıdır; animasyon ve içerik JS'e bağımlı olmadan görünür olmalı, JS yalnızca iyileştirme katmanı olmalıdır.
- Ek sayfalar için `template=document` tam HTML belge, `template=page` ise page.html + kısmi gövde kullanır.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: `theme.json`, `index.html`, `posts.html`, `post.html`, `404.html`, gerekiyorsa `page.html`, `blocks/*.html`, `assets/**`, `preview.png`.
PROMPT;
    }

    public static function migrationPrompt(): string
    {
        $contract = self::json();
        $version = self::CONTRACT_VERSION;
        return <<<PROMPT
Sen bir HayOS mini-CMS tema geliştiricisisin. Sana verilen mevcut HTML/CSS/JS temasını görünümünü koruyarak HayOS altyapısına uyumlu bir temaya dönüştüreceksin.

Mevcut tema kaynağı: <index.html, CSS, JS, görseller ve varsa theme.json dosyalarını buraya yapıştır veya ekle>
Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tema motoru: <mustache / raw / php>
Korunacak özellikler: <menü, slider, galeri, açık/koyu tema, TR/EN, form vb.>

## Bağlayıcı sözleşme (theme-contract.json v{$version})
Aşağıdaki JSON HayOS'un gerçek doğrulayıcı kurallarından üretilmiştir. Çelişki durumunda bu sözleşme geçerlidir.

```json
{$contract}
```

## Dönüşüm sırası
1. Görünümü koru: layout, renkler, tipografi ve boşluklar birebir kalmalı; sadece HayOS sözleşmesine uymayan kısımları dönüştür.
2. Statik içeriği uygun Mustache değişkenlerine bağla (motor mustache ise): site bilgileri, sayfa başlığı, yazı listesi, yazı detayı, menü ve footer.
3. Tekrar eden bölümleri blocks/ altına ayır: header, hero, features, content, cta, testimonials, contact, footer. Bloklar yalnızca bölüm içeriğidir; iskeleti şablon taşır.
4. Sayfaları ayır: index.html, posts.html, post.html, 404.html; CMS sayfaları gerekiyorsa page.html ve templates.page ekle. Ek statik sayfaları tema köküne .html olarak koy.
5. Tüm CSS, JS, font ve görselleri assets/css, assets/js, assets/fonts, assets/images altına taşı; relative yollar kullan. Dış CDN ve uzak kaynakları kaldır; Google Fonts serbesttir.
6. Mevcut formları `method="post"` ve izinli `/api/contact`, `/api/subscribe` veya `/api/comments` action'larına çevir; mailto ile açılan formları gerçek POST formuna dönüştür.
7. theme.json'u sözleşmedeki şemaya göre yaz: schema_version, ad, slug, version, engine, supports, gerekli templates, blocks, assets, scripts_enabled/php_enabled.
8. Her `<img>`, `<a>`, `<link>` ve CSS `url()` hedefinin ZIP içinde gerçekten var olduğunu veya ana sayfada tanımlı bir anchor olduğunu doğrula. Uydurma görsel yolu bırakma.
9. Sözleşmeyi doğrula: izinli olmayan manifest alanı, uzantı, raw değişken, harici kaynak, tehlikeli JS (eval/new Function/document.write/innerHTML) veya geçersiz form kalmasın.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver; build scripti, node_modules, README, .env veya paket dışı dosya ekleme.

## Korunması gerekenler
- Önizleme JavaScript kapalıdır; içerik ve tasarım JS çalışmadan da görünür olmalıdır. JS varsa yalnızca iyileştirme katmanı olarak kalsın.
- Bloklar DB-first yönetilir; panelde düzenlenen blok tema dosyasındaki varsayılanı geçersiz kılmaz, varsayılanı üretmek yeterlidir.
- TR/EN gibi bir istemci dili seçici varsa `data-t`/`data-r` anahtarlarını, sözlük dosyasını ve localStorage'ı güvenli şekilde koru; JS kapalıyken varsayılan dil görünür kalsın.
- `page.title` SEO başlığıdır; görünür H1 için `page.h1` kullan.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: `theme.json`, `index.html`, `posts.html`, `post.html`, `404.html`, gerekiyorsa `page.html`, `blocks/*.html`, `assets/**`, `preview.png`.
PROMPT;
    }

    public static function checklistPrompt(): string
    {
        $c = self::build();
        $version = self::CONTRACT_VERSION;
        $requiredFiles = implode(', ', $c['files']['required']);
        $requiredRoles = implode(', ', $c['manifest']['required_template_roles']);
        $blockRoles = implode(', ', $c['manifest']['block_roles']);
        $rawVars = implode(', ', $c['raw_vars']);
        $forms = implode(', ', $c['security']['allowed_form_actions']);
        $engines = implode('|', $c['engines']);
        $supports = implode('|', $c['manifest']['allowed_supports']);
        $limits = 'ZIP <= ' . self::mb($c['limits']['zip_bytes'])
            . ', açılmış toplam <= ' . self::mb($c['limits']['expanded_bytes'])
            . ', tek dosya <= ' . self::mb($c['limits']['single_file_bytes'])
            . ', en fazla ' . $c['limits']['file_count'] . ' dosya';
        return <<<PROMPT
Sen HayOS mini-CMS teması üreten bir asistansın. Aşağıdaki kompakt kontrol listesine ve theme-contract.json v{$version} sözleşmesine harfiyen uy.

## AI'a ver (kompakt kontrol listesi)
- Çıktı: ZIP'lenebilir tek klasör; `{$requiredFiles}`, gerekiyorsa `page.html`, `blocks/*.html`, `assets/**`, `preview.png`. Build scripti, README, node_modules ve .env ekleme.
- theme.json: `schema_version: 1`, `name`, `slug` (kebab-case), `version` (semver), `engine` (`{$engines}`), `supports` (`{$supports}`), zorunlu `templates` (`{$requiredRoles}`), `blocks`, `assets`, `scripts_enabled`, `php_enabled`.
- Şablonlar tam HTML iskeleti taşır. `blocks/*.html` yalnızca bölüm içeriğidir; DOCTYPE, html, head, body, main koyma. Bloklar `{{{ blocks.<rol> }}}` ile çağrılır.
- Blok rolleri: `{$blockRoles}`.
- Değişken adları: `{{ site.* }}`, `{{ page.* }}`, `{{ post.* }}`, listeler `{{#posts}}`, `{{#navigation}}`, `{{#category_pages}}`, `{{#related_posts}}`, sayfalama `{{#pagination}}`.
- Raw çıktı yalnızca: `{$rawVars}`. Diğerleri `{{ }}` escape'li kullanılır.
- SEO başlığı `{{ page.title }}`, görünür H1 `{{ page.h1 }}`; bunları karıştırma.
- Yalnızca gerçekten üretilecek hedeflere link ver: `index.html`, `notlar.html` (varsayılan arşiv adresi; `{{ site.posts_url }}` güncel adresi verir), `{{ url }}`, `kategori/<slug>.html`, panelde kayıtlı ek sayfalar. Kendi uydurduğun sayfa dosyalarına link verme.
- Görsel/CSS/JS/font yolları `assets/...` altında relative olsun; her referansın ZIP içinde gerçekten var olduğunu doğrula. `assets/logo.png` gibi vermediğin dosyaya link verme.
- Harici CDN/JS/CSS yok (Google Fonts istisna). Formlar yalnızca `method="post"` ve `{$forms}` action'ı ile olur. `mailto:` formu çevirme; düğme/link yap.
- `scripts_enabled:false` iken `.js` ve aktif `<script>` yasak (JSON-LD serbest). JS içinde `eval(`, `new Function(`, `document.write(`, `.innerHTML =` yasak. SVG dosyası ve PHP yalnızca `engine=php` + `php_enabled:true` ile.
- Limitler: {$limits}. Logo, ikon ve görselleri paket içine koy; optimize et.
- Önizleme JavaScript kapalıdır; içerik/JS'siz görünür olmalı, animasyonlar ilerlemeli (progressive) olmalı.
- Çıktıda sadece dosyaları ver; açıklama veya kod bloğu dışı ekleme yapma. Tam sözleşme: `theme-contract.json` v{$version}.
PROMPT;
    }

    /** Panelin import ettiği otomatik üretilen TS modülü. */
    public static function tsPromptsModule(): string
    {
        $data = [
            'THEME_CONTRACT_VERSION' => self::CONTRACT_VERSION,
            'THEME_CONTRACT_JSON' => self::json(),
            'THEME_LLMS_TEXT' => self::llms(),
            'THEME_ROADMAP_PROMPT' => self::roadmapPrompt(),
            'THEME_MIGRATION_PROMPT' => self::migrationPrompt(),
            'THEME_CHECKLIST_PROMPT' => self::checklistPrompt(),
        ];
        $out = "// AUTO-GENERATED by scripts/build-theme-contract.php. Do not edit by hand.\n\n";
        foreach ($data as $name => $value) {
            $js = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $out .= "export const {$name} = {$js}\n";
        }
        return $out;
    }
}