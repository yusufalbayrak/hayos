# Tema Sistemi Sözleşmesi

> Makine okunur tek kaynak: `docs/theme-contract.json` (ve kısa özeti `docs/llms.txt`). Çelişki durumunda `ThemeValidator` ve `theme-contract.json` geçerlidir.

## 1. Genel Bakış

Bu belge, CMS'e yüklenebilen temaların yapısını, sözleşmesini ve güvenlik modelini tanımlar. Tema sistemi, kullanıcıların yapay zekâ tarafından üretilen HTML/CSS/JS sitelerini ZIP paketi halinde yükleyip, önizleyip ve tek tıkla etkinleştirebilmesini sağlar.

## 2. Tema Paketi Yapısı

```
theme.zip
├── theme.json          (zorunlu)
├── index.html          (zorunlu - ana sayfa şablonu)
├── posts.html          (zorunlu - yazı listesi şablonu)
├── post.html           (zorunlu - tek yazı şablonu)
├── 404.html            (zorunlu - bulunamadi şablonu)
├── preview.png         (isteğe bağlı - 1200x800 önerilir)
└── assets/
    ├── css/
    ├── js/
    ├── images/
    └── fonts/
```

### Zorunlu Dosyalar
- `theme.json` - Manifest (**yoksa otomatik üretilir**, bkz. İçe Aktarma Modu)
- En az bir HTML şablon (önerilen: `index.html` - Ana sayfa şablonu)
- `posts.html` - Yazı listesi şablonu (yoksa boş iskelet eklenir)
- `post.html` - Tek yazı şablonu (yoksa boş iskelet eklenir)
- `404.html` - Bulunamadı şablonu (yoksa boş iskelet eklenir)

### İçe Aktarma Modu (manifestsiz ZIP)
AI araçlarından (Lovable, ChatGPT, Claude...) çıkan zip doğrudan yüklenir:
- `theme.json` yoksa paketten üretilir (slug zip adından, roller dosya adından).
- `scripts_enabled` / `php_enabled` içerikten otomatik algılanır.
- Eksik roller (`posts`/`post`/`not_found`) güvenli iskeletle tamamlanır (uyarıyla).
- Uzak `<script>`/stylesheet indirip taranarak `assets/vendor/` altına gömülür (auto-vendor; indirilemeyen reddedilir).
- Uzak görseller uyarıyla kabul edilir (yayında çalışır; kaynak kapanırsa kırılır).
- Google Fonts (`fonts.googleapis.com` / `fonts.gstatic.com`) serbesttir.
- `method=post action="*.php"` formu çekirdek `/api/contact` ucuna bağlanır.

### Tek-Dosya HTML Modu (AIThemeAdaptor)
Tek bir `.html` dosyası (AI tarafından üretilmiş tek sayfa oturum) doğrudan ZIP yerine yüklenebilir. `themes_upload.php` `text/html` MIME veya `.html` uzantısı gördüğünde `AIThemeAdaptor` çalışır:
- DOM tabanlı bölümleme: `<header>`/`<footer>` doğrudan blok; `<main>` içindeki `hero`, `features`, `cta`, `testimonials`, `form`/`contact` içeriklere göre role atanır; kalan içerik `content` olur (bkz. rol kalıpları: `^cta(\.|_|-)`, `^contact(\.|_|-)`...).
- `<head><style>` → `assets/css/style.css`; body/kapanış `<script>` → `assets/js/main.js` (+ `scripts_enabled: true`).
- Tüm `<form>` öğeleri `method=post action=/api/contact` olarak yeniden yazılır (şablon form kuralı; `.html` action'ları validator'den `XSS_RISK` ile döner).
- Tam-doküman iskeletli `index.html`, `posts.html`, `post.html`, `page.html`, `404.html` (`{{{ blocks.* }}}`) + role başına `blocks/<role>.html` + `theme.json` üretilir.
- Adaptör çıktısı geçici dizinde `theme_package_*.zip` olarak paketlenir ve **her zaman yeniden normal validator akışından geçer** (adaptör çıktısı da güvenilmez girdidir). Hatalar görüntülü mesajla, `script_warning` da dahil olmak üzere bildirilir.

### İzin Verilen Dosya Uzantıları
- `html`, `css`, `js`, `json`, `php` (PHP yalnızca `php_enabled` temalarda; bkz. Güven Modeli)
- `xml`, `txt` (sitemap, robots, humans gibi statik SEO/metin dosyaları; sunucu kodu içeremez; kök `sitemap.xml`/`robots.txt` yayında canlı veriyle yeniden üretilir)
- `png`, `jpg`, `jpeg`, `webp`, `gif`, `ico` (SVG v1'de reddedilir)
- `woff`, `woff2`

#### SVG neden reddediliyor ve ne yapmalı
SVG, tarayıcıda çalışan bir betik taşıyabildiği için "güvenilir bir görsel" sayılamaz. Proje
kasıtlı olarak üçüncü taraf bağımlılığı kullanmaz; bu yüzden SVG'yi güvenle *denetleyen* bir
kütüphane de yoktur. Elle yazılmış bir sanitizer ise sürekli güncellenmesi gereken bir güvenlik
yüzeyi demektir. Aynı kural medya kütüphanesinde de geçerlidir: `MediaService` yalnızca raster
ve PDF/ses kabul eder, GD tabanlı olduğu için SVG'yi zaten okuyamaz.

Sonuç: **tema varlıkları ve medya kütüphanesi yalnızca raster tutulur.** Tasarımdan vektörel
bir logo geldiğinde PNG'ye dönüştürülmüş olması gerekir - paketleme anında değil.

Küçük marka logoları için pratik yol 3-4x çözünürlükte PNG'dir. Örnek: 24px yükseklikte
görüntülenen bir logo için 96×96 PNG (HiDPI'da keskin, birkaç KB). Dönüştürme araç dışında
(ör. headless tarayıcı) yapılabilir; dönüştürülen dosyanın gerçekten çizildiğini (boş saydam
çıktı almamak için) doğrulamak iyi olur.

`php admin/lib/pack-theme.php storage/themes/<tema>` paketleyicisi bu sınırı **uygular**:
pakete giremeyen bir dosya varsa (SVG, yasaklı uzantı, çift uzantı) paket **yazılmaz** ve
çıkış kodu 1'dir. Böylece eksik varlıklı bir paket üretilip canlıya çıktıktan sonra fark
edilmez. Gerçekten kasıtlı bir istisna gerekiyorsa `--allow-missing` kullanılır ve atlanan
dosyalar çıktıda açıkça listelenir. `.DS_Store` gibi işletim sistemi çöpleri ise hata
vermez, yalnızca atlanır.

### Yasaklı Dosya Türleri
- `.cgi`, `.pl`, `.py`, `.sh`, `.exe`, `.htaccess`, `.env` (PHP ailesi koşullu: manifest `php_enabled` gerektirir)
- `.htaccess`, `.htaccess`, `nginx.conf`, `httpd.conf`
- Symlink, gizli sunucu dosyaları
- İç içe arşivler (zip içinde zip)

## 3. theme.json Manifest Şeması

```json
{
  "schema_version": 1,
  "name": "Tema Adı",
  "slug": "tema-slug",
  "version": "1.0.0",
  "author": "Yazar Adı",
  "description": "Tema açıklaması (max 255)",
  "preview_image": "preview.png",
  "templates": {
    "home": "index.html",
    "posts": "posts.html",
    "post": "post.html",
    "not_found": "404.html"
  },
  "assets": [
    "assets/css/style.css",
    "assets/js/main.js"
  ],
  "scripts_enabled": false,
  "php_enabled": false
}
```

### Manifest Doğrulama Kuralları

| Alan | Zorunlu | Kurallar |
|------|---------|----------|
| `schema_version` | Evet | Desteklenen sürüm (şu an: 1) |
| `name` | Evet | 1-100 karakter |
| `slug` | Evet | Sadece küçük harf, rakam, tire (`^[a-z0-9-]+$`) |
| `version` | Evet | Semver formatı (`x.y.z`) |
| `author` | Hayır | Maks 100 karakter |
| `templates` | Evet | `home`, `posts`, `post`, `not_found` anahtarları zorunlu |
| `assets` | Hayır | Dizi; yollar tema kökünün dışına çıkamaz |
| `scripts_enabled` | Hayır | Boolean (varsayılan false); true ise yöneticiye güvenlik uyarısı gösterilir |
| `php_enabled` | Hayır | Boolean (varsayılan false); true ise tema sunucuda PHP çalıştırır (güven rozeti + audit) |
| `description` | Hayır | Max 255 karakter |
| `preview_image` | Hayır | Paket içi yol; `../` ve mutlak yol yasak |
| `templates.*` | Evet | Paket içindeki dosya yolu, `../` içermemeli |

Bilinmeyen manifest alanı kesin rettir (`INVALID_MANIFEST`): sözleşme dışı `required_variables`, `features` vb. alanlar sessizce geçilmez. İzinli anahtarlar: `schema_version`, `name`, `slug`, `version`, `author`, `description`, `templates`, `assets`, `scripts_enabled`, `php_enabled`, `preview_image`.

### Aynı Slug ve Sürüm Kontrolü
- Aynı `slug` ve `version` kombinasyonu zaten yüklüyse: **Hata** (kod: `THEME_EXISTS`)
- Farklı sürüm: Yeni sürüm olarak yüklenir, eskisi `installed` kalır

## 4. Şablon Değişkenleri (Template Variables)

Tema şablonlarında **Mustache benzeri** sözdizimi kullanılır:
- `{{ variable }}` - HTML escape'li çıktı (güvenli)
- `{{{ variable }}}` - Raw HTML (sadece izin verilen alanlar için)

### Site Değişkenleri
| Değişken | Açıklama | Tip |
|----------|----------|-----|
| `{{ site.name }}` | Site adı | string |
| `{{ site.description }}` | Site açıklaması | string |
| `{{ site.domain }}` | Site domaini (https://...) | string |
| `{{ site.language }}` | Varsayılan dil (tr, en...) | string |
| `{{ site.logo }}` | Logo URL (assets/...) | string |
| `{{ site.favicon }}` | Favicon URL | string |
| `{{ site.theme_color }}` | Tema rengi (#rrggbb) | string |
| `{{ site.author.name }}` | Yazar adı | string |
| `{{ site.author.bio }}` | Yazar biyografisi | string |
| `{{ site.author.avatar }}` | Yazar avatar URL | string |
| `{{ site.email }}` | İletişim e-postası | string |
| `{{ site.phone }}` | Telefon | string |
| `{{ site.location }}` | Konum | string |
| `{{ site.social.x }}` | X/Twitter URL | string |
| `{{ site.social.linkedin }}` | LinkedIn URL | string |
| `{{ site.social.instagram }}` | Instagram URL | string |
| `{{ site.ga_id }}` | GA4 Measurement ID | string |

### Sayfa Değişkenleri
| Değişken | Açıklama |
|----------|----------|
| `{{ page.title }}` | SEO başlığı (`<title>`, meta) |
| `{{ page.h1 }}` | Sayfanın görünür H1 başlığı; `page.title`'ı H1 olarak kullanmayın |
| `{{ page.subtitle }}` | Yazı arşivi gibi sayfalarda isteğe bağlı alt başlık |
| `{{ page.description }}` | Sayfa açıklaması (meta) |
| `{{ page.canonical }}` | Canonical URL |
| `{{ page.language }}` | Sayfa dili |

### Yazı (Post) Değişkenleri
| Değişken | Açıklama |
|----------|----------|
| `{{ post.id }}` | Yazı ID (integer) |
| `{{ post.slug }}` | Yazı slug |
| `{{ post.url }}` | Yazı tam URL |
| `{{ post.title }}` | Yazı başlığı |
| `{{ post.description }}` | Meta description (160 chr) |
| `{{ post.summary }}` | Kısa özet (descr) |
| `{{ post.cover_image }}` | Kapak görsel URL |
| `{{ post.cover_alt }}` | Kapak alt metni |
| `{{ post.category }}` | Kategori adı |
| `{{ post.published_at }}` | ISO 8601 tarih (2026-01-15T10:30:00) |
| `{{ post.published_at_formatted }}` | Biçimlendirilmiş tarih (15 Oca 2026) |
| `{{ post.reading_minutes }}` | Okuma süresi (dakika) |
| `{{{ post.body_html }}}` | **Raw HTML** - sadece sunucuda sanitize edilmiş içerik (`post.body` eski ad, ayni icerik) |

### Liste Değişkenleri
| Değişken | Açıklama |
|----------|----------|
| `{{ posts }}` | Yazı listesi (array of post objects) |
| `{{ categories }}` | Kategori listesi (string dizisi) |
| `{{ related_posts }}` | İlgili yazılar (post.html içinde, max 3) |
| `{{ navigation }}` | Menü öğeleri (`label`, `url`, `is_active`) |
| `{{ translations }}` | Yayınlanmış çeviri dilleri (`post_id` → dil listesi sözlüğü değil, dizi) |
| `{{ assets }}` | Tema asset beyanı (`css`, `js` yolları; manifest `assets` ile aynı) |

### Veri Sözleşmesi (Renderer'a verilen anahtarlar)

Zorunlu anahtarlar: `site`, `page`, `posts`, `post` (tek yazı şablonunda), `related_posts` (tek yazıda), `navigation`, `translations`, `assets`.

- `translations`: yayınlanmış çeviri dillerinin listesi (örn. `["en"]`); çevrilmiş yazıda gerçek çevrilmiş `post.title/body/descr` kullanılır, TODO bırakılmaz.
- `assets`: `{ "css": "assets/css/style.css", "js": "assets/js/main.js" }` biçiminde tema içi yollar.
- Yardımcıariatlar (`is_first`, `published_at_formatted`, `reading_minutes`, `url`) sunucu tarafında üretilir.

### Döngü Örneği (posts.html)
```html
{{#posts}}
<article class="post-card">
  <img src="{{ cover_image }}" alt="{{ cover_alt }}" loading="lazy">
  <h2><a href="{{ url }}">{{ title }}</a></h2>
  <p>{{ description }}</p>
  <span class="cat">{{ category }}</span>
  <time datetime="{{ published_at }}">{{ published_at_formatted }}</time>
  <span>{{ reading_minutes }} dk</span>
</article>
{{/posts}}
```

### Koşullu Bloklar
```html
{{#post.cover_image}}
<img src="{{ post.cover_image }}" alt="{{ post.cover_alt }}">
{{/post.cover_image}}

{{^post.cover_image}}
<div class="no-cover">Görsel yok</div>
{{/post.cover_image}}
```

### Sayfalama (pagination)
Yazı listesi ve kategori arşivi sayfalanır. Sayfa başına yazı sayısı
`settings.posts_per_page` ile ayarlanır (varsayılan `12`; `0` = sayfalama kapalı,
tek sayfa tüm yazıları listeler).

- Dosyalar: sayfa 1 `notlar.html`, sayfa 2 `notlar-2.html`, sayfa 3 `notlar-3.html` ...
  (kategori arşivinde `kategori/<slug>.html`, `kategori/<slug>-2.html` ...).
  Temiz URL'ler: `/notlar`, `/notlar-2`, `/kategori/<slug>-2`.
- Sitemap'e tüm sayfalama URL'leri girer; her sayfanın `page.canonical` değeri
  kendi URL'sidir.
- Şablonda `{{ pagination }}` nesnesi her listede bulunur:

| Değişken | Açıklama |
|----------|----------|
| `pagination.current` | Geçerli sayfa numarası (1'den başlar) |
| `pagination.total_pages` | Toplam sayfa sayısı |
| `pagination.total` | Toplam yazı sayısı |
| `pagination.per_page` | Sayfa başına yazı (0 = sınırsız) |
| `pagination.has_prev` / `has_next` | Önceki/sonraki sayfa var mı |
| `pagination.prev_url` / `next_url` | Mutlak adresler (yoksa boş string) |
| `pagination.pages` | `{ number, url, is_current }` dizisi |

```html
<nav class="pagination" aria-label="Sayfalar">
  {{#pagination.has_prev}}<a href="{{ pagination.prev_url }}" rel="prev">← Önceki</a>{{/pagination.has_prev}}
  {{#pagination.pages}}<a href="{{ url }}"{{#is_current}} aria-current="page"{{/is_current}}>{{ number }}</a>{{/pagination.pages}}
  {{#pagination.has_next}}<a href="{{ pagination.next_url }}" rel="next">Sonraki →</a>{{/pagination.has_next}}
</nav>
```

Head'de `rel=prev/next` vermek isteğe bağlıdır:
`{{#pagination.has_prev}}<link rel="prev" href="{{ pagination.prev_url }}">{{/pagination.has_prev}}`

### Randevu formu (`POST /api/appointment`)
Şablonu `action="/api/appointment"` yapın (varsayılan `/api/contact` yerine).
Alanlar: `name` + `phone` zorunlu; `branch`, `preferred_date` (YYYY-MM-DD),
`preferred_time`, `note`, `email`, gizli `website` (bal küpü) isteğe bağlı.

- Talep `mails` tablosuna "Gelen Kutusu" klasörüne düşer: konu `Randevu Talebi - {ad}`.
- Rate limit: IP başına saatte 5 (bucket `appointment`).
- Ayar `feature_appointment_form = '0'` ise gönderim 403 `disabled` döner.
- JSON gövde veya normal form gönderimi kabul edilir; başarılı gönderim 201
  (`{ok:true}`) veya `redirect_ok` hedefine 303.

```html
<form method="post" action="/api/appointment" class="randevu-form">
  <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" hidden>
  <input name="name" required placeholder="Ad Soyad">
  <input name="phone" required placeholder="Telefon">
  <select name="branch"><option>Antakya</option><option>Kırıkhan</option><option>Reyhanlı</option></select>
  <input type="date" name="preferred_date">
  <input type="time" name="preferred_time">
  <textarea name="note" rows="3" placeholder="Not (isteğe bağlı)"></textarea>
  <input type="hidden" name="redirect_ok" value="/tesekkurler">
  <button type="submit">Randevu Talep Et</button>
</form>
```

## 5. Güvenlik Modeli

### Tehdit modeli
- Saldırgan, yöneticiyi kandırıp zararlı tema ZIP'i yükletebilir (phishing / üçüncü taraf tema pazarı).
- Tema dosyaları **güvenilmeyen girdi** kabul edilir: yükleme anında allowlist + zip-slip/bomb/symlink/case-collision + yasaklı-uzantı + XSS/UNSAFE_JS taramasından geçer; geçemeyen paket reddedilir, aktif yayın değişmez.
- **Tema yükleyen admin'e güvenilir (WordPress sınırı).** Tema PHP'si (`php_enabled`) sunucuda yayın/önizleme sırasında yürütülür; kod-çalıştırma ailesi (`exec`, `system`, `eval`...) hem yüklemede hem editörde reddedilir, şüpheli işlevler uyarılır. PHP temalar panelde rozet + audit izi taşır; global kill-switch: `features.theme_php`.
- Aynı-origin'de çalışan keyfi tema JS'i admin bağlamına erişebileceği için yayın korumalıdır: **çift hostta** `script-src 'self'` ile tam yetkili; **tek hostta** `Content-Security-Policy: sandbox allow-scripts allow-forms` ile opaque origin'de çalışır (cookie/depolama yok, kimlikli admin API'lerine erişemez, iletişim formu çalışır). Ayrı-origin JS (`<script src=https>`) asla doğrudan çalışmaz; yüklemede indirilip taranarak pakete gömülür (auto-vendor).
- Regex/kelime taraması tek başına sandbox DEĞİLDİR: asıl sınırlar (a) kayıt-sırası DOM allowlist (`clean_body`), (b) render-escape (MustacheLite), (c) önizlemede sandbox-iframe + sıkı CSP, (d) yayında gerçek HTTP CSP'dir.

### Temel Prensipler
1. **Tema dosyaları = Güvensiz Girdi**: allowlist dışı her şey reddedilir (PHP koşullu: `php_enabled` + tarama).
2. **İçerik = Güvensiz Veri**: Editörden gelen her veri sunucuda doğrulanır, escape edilir.
3. **Güvenli varsayılan scriptsizdir**: JS yalnızca `scripts_enabled` modunda, açık uyarıyla; tek hostta sandbox'lı yayın.
4. **Yayın CSP'si gerçektir**: meta etiket değil, HTTP `Content-Security-Policy` başlığı (front controller + Apache `.htaccess`).

### Yükleme Ekranı Uyarısı
> "Bu tema özel JavaScript içerebilir. Yalnızca güvendiğiniz kaynaklardan gelen temaları yükleyin. Tema kodu ve harici bağımlılıkları site sahibinin sorumluluğundadır."
> Scriptsiz temalarda bu uyarı gösterilmez (`script_warning` yalnızca `scripts_enabled:true` iken döner).

### Doğrulama Kontrolleri (Yükleme Sırasında)
1. **Path Traversal**: `../`, mutlak yollar, Windows sürücü yolları (`C:\`), NUL byte
2. **Yasaklı Uzantılar**: `.cgi`, `.exe`, `.htaccess`, vb. (PHP ailesi `php_enabled` + tarama ile koşullu kabul)
3. **ZIP Bomb**: Sıkıştırılmış ZIP maks 10 MB, açılmış toplam maks 50 MB, tek dosya maks 10 MB, dosya sayısı maks 500, sıkıştırma oranı maks 100x
4. **Harici Kaynaklar**: uzak `<script>`/stylesheet indirilir, taranır, `assets/vendor/` altına gömülür (indirilemeyen `EXTERNAL_RESOURCE` ile reddedilir). Google Fonts serbesttir. Uzak görseller uyarıyla kabul edilir. Uzak API çağrıları (`fetch`) uyarılır (yayın CSP'si harici bağlantıyı engelleyebilir).
5. **Manifest**: `schema_version` desteklenmeli, `slug` formatı geçerli olmalı
6. **Şablon Yolları**: `templates.*` paket içinde olmalı, `../` içermemeli

### Şablon Güvenliği
- Normal `{{ variable }}` → `htmlspecialchars()` ile escape edilir
- `{{{ variable }}}` → Sadece **beyaz liste** alanlar için izin verilir: `post.body`, `post.body_html`, `post.faq`, `post.faq_html`, `post.json_ld`, `page.body`, `page.faq`, `page.faq_html`, `page.intro`, `page.json_ld` ve `blocks.header|hero|features|content|cta|testimonials|contact|footer`. Tam liste `docs/theme-contract.json` içindeki `raw_vars` alanıyla doğrulanır.
- Bilinmeyen `{{{ }}}` kullanımı → **Doğrulama hatası** (kod: `RAW_VAR_NOT_ALLOWED`)
- URL alanları (`href`, `src`) → İzin verilen protokoller: `https:`, `mailto:`, `/`, `#`, `assets/`, `uploads/`

## 6. Yükleme Hattı (Upload Pipeline)

```
1. Oturum + CSRF doğrula
2. Dosya gerçek ZIP mi? (mime + dosya imzası)
   2a. Değilse ve text/html/.html ise: AIThemeAdaptor -> geçici theme_package_*.zip -> adım 3'e
3. ZIP'i açmadan listele (ZipArchive)
4. Rastgele geçici klasör oluştur: /tmp/theme_upload_XXXXXX/
5. Güvenli açma (path traversal kontrolüyle her entry için)
6. Manifest oku ve doğrula
7. Şablon dosyalarını oku ve doğrula (harici bağlantı, raw var kontrolü)
7. Önizleme sürümü üret (geçici klasörde render)
8. Kullanıcı etkinleştirirse → kalıcı tema klasörüne taşı: /storage/themes/{slug}/
9. Geçici dosyaları temizle
```

### Hata Kodları
| Kod | Açıklama |
|-----|----------|
| `INVALID_ZIP` | Geçersiz veya bozuk ZIP |
| `PATH_TRAVERSAL` | `../` veya mutlak yol tespit edildi |
| `FORBIDDEN_EXTENSION` | Yasaklı dosya uzantısı |
| `ZIP_BOMB` | Boyut/sayı limiti aşıldı |
| `MISSING_MANIFEST` | theme.json yok |
| `INVALID_MANIFEST` | Manifest şema hatası |
| `MISSING_TEMPLATE` | Zorunlu şablon (`home`/`posts`/`post`/`not_found` veya `404.html`) eksik |
| `RAW_VAR_NOT_ALLOWED` | Bilinmeyen `{{{ }}}` kullanımı |
| `EXTERNAL_RESOURCE` | Harici CDN/JS/CSS tespit edildi |
| `THEME_EXISTS` | Aynı slug+version zaten var |
| `CASE_COLLISION` | Büyük/küçük harf çakışması |
| `XSS_RISK` | Inline handler / `javascript:` / iframe-object-embed-base-meta-refresh / izin verilmeyen form |
| `SCRIPTS_DISABLED` | `scripts_enabled:false` iken `.js` dosyası veya şablon `<script>` (JSON-LD hariç) |
| `MIME_MISMATCH` | Görsel uzantılı dosyada kod içeriği/MIME uyumsuzluğu |
| `INVALID_FILENAME` | Aşırı uzun / rezerve / bidi-karakterli dosya adı |
| `SYMLINK_DETECTED` | Symlink/hardlink |
| `ACTIVE_THEME_DELETE` | Aktif tema silinemez |

## 7. Önizleme Sistemi (Izole)

- **iframe sandbox** (`allow-same-origin` yalnız korumalı tema assetleri için; `allow-scripts` YOK):
  ```html
  <iframe sandbox="allow-same-origin"
          src="/admin/api/themes_preview.php?theme=slug&version=1.0.0&mode=desktop&tpl=home"></iframe>
  ```
  Önizlemede tema scriptleri hiçbir zaman çalıştırılmaz; sandbox ve `script-src 'none'` birlikte uygulanır.
- Sıkı CSP: `default-src 'none'; connect-src 'none'; form-action 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'` (+ `script-src 'none'`). Tema içindeki `<base>` silinir; yalnız CMS'in eklediği same-origin asset tabanı kullanılır. `unsafe-eval` kesinlikle yok.
- Harici script/font/CSS/iframe/ag istekleri varsayilan kapali; uzak govde sunucuda temizlenir.
- Admin cookie'si (HttpOnly+Lax) ve admin API'leri tema tarafindan erisilemez; `postMessage` sema+source kontrollu karsilanir.
- Admin DOM'una, parent'a, cookie'ye, localStorage'a, harici sunucuya veri gonderilemez.
- Masaüstü (1200px), Tablet (768px), Mobil (375px) genişlik seçenekleri + `tpl=home|posts|post|not_found`.
- Eksik asset ve render hatalari kullaniciya acikca gosterilir (`ERR_PREVIEW_*`).
- Form gonderimleri, `target="_top"`, `window.parent` yönlendirmeleri engellenir.

## 8. Tema Yönetimi (Admin Paneli)

### "Temalar" Bölümü Özellikleri
- Yüklü temaları kart olarak listele (ad, sürüm, yazar, preview görsel)
- Aktif temayı belirgin göster
- ZIP yükleme alanı (drag & drop + dosya seç)
- Doğrulama sonuçlarını göster (yeşil/kırmızı liste)
- Masaüstü/Tablet/Mobil önizleme butonları
- **Etkinleştir** butonu (onay modalı ile)
- **Geri Dön** butonu (önceki aktif tema varsa)
- **Sil** butonu (aktif olmayan temalar için, onay modalı ile)
- Aria-live ile başarı/hata duyuruları

## 9. Veritabanı Şeması (Yeni Tablo)

```sql
CREATE TABLE IF NOT EXISTS themes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(64) NOT NULL,
  name VARCHAR(100) NOT NULL,
  version VARCHAR(32) NOT NULL,
  author VARCHAR(100) DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  manifest_json JSON NOT NULL,
  storage_path VARCHAR(255) NOT NULL,
  checksum CHAR(64) NOT NULL DEFAULT '',
  status ENUM('installed','validating','ready','building','active','failed','invalid') NOT NULL DEFAULT 'installed',
  error_code VARCHAR(64) NULL DEFAULT NULL,
  error_message VARCHAR(255) NOT NULL DEFAULT '',
  installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  activated_at TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY uniq_slug_version (slug, version),
  INDEX idx_status (status)
) ENGINE=InnoDB;

-- Aktif release ve rollback bilgisi settings tablosunda:
-- k: 'active_theme', v: JSON {slug, version, activated_at, previous: {slug, version}}
```

## 10. API Uç Noktaları

| Method | Endpoint | Açıklama |
|--------|----------|----------|
| GET | `/admin/api/themes_list.php` | Yüklü temaları listele |
| `/admin/api/themes_preview.php` | Önizleme iframe içeriği |
| POST | `/admin/api/themes_upload.php` | ZIP **veya tek-dosya HTML** yükle, doğrula |
| GET | `/admin/api/themes_preview.php` | Önizleme iframe içeriği |
| POST | `/admin/api/themes_activate.php` | Tema etkinleştir |
| POST | `/admin/api/themes_delete.php` | Tema sil (aktif değilse) |
| POST | `/admin/api/themes_rollback.php` | Önceki temaya dön |

### Tüm uç noktalar için:
- Admin oturumu zorunlu
- Mutasyonlar (POST) → CSRF token zorunlu
- Hatalar: `{ "ok": false, "error": "CODE", "message": "..." }`
- Başarı: `{ "ok": true, "data": {...} }`

## 11. Statik Yayın Motoru (ThemeEngine)

### Sınıflar
- `ThemeRepository` - Tema CRUD, aktif tema getirme
- `ThemeValidator` - ZIP + Manifest + Şablon doğrulama
- `AIThemeAdaptor` - Tek-dosya HTML'i geçerli HayOS paketine çevirme (upload entegrasyonu)
- `ThemeArchiveExtractor` - Güvenli ZIP açma
- `ThemeRenderer` - Şablon render (Mustache motoru)
- `ThemePublisher` - Atomik release üretimi
- `ThemeRollbackService` - Geri alma

### Yayın CSP'si (gerçek HTTP başlığı)
- Front controller (`public/router.php`) yayınlanan TÜM site cevaplarına gerçek HTTP CSP ekler: scriptsiz temada `script-src 'none'`; scriptli temada çift hostta `script-src 'self'`, tek hostta `sandbox allow-scripts allow-forms` + açık host kaynaklı `script-src` (opaque origin; admin bağlamına erişilemez). Google Fonts her modda izinlidir.
- Yayın ayrıca `public/site/.htaccess` üretir (doğrudan-statik sunum yapan kurulumlar için ikinci katman; `Require all denied` PHP-engeli tekrarlanır çünkü alt `.htaccess` kökü ezer).
- Admin/API cevapları kendi CSP'lerini korur; site CSP'sinden etkilenmez.

### Yayın Akışı
1. Aktif temayı yükle (`ThemeRepository::getActive()`)
2. Site ayarları + içerikleri al (DB)
3. Şablonlara güvenli verileri aktar (`ThemeRenderer`)
4. Bütün siteyi geçici release klasöründe üret
5. Oluşan HTML/varlıkları doğrula (boşluk, eksik asset kontrolü)
6. Başarılı release'i atomik aktif yap (rename)
7. Önceki release'i rollback için koru (max 3 release)

## 12. Başlangıç Teması

`examples/minimal-theme/` kurulum sırasında doğrulanmış başlangıç teması olarak `storage/themes/` altına kopyalanır ve aynı `ThemePublisher` üzerinden yayınlanır. Ayrı bir PHP şablon motoru veya fallback yolu yoktur.

## 13. Dokümantasyon Dosyaları

| Dosya | Açıklama |
|-------|----------|
| `docs/THEMES.md` | Bu dosya - teknik sözleşme |
| `docs/AI-THEME-GUIDE.md` | AI prompt rehberi + değişkenler tablosu |
| `examples/minimal-theme/` | Minimal örnek tema |
| `README.md` | Kısa yükleme örneği |

## 14. Kabul Kriterleri (Özet)

1. ✅ Uyumlu AI tema ZIP'i yüklenebiliyor
2. ✅ Masaüstü/Tablet/Mobil önizleme çalışıyor
3. ✅ Etkinleştirme → yazılar yeni tasarımla statik üretiliyor
4. ✅ Tema JS'i yayın sayfalarında çalışıyor (çift hostta tam yetkili, tek hostta sandbox içinde)
5. ✅ Editör XSS'i tema üzerinden oluşmuyor (escape)
6. ✅ `php_enabled` olmayan pakette PHP reddediliyor; açık temada kod-çalıştırma işlevleri (`exec`/`eval`...) reddediliyor
7. ✅ Path traversal reddediliyor
8. ✅ Symlink reddediliyor
9. ✅ ZIP bomb/boyut limiti testleri geçiyor
10. ✅ Eksik şablon → açıklayıcı hata
11. ✅ İndirilemeyen harici script/CSS → `EXTERNAL_RESOURCE` ile ret; uzak görsel uyarıyla kabul, font allowlist'i çalışıyor
12. ✅ Aktivasyon yarıda kalırsa mevcut site çalışıyor
13. ✅ Rollback çalışıyor
14. ✅ Aktif tema silinemiyor
15. ✅ Önizleme admin oturumuna/API'ye erişemiyor
16. ✅ Ziyaretçi sayfaları PHP/DB olmadan açılıyor (statik HTML)
17. ✅ Temiz kurulum default temayla çalışıyor
18. ✅ Mevcut içerik/yayınlama/medya testleri geçiyor
19. ✅ Mobil admin'de tema yükleme/önizleme çalışıyor
20. ✅ PHP/JS syntax kontrolleri geçiyor

---

## Partial'lar (`{{> header }}`)

Tema kökündeki `partials/` klasörüne konan `.html` dosyaları şablonlardan
`{{> ad }}` ile çağrılır; üstbilgi/altbilgi her sayfada kopyalanmaz.

- `{{> header }}` → `partials/header.html`
- Alt klasör: `{{> nav/menu }}` → `partials/nav/menu.html`
- Bağımsız satırdaki etiketin girintisi partial'ın her satırına uygulanır.
- Partial içinde başka partial, `{{#...}}` döngüleri ve normal değişkenler
  çalışır (aynı veri kapsamı; `{{ var }}` escape edilir). İç içe derinlik
  sınırı 8'dir (döngü koruması).
- Tanımsız partial yayında boş basar; tema doğrulaması `MISSING_PARTIAL`
  uyarısı verir.
- Tema editöründeki kaydedilmemiş `partials/*.html` taslakları önizlemede
  diskteki dosyayı ezer.
