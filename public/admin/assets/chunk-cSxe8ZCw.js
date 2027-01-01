import{a as e,c as t,o as n,r}from"./chunk-BXB-gdWY.js";import{H as i,S as a,a as o,h as s,i as c,l,m as u,n as d,o as f,p,r as m,u as h}from"./chunk-DB_fPM7H.js";import{t as g}from"./chunk-pECA7gFg.js";import{a as _,c as v,i as y,l as b,n as ee,o as te,r as ne,s as re,t as ie}from"./chunk-CU9MBJ5L.js";import{i as x,n as S,r as C,t as w}from"./chunk-Tb3hfSPW.js";import{t as ae}from"./chunk-Ea5EHxbX.js";import{t as T}from"./chunk-DelFc1_4.js";import{t as E}from"./chunk-CkzqqfJC.js";import{t as D}from"./chunk-CZpY5baX.js";import{t as oe}from"./chunk-CuzYOAwC.js";import{t as se}from"./chunk-CXUYHidz.js";import{t as O}from"./chunk-BoYf-ntv.js";import{t as k}from"./chunk-DbYksrkO.js";import{B as A,D as j,E as M,R as N,T as P,U as F,c as I,d as L,g as R,h as z,l as B,m as V,p as H,u as U,x as ce,z as W}from"./app-DBb7whtI.js";import{i as le,n as ue,o as de,t as fe}from"./chunk-CW55Y4Jp.js";var G={name:`arrow-up-down`,size:24,node:[[`path`,{d:`m21 16-4 4-4-4`,key:`f6ql7i`}],[`path`,{d:`M17 20V4`,key:`1ejh1v`}],[`path`,{d:`m3 8 4-4 4 4`,key:`11wl7u`}],[`path`,{d:`M7 4v16`,key:`1glfcx`}]]};G.node;var pe=s(G),K={name:`clipboard`,size:24,node:[[`rect`,{width:`8`,height:`4`,x:`8`,y:`2`,rx:`1`,ry:`1`,key:`tgr4d6`}],[`path`,{d:`M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2`,key:`116196`}]]};K.node;var q=s(K),me={name:`repeat-2`,size:24,node:[[`path`,{d:`m2 9 3-3 3 3`,key:`1ltn5i`}],[`path`,{d:`M13 18H7a2 2 0 0 1-2-2V6`,key:`1r6tfw`}],[`path`,{d:`m22 15-3 3-3-3`,key:`4rnwn2`}],[`path`,{d:`M11 6h6a2 2 0 0 1 2 2v10`,key:`2f72bc`}]]};me.node;var J=s(me),Y=t(n(),1),X=`{
    "contract": "hayos-theme",
    "contract_version": 1,
    "source_of_truth": "ThemeValidator + FormPolicy + ThemePublisher output rules",
    "schema_versions": [
        1
    ],
    "engines": [
        "mustache",
        "raw",
        "php"
    ],
    "limits": {
        "zip_bytes": 10485760,
        "expanded_bytes": 52428800,
        "single_file_bytes": 10485760,
        "file_count": 500,
        "compression_ratio": 100,
        "remote_vendor_file_bytes": 2097152,
        "remote_vendor_total_bytes": 10485760,
        "remote_vendor_redirects": 3
    },
    "files": {
        "required": [
            "theme.json",
            "index.html",
            "posts.html",
            "post.html",
            "404.html"
        ],
        "allowed_extensions": [
            "html",
            "css",
            "js",
            "json",
            "php",
            "xml",
            "txt",
            "png",
            "jpg",
            "jpeg",
            "webp",
            "gif",
            "ico",
            "woff",
            "woff2"
        ],
        "php_extensions": [
            "php",
            "php3",
            "php4",
            "php5",
            "phtml",
            "phar"
        ],
        "forbidden_extensions": [
            "cgi",
            "pl",
            "py",
            "pyc",
            "pyo",
            "sh",
            "bash",
            "zsh",
            "ksh",
            "exe",
            "dll",
            "so",
            "dylib",
            "bin",
            "elf",
            "o",
            "a",
            "htaccess",
            "htpasswd",
            "user.ini",
            "env"
        ],
        "forbidden_basenames": [
            ".htaccess",
            ".htpasswd",
            ".user.ini",
            ".env",
            "nginx.conf",
            "httpd.conf",
            ".gitignore",
            ".gitattributes",
            "composer.json",
            "composer.lock",
            "package.json",
            "dockerfile",
            "docker-compose.yml",
            "makefile"
        ]
    },
    "manifest": {
        "allowed_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "author",
            "description",
            "templates",
            "blocks",
            "assets",
            "engine",
            "scripts_enabled",
            "php_enabled",
            "preview_image",
            "supports",
            "appearance"
        ],
        "required_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "templates"
        ],
        "required_template_roles": [
            "home",
            "posts",
            "post",
            "not_found"
        ],
        "optional_template_roles": [
            "page"
        ],
        "block_roles": [
            "header",
            "hero",
            "features",
            "content",
            "cta",
            "testimonials",
            "contact",
            "footer"
        ],
        "allowed_supports": [
            "home",
            "pages",
            "posts",
            "categories"
        ],
        "flags": {
            "scripts_enabled": "true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır",
            "php_enabled": "engine=php için true; engine=raw için false; varsayılan false"
        },
        "appearance": {
            "keys": [
                "cookie",
                "attr",
                "values"
            ],
            "attr_pattern": "data-[a-z0-9-]{1,32}",
            "cookie_pattern": "[A-Za-z0-9_]{1,32}"
        },
        "example": {
            "schema_version": 1,
            "name": "Tema Adı",
            "slug": "tema-adi",
            "version": "1.0.0",
            "author": "Geliştirici",
            "description": "Kısa tema açıklaması",
            "preview_image": "preview.png",
            "engine": "mustache",
            "supports": [
                "home",
                "pages",
                "posts",
                "categories"
            ],
            "templates": {
                "home": "index.html",
                "posts": "posts.html",
                "post": "post.html",
                "not_found": "404.html",
                "page": "page.html"
            },
            "blocks": {
                "header": "blocks/header.html",
                "hero": "blocks/hero.html",
                "features": "blocks/features.html",
                "content": "blocks/content.html",
                "cta": "blocks/cta.html",
                "testimonials": "blocks/testimonials.html",
                "contact": "blocks/contact.html",
                "footer": "blocks/footer.html"
            },
            "assets": [
                "assets/css/style.css"
            ],
            "scripts_enabled": false,
            "php_enabled": false
        }
    },
    "variables": {
        "site": [
            "site.name",
            "site.description",
            "site.domain",
            "site.language",
            "site.logo",
            "site.favicon",
            "site.theme_color",
            "site.author.name",
            "site.author.bio",
            "site.author.avatar",
            "site.email",
            "site.phone",
            "site.location",
            "site.social.x",
            "site.social.linkedin",
            "site.social.instagram",
            "site.ga_id",
            "site.posts_page_title",
            "site.posts_page_subtitle",
            "site.posts_page_description",
            "site.posts_path",
            "site.posts_url"
        ],
        "page": [
            "page.title",
            "page.h1",
            "page.subtitle",
            "page.description",
            "page.canonical",
            "page.language",
            "page.slug",
            "page.body",
            "page.intro",
            "page.faq_html",
            "page.json_ld"
        ],
        "post": [
            "post.id",
            "post.slug",
            "post.url",
            "post.title",
            "post.description",
            "post.summary",
            "post.cover_image",
            "post.cover_alt",
            "post.category",
            "post.published_at",
            "post.published_at_formatted",
            "post.reading_minutes",
            "post.body_html",
            "post.faq_html",
            "post.json_ld",
            "post.prev_post",
            "post.next_post"
        ],
        "lists": [
            "posts",
            "categories",
            "navigation",
            "related_posts",
            "category_pages",
            "assets",
            "pagination",
            "breadcrumb",
            "menu:<location>"
        ]
    },
    "raw_vars": [
        "post.body",
        "post.body_html",
        "post.faq",
        "post.faq_html",
        "post.json_ld",
        "page.body",
        "page.faq",
        "page.faq_html",
        "page.intro",
        "page.json_ld",
        "blocks.header",
        "blocks.hero",
        "blocks.features",
        "blocks.content",
        "blocks.cta",
        "blocks.testimonials",
        "blocks.contact",
        "blocks.footer"
    ],
    "security": {
        "allowed_external_hosts": [
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        ],
        "allowed_form_actions": [
            "/api/contact",
            "/api/subscribe",
            "/api/comments"
        ],
        "forbidden_template_tags": [
            "iframe",
            "object",
            "embed",
            "base",
            "meta refresh"
        ],
        "forbidden_url_schemes": [
            "javascript:",
            "vbscript:",
            "data:text/html"
        ],
        "unsafe_js": [
            "eval(",
            "new Function(",
            "document.write(",
            ".innerHTML ="
        ],
        "php": "Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.",
        "scripts": "scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.",
        "forms": "Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.",
        "svg": "SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.",
        "remote_assets": "Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın."
    },
    "output": {
        "home": "index.html",
        "posts_listing": "notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)",
        "post": "<slug>.html",
        "category": "kategori/<slug>.html",
        "not_found": "404.html",
        "generated": [
            "sitemap.xml",
            "robots.txt"
        ],
        "pages": {
            "theme_root_html": "Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.",
            "template_document": "Tam HTML belge gövdesi; page.html gerektirmez.",
            "template_page": "page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur."
        }
    },
    "rules": {
        "templates_own_document_skeleton": true,
        "blocks_no_document_skeleton": true,
        "blocks_db_first": true,
        "raw_blocks_syntax": "{{{ blocks.<rol> }}}",
        "mustache": {
            "escaped": "{{ var }}",
            "raw": "{{{ var }}}",
            "loop": "{{#key}}...{{/key}}",
            "inverted": "{{^key}}...{{/key}}"
        },
        "page_title_is_seo_title": true,
        "h1_variable": "page.h1",
        "links_only_to_generated_targets": true,
        "asset_paths_relative": true,
        "preview_js_disabled": true,
        "prev_post_semantics": "prev_post = daha eski yazı; next_post = daha yeni yazı",
        "pagination": "posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır"
    },
    "checklist": [
        "ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.",
        "theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.",
        "Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.",
        "Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.",
        "Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.",
        "Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.",
        "Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.",
        "Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.",
        "Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun."
    ]
}
`,he='# HayOS Theme Contract\n\n> HayOS mini-CMS tema ZIP sözleşmesi. Sürüm: v1. Kaynak: ThemeValidator + FormPolicy + ThemePublisher.\n\n## Zorunlu dosyalar\n- theme.json, index.html, posts.html, post.html, 404.html\n- İsteğe bağlı: `page.html`, `blocks/*.html` (header, hero, features, content, cta, testimonials, contact, footer), `assets/*`, `preview.png`.\n\n## Limitler\n- ZIP <= 10 MB; açılmış toplam <= 50 MB; tek dosya <= 10 MB; <= 500 dosya; sıkıştırma oranı <= 100.\n\n## theme.json\n- Zorunlu alanlar: `schema_version`, `name`, `slug`, `version`, `templates`.\n- İzinli anahtarlar: `schema_version`, `name`, `slug`, `version`, `author`, `description`, `templates`, `blocks`, `assets`, `engine`, `scripts_enabled`, `php_enabled`, `preview_image`, `supports`, `appearance`.\n- Motorlar: `mustache`, `raw`, `php`. `engine=php` için `php_enabled:true`, `engine=raw` için `php_enabled:false`.\n- Zorunlu şablon rolleri: `home`, `posts`, `post`, `not_found`; isteğe bağlı: `page`.\n- `supports`: `home`, `pages`, `posts`, `categories`.\n- Blok rolleri: `header`, `hero`, `features`, `content`, `cta`, `testimonials`, `contact`, `footer`.\n\n## Şablon kuralları\n- Şablonlar tam HTML iskeleti taşır; bloklar yalnızca bölüm içeriğidir ve `{{{ blocks.<rol> }}}` ile çağrılır.\n- Escape: `{{ var }}`; izinli raw değişkenler: `post.body`, `post.body_html`, `post.faq`, `post.faq_html`, `post.json_ld`, `page.body`, `page.faq`, `page.faq_html`, `page.intro`, `page.json_ld`, `blocks.header`, `blocks.hero`, `blocks.features`, `blocks.content`, `blocks.cta`, `blocks.testimonials`, `blocks.contact`, `blocks.footer`.\n- SEO başlığı `page.title`, görünür başlık `page.h1`; `page.title` H1 olarak kullanılmaz.\n- Yalnızca gerçekten üretilecek hedeflere bağlantı ver: `index.html`, `notlar.html` (varsayılan arşiv adresi; `{{ site.posts_url }}` güncel adresi verir), `{{ url }}`, `kategori/<slug>.html` ve panelde kayıtlı sayfalar.\n\n## Güvenlik\n- Harici CDN/JS/CSS yok; istisna: Google Fonts (`fonts.googleapis.com`, `fonts.gstatic.com`).\n- Formlar: `method="post"` ve yalnızca `/api/contact`, `/api/subscribe`, `/api/comments`.\n- `scripts_enabled:false` iken `.js` ve aktif `<script>` yasak (JSON-LD serbest).\n- JS içinde yasak: `eval(`, `new Function(`, `document.write(`, `.innerHTML =`.\n- SVG dosyası ve `cgi`, `pl`, `py`, `pyc`, `pyo`, `sh`, `bash`, `zsh`, `ksh`, `exe`, `dll`, `so`, `dylib`, `bin`, `elf`, `o`, `a`, `htaccess`, `htpasswd`, `user.ini`, `env` uzantıları yasak.\n- PHP yalnızca `engine=php` + `php_enabled:true` ile kabul edilir.\n\n## Çıktı\n- Ana sayfa `index.html`; yazı listesi `notlar.html` (varsayılan; `settings.posts_page_slug` veya başlıktan türetilir); yazı `<slug>.html`; kategori `kategori/<slug>.html`; `404.html`, `sitemap.xml`, `robots.txt`.\n- Ek sayfalar: tema kökü `.html` (document olarak içe alınır) veya `template=page` + `page.html`.\n\n## AI kontrol listesi\n- ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.\n- theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.\n- Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.\n- Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.\n- Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.\n- Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.\n- Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.\n- Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.\n- Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun.\n\nTam makine okunur sözleşme: `theme-contract.json` (sürüm v1).\n',Z=`Sen bir HayOS mini-CMS tema geliştiricisisin. Benim için HayOS altyapısına uyumlu, sıfırdan, modern, responsive ve hızlı bir site teması tasarlayacaksın.

Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tasarım yönü: <istediğin estetik; boş bırakırsan modern ve temiz bir konsept seç>
Tema motoru: <mustache / raw / php>
Dil: <tr / en / diğer>
Logo/favicon: <kullanıcı sağladıysa yolu veya "panelden gelecek">
Sayfalar: <üretilecek ek sayfalar; yoksa boş>

## Bağlayıcı sözleşme (theme-contract.json v1)
Aşağıdaki JSON, HayOS ThemeValidator'dan üretilmiştir. Bir çelişki olursa bu sözleşme ve validator kazanır; sözleşmede olmayan manifest alanı, uzantı veya raw değişken kullanma.

\`\`\`json
{
    "contract": "hayos-theme",
    "contract_version": 1,
    "source_of_truth": "ThemeValidator + FormPolicy + ThemePublisher output rules",
    "schema_versions": [
        1
    ],
    "engines": [
        "mustache",
        "raw",
        "php"
    ],
    "limits": {
        "zip_bytes": 10485760,
        "expanded_bytes": 52428800,
        "single_file_bytes": 10485760,
        "file_count": 500,
        "compression_ratio": 100,
        "remote_vendor_file_bytes": 2097152,
        "remote_vendor_total_bytes": 10485760,
        "remote_vendor_redirects": 3
    },
    "files": {
        "required": [
            "theme.json",
            "index.html",
            "posts.html",
            "post.html",
            "404.html"
        ],
        "allowed_extensions": [
            "html",
            "css",
            "js",
            "json",
            "php",
            "xml",
            "txt",
            "png",
            "jpg",
            "jpeg",
            "webp",
            "gif",
            "ico",
            "woff",
            "woff2"
        ],
        "php_extensions": [
            "php",
            "php3",
            "php4",
            "php5",
            "phtml",
            "phar"
        ],
        "forbidden_extensions": [
            "cgi",
            "pl",
            "py",
            "pyc",
            "pyo",
            "sh",
            "bash",
            "zsh",
            "ksh",
            "exe",
            "dll",
            "so",
            "dylib",
            "bin",
            "elf",
            "o",
            "a",
            "htaccess",
            "htpasswd",
            "user.ini",
            "env"
        ],
        "forbidden_basenames": [
            ".htaccess",
            ".htpasswd",
            ".user.ini",
            ".env",
            "nginx.conf",
            "httpd.conf",
            ".gitignore",
            ".gitattributes",
            "composer.json",
            "composer.lock",
            "package.json",
            "dockerfile",
            "docker-compose.yml",
            "makefile"
        ]
    },
    "manifest": {
        "allowed_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "author",
            "description",
            "templates",
            "blocks",
            "assets",
            "engine",
            "scripts_enabled",
            "php_enabled",
            "preview_image",
            "supports",
            "appearance"
        ],
        "required_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "templates"
        ],
        "required_template_roles": [
            "home",
            "posts",
            "post",
            "not_found"
        ],
        "optional_template_roles": [
            "page"
        ],
        "block_roles": [
            "header",
            "hero",
            "features",
            "content",
            "cta",
            "testimonials",
            "contact",
            "footer"
        ],
        "allowed_supports": [
            "home",
            "pages",
            "posts",
            "categories"
        ],
        "flags": {
            "scripts_enabled": "true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır",
            "php_enabled": "engine=php için true; engine=raw için false; varsayılan false"
        },
        "appearance": {
            "keys": [
                "cookie",
                "attr",
                "values"
            ],
            "attr_pattern": "data-[a-z0-9-]{1,32}",
            "cookie_pattern": "[A-Za-z0-9_]{1,32}"
        },
        "example": {
            "schema_version": 1,
            "name": "Tema Adı",
            "slug": "tema-adi",
            "version": "1.0.0",
            "author": "Geliştirici",
            "description": "Kısa tema açıklaması",
            "preview_image": "preview.png",
            "engine": "mustache",
            "supports": [
                "home",
                "pages",
                "posts",
                "categories"
            ],
            "templates": {
                "home": "index.html",
                "posts": "posts.html",
                "post": "post.html",
                "not_found": "404.html",
                "page": "page.html"
            },
            "blocks": {
                "header": "blocks/header.html",
                "hero": "blocks/hero.html",
                "features": "blocks/features.html",
                "content": "blocks/content.html",
                "cta": "blocks/cta.html",
                "testimonials": "blocks/testimonials.html",
                "contact": "blocks/contact.html",
                "footer": "blocks/footer.html"
            },
            "assets": [
                "assets/css/style.css"
            ],
            "scripts_enabled": false,
            "php_enabled": false
        }
    },
    "variables": {
        "site": [
            "site.name",
            "site.description",
            "site.domain",
            "site.language",
            "site.logo",
            "site.favicon",
            "site.theme_color",
            "site.author.name",
            "site.author.bio",
            "site.author.avatar",
            "site.email",
            "site.phone",
            "site.location",
            "site.social.x",
            "site.social.linkedin",
            "site.social.instagram",
            "site.ga_id",
            "site.posts_page_title",
            "site.posts_page_subtitle",
            "site.posts_page_description",
            "site.posts_path",
            "site.posts_url"
        ],
        "page": [
            "page.title",
            "page.h1",
            "page.subtitle",
            "page.description",
            "page.canonical",
            "page.language",
            "page.slug",
            "page.body",
            "page.intro",
            "page.faq_html",
            "page.json_ld"
        ],
        "post": [
            "post.id",
            "post.slug",
            "post.url",
            "post.title",
            "post.description",
            "post.summary",
            "post.cover_image",
            "post.cover_alt",
            "post.category",
            "post.published_at",
            "post.published_at_formatted",
            "post.reading_minutes",
            "post.body_html",
            "post.faq_html",
            "post.json_ld",
            "post.prev_post",
            "post.next_post"
        ],
        "lists": [
            "posts",
            "categories",
            "navigation",
            "related_posts",
            "category_pages",
            "assets",
            "pagination",
            "breadcrumb",
            "menu:<location>"
        ]
    },
    "raw_vars": [
        "post.body",
        "post.body_html",
        "post.faq",
        "post.faq_html",
        "post.json_ld",
        "page.body",
        "page.faq",
        "page.faq_html",
        "page.intro",
        "page.json_ld",
        "blocks.header",
        "blocks.hero",
        "blocks.features",
        "blocks.content",
        "blocks.cta",
        "blocks.testimonials",
        "blocks.contact",
        "blocks.footer"
    ],
    "security": {
        "allowed_external_hosts": [
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        ],
        "allowed_form_actions": [
            "/api/contact",
            "/api/subscribe",
            "/api/comments"
        ],
        "forbidden_template_tags": [
            "iframe",
            "object",
            "embed",
            "base",
            "meta refresh"
        ],
        "forbidden_url_schemes": [
            "javascript:",
            "vbscript:",
            "data:text/html"
        ],
        "unsafe_js": [
            "eval(",
            "new Function(",
            "document.write(",
            ".innerHTML ="
        ],
        "php": "Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.",
        "scripts": "scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.",
        "forms": "Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.",
        "svg": "SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.",
        "remote_assets": "Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın."
    },
    "output": {
        "home": "index.html",
        "posts_listing": "notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)",
        "post": "<slug>.html",
        "category": "kategori/<slug>.html",
        "not_found": "404.html",
        "generated": [
            "sitemap.xml",
            "robots.txt"
        ],
        "pages": {
            "theme_root_html": "Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.",
            "template_document": "Tam HTML belge gövdesi; page.html gerektirmez.",
            "template_page": "page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur."
        }
    },
    "rules": {
        "templates_own_document_skeleton": true,
        "blocks_no_document_skeleton": true,
        "blocks_db_first": true,
        "raw_blocks_syntax": "{{{ blocks.<rol> }}}",
        "mustache": {
            "escaped": "{{ var }}",
            "raw": "{{{ var }}}",
            "loop": "{{#key}}...{{/key}}",
            "inverted": "{{^key}}...{{/key}}"
        },
        "page_title_is_seo_title": true,
        "h1_variable": "page.h1",
        "links_only_to_generated_targets": true,
        "asset_paths_relative": true,
        "preview_js_disabled": true,
        "prev_post_semantics": "prev_post = daha eski yazı; next_post = daha yeni yazı",
        "pagination": "posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır"
    },
    "checklist": [
        "ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.",
        "theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.",
        "Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.",
        "Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.",
        "Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.",
        "Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.",
        "Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.",
        "Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.",
        "Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun."
    ]
}

\`\`\`

## Çalışma sırası
1. Konsept: renk paleti, tipografi, layout ve boşluk düzenini CSS custom properties ile belirle.
2. Dosya yapısını kur: theme.json, şablonlar, blocks/, assets/, preview.png.
3. theme.json'u sözleşmedeki şemayla doldur; motor, zorunlu şablonlar ve blokları doğru yaz.
4. Şablonları tam HTML belge iskeletiyle yaz: index.html, posts.html, post.html, 404.html; gerekiyorsa page.html ve templates.page.
5. Tekrar eden bölümleri blocks/ altına al: header, hero, features, content, cta, testimonials, contact, footer. Blok dosyalarında DOCTYPE, html, head, body veya main iskeleti olmaz; bloklar şablonda \`{{{ blocks.<rol> }}}\` ile çağrılır.
6. CSS, font ve görselleri assets/ altına koy; sayfada referans verdiğin her dosyanın ZIP içinde gerçekten bulunduğundan emin ol.
7. Mustache değişkenlerini sözleşmeye göre kullan; SEO başlığı için \`page.title\`, görünür H1 için \`page.h1\` kullan. Raw çıktıyı yalnızca izinli raw değişkenlerde kullan.
8. Menü ve footer'da yalnızca gerçekten üretilecek hedeflere link ver: \`index.html\`, \`notlar.html\` (varsayılan arşiv adresi; \`{{ site.posts_url }}\` güncel adresi verir), \`{{ url }}\` yazıları, \`kategori/<slug>.html\` ve panelde içeriği kayıtlı ek sayfalar.
9. Güvenlik ve boyut sözleşmesini kontrol et: harici CDN/JS/CSS yok (Google Fonts istisna), formlar yalnızca izinli /api uçlarına POST, PHP yalnızca engine=php + php_enabled, SVG dosyası yok.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver. Açıklama yerine dosyaları eksiksiz üret; build scripti, node_modules, README, .env veya yalan görsel yolu ekleme.

## Yayın davranışı
- posts.html -> posts_page_slug (varsayılan notlar.html) olarak yayınlanır; yazılar <slug>.html; kategoriler kategori/<slug>.html olur.
- Bloklar DB-first çalışır: panelde düzenlenen blok içeriği tema dosyasındaki varsayılanı geçersiz kılmaz, önce DB okunur. Tema dosyaları sadece başlangıç varsayılanıdır.
- Önizleme JavaScript kapalıdır; animasyon ve içerik JS'e bağımlı olmadan görünür olmalı, JS yalnızca iyileştirme katmanı olmalıdır.
- Ek sayfalar için \`template=document\` tam HTML belge, \`template=page\` ise page.html + kısmi gövde kullanır.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: \`theme.json\`, \`index.html\`, \`posts.html\`, \`post.html\`, \`404.html\`, gerekiyorsa \`page.html\`, \`blocks/*.html\`, \`assets/**\`, \`preview.png\`.`,ge=`Sen bir HayOS mini-CMS tema geliştiricisisin. Sana verilen mevcut HTML/CSS/JS temasını görünümünü koruyarak HayOS altyapısına uyumlu bir temaya dönüştüreceksin.

Mevcut tema kaynağı: <index.html, CSS, JS, görseller ve varsa theme.json dosyalarını buraya yapıştır veya ekle>
Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tema motoru: <mustache / raw / php>
Korunacak özellikler: <menü, slider, galeri, açık/koyu tema, TR/EN, form vb.>

## Bağlayıcı sözleşme (theme-contract.json v1)
Aşağıdaki JSON HayOS'un gerçek doğrulayıcı kurallarından üretilmiştir. Çelişki durumunda bu sözleşme geçerlidir.

\`\`\`json
{
    "contract": "hayos-theme",
    "contract_version": 1,
    "source_of_truth": "ThemeValidator + FormPolicy + ThemePublisher output rules",
    "schema_versions": [
        1
    ],
    "engines": [
        "mustache",
        "raw",
        "php"
    ],
    "limits": {
        "zip_bytes": 10485760,
        "expanded_bytes": 52428800,
        "single_file_bytes": 10485760,
        "file_count": 500,
        "compression_ratio": 100,
        "remote_vendor_file_bytes": 2097152,
        "remote_vendor_total_bytes": 10485760,
        "remote_vendor_redirects": 3
    },
    "files": {
        "required": [
            "theme.json",
            "index.html",
            "posts.html",
            "post.html",
            "404.html"
        ],
        "allowed_extensions": [
            "html",
            "css",
            "js",
            "json",
            "php",
            "xml",
            "txt",
            "png",
            "jpg",
            "jpeg",
            "webp",
            "gif",
            "ico",
            "woff",
            "woff2"
        ],
        "php_extensions": [
            "php",
            "php3",
            "php4",
            "php5",
            "phtml",
            "phar"
        ],
        "forbidden_extensions": [
            "cgi",
            "pl",
            "py",
            "pyc",
            "pyo",
            "sh",
            "bash",
            "zsh",
            "ksh",
            "exe",
            "dll",
            "so",
            "dylib",
            "bin",
            "elf",
            "o",
            "a",
            "htaccess",
            "htpasswd",
            "user.ini",
            "env"
        ],
        "forbidden_basenames": [
            ".htaccess",
            ".htpasswd",
            ".user.ini",
            ".env",
            "nginx.conf",
            "httpd.conf",
            ".gitignore",
            ".gitattributes",
            "composer.json",
            "composer.lock",
            "package.json",
            "dockerfile",
            "docker-compose.yml",
            "makefile"
        ]
    },
    "manifest": {
        "allowed_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "author",
            "description",
            "templates",
            "blocks",
            "assets",
            "engine",
            "scripts_enabled",
            "php_enabled",
            "preview_image",
            "supports",
            "appearance"
        ],
        "required_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "templates"
        ],
        "required_template_roles": [
            "home",
            "posts",
            "post",
            "not_found"
        ],
        "optional_template_roles": [
            "page"
        ],
        "block_roles": [
            "header",
            "hero",
            "features",
            "content",
            "cta",
            "testimonials",
            "contact",
            "footer"
        ],
        "allowed_supports": [
            "home",
            "pages",
            "posts",
            "categories"
        ],
        "flags": {
            "scripts_enabled": "true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır",
            "php_enabled": "engine=php için true; engine=raw için false; varsayılan false"
        },
        "appearance": {
            "keys": [
                "cookie",
                "attr",
                "values"
            ],
            "attr_pattern": "data-[a-z0-9-]{1,32}",
            "cookie_pattern": "[A-Za-z0-9_]{1,32}"
        },
        "example": {
            "schema_version": 1,
            "name": "Tema Adı",
            "slug": "tema-adi",
            "version": "1.0.0",
            "author": "Geliştirici",
            "description": "Kısa tema açıklaması",
            "preview_image": "preview.png",
            "engine": "mustache",
            "supports": [
                "home",
                "pages",
                "posts",
                "categories"
            ],
            "templates": {
                "home": "index.html",
                "posts": "posts.html",
                "post": "post.html",
                "not_found": "404.html",
                "page": "page.html"
            },
            "blocks": {
                "header": "blocks/header.html",
                "hero": "blocks/hero.html",
                "features": "blocks/features.html",
                "content": "blocks/content.html",
                "cta": "blocks/cta.html",
                "testimonials": "blocks/testimonials.html",
                "contact": "blocks/contact.html",
                "footer": "blocks/footer.html"
            },
            "assets": [
                "assets/css/style.css"
            ],
            "scripts_enabled": false,
            "php_enabled": false
        }
    },
    "variables": {
        "site": [
            "site.name",
            "site.description",
            "site.domain",
            "site.language",
            "site.logo",
            "site.favicon",
            "site.theme_color",
            "site.author.name",
            "site.author.bio",
            "site.author.avatar",
            "site.email",
            "site.phone",
            "site.location",
            "site.social.x",
            "site.social.linkedin",
            "site.social.instagram",
            "site.ga_id",
            "site.posts_page_title",
            "site.posts_page_subtitle",
            "site.posts_page_description",
            "site.posts_path",
            "site.posts_url"
        ],
        "page": [
            "page.title",
            "page.h1",
            "page.subtitle",
            "page.description",
            "page.canonical",
            "page.language",
            "page.slug",
            "page.body",
            "page.intro",
            "page.faq_html",
            "page.json_ld"
        ],
        "post": [
            "post.id",
            "post.slug",
            "post.url",
            "post.title",
            "post.description",
            "post.summary",
            "post.cover_image",
            "post.cover_alt",
            "post.category",
            "post.published_at",
            "post.published_at_formatted",
            "post.reading_minutes",
            "post.body_html",
            "post.faq_html",
            "post.json_ld",
            "post.prev_post",
            "post.next_post"
        ],
        "lists": [
            "posts",
            "categories",
            "navigation",
            "related_posts",
            "category_pages",
            "assets",
            "pagination",
            "breadcrumb",
            "menu:<location>"
        ]
    },
    "raw_vars": [
        "post.body",
        "post.body_html",
        "post.faq",
        "post.faq_html",
        "post.json_ld",
        "page.body",
        "page.faq",
        "page.faq_html",
        "page.intro",
        "page.json_ld",
        "blocks.header",
        "blocks.hero",
        "blocks.features",
        "blocks.content",
        "blocks.cta",
        "blocks.testimonials",
        "blocks.contact",
        "blocks.footer"
    ],
    "security": {
        "allowed_external_hosts": [
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        ],
        "allowed_form_actions": [
            "/api/contact",
            "/api/subscribe",
            "/api/comments"
        ],
        "forbidden_template_tags": [
            "iframe",
            "object",
            "embed",
            "base",
            "meta refresh"
        ],
        "forbidden_url_schemes": [
            "javascript:",
            "vbscript:",
            "data:text/html"
        ],
        "unsafe_js": [
            "eval(",
            "new Function(",
            "document.write(",
            ".innerHTML ="
        ],
        "php": "Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.",
        "scripts": "scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.",
        "forms": "Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.",
        "svg": "SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.",
        "remote_assets": "Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın."
    },
    "output": {
        "home": "index.html",
        "posts_listing": "notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)",
        "post": "<slug>.html",
        "category": "kategori/<slug>.html",
        "not_found": "404.html",
        "generated": [
            "sitemap.xml",
            "robots.txt"
        ],
        "pages": {
            "theme_root_html": "Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.",
            "template_document": "Tam HTML belge gövdesi; page.html gerektirmez.",
            "template_page": "page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur."
        }
    },
    "rules": {
        "templates_own_document_skeleton": true,
        "blocks_no_document_skeleton": true,
        "blocks_db_first": true,
        "raw_blocks_syntax": "{{{ blocks.<rol> }}}",
        "mustache": {
            "escaped": "{{ var }}",
            "raw": "{{{ var }}}",
            "loop": "{{#key}}...{{/key}}",
            "inverted": "{{^key}}...{{/key}}"
        },
        "page_title_is_seo_title": true,
        "h1_variable": "page.h1",
        "links_only_to_generated_targets": true,
        "asset_paths_relative": true,
        "preview_js_disabled": true,
        "prev_post_semantics": "prev_post = daha eski yazı; next_post = daha yeni yazı",
        "pagination": "posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır"
    },
    "checklist": [
        "ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.",
        "theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.",
        "Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.",
        "Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.",
        "Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.",
        "Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.",
        "Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.",
        "Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.",
        "Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun."
    ]
}

\`\`\`

## Dönüşüm sırası
1. Görünümü koru: layout, renkler, tipografi ve boşluklar birebir kalmalı; sadece HayOS sözleşmesine uymayan kısımları dönüştür.
2. Statik içeriği uygun Mustache değişkenlerine bağla (motor mustache ise): site bilgileri, sayfa başlığı, yazı listesi, yazı detayı, menü ve footer.
3. Tekrar eden bölümleri blocks/ altına ayır: header, hero, features, content, cta, testimonials, contact, footer. Bloklar yalnızca bölüm içeriğidir; iskeleti şablon taşır.
4. Sayfaları ayır: index.html, posts.html, post.html, 404.html; CMS sayfaları gerekiyorsa page.html ve templates.page ekle. Ek statik sayfaları tema köküne .html olarak koy.
5. Tüm CSS, JS, font ve görselleri assets/css, assets/js, assets/fonts, assets/images altına taşı; relative yollar kullan. Dış CDN ve uzak kaynakları kaldır; Google Fonts serbesttir.
6. Mevcut formları \`method="post"\` ve izinli \`/api/contact\`, \`/api/subscribe\` veya \`/api/comments\` action'larına çevir; mailto ile açılan formları gerçek POST formuna dönüştür.
7. theme.json'u sözleşmedeki şemaya göre yaz: schema_version, ad, slug, version, engine, supports, gerekli templates, blocks, assets, scripts_enabled/php_enabled.
8. Her \`<img>\`, \`<a>\`, \`<link>\` ve CSS \`url()\` hedefinin ZIP içinde gerçekten var olduğunu veya ana sayfada tanımlı bir anchor olduğunu doğrula. Uydurma görsel yolu bırakma.
9. Sözleşmeyi doğrula: izinli olmayan manifest alanı, uzantı, raw değişken, harici kaynak, tehlikeli JS (eval/new Function/document.write/innerHTML) veya geçersiz form kalmasın.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver; build scripti, node_modules, README, .env veya paket dışı dosya ekleme.

## Korunması gerekenler
- Önizleme JavaScript kapalıdır; içerik ve tasarım JS çalışmadan da görünür olmalıdır. JS varsa yalnızca iyileştirme katmanı olarak kalsın.
- Bloklar DB-first yönetilir; panelde düzenlenen blok tema dosyasındaki varsayılanı geçersiz kılmaz, varsayılanı üretmek yeterlidir.
- TR/EN gibi bir istemci dili seçici varsa \`data-t\`/\`data-r\` anahtarlarını, sözlük dosyasını ve localStorage'ı güvenli şekilde koru; JS kapalıyken varsayılan dil görünür kalsın.
- \`page.title\` SEO başlığıdır; görünür H1 için \`page.h1\` kullan.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: \`theme.json\`, \`index.html\`, \`posts.html\`, \`post.html\`, \`404.html\`, gerekiyorsa \`page.html\`, \`blocks/*.html\`, \`assets/**\`, \`preview.png\`.`,Q="Sen HayOS mini-CMS teması üreten bir asistansın. Aşağıdaki kompakt kontrol listesine ve theme-contract.json v1 sözleşmesine harfiyen uy.\n\n## AI'a ver (kompakt kontrol listesi)\n- Çıktı: ZIP'lenebilir tek klasör; `theme.json, index.html, posts.html, post.html, 404.html`, gerekiyorsa `page.html`, `blocks/*.html`, `assets/**`, `preview.png`. Build scripti, README, node_modules ve .env ekleme.\n- theme.json: `schema_version: 1`, `name`, `slug` (kebab-case), `version` (semver), `engine` (`mustache|raw|php`), `supports` (`home|pages|posts|categories`), zorunlu `templates` (`home, posts, post, not_found`), `blocks`, `assets`, `scripts_enabled`, `php_enabled`.\n- Şablonlar tam HTML iskeleti taşır. `blocks/*.html` yalnızca bölüm içeriğidir; DOCTYPE, html, head, body, main koyma. Bloklar `{{{ blocks.<rol> }}}` ile çağrılır.\n- Blok rolleri: `header, hero, features, content, cta, testimonials, contact, footer`.\n- Değişken adları: `{{ site.* }}`, `{{ page.* }}`, `{{ post.* }}`, listeler `{{#posts}}`, `{{#navigation}}`, `{{#category_pages}}`, `{{#related_posts}}`, sayfalama `{{#pagination}}`.\n- Raw çıktı yalnızca: `post.body, post.body_html, post.faq, post.faq_html, post.json_ld, page.body, page.faq, page.faq_html, page.intro, page.json_ld, blocks.header, blocks.hero, blocks.features, blocks.content, blocks.cta, blocks.testimonials, blocks.contact, blocks.footer`. Diğerleri `{{ }}` escape'li kullanılır.\n- SEO başlığı `{{ page.title }}`, görünür H1 `{{ page.h1 }}`; bunları karıştırma.\n- Yalnızca gerçekten üretilecek hedeflere link ver: `index.html`, `notlar.html` (varsayılan arşiv adresi; `{{ site.posts_url }}` güncel adresi verir), `{{ url }}`, `kategori/<slug>.html`, panelde kayıtlı ek sayfalar. Kendi uydurduğun sayfa dosyalarına link verme.\n- Görsel/CSS/JS/font yolları `assets/...` altında relative olsun; her referansın ZIP içinde gerçekten var olduğunu doğrula. `assets/logo.png` gibi vermediğin dosyaya link verme.\n- Harici CDN/JS/CSS yok (Google Fonts istisna). Formlar yalnızca `method=\"post\"` ve `/api/contact, /api/subscribe, /api/comments` action'ı ile olur. `mailto:` formu çevirme; düğme/link yap.\n- `scripts_enabled:false` iken `.js` ve aktif `<script>` yasak (JSON-LD serbest). JS içinde `eval(`, `new Function(`, `document.write(`, `.innerHTML =` yasak. SVG dosyası ve PHP yalnızca `engine=php` + `php_enabled:true` ile.\n- Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya. Logo, ikon ve görselleri paket içine koy; optimize et.\n- Önizleme JavaScript kapalıdır; içerik/JS'siz görünür olmalı, animasyonlar ilerlemeli (progressive) olmalı.\n- Çıktıda sadece dosyaları ver; açıklama veya kod bloğu dışı ekleme yapma. Tam sözleşme: `theme-contract.json` v1.",$=e();function _e(e){let t={ç:`c`,ğ:`g`,ı:`i`,ö:`o`,ş:`s`,ü:`u`,â:`a`,î:`i`,û:`u`};return e.toLocaleLowerCase(`tr-TR`).replace(/[çğıöşüâîû]/g,e=>t[e]??e)}function ve({src:e,title:t}){let n=(0,Y.useRef)(null),r=(0,Y.useRef)(null),[i,a]=(0,Y.useState)(0);(0,Y.useEffect)(()=>{let e=n.current;if(!e)return;a(e.clientWidth);let t=new ResizeObserver(()=>a(e.clientWidth));return t.observe(e),()=>t.disconnect()},[]);let o=1280,s=i>0?i/o:.28,c=Math.round(192/s);return(0,Y.useEffect)(()=>{let e=r.current;e&&(e.style.width=`${o}px`,e.style.height=`${c}px`,e.style.transform=`scale(${s})`,e.style.transformOrigin=`top left`)},[c,s]),(0,$.jsx)(`div`,{ref:n,className:`relative h-48 w-full overflow-hidden rounded-md border border-border bg-background`,children:(0,$.jsx)(`iframe`,{ref:r,title:t,src:e,sandbox:`allow-same-origin`,loading:`lazy`,className:`absolute left-0 top-0 border-0 bg-background`})})}function ye({installedThemes:e=[],onPreview:t,onActivate:n,onDelete:o,activatePendingId:s,deletePendingId:c}){let l=i(),[u,d]=(0,Y.useState)(null),[m,x]=(0,Y.useState)(``),[S,C]=(0,Y.useState)([]),[w,ae]=(0,Y.useState)(`all`),[D,k]=(0,Y.useState)(`featured`),[P,I]=(0,Y.useState)(null),H=(0,Y.useRef)(null);(0,Y.useEffect)(()=>{if(!P)return;let e=e=>{e.key===`Escape`&&I(null)},t=e=>{H.current&&!H.current.contains(e.target)&&I(null)};return document.addEventListener(`keydown`,e),document.addEventListener(`pointerdown`,t),()=>{document.removeEventListener(`keydown`,e),document.removeEventListener(`pointerdown`,t)}},[P]);let G=a({queryKey:[`themes-gallery`],queryFn:()=>h.get(`themes_gallery.php`)}),K=g({mutationFn:e=>h.post(`themes_gallery_install.php`,{slug:e.folder}),onSuccess:e=>{F.success(e.already_installed?r(`tema_zaten_kurulu`):r(`tema_kuruldu`)),l.invalidateQueries({queryKey:[`themes`]}),l.invalidateQueries({queryKey:[`themes-gallery`]})},onError:e=>F.error(e.message)}),q=G.data?.themes??[],me=new Set(q.map(e=>e.slug)),J=[...e.filter(e=>!me.has(e.slug)).sort((e,t)=>Number(t.is_active)-Number(e.is_active)).map(e=>({key:`installed-${e.slug}-${e.version}`,slug:e.slug,name:e.name,version:e.version,author:e.author??`HayOS`,description:e.description,engine:e.engine??`mustache`,supports:e.supports??[`home`],blocks:e.blocks??0,tags:e.tags??[],categories:[],appearance:`light`,preview_url:e.preview_url,installed:!0,active:e.is_active,installedTheme:e})),...q.map(t=>({key:`official-${t.slug}`,slug:t.slug,name:t.name,version:t.version,author:t.author,description:t.description,engine:t.engine,supports:t.supports,blocks:t.blocks,tags:t.tags,categories:t.categories??[],appearance:t.appearance??`light`,preview_url:t.preview_url,installed:t.installed,active:t.active,galleryTheme:t,installedTheme:e.find(e=>e.slug===t.slug)}))];if(J.length===0)return null;let X=Array.from(new Set(q.flatMap(e=>e.categories??[]))).sort((e,t)=>e.localeCompare(t,`tr`)),he=new Map(X.map(e=>[e,J.filter(t=>t.categories.includes(e)).length])),Z=_e(m.trim()),ge=Z.length>0||S.length>0||w!==`all`||D!==`featured`,Q=J.filter(e=>{let t=!Z||[e.name,e.description,e.author,...e.categories,...e.tags].some(e=>_e(e??``).includes(Z)),n=S.length===0||e.categories.some(e=>S.includes(e)),r=w===`all`||e.appearance===w;return t&&n&&r}),ye=D===`az`?[...Q].sort((e,t)=>e.name.localeCompare(t.name,`tr`)):D===`za`?[...Q].sort((e,t)=>t.name.localeCompare(e.name,`tr`)):Q,be=e=>{C(t=>t.includes(e)?t.filter(t=>t!==e):[...t,e])},xe=()=>{x(``),C([]),ae(`all`),k(`featured`)};return(0,$.jsxs)(`section`,{"aria-label":r(`resmi_tema_galerisi`),className:`space-y-3`,children:[(0,$.jsx)(`div`,{ref:H,className:`relative z-30 w-full rounded-xl border border-border bg-card p-2.5`,children:(0,$.jsxs)(`div`,{className:`flex flex-col gap-2 lg:flex-row lg:items-center`,children:[(0,$.jsxs)(`div`,{className:`relative min-w-0 flex-1`,children:[(0,$.jsx)(j,{className:`pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground`,"aria-hidden":`true`}),(0,$.jsx)(B,{value:m,onChange:e=>x(e.target.value),placeholder:r(`tema_ara`),"aria-label":r(`tema_ara`),className:`h-9 w-full pl-8 pr-8 text-sm`}),m?(0,$.jsx)(`button`,{type:`button`,className:`absolute right-2 top-1/2 inline-flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground`,"aria-label":r(`aramayi_temizle`),onClick:()=>x(``),children:(0,$.jsx)(ce,{className:`size-3.5`,"aria-hidden":`true`})}):null]}),(0,$.jsxs)(`div`,{className:`flex flex-wrap items-center gap-2`,children:[(0,$.jsxs)(`div`,{className:`relative`,children:[(0,$.jsxs)(f,{type:`button`,variant:`outline`,size:`sm`,className:`h-9 gap-2 rounded-full px-3 text-sm font-medium ${S.length>0?`border-primary/50 bg-primary/10`:``}`,"aria-haspopup":`menu`,"aria-expanded":P===`categories`,"aria-label":r(`kategoriler`),onClick:()=>I(P===`categories`?null:`categories`),children:[(0,$.jsx)(M,{className:`size-4 text-muted-foreground`,"aria-hidden":`true`}),(0,$.jsx)(`span`,{children:S.length===0?r(`kategoriler`):S.length===1?S[0]:`${r(`kategoriler`)} · ${S.length}`}),(0,$.jsx)(W,{className:`size-4 text-muted-foreground transition-transform ${P===`categories`?`rotate-180`:``}`,"aria-hidden":`true`})]}),P===`categories`?(0,$.jsxs)(`div`,{role:`menu`,"aria-label":r(`kategoriler`),className:`absolute left-0 top-full z-50 mt-2 w-72 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-border bg-popover p-2 shadow-2xl`,children:[(0,$.jsxs)(`div`,{className:`flex items-center justify-between gap-2 px-1.5 pb-2 pt-1`,children:[(0,$.jsx)(`p`,{className:`text-[11px] font-semibold uppercase tracking-wide text-muted-foreground`,children:r(`kategoriler`)}),S.length>0?(0,$.jsx)(`button`,{type:`button`,className:`text-xs font-medium text-muted-foreground underline-offset-2 hover:text-foreground hover:underline`,onClick:()=>C([]),children:r(`tum_kategoriler`)}):null]}),(0,$.jsx)(`div`,{className:`max-h-72 space-y-0.5 overflow-y-auto pr-0.5`,children:X.map(e=>{let t=S.includes(e);return(0,$.jsxs)(`button`,{type:`button`,role:`menuitemcheckbox`,"aria-checked":t,className:`flex h-8 w-full items-center justify-between gap-2 rounded-md px-2 text-left text-sm transition-colors ${t?`bg-primary/10 text-foreground`:`text-muted-foreground hover:bg-muted hover:text-foreground`}`,onClick:()=>{be(e),I(null)},children:[(0,$.jsxs)(`span`,{className:`flex min-w-0 items-center gap-2`,children:[(0,$.jsx)(`span`,{className:`flex size-4 shrink-0 items-center justify-center rounded-[4px] border ${t?`border-primary bg-primary text-primary-foreground`:`border-input bg-background`}`,children:t?(0,$.jsx)(A,{className:`size-3`,"aria-hidden":`true`}):null}),(0,$.jsx)(`span`,{className:`truncate`,children:e})]}),(0,$.jsx)(`span`,{className:`shrink-0 text-xs tabular-nums text-muted-foreground`,children:he.get(e)??0})]},e)})})]}):null]}),(0,$.jsxs)(`div`,{className:`relative`,children:[(0,$.jsxs)(f,{type:`button`,variant:`outline`,size:`sm`,className:`h-9 gap-2 rounded-full px-3 text-sm font-medium ${w===`all`?``:`border-primary/50 bg-primary/10`}`,"aria-haspopup":`menu`,"aria-expanded":P===`appearance`,"aria-label":r(`gorunum`),onClick:()=>I(P===`appearance`?null:`appearance`),children:[(0,$.jsx)(E,{className:`size-4 text-muted-foreground`,"aria-hidden":`true`}),(0,$.jsx)(`span`,{children:r(w===`all`?`gorunum`:w===`light`?`tema_acik`:w===`dark`?`tema_koyu`:`tema_koyu_acik`)}),(0,$.jsx)(W,{className:`size-4 text-muted-foreground transition-transform ${P===`appearance`?`rotate-180`:``}`,"aria-hidden":`true`})]}),P===`appearance`?(0,$.jsx)(`div`,{role:`menu`,"aria-label":r(`gorunum`),className:`absolute left-0 top-full z-50 mt-2 w-48 overflow-hidden rounded-xl border border-border bg-popover p-1.5 shadow-2xl`,children:[[`all`,`tema_tumu`],[`light`,`tema_acik`],[`dark`,`tema_koyu`],[`mixed`,`tema_koyu_acik`]].map(([e,t])=>{let n=w===e;return(0,$.jsxs)(`button`,{type:`button`,role:`menuitemradio`,"aria-checked":n,className:`flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm transition-colors ${n?`bg-muted text-foreground`:`text-muted-foreground hover:bg-muted hover:text-foreground`}`,onClick:()=>{ae(e),I(null)},children:[(0,$.jsx)(`span`,{className:`flex size-4 shrink-0 items-center justify-center`,children:n?(0,$.jsx)(A,{className:`size-3.5`,"aria-hidden":`true`}):null}),(0,$.jsx)(`span`,{children:r(t)})]},e)})}):null]}),(0,$.jsxs)(`div`,{className:`relative`,children:[(0,$.jsxs)(f,{type:`button`,variant:`outline`,size:`sm`,className:`h-9 gap-2 rounded-full px-3 text-sm font-medium ${D===`featured`?``:`border-primary/50 bg-primary/10`}`,"aria-haspopup":`menu`,"aria-expanded":P===`sort`,"aria-label":r(`tema_siralama`),onClick:()=>I(P===`sort`?null:`sort`),children:[(0,$.jsx)(pe,{className:`size-4 text-muted-foreground`,"aria-hidden":`true`}),(0,$.jsx)(`span`,{children:r(D===`az`?`siralama_az`:D===`za`?`siralama_za`:`siralama_onerilen`)}),(0,$.jsx)(W,{className:`size-4 text-muted-foreground transition-transform ${P===`sort`?`rotate-180`:``}`,"aria-hidden":`true`})]}),P===`sort`?(0,$.jsxs)(`div`,{role:`menu`,"aria-label":r(`tema_siralama`),className:`absolute right-0 top-full z-50 mt-2 w-52 overflow-hidden rounded-xl border border-border bg-popover p-1.5 shadow-2xl`,children:[(0,$.jsx)(`p`,{className:`px-2.5 pb-1.5 pt-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground`,children:r(`tema_siralama`)}),[[`featured`,`siralama_onerilen`],[`az`,`siralama_az`],[`za`,`siralama_za`]].map(([e,t])=>{let n=D===e;return(0,$.jsxs)(`button`,{type:`button`,role:`menuitemradio`,"aria-checked":n,className:`flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm transition-colors ${n?`bg-muted text-foreground`:`text-muted-foreground hover:bg-muted hover:text-foreground`}`,onClick:()=>{k(e),I(null)},children:[(0,$.jsx)(`span`,{className:`flex size-4 shrink-0 items-center justify-center`,children:n?(0,$.jsx)(A,{className:`size-3.5`,"aria-hidden":`true`}):null}),(0,$.jsx)(`span`,{children:r(t)})]},e)})]}):null]}),ge?(0,$.jsxs)(f,{type:`button`,variant:`ghost`,size:`sm`,className:`h-9 gap-1.5 rounded-full px-2.5 text-xs`,"aria-label":r(`filtreleri_temizle`),onClick:()=>{xe(),I(null)},children:[(0,$.jsx)(se,{className:`size-3.5`,"aria-hidden":`true`}),(0,$.jsx)(`span`,{className:`hidden sm:inline`,children:r(`filtreleri_temizle`)})]}):null]})]})}),(0,$.jsxs)(`div`,{className:`grid gap-4 md:grid-cols-2 xl:grid-cols-3`,children:[ye.map(e=>{let i=e.installedTheme,a=e.categories.length>0?e.categories:e.tags;return(0,$.jsxs)(fe,{className:`min-w-0 gap-0 overflow-hidden py-0 shadow-none`,children:[(0,$.jsxs)(`div`,{className:`flex items-start justify-between gap-3 border-b border-border px-5 py-3`,children:[(0,$.jsxs)(`div`,{className:`flex min-w-0 items-center gap-2`,children:[(0,$.jsx)(de,{className:`truncate text-base`,children:e.name}),(0,$.jsxs)(`span`,{className:`shrink-0 text-xs text-muted-foreground`,children:[`v`,e.version]})]}),e.active?(0,$.jsxs)(`span`,{className:`flex shrink-0 items-center gap-1 text-xs font-medium text-foreground`,children:[(0,$.jsx)(N,{className:`size-3.5`,"aria-hidden":`true`}),r(`yayinda`)]}):e.installed?(0,$.jsx)(`span`,{className:`shrink-0 text-xs font-medium text-muted-foreground`,children:r(`kurulu`)}):null]}),(0,$.jsxs)(`div`,{className:`relative border-b border-border bg-muted/20 p-2`,children:[e.preview_url?(0,$.jsx)(ve,{title:r(`tg_preview_title`,{ad:e.name}),src:e.preview_url}):(0,$.jsx)(`div`,{className:`flex h-48 w-full items-center justify-center rounded-md border border-border bg-background text-xs text-muted-foreground`,children:r(`onizleme_hazirlaniyor`)}),e.preview_url?(0,$.jsxs)(f,{type:`button`,variant:`secondary`,size:`xs`,className:`absolute right-4 top-4 shadow-sm`,onClick:()=>{e.installed&&i&&t?t(i):e.galleryTheme&&d(e.galleryTheme)},children:[(0,$.jsx)(E,{"aria-hidden":`true`}),r(`onizle`)]}):null]}),(0,$.jsxs)(ue,{className:`space-y-3 px-5 pb-5 pt-5`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:e.description}),a.length>0?(0,$.jsx)(`div`,{className:`flex flex-wrap gap-1.5`,children:a.map(e=>(0,$.jsx)(`span`,{className:`rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground`,children:e},e))}):null]}),(0,$.jsxs)(le,{className:`mt-auto flex items-center justify-between gap-2`,children:[(0,$.jsxs)(`p`,{className:`min-w-0 flex-1 truncate text-xs text-muted-foreground`,children:[e.engine,` · `,r(`tg_template_count`,{sayi:e.supports.length}),` · `,e.blocks>0?r(`tg_block_count`,{sayi:e.blocks}):r(`tg_no_blocks`)]}),(0,$.jsx)(`div`,{className:`flex shrink-0 items-center gap-1.5`,children:e.installed?(0,$.jsx)($.Fragment,{children:e.active?(0,$.jsx)(f,{variant:`outline`,size:`sm`,asChild:!0,children:(0,$.jsxs)(R,{to:`/themes/edit`,children:[(0,$.jsx)(oe,{"aria-hidden":`true`}),r(`duzenle`)]})}):(0,$.jsxs)($.Fragment,{children:[(0,$.jsxs)(f,{size:`sm`,onClick:()=>i&&n?.(i),disabled:s===i?.id,children:[s===i?.id?(0,$.jsx)(p,{className:`size-4 animate-spin`,"aria-hidden":`true`}):null,s===i?.id?r(`yayinlaniyor`):r(`etkinlestir`)]}),i&&o?(0,$.jsxs)(ie,{children:[(0,$.jsx)(b,{asChild:!0,children:(0,$.jsx)(f,{variant:`ghost`,size:`icon`,className:`size-8`,"aria-label":r(`tg_delete_aria`,{ad:e.name}),disabled:c===i.id,children:(0,$.jsx)(O,{className:`size-4 text-destructive`})})}),(0,$.jsxs)(y,{children:[(0,$.jsxs)(re,{children:[(0,$.jsx)(v,{children:r(`tema_silinsin_mi`)}),(0,$.jsx)(_,{children:r(`yayindaki_tema_silinemez_bu_surum_depoda`)})]}),(0,$.jsxs)(te,{children:[(0,$.jsx)(ne,{children:r(`vazgec`)}),(0,$.jsx)(ee,{className:`bg-destructive text-destructive-foreground hover:bg-destructive/90`,onClick:()=>o(i.id),children:r(`sil`)})]})]})]}):null]})}):(0,$.jsxs)(f,{size:`sm`,onClick:()=>e.galleryTheme&&K.mutate(e.galleryTheme),disabled:K.isPending,children:[K.isPending?(0,$.jsx)(p,{className:`size-4 animate-spin`,"aria-hidden":`true`}):(0,$.jsx)(T,{className:`size-4`,"aria-hidden":`true`}),K.isPending?r(`kuruluyor`):r(`kur`)]})})]})]},e.key)}),ye.length===0?(0,$.jsxs)(`div`,{className:`col-span-full flex flex-col items-center gap-3 rounded-lg border border-dashed border-border py-10 text-center`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:r(`tema_bulunamadi`)}),(0,$.jsx)(f,{type:`button`,variant:`outline`,size:`sm`,onClick:xe,children:r(`filtreleri_temizle`)})]}):null]}),(0,$.jsx)(U,{open:!!u,onOpenChange:e=>{e||d(null)},children:(0,$.jsxs)(L,{className:`h-[750px] w-[1000px] max-h-[calc(100dvh_-_2rem)] max-w-[calc(100%_-_2rem)] overflow-hidden flex flex-col sm:max-w-[calc(100%_-_2rem)]`,children:[(0,$.jsx)(V,{className:`shrink-0`,children:(0,$.jsx)(z,{children:r(`tg_gallery_preview_title`,{ad:u?.name??``})})}),u?(0,$.jsx)(`iframe`,{title:r(`tg_preview_title`,{ad:u.name}),src:u.preview_url,sandbox:`allow-same-origin`,className:`min-h-0 w-full flex-1 rounded-lg border border-border bg-background`}):null]})})]})}var be=10485760;function xe(){let[e,t]=(0,Y.useState)(null),[n,s]=(0,Y.useState)(!1),[p,x]=(0,Y.useState)(!1),[S,C]=(0,Y.useState)(null),[w,T]=(0,Y.useState)(null),E=(0,Y.useRef)(null),D=(0,Y.useRef)(0),[oe,O]=(0,Y.useState)(!1),A=(0,Y.useRef)(null),[j,M]=(0,Y.useState)(null),N=i(),I=a({queryKey:[`themes`],queryFn:()=>h.get(`themes_list.php`)}),L=g({mutationFn:e=>h.post(`themes_activate.php`,{slug:e.slug,version:e.version}),onMutate:()=>T(null),onSuccess:()=>{T(null),F.success(r(`tema_yayinlandi`)),N.invalidateQueries({queryKey:[`themes`]}),N.invalidateQueries({queryKey:[`themes-gallery`]})},onError:e=>{T(e.message),F.error(e.message)}}),R=g({mutationFn:e=>h.post(`themes_delete.php`,{id:e}),onSuccess:()=>{F.success(`Tema silindi.`),N.invalidateQueries({queryKey:[`themes`]}),N.invalidateQueries({queryKey:[`themes-gallery`]})},onError:e=>F.error(e.message)}),z=g({mutationFn:()=>h.post(`themes_rollback.php`,{}),onSuccess:()=>{F.success(r(`onceki_tema_geri_yuklendi`)),N.invalidateQueries({queryKey:[`themes`]})},onError:e=>F.error(e.message)}),B=g({mutationFn:({file:e,replace:t})=>{let n=new FormData;return n.set(`theme_zip`,e),t&&n.set(`replace`,`1`),h.upload(`themes_upload.php`,n)},onSuccess:e=>{C(null);let t=e.theme?.warnings??[];if(t.length>0){F.success(r(`tema_yuklendi_uyari`,{sayi:t.length}));for(let e of t.slice(0,4))F.warning(e.message)}else F.success(r(`tema_dogrulandi_ve_yuklendi`));N.invalidateQueries({queryKey:[`themes`]})},onError:e=>{if(e instanceof l&&e.code===`THEME_EXISTS`&&A.current){M(e.existing??null);return}let t=e instanceof l?e.issues??[]:[];C(t.length>0?t:[e.message]),F.error(e.message)}});function V(){let e=A.current;e&&(M(null),A.current=null,B.mutate({file:e,replace:!0}))}let H=I.data?.themes.find(e=>e.is_active)??null,U=g({mutationFn:async()=>{if(!H)throw Error(r(`yedek_tema_yok`));let e=await h.get(`themes_export.php?id=${H.id}`),t=new Blob([JSON.stringify(e.export,null,2)],{type:`application/json`}),n=URL.createObjectURL(t),i=document.createElement(`a`);i.href=n,i.download=`hayos-theme-${H.slug}-${new Date().toISOString().slice(0,10)}.json`,i.click(),URL.revokeObjectURL(n)},onSuccess:()=>F.success(r(`yedek_indirildi`)),onError:e=>F.error(e.message)});function W(){E.current?.click()}function le(e){if(e){if(!e.name.toLowerCase().endsWith(`.zip`)){let e=r(`yalnizca_zip_uzantili_tema_paketi_yukley`);C([e]),F.error(e);return}if(e.size>be){let t=r(`dosya_cok_buyuk_boyut`,{boyut:(e.size/1048576).toFixed(1)});C([t]),F.error(t);return}C(null),A.current=e,B.mutate({file:e})}}function ue(e){le(e.target.files?.[0])}function de(e){e.preventDefault(),D.current++,O(!0)}function fe(e){e.preventDefault(),e.dataTransfer.dropEffect=`copy`}function G(){D.current=Math.max(0,D.current-1),D.current===0&&O(!1)}function pe(e){e.preventDefault(),D.current=0,O(!1),le(e.dataTransfer.files?.[0])}return I.isLoading?(0,$.jsx)(c,{children:(0,$.jsx)(m,{})}):I.error?(0,$.jsx)(c,{children:(0,$.jsx)(d,{error:I.error,retry:()=>void I.refetch()})}):(0,$.jsxs)(c,{children:[(0,$.jsx)(o,{className:`shrink-0`,title:`Temalar`,action:(0,$.jsxs)(`div`,{className:`flex flex-wrap items-center gap-2`,children:[(0,$.jsxs)(f,{variant:`outline`,onClick:()=>s(!0),children:[(0,$.jsx)(P,{"aria-hidden":`true`}),r(`ai_promptlari`)]}),(0,$.jsxs)(f,{variant:`outline`,onClick:()=>U.mutate(),disabled:!H||U.isPending,children:[(0,$.jsx)(ae,{"aria-hidden":`true`}),U.isPending?r(`yedek_alinirken`):r(`tema_veri_yedegi`)]}),(0,$.jsxs)(f,{variant:`outline`,onClick:()=>x(!0),children:[(0,$.jsx)(k,{"aria-hidden":`true`}),r(`yedekten_geriyukle`)]}),(0,$.jsxs)(ie,{children:[(0,$.jsx)(b,{asChild:!0,children:(0,$.jsxs)(f,{variant:`outline`,disabled:!I.data?.can_rollback||z.isPending,children:[(0,$.jsx)(se,{"aria-hidden":`true`}),r(`geri_al`)]})}),(0,$.jsxs)(y,{children:[(0,$.jsxs)(re,{children:[(0,$.jsx)(v,{children:r(`onceki_tema_geri_getirilsin_mi`)}),(0,$.jsx)(_,{children:r(`etkin_tema_bir_onceki_guvenli_surume_don`)})]}),(0,$.jsxs)(te,{children:[(0,$.jsx)(ne,{children:r(`vazgec`)}),(0,$.jsx)(ee,{className:`bg-destructive text-destructive-foreground hover:bg-destructive/90`,onClick:()=>z.mutate(),children:r(`geri_al`)})]})]})]}),(0,$.jsxs)(f,{onClick:W,disabled:B.isPending,children:[(0,$.jsx)(k,{"aria-hidden":`true`}),B.isPending?r(`yukleniyor`):r(`tema_yukle`)]}),(0,$.jsx)(`input`,{ref:E,className:`fixed top-0 left-[-9999px] h-px w-px opacity-0`,type:`file`,accept:`.zip,.html`,onClick:e=>{e.currentTarget.value=``},onChange:ue,tabIndex:-1,"aria-hidden":`true`})]})}),(0,$.jsxs)(`div`,{onDragEnter:de,onDragOver:fe,onDragLeave:G,onDrop:pe,className:`flex flex-col gap-[13px]`,children:[(0,$.jsx)(ye,{installedThemes:I.data?.themes??[],onPreview:t,onActivate:e=>L.mutate(e),onDelete:e=>R.mutate(e),activatePendingId:L.isPending?L.variables?.id??null:null,deletePendingId:R.isPending?R.variables??null:null}),S?(0,$.jsxs)(`div`,{role:`alert`,className:`rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm`,children:[(0,$.jsxs)(`div`,{className:`flex items-start justify-between gap-3`,children:[(0,$.jsxs)(`p`,{className:`flex items-center gap-2 font-medium text-destructive`,children:[(0,$.jsx)(u,{className:`size-4`}),r(`tema_yuklenemedi`)]}),(0,$.jsx)(f,{variant:`ghost`,size:`icon`,className:`size-7 shrink-0`,"aria-label":r(`yukleme_hatasini_kapat`),onClick:()=>C(null),children:(0,$.jsx)(ce,{className:`size-4`})})]}),(0,$.jsx)(`ul`,{className:`mt-2 list-disc space-y-1 pl-5 text-muted-foreground`,children:S.slice(0,8).map((e,t)=>(0,$.jsx)(`li`,{children:e},`${t}-${e.slice(0,24)}`))})]}):null,w?(0,$.jsxs)(`div`,{role:`alert`,className:`rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm`,children:[(0,$.jsxs)(`div`,{className:`flex items-start justify-between gap-3`,children:[(0,$.jsxs)(`p`,{className:`flex items-center gap-2 font-medium text-destructive`,children:[(0,$.jsx)(u,{className:`size-4`}),r(`tema_yayinlanamadi`)]}),(0,$.jsx)(f,{variant:`ghost`,size:`icon`,className:`size-7 shrink-0`,"aria-label":r(`yayinlama_hatasini_kapat`),onClick:()=>T(null),children:(0,$.jsx)(ce,{className:`size-4`})})]}),(0,$.jsx)(`p`,{className:`mt-2 text-muted-foreground`,children:w})]}):null,(0,$.jsx)(ie,{open:j!==null,onOpenChange:e=>{e||(M(null),A.current=null)},children:(0,$.jsxs)(y,{children:[(0,$.jsxs)(re,{children:[(0,$.jsx)(v,{children:`Bu surum zaten yuklu`}),(0,$.jsxs)(_,{children:[j?`${j.name} v${j.version}${j.installed_at?` (${j.installed_at})`:``} kurulu. Ayni surumun uzerine yazilsin mi?`:`Ayni slug ve surum zaten kurulu. Uzerine yazilsin mi?`,` Mevcut dosyalar sunucuda yedeklenir; yukleme basarisiz olursa geri yuklenir.`]})]}),(0,$.jsxs)(te,{children:[(0,$.jsx)(ne,{children:r(`vazgec`)}),(0,$.jsx)(ee,{onClick:V,children:`Degistir ve yukle`})]})]})}),(0,$.jsx)(Ce,{theme:e,onClose:()=>t(null)}),(0,$.jsx)(we,{open:n,onOpenChange:s}),(0,$.jsx)(Te,{open:p,onOpenChange:x,themes:I.data?.themes??[]})]}),oe?(0,$.jsx)(`div`,{className:`pointer-events-none fixed inset-0 z-50 flex items-center justify-center bg-background/80 p-6`,children:(0,$.jsxs)(`div`,{className:`rounded-xl border-2 border-dashed border-primary bg-card p-8 text-center shadow-lg`,children:[(0,$.jsxs)(`p`,{className:`flex items-center justify-center gap-2 text-lg font-medium`,children:[(0,$.jsx)(k,{className:`size-5 text-primary`,"aria-hidden":`true`}),r(`zip_dosyasini_birakin`)]}),(0,$.jsx)(`p`,{className:`mt-1 text-sm text-muted-foreground`,children:r(`tema_paketi_otomatik_dogrulanip_yuklenec`)})]})}):null]})}var Se={desktop:1280,tablet:768,mobile:375};function Ce({theme:e,onClose:t}){let[n,i]=(0,Y.useState)(`desktop`),[a,o]=(0,Y.useState)(null);(0,Y.useEffect)(()=>{if(!e){o(null);return}let t=!1;return h.post(`themes_preview.php`,{slug:e.slug,version:e.version}).then(e=>{t||o(e.token)}).catch(()=>{t||o(null)}),()=>{t=!0}},[e]);let s=(0,Y.useRef)(null),c=(0,Y.useRef)(null),[l,u]=(0,Y.useState)(0),[d,p]=(0,Y.useState)(0),m=e=>{if(s.current=e,c.current?.disconnect(),c.current=null,!e)return;u(e.clientWidth),p(e.clientHeight);let t=new ResizeObserver(()=>{u(e.clientWidth),p(e.clientHeight)});t.observe(e),c.current=t};(0,Y.useEffect)(()=>()=>c.current?.disconnect(),[]);let g=Se[n],_=l>0?Math.min(1,l/g):1,v={width:g,height:`calc(${String(d>0?d:600)}px / ${_})`,transform:`translateX(-50%) scale(${_})`,transformOrigin:`top center`,border:0,display:`block`};return(0,$.jsx)(U,{open:!!e,onOpenChange:e=>{e||t()},children:(0,$.jsxs)(L,{className:`h-[750px] w-[1000px] max-h-[calc(100dvh_-_2rem)] max-w-[calc(100%_-_2rem)] sm:max-w-[calc(100%_-_2rem)] overflow-hidden flex flex-col`,children:[(0,$.jsx)(V,{className:`shrink-0`,children:(0,$.jsx)(z,{children:r(`tg_gallery_preview_title`,{ad:e?.name||r(`tema`)})})}),(0,$.jsxs)(`div`,{className:`flex gap-2 border-b border-border bg-background pb-3 pt-1 shrink-0`,children:[(0,$.jsx)(f,{variant:n===`desktop`?`default`:`outline`,size:`sm`,onClick:()=>i(`desktop`),children:r(`masaustu_1280`)}),(0,$.jsx)(f,{variant:n===`tablet`?`default`:`outline`,size:`sm`,onClick:()=>i(`tablet`),children:`Tablet (768)`}),(0,$.jsx)(f,{variant:n===`mobile`?`default`:`outline`,size:`sm`,onClick:()=>i(`mobile`),children:`Mobil (375)`})]}),`    `,(0,$.jsx)(`div`,{ref:m,className:`relative flex-1 min-h-0 overflow-auto rounded-lg border border-border bg-white`,children:e&&a?(0,$.jsx)(`iframe`,{title:r(`theme_preview_iframe`,{ad:e.name}),sandbox:e.scripts_enabled?`allow-scripts`:`allow-same-origin`,width:g,style:v,className:`absolute top-0 left-1/2 bg-white`,src:`/admin/api/themes_preview.php?theme=${encodeURIComponent(e.slug)}&version=${encodeURIComponent(e.version)}&mode=${n}&t=${a}`}):(0,$.jsx)(`div`,{className:`flex h-full items-center justify-center text-sm text-muted-foreground`,children:r(`onizleme_hazirlaniyor`)})})]})})}function we({open:e,onOpenChange:t}){let[n,o]=(0,Y.useState)(Z),[s,c]=(0,Y.useState)(ge),l=i(),u=a({queryKey:[`prompts`],queryFn:()=>h.get(`prompts.php`).then(e=>e.prompts),enabled:e,staleTime:6e4});(0,Y.useEffect)(()=>{u.data&&(o(u.data.roadmap??`Sen bir HayOS mini-CMS tema geliştiricisisin. Benim için HayOS altyapısına uyumlu, sıfırdan, modern, responsive ve hızlı bir site teması tasarlayacaksın.

Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tasarım yönü: <istediğin estetik; boş bırakırsan modern ve temiz bir konsept seç>
Tema motoru: <mustache / raw / php>
Dil: <tr / en / diğer>
Logo/favicon: <kullanıcı sağladıysa yolu veya "panelden gelecek">
Sayfalar: <üretilecek ek sayfalar; yoksa boş>

## Bağlayıcı sözleşme (theme-contract.json v1)
Aşağıdaki JSON, HayOS ThemeValidator'dan üretilmiştir. Bir çelişki olursa bu sözleşme ve validator kazanır; sözleşmede olmayan manifest alanı, uzantı veya raw değişken kullanma.

\`\`\`json
{
    "contract": "hayos-theme",
    "contract_version": 1,
    "source_of_truth": "ThemeValidator + FormPolicy + ThemePublisher output rules",
    "schema_versions": [
        1
    ],
    "engines": [
        "mustache",
        "raw",
        "php"
    ],
    "limits": {
        "zip_bytes": 10485760,
        "expanded_bytes": 52428800,
        "single_file_bytes": 10485760,
        "file_count": 500,
        "compression_ratio": 100,
        "remote_vendor_file_bytes": 2097152,
        "remote_vendor_total_bytes": 10485760,
        "remote_vendor_redirects": 3
    },
    "files": {
        "required": [
            "theme.json",
            "index.html",
            "posts.html",
            "post.html",
            "404.html"
        ],
        "allowed_extensions": [
            "html",
            "css",
            "js",
            "json",
            "php",
            "xml",
            "txt",
            "png",
            "jpg",
            "jpeg",
            "webp",
            "gif",
            "ico",
            "woff",
            "woff2"
        ],
        "php_extensions": [
            "php",
            "php3",
            "php4",
            "php5",
            "phtml",
            "phar"
        ],
        "forbidden_extensions": [
            "cgi",
            "pl",
            "py",
            "pyc",
            "pyo",
            "sh",
            "bash",
            "zsh",
            "ksh",
            "exe",
            "dll",
            "so",
            "dylib",
            "bin",
            "elf",
            "o",
            "a",
            "htaccess",
            "htpasswd",
            "user.ini",
            "env"
        ],
        "forbidden_basenames": [
            ".htaccess",
            ".htpasswd",
            ".user.ini",
            ".env",
            "nginx.conf",
            "httpd.conf",
            ".gitignore",
            ".gitattributes",
            "composer.json",
            "composer.lock",
            "package.json",
            "dockerfile",
            "docker-compose.yml",
            "makefile"
        ]
    },
    "manifest": {
        "allowed_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "author",
            "description",
            "templates",
            "blocks",
            "assets",
            "engine",
            "scripts_enabled",
            "php_enabled",
            "preview_image",
            "supports",
            "appearance"
        ],
        "required_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "templates"
        ],
        "required_template_roles": [
            "home",
            "posts",
            "post",
            "not_found"
        ],
        "optional_template_roles": [
            "page"
        ],
        "block_roles": [
            "header",
            "hero",
            "features",
            "content",
            "cta",
            "testimonials",
            "contact",
            "footer"
        ],
        "allowed_supports": [
            "home",
            "pages",
            "posts",
            "categories"
        ],
        "flags": {
            "scripts_enabled": "true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır",
            "php_enabled": "engine=php için true; engine=raw için false; varsayılan false"
        },
        "appearance": {
            "keys": [
                "cookie",
                "attr",
                "values"
            ],
            "attr_pattern": "data-[a-z0-9-]{1,32}",
            "cookie_pattern": "[A-Za-z0-9_]{1,32}"
        },
        "example": {
            "schema_version": 1,
            "name": "Tema Adı",
            "slug": "tema-adi",
            "version": "1.0.0",
            "author": "Geliştirici",
            "description": "Kısa tema açıklaması",
            "preview_image": "preview.png",
            "engine": "mustache",
            "supports": [
                "home",
                "pages",
                "posts",
                "categories"
            ],
            "templates": {
                "home": "index.html",
                "posts": "posts.html",
                "post": "post.html",
                "not_found": "404.html",
                "page": "page.html"
            },
            "blocks": {
                "header": "blocks/header.html",
                "hero": "blocks/hero.html",
                "features": "blocks/features.html",
                "content": "blocks/content.html",
                "cta": "blocks/cta.html",
                "testimonials": "blocks/testimonials.html",
                "contact": "blocks/contact.html",
                "footer": "blocks/footer.html"
            },
            "assets": [
                "assets/css/style.css"
            ],
            "scripts_enabled": false,
            "php_enabled": false
        }
    },
    "variables": {
        "site": [
            "site.name",
            "site.description",
            "site.domain",
            "site.language",
            "site.logo",
            "site.favicon",
            "site.theme_color",
            "site.author.name",
            "site.author.bio",
            "site.author.avatar",
            "site.email",
            "site.phone",
            "site.location",
            "site.social.x",
            "site.social.linkedin",
            "site.social.instagram",
            "site.ga_id",
            "site.posts_page_title",
            "site.posts_page_subtitle",
            "site.posts_page_description",
            "site.posts_path",
            "site.posts_url"
        ],
        "page": [
            "page.title",
            "page.h1",
            "page.subtitle",
            "page.description",
            "page.canonical",
            "page.language",
            "page.slug",
            "page.body",
            "page.intro",
            "page.faq_html",
            "page.json_ld"
        ],
        "post": [
            "post.id",
            "post.slug",
            "post.url",
            "post.title",
            "post.description",
            "post.summary",
            "post.cover_image",
            "post.cover_alt",
            "post.category",
            "post.published_at",
            "post.published_at_formatted",
            "post.reading_minutes",
            "post.body_html",
            "post.faq_html",
            "post.json_ld",
            "post.prev_post",
            "post.next_post"
        ],
        "lists": [
            "posts",
            "categories",
            "navigation",
            "related_posts",
            "category_pages",
            "assets",
            "pagination",
            "breadcrumb",
            "menu:<location>"
        ]
    },
    "raw_vars": [
        "post.body",
        "post.body_html",
        "post.faq",
        "post.faq_html",
        "post.json_ld",
        "page.body",
        "page.faq",
        "page.faq_html",
        "page.intro",
        "page.json_ld",
        "blocks.header",
        "blocks.hero",
        "blocks.features",
        "blocks.content",
        "blocks.cta",
        "blocks.testimonials",
        "blocks.contact",
        "blocks.footer"
    ],
    "security": {
        "allowed_external_hosts": [
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        ],
        "allowed_form_actions": [
            "/api/contact",
            "/api/subscribe",
            "/api/comments"
        ],
        "forbidden_template_tags": [
            "iframe",
            "object",
            "embed",
            "base",
            "meta refresh"
        ],
        "forbidden_url_schemes": [
            "javascript:",
            "vbscript:",
            "data:text/html"
        ],
        "unsafe_js": [
            "eval(",
            "new Function(",
            "document.write(",
            ".innerHTML ="
        ],
        "php": "Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.",
        "scripts": "scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.",
        "forms": "Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.",
        "svg": "SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.",
        "remote_assets": "Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın."
    },
    "output": {
        "home": "index.html",
        "posts_listing": "notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)",
        "post": "<slug>.html",
        "category": "kategori/<slug>.html",
        "not_found": "404.html",
        "generated": [
            "sitemap.xml",
            "robots.txt"
        ],
        "pages": {
            "theme_root_html": "Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.",
            "template_document": "Tam HTML belge gövdesi; page.html gerektirmez.",
            "template_page": "page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur."
        }
    },
    "rules": {
        "templates_own_document_skeleton": true,
        "blocks_no_document_skeleton": true,
        "blocks_db_first": true,
        "raw_blocks_syntax": "{{{ blocks.<rol> }}}",
        "mustache": {
            "escaped": "{{ var }}",
            "raw": "{{{ var }}}",
            "loop": "{{#key}}...{{/key}}",
            "inverted": "{{^key}}...{{/key}}"
        },
        "page_title_is_seo_title": true,
        "h1_variable": "page.h1",
        "links_only_to_generated_targets": true,
        "asset_paths_relative": true,
        "preview_js_disabled": true,
        "prev_post_semantics": "prev_post = daha eski yazı; next_post = daha yeni yazı",
        "pagination": "posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır"
    },
    "checklist": [
        "ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.",
        "theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.",
        "Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.",
        "Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.",
        "Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.",
        "Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.",
        "Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.",
        "Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.",
        "Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun."
    ]
}

\`\`\`

## Çalışma sırası
1. Konsept: renk paleti, tipografi, layout ve boşluk düzenini CSS custom properties ile belirle.
2. Dosya yapısını kur: theme.json, şablonlar, blocks/, assets/, preview.png.
3. theme.json'u sözleşmedeki şemayla doldur; motor, zorunlu şablonlar ve blokları doğru yaz.
4. Şablonları tam HTML belge iskeletiyle yaz: index.html, posts.html, post.html, 404.html; gerekiyorsa page.html ve templates.page.
5. Tekrar eden bölümleri blocks/ altına al: header, hero, features, content, cta, testimonials, contact, footer. Blok dosyalarında DOCTYPE, html, head, body veya main iskeleti olmaz; bloklar şablonda \`{{{ blocks.<rol> }}}\` ile çağrılır.
6. CSS, font ve görselleri assets/ altına koy; sayfada referans verdiğin her dosyanın ZIP içinde gerçekten bulunduğundan emin ol.
7. Mustache değişkenlerini sözleşmeye göre kullan; SEO başlığı için \`page.title\`, görünür H1 için \`page.h1\` kullan. Raw çıktıyı yalnızca izinli raw değişkenlerde kullan.
8. Menü ve footer'da yalnızca gerçekten üretilecek hedeflere link ver: \`index.html\`, \`notlar.html\` (varsayılan arşiv adresi; \`{{ site.posts_url }}\` güncel adresi verir), \`{{ url }}\` yazıları, \`kategori/<slug>.html\` ve panelde içeriği kayıtlı ek sayfalar.
9. Güvenlik ve boyut sözleşmesini kontrol et: harici CDN/JS/CSS yok (Google Fonts istisna), formlar yalnızca izinli /api uçlarına POST, PHP yalnızca engine=php + php_enabled, SVG dosyası yok.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver. Açıklama yerine dosyaları eksiksiz üret; build scripti, node_modules, README, .env veya yalan görsel yolu ekleme.

## Yayın davranışı
- posts.html -> posts_page_slug (varsayılan notlar.html) olarak yayınlanır; yazılar <slug>.html; kategoriler kategori/<slug>.html olur.
- Bloklar DB-first çalışır: panelde düzenlenen blok içeriği tema dosyasındaki varsayılanı geçersiz kılmaz, önce DB okunur. Tema dosyaları sadece başlangıç varsayılanıdır.
- Önizleme JavaScript kapalıdır; animasyon ve içerik JS'e bağımlı olmadan görünür olmalı, JS yalnızca iyileştirme katmanı olmalıdır.
- Ek sayfalar için \`template=document\` tam HTML belge, \`template=page\` ise page.html + kısmi gövde kullanır.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: \`theme.json\`, \`index.html\`, \`posts.html\`, \`post.html\`, \`404.html\`, gerekiyorsa \`page.html\`, \`blocks/*.html\`, \`assets/**\`, \`preview.png\`.`),c(u.data.migration??`Sen bir HayOS mini-CMS tema geliştiricisisin. Sana verilen mevcut HTML/CSS/JS temasını görünümünü koruyarak HayOS altyapısına uyumlu bir temaya dönüştüreceksin.

Mevcut tema kaynağı: <index.html, CSS, JS, görseller ve varsa theme.json dosyalarını buraya yapıştır veya ekle>
Tema türü: <blog / kişisel site / portfolyo / kurumsal / diğer>
Tema motoru: <mustache / raw / php>
Korunacak özellikler: <menü, slider, galeri, açık/koyu tema, TR/EN, form vb.>

## Bağlayıcı sözleşme (theme-contract.json v1)
Aşağıdaki JSON HayOS'un gerçek doğrulayıcı kurallarından üretilmiştir. Çelişki durumunda bu sözleşme geçerlidir.

\`\`\`json
{
    "contract": "hayos-theme",
    "contract_version": 1,
    "source_of_truth": "ThemeValidator + FormPolicy + ThemePublisher output rules",
    "schema_versions": [
        1
    ],
    "engines": [
        "mustache",
        "raw",
        "php"
    ],
    "limits": {
        "zip_bytes": 10485760,
        "expanded_bytes": 52428800,
        "single_file_bytes": 10485760,
        "file_count": 500,
        "compression_ratio": 100,
        "remote_vendor_file_bytes": 2097152,
        "remote_vendor_total_bytes": 10485760,
        "remote_vendor_redirects": 3
    },
    "files": {
        "required": [
            "theme.json",
            "index.html",
            "posts.html",
            "post.html",
            "404.html"
        ],
        "allowed_extensions": [
            "html",
            "css",
            "js",
            "json",
            "php",
            "xml",
            "txt",
            "png",
            "jpg",
            "jpeg",
            "webp",
            "gif",
            "ico",
            "woff",
            "woff2"
        ],
        "php_extensions": [
            "php",
            "php3",
            "php4",
            "php5",
            "phtml",
            "phar"
        ],
        "forbidden_extensions": [
            "cgi",
            "pl",
            "py",
            "pyc",
            "pyo",
            "sh",
            "bash",
            "zsh",
            "ksh",
            "exe",
            "dll",
            "so",
            "dylib",
            "bin",
            "elf",
            "o",
            "a",
            "htaccess",
            "htpasswd",
            "user.ini",
            "env"
        ],
        "forbidden_basenames": [
            ".htaccess",
            ".htpasswd",
            ".user.ini",
            ".env",
            "nginx.conf",
            "httpd.conf",
            ".gitignore",
            ".gitattributes",
            "composer.json",
            "composer.lock",
            "package.json",
            "dockerfile",
            "docker-compose.yml",
            "makefile"
        ]
    },
    "manifest": {
        "allowed_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "author",
            "description",
            "templates",
            "blocks",
            "assets",
            "engine",
            "scripts_enabled",
            "php_enabled",
            "preview_image",
            "supports",
            "appearance"
        ],
        "required_keys": [
            "schema_version",
            "name",
            "slug",
            "version",
            "templates"
        ],
        "required_template_roles": [
            "home",
            "posts",
            "post",
            "not_found"
        ],
        "optional_template_roles": [
            "page"
        ],
        "block_roles": [
            "header",
            "hero",
            "features",
            "content",
            "cta",
            "testimonials",
            "contact",
            "footer"
        ],
        "allowed_supports": [
            "home",
            "pages",
            "posts",
            "categories"
        ],
        "flags": {
            "scripts_enabled": "true yalnızca .js/aktif <script> varsa; preview her zaman JS kapalı çalışır",
            "php_enabled": "engine=php için true; engine=raw için false; varsayılan false"
        },
        "appearance": {
            "keys": [
                "cookie",
                "attr",
                "values"
            ],
            "attr_pattern": "data-[a-z0-9-]{1,32}",
            "cookie_pattern": "[A-Za-z0-9_]{1,32}"
        },
        "example": {
            "schema_version": 1,
            "name": "Tema Adı",
            "slug": "tema-adi",
            "version": "1.0.0",
            "author": "Geliştirici",
            "description": "Kısa tema açıklaması",
            "preview_image": "preview.png",
            "engine": "mustache",
            "supports": [
                "home",
                "pages",
                "posts",
                "categories"
            ],
            "templates": {
                "home": "index.html",
                "posts": "posts.html",
                "post": "post.html",
                "not_found": "404.html",
                "page": "page.html"
            },
            "blocks": {
                "header": "blocks/header.html",
                "hero": "blocks/hero.html",
                "features": "blocks/features.html",
                "content": "blocks/content.html",
                "cta": "blocks/cta.html",
                "testimonials": "blocks/testimonials.html",
                "contact": "blocks/contact.html",
                "footer": "blocks/footer.html"
            },
            "assets": [
                "assets/css/style.css"
            ],
            "scripts_enabled": false,
            "php_enabled": false
        }
    },
    "variables": {
        "site": [
            "site.name",
            "site.description",
            "site.domain",
            "site.language",
            "site.logo",
            "site.favicon",
            "site.theme_color",
            "site.author.name",
            "site.author.bio",
            "site.author.avatar",
            "site.email",
            "site.phone",
            "site.location",
            "site.social.x",
            "site.social.linkedin",
            "site.social.instagram",
            "site.ga_id",
            "site.posts_page_title",
            "site.posts_page_subtitle",
            "site.posts_page_description",
            "site.posts_path",
            "site.posts_url"
        ],
        "page": [
            "page.title",
            "page.h1",
            "page.subtitle",
            "page.description",
            "page.canonical",
            "page.language",
            "page.slug",
            "page.body",
            "page.intro",
            "page.faq_html",
            "page.json_ld"
        ],
        "post": [
            "post.id",
            "post.slug",
            "post.url",
            "post.title",
            "post.description",
            "post.summary",
            "post.cover_image",
            "post.cover_alt",
            "post.category",
            "post.published_at",
            "post.published_at_formatted",
            "post.reading_minutes",
            "post.body_html",
            "post.faq_html",
            "post.json_ld",
            "post.prev_post",
            "post.next_post"
        ],
        "lists": [
            "posts",
            "categories",
            "navigation",
            "related_posts",
            "category_pages",
            "assets",
            "pagination",
            "breadcrumb",
            "menu:<location>"
        ]
    },
    "raw_vars": [
        "post.body",
        "post.body_html",
        "post.faq",
        "post.faq_html",
        "post.json_ld",
        "page.body",
        "page.faq",
        "page.faq_html",
        "page.intro",
        "page.json_ld",
        "blocks.header",
        "blocks.hero",
        "blocks.features",
        "blocks.content",
        "blocks.cta",
        "blocks.testimonials",
        "blocks.contact",
        "blocks.footer"
    ],
    "security": {
        "allowed_external_hosts": [
            "fonts.googleapis.com",
            "fonts.gstatic.com"
        ],
        "allowed_form_actions": [
            "/api/contact",
            "/api/subscribe",
            "/api/comments"
        ],
        "forbidden_template_tags": [
            "iframe",
            "object",
            "embed",
            "base",
            "meta refresh"
        ],
        "forbidden_url_schemes": [
            "javascript:",
            "vbscript:",
            "data:text/html"
        ],
        "unsafe_js": [
            "eval(",
            "new Function(",
            "document.write(",
            ".innerHTML ="
        ],
        "php": "Yalnızca engine=php + php_enabled:true; aksi halde PHP dosyası/şablon içi PHP reddedilir.",
        "scripts": "scripts_enabled=false iken .js dosyası ve aktif <script> yasak; JSON-LD serbest.",
        "forms": "Yalnızca method=post + action=/api/contact, /api/subscribe veya /api/comments.",
        "svg": "SVG dosyası paket varlığı olarak yasak; inline <svg> HTML içinde serbest.",
        "remote_assets": "Harici script/CSS/iframe reddedilir; Google Fonts izinli; uzak görsel uyarı verir, assets/images içine alın."
    },
    "output": {
        "home": "index.html",
        "posts_listing": "notlar.html (varsayılan; settings.posts_page_slug veya posts_page_title başlığından türetilir)",
        "post": "<slug>.html",
        "category": "kategori/<slug>.html",
        "not_found": "404.html",
        "generated": [
            "sitemap.xml",
            "robots.txt"
        ],
        "pages": {
            "theme_root_html": "Tema kökündeki ek .html dosyaları yayınlanır ve pages tablosuna document olarak aktarılır.",
            "template_document": "Tam HTML belge gövdesi; page.html gerektirmez.",
            "template_page": "page.html + kısmi gövde; page.html ve templates.page anahtarı zorunludur."
        }
    },
    "rules": {
        "templates_own_document_skeleton": true,
        "blocks_no_document_skeleton": true,
        "blocks_db_first": true,
        "raw_blocks_syntax": "{{{ blocks.<rol> }}}",
        "mustache": {
            "escaped": "{{ var }}",
            "raw": "{{{ var }}}",
            "loop": "{{#key}}...{{/key}}",
            "inverted": "{{^key}}...{{/key}}"
        },
        "page_title_is_seo_title": true,
        "h1_variable": "page.h1",
        "links_only_to_generated_targets": true,
        "asset_paths_relative": true,
        "preview_js_disabled": true,
        "prev_post_semantics": "prev_post = daha eski yazı; next_post = daha yeni yazı",
        "pagination": "posts listesinde pagination.has_prev, prev_url, pages[] ve page.canonical kullanılır"
    },
    "checklist": [
        "ZIP tek klasör ve tek kök theme.json içermeli; build scripti, node_modules, README, SVG ve .php (engine=php değilse) koyma.",
        "theme.json: schema_version=1, slug kebab-case, version semver; required templates home/posts/post/not_found; page varsa page.html ve templates.page ekle.",
        "Şablonlar tam HTML belge iskeleti taşır; blocks/*.html yalnızca bölüm içeriğidir; bloklar {{{ blocks.<rol> }}} ile çağrılır.",
        "Sadece sözleşmedeki değişkenleri kullan; raw çıktı yalnızca raw_vars listesindedir. SEO başlığı page.title, görünür H1 page.h1 olmalı.",
        "Tüm CSS/JS/görseller assets/ altında ve relative yolda olmalı; sayfada referans verilen her dosya ZIP içinde gerçekten bulunmalı.",
        "Harici CDN/JS/CSS yok (Google Fonts istisna); formlar yalnızca method=post ve izinli /api/... action kullanır.",
        "Menü ve footer yalnızca gerçekten üretilecek hedeflere bağlanır: index.html, notlar.html, {{ url }} yazı URL’leri, kategori sayfaları ve panelde kayıtlı sayfalar.",
        "Limitler: ZIP <= 10 MB, açılmış toplam <= 50 MB, tek dosya <= 10 MB, en fazla 500 dosya, sıkıştırma oranı <= 100.",
        "Çıktıda theme.json, index.html, posts.html, post.html, 404.html (gerekirse page.html), blocks/, assets/ ve preview.png olsun."
    ]
}

\`\`\`

## Dönüşüm sırası
1. Görünümü koru: layout, renkler, tipografi ve boşluklar birebir kalmalı; sadece HayOS sözleşmesine uymayan kısımları dönüştür.
2. Statik içeriği uygun Mustache değişkenlerine bağla (motor mustache ise): site bilgileri, sayfa başlığı, yazı listesi, yazı detayı, menü ve footer.
3. Tekrar eden bölümleri blocks/ altına ayır: header, hero, features, content, cta, testimonials, contact, footer. Bloklar yalnızca bölüm içeriğidir; iskeleti şablon taşır.
4. Sayfaları ayır: index.html, posts.html, post.html, 404.html; CMS sayfaları gerekiyorsa page.html ve templates.page ekle. Ek statik sayfaları tema köküne .html olarak koy.
5. Tüm CSS, JS, font ve görselleri assets/css, assets/js, assets/fonts, assets/images altına taşı; relative yollar kullan. Dış CDN ve uzak kaynakları kaldır; Google Fonts serbesttir.
6. Mevcut formları \`method="post"\` ve izinli \`/api/contact\`, \`/api/subscribe\` veya \`/api/comments\` action'larına çevir; mailto ile açılan formları gerçek POST formuna dönüştür.
7. theme.json'u sözleşmedeki şemaya göre yaz: schema_version, ad, slug, version, engine, supports, gerekli templates, blocks, assets, scripts_enabled/php_enabled.
8. Her \`<img>\`, \`<a>\`, \`<link>\` ve CSS \`url()\` hedefinin ZIP içinde gerçekten var olduğunu veya ana sayfada tanımlı bir anchor olduğunu doğrula. Uydurma görsel yolu bırakma.
9. Sözleşmeyi doğrula: izinli olmayan manifest alanı, uzantı, raw değişken, harici kaynak, tehlikeli JS (eval/new Function/document.write/innerHTML) veya geçersiz form kalmasın.
10. Çıktıyı ZIP'lenebilir tek bir my-theme/ klasörü olarak ver; build scripti, node_modules, README, .env veya paket dışı dosya ekleme.

## Korunması gerekenler
- Önizleme JavaScript kapalıdır; içerik ve tasarım JS çalışmadan da görünür olmalıdır. JS varsa yalnızca iyileştirme katmanı olarak kalsın.
- Bloklar DB-first yönetilir; panelde düzenlenen blok tema dosyasındaki varsayılanı geçersiz kılmaz, varsayılanı üretmek yeterlidir.
- TR/EN gibi bir istemci dili seçici varsa \`data-t\`/\`data-r\` anahtarlarını, sözlük dosyasını ve localStorage'ı güvenli şekilde koru; JS kapalıyken varsayılan dil görünür kalsın.
- \`page.title\` SEO başlığıdır; görünür H1 için \`page.h1\` kullan.

## Çıktı beklentisi
Sadece ZIP'lenebilir klasör: \`theme.json\`, \`index.html\`, \`posts.html\`, \`post.html\`, \`404.html\`, gerekiyorsa \`page.html\`, \`blocks/*.html\`, \`assets/**\`, \`preview.png\`.`))},[u.data,e]);function d(e){navigator.clipboard?.writeText(e).then(()=>F.success(r(`prompt_panoya_kopyalandi`)),()=>F.error(r(`kopyalanamadi_metni_secerek_kopyalayin`)))}function m(e){let t=`${window.location.origin}${e}`;navigator.clipboard?.writeText(t).then(()=>F.success(r(`baglanti_kopyalandi`)),()=>F.error(r(`kopyalanamadi_metni_secerek_kopyalayin`)))}let _=g({mutationFn:()=>h.post(`prompts.php`,{roadmap:n,migration:s}),onSuccess:()=>{F.success(r(`promptlar_kaydedildi`)),l.invalidateQueries({queryKey:[`prompts`]})},onError:e=>{F.error(e.message)}});return(0,$.jsx)(U,{open:e,onOpenChange:t,children:(0,$.jsxs)(L,{className:`sm:max-w-3xl`,children:[(0,$.jsx)(V,{children:(0,$.jsx)(z,{children:r(`ai_tema_olusturma_promptlari`)})}),(0,$.jsxs)(w,{defaultValue:`roadmap`,className:`min-w-0`,children:[(0,$.jsx)(`div`,{className:`-mx-1 min-w-0 max-w-full overflow-x-auto px-1`,children:(0,$.jsxs)(C,{className:`w-max`,children:[(0,$.jsxs)(x,{value:`roadmap`,className:`gap-1.5`,children:[(0,$.jsx)(D,{"aria-hidden":`true`}),r(`sifirdan`)]}),(0,$.jsxs)(x,{value:`migrate`,className:`gap-1.5`,children:[(0,$.jsx)(J,{"aria-hidden":`true`}),r(`donustur`)]}),(0,$.jsxs)(x,{value:`checklist`,className:`gap-1.5`,children:[(0,$.jsx)(P,{"aria-hidden":`true`}),r(`ai_kontrol_listesi`)]}),(0,$.jsx)(x,{value:`contract`,className:`gap-1.5`,children:r(`tema_sozlesmesi`)})]})}),(0,$.jsx)(S,{value:`roadmap`,children:(0,$.jsxs)(`div`,{className:`mt-3 overflow-hidden rounded-lg border border-border bg-card`,children:[(0,$.jsxs)(`div`,{className:`flex items-start justify-between gap-3 border-b border-border bg-muted/30 p-3`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:r(`sifirdan_tema_uret`)}),(0,$.jsxs)(f,{size:`sm`,className:`shrink-0`,onClick:()=>d(n),children:[(0,$.jsx)(q,{"aria-hidden":`true`}),r(`kopyala`)]})]}),(0,$.jsx)(I,{"aria-label":r(`prompt_metni`),value:n,onChange:e=>o(e.target.value),className:`max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0`})]})}),(0,$.jsx)(S,{value:`migrate`,children:(0,$.jsxs)(`div`,{className:`mt-3 overflow-hidden rounded-lg border border-border bg-card`,children:[(0,$.jsxs)(`div`,{className:`flex items-start justify-between gap-3 border-b border-border bg-muted/30 p-3`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:r(`mevcut_html_css_yi_hayos_a_donustur`)}),(0,$.jsxs)(f,{size:`sm`,className:`shrink-0`,onClick:()=>d(s),children:[(0,$.jsx)(q,{"aria-hidden":`true`}),r(`kopyala`)]})]}),(0,$.jsx)(I,{"aria-label":r(`prompt_metni`),value:s,onChange:e=>c(e.target.value),className:`max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0`})]})}),(0,$.jsx)(S,{value:`checklist`,children:(0,$.jsxs)(`div`,{className:`mt-3 overflow-hidden rounded-lg border border-border bg-card`,children:[(0,$.jsxs)(`div`,{className:`flex flex-wrap items-start justify-between gap-3 border-b border-border bg-muted/30 p-3`,children:[(0,$.jsxs)(`div`,{className:`min-w-0 flex-1`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:r(`ai_kontrol_listesi_aciklama`)}),(0,$.jsx)(`p`,{className:`mt-1 text-xs text-muted-foreground`,children:r(`sozlesme_surumu`,{surum:`1`})})]}),(0,$.jsxs)(f,{size:`sm`,className:`shrink-0`,onClick:()=>d(Q),children:[(0,$.jsx)(q,{"aria-hidden":`true`}),r(`kopyala`)]})]}),(0,$.jsx)(I,{readOnly:!0,"aria-label":r(`ai_kontrol_listesi`),value:Q,className:`max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0`})]})}),(0,$.jsx)(S,{value:`contract`,children:(0,$.jsxs)(`div`,{className:`mt-3 overflow-hidden rounded-lg border border-border bg-card`,children:[(0,$.jsxs)(`div`,{className:`flex flex-wrap items-start justify-between gap-3 border-b border-border bg-muted/30 p-3`,children:[(0,$.jsxs)(`div`,{className:`min-w-0 flex-1`,children:[(0,$.jsx)(`p`,{className:`text-sm text-muted-foreground`,children:r(`tema_sozlesmesi_aciklama`)}),(0,$.jsx)(`p`,{className:`mt-1 text-xs text-muted-foreground`,children:r(`sozlesme_surumu`,{surum:`1`})})]}),(0,$.jsxs)(`div`,{className:`flex shrink-0 flex-wrap gap-2`,children:[(0,$.jsxs)(f,{size:`sm`,variant:`outline`,onClick:()=>d(X),children:[(0,$.jsx)(q,{"aria-hidden":`true`}),r(`json_kopyala`)]}),(0,$.jsxs)(f,{size:`sm`,variant:`outline`,onClick:()=>d(he),children:[(0,$.jsx)(q,{"aria-hidden":`true`}),r(`llms_kopyala`)]})]})]}),(0,$.jsxs)(`div`,{className:`flex flex-wrap items-center gap-2 border-b border-border px-3 py-2 text-xs`,children:[(0,$.jsx)(`span`,{className:`font-medium text-muted-foreground`,children:r(`herkese_acik_baglanti`)}),(0,$.jsx)(`code`,{className:`rounded bg-muted px-1.5 py-0.5`,children:`/theme-contract.json`}),(0,$.jsx)(f,{size:`xs`,variant:`outline`,asChild:!0,children:(0,$.jsx)(`a`,{href:`/theme-contract.json`,download:`theme-contract.json`,children:r(`sozlesme_json_indir`)})}),(0,$.jsx)(f,{size:`xs`,variant:`ghost`,onClick:()=>m(`/theme-contract.json`),children:r(`linki_kopyala`)}),(0,$.jsx)(`code`,{className:`rounded bg-muted px-1.5 py-0.5`,children:`/llms.txt`}),(0,$.jsx)(f,{size:`xs`,variant:`ghost`,onClick:()=>m(`/llms.txt`),children:r(`linki_kopyala`)}),(0,$.jsx)(f,{size:`xs`,variant:`ghost`,asChild:!0,children:(0,$.jsx)(`a`,{href:`/theme-example.zip`,children:r(`ornek_tema_paketi`)})})]}),(0,$.jsx)(I,{readOnly:!0,"aria-label":r(`tema_sozlesmesi`),value:X,className:`max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0`})]})})]}),(0,$.jsxs)(H,{children:[(0,$.jsx)(f,{variant:`outline`,onClick:()=>t(!1),children:r(`vazgec`)}),(0,$.jsx)(f,{onClick:()=>_.mutate(),disabled:_.isPending,children:_.isPending?(0,$.jsxs)($.Fragment,{children:[(0,$.jsx)(p,{className:`size-4 animate-spin`,"aria-hidden":`true`}),r(`kaydediliyor`)]}):r(`kaydet`)})]})]})})}function Te({open:e,onOpenChange:t,themes:n}){let[a,o]=(0,Y.useState)(null),[s,c]=(0,Y.useState)(null),[l,d]=(0,Y.useState)(``),[m,_]=(0,Y.useState)(0),v=i();function y(e){if(c(null),o(null),e){if(!e.name.toLowerCase().endsWith(`.json`)){c(r(`yalnizca_json_dosyasi_secin`));return}e.text().then(e=>{try{let t=JSON.parse(e);if(!t||t.schema_version!==1||typeof t?.theme?.slug!=`string`)throw Error(`bad`);o(t),d(t.theme.slug)}catch{c(r(`gecersiz_yedek_dosyasi`))}}).catch(()=>c(r(`gecersiz_yedek_dosyasi`)))}}let b=g({mutationFn:()=>{if(!a||!l)throw Error(r(`gecersiz_yedek_dosyasi`));return h.post(`themes_import.php`,{slug:l,export:a})},onSuccess:e=>{F.success(r(`yedek_geriyuklendi`,{blok:e.imported.blocks,dosya:e.imported.files})),e.publication&&e.publication.ok===!1&&e.publication.message&&F.warning(e.publication.message),v.invalidateQueries({queryKey:[`themes`]}),t(!1),o(null),c(null),_(e=>e+1)},onError:e=>F.error(e.message)});return(0,$.jsx)(U,{open:e,onOpenChange:e=>{t(e),e||(o(null),c(null))},children:(0,$.jsxs)(L,{className:`max-w-md`,children:[(0,$.jsx)(V,{children:(0,$.jsx)(z,{children:r(`yedekten_geriyukle`)})}),(0,$.jsxs)(`div`,{className:`space-y-4`,children:[(0,$.jsxs)(`div`,{children:[(0,$.jsx)(`p`,{className:`mb-1.5 text-xs font-medium text-muted-foreground`,children:r(`yedek_dosyasi`)}),(0,$.jsx)(`input`,{type:`file`,accept:`.json`,onChange:e=>y(e.target.files?.[0]),className:`block w-full text-xs text-muted-foreground file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-xs file:font-medium`},m),s&&(0,$.jsxs)(`p`,{className:`mt-1.5 flex items-center gap-1.5 text-xs text-destructive`,children:[(0,$.jsx)(u,{className:`size-3.5`}),s]})]}),(0,$.jsxs)(`div`,{children:[(0,$.jsx)(`p`,{className:`mb-1.5 text-xs font-medium text-muted-foreground`,children:r(`hedef_tema`)}),(0,$.jsx)(`select`,{value:l,onChange:e=>d(e.target.value),className:`w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-ring`,disabled:!a,children:n.length===0?(0,$.jsx)(`option`,{children:r(`tema_yok`)}):n.map(e=>(0,$.jsxs)(`option`,{value:e.slug,children:[e.name,` (v`,e.version,`)`,e.is_active?` • `+r(`aktif`):``]},e.id))}),a&&(0,$.jsxs)(`p`,{className:`mt-1.5 text-xs text-muted-foreground`,children:[a.theme.name,` v`,a.theme.version,` — `,a.blocks.length,` blok, `,a.files.length,` dosya`]})]})]}),(0,$.jsxs)(H,{children:[(0,$.jsx)(f,{variant:`outline`,onClick:()=>t(!1),children:r(`vazgec`)}),(0,$.jsx)(f,{onClick:()=>b.mutate(),disabled:!a||!l||b.isPending,children:b.isPending?(0,$.jsxs)($.Fragment,{children:[(0,$.jsx)(p,{className:`size-4 animate-spin`,"aria-hidden":`true`}),r(`yukleniyor`)]}):r(`yedekten_geriyukle`)})]})]})})}export{xe as default};