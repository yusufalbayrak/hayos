# AI Tema Geliştirme Rehberi

Bu belge, yapay zekâ (ChatGPT, Claude, Gemini, vb.) kullanarak CMS uyumlu tema nasıl üretileceğini açıklar.

## 1. Hızlı Başlangıç

### AI'a Vereceğiniz Prompt

Paneldaki **Temalar → "AI Promptları"** butonuna basın. Açılan pencerede dört sekme vardır:

- **Sıfırdan:** Henüz temanız yoksa bu promptu seçin. Sıfırdan HayOS uyumlu tema tasarlar.
- **Dönüştür:** Elinizdeki HTML/CSS/JS temasını görünümünü bozmadan HayOS altyapısına dönüştürür.
- **AI'a ver (kompakt):** Modele hızlıca yapıştıracağınız kısa kontrol listesi.
- **Sözleşme:** Doğrulayıcıdan üretilen güncel `theme-contract.json` ve kısa `llms.txt` özetini kopyalama.

Bu dokümanla birlikte **`docs/theme-contract.json` ve `docs/llms.txt` tek sözleşme kaynağıdır**; `ThemeValidator` değişince `php scripts/build-theme-contract.php` ile yenilenir. Panel hostunda girişsiz erişilebilen adresler: `/theme-contract.json`, `/llms.txt` (tema sözleşmesi özeti) ve `/theme-example.zip` (çalışan örnek tema). Satıcı portalındaki **Tema Yazarı Rehberi** bölümü de bu üç kaynağa bağlantı verir. Prompt şu bilgileri içerir:

- Zorunlu dosya yapısı ve limitler
- Desteklenen tüm değişkenler ve raw değişken whitelist'i
- Güvenlik kuralları (harici CDN yok; PHP yalnızca `engine=php` + `php_enabled:true`; build sistemi yok)
- Örnek `theme.json`
- Şablon sözdizimi (`{{ }}`, `{{{ }}}`, `{{# }}`)
- Blok iskelet kuralı (şablon iskeleti taşır, blok yalnızca bölüm içeriği üretir)
- Yayın çıktısı ve document-sayfa üretim kuralı

### Çıktı Beklentisi

Yapay zekâ size **ZIP yapılabilecek bir klasör yapısı** vermeli:

```
my-theme/
├── theme.json
├── index.html
├── posts.html
├── post.html
├── 404.html
├── page.html            # isteğe bağlı (CMS sayfaları)
├── blocks/              # tekrar eden bölümler (header, hero, features, content, cta, testimonials, contact, footer)
├── preview.png
└── assets/
    ├── css/
    │   └── style.css
    ├── images/
    └── fonts/
    (JS yalnızca riskli modda: scripts_enabled=true + assets/js/main.js)
```

> **Blok iskelet kuralı**: `index.html`, `posts.html`, `post.html`, `page.html`, `404.html` şablonları **kendileri** tam doküman iskeletini taşır (`<!DOCTYPE html>` ... `</html>` dahil). `blocks/*.html` içine `<!DOCTYPE>`, `<head>`, `<body>`, `<main>`, `</body>/</html>` **koymayın** - çift iskelet üretir ve tema bozuk görünür. Bloklar yalnızca o bölümün içeriğini verir (örn. `<header class="site-header">…</header>`). `<script>` etiketi ve kapanışlar şablonlarda kalır. Bloklar şablon içinde `{{{ blocks.header }}}` gibi raw çağrılır.

Bu klasörü bilgisayarınızda ZIP'leyin (`my-theme.zip`) ve panelden yükleyin.

---

## 2. Değişkenler Referans Tablosu

### Site Değişkenleri (Her şablonda kullanılabilir)

| Değişken | Açıklama | Örnek |
|----------|----------|-------|
| `{{ site.name }}` | Site adı | "Yusuf Albayrak" |
| `{{ site.description }}` | Site açıklaması | "Reklam + Yazılım uzmanı" |
| `{{ site.domain }}` | Tam site URL'si | "https://yusufalbayrak.com" |
| `{{ site.language }}` | Dil kodu | "tr" |
| `{{ site.logo }}` | Logo dosya yolu | "assets/logo.png" |
| `{{ site.favicon }}` | Favicon dosya yolu | "assets/favicon.ico" |
| `{{ site.theme_color }}` | Tema rengi | "#05070f" |
| `{{ site.author.name }}` | Yazar adı | "Yusuf Albayrak" |
| `{{ site.author.bio }}` | Yazar biyografisi | "13 yıl deneyimli..." |
| `{{ site.author.avatar }}` | Yazar fotoğrafı | "assets/avatar.jpg" |
| `{{ site.email }}` | E-posta | "iletisim@..." |
| `{{ site.phone }}` | Telefon | "+90 555 123 4567" |
| `{{ site.location }}` | Konum | "İstanbul, Türkiye" |
| `{{ site.social.x }}` | X/Twitter | "https://x.com/..." |
| `{{ site.social.linkedin }}` | LinkedIn | "https://linkedin.com/..." |
| `{{ site.social.instagram }}` | Instagram | "https://instagram.com/..." |
| `{{ site.ga_id }}` | GA4 ID | "G-XXXXXXXXXX" |

### Sayfa Değişkenleri

| Değişken | Açıklama |
|----------|----------|
| `{{ page.title }}` | SEO başlığı (`<title>`, meta) |
| `{{ page.h1 }}` | Sayfanın görünür H1 başlığı; `page.title`'ı H1 olarak kullanmayın |
| `{{ page.subtitle }}` | Yazı arşivi gibi sayfalarda isteğe bağlı alt başlık |
| `{{ page.description }}` | Meta description |
| `{{ page.canonical }}` | Canonical URL |
| `{{ page.language }}` | Sayfa dili |

### Yazı (Post) Değişkenleri

| Değişken | Açıklama | Not |
|----------|----------|-----|
| `{{ post.id }}` | Yazı ID | integer |
| `{{ post.slug }}` | URL slug | "ornek-yazi" |
| `{{ post.url }}` | Tam URL | "https://site.com/post.html" |
| `{{ post.title }}` | Başlık | string |
| `{{ post.description }}` | Meta desc (160chr) | string |
| `{{ post.summary }}` | Kısa özet | string |
| `{{ post.cover_image }}` | Kapak görsel | URL |
| `{{ post.cover_alt }}` | Kapak alt metni | string |
| `{{ post.category }}` | Kategori | "Reklam", "SEO" vb. |
| `{{ post.published_at }}` | ISO tarih | "2026-01-15T10:30:00" |
| `{{ post.published_at_formatted }}` | Biçimli tarih | "15 Oca 2026" |
| `{{ post.reading_minutes }}` | Okuma süresi | integer |
| `{{{ post.body_html }}}` | **İçerik HTML** | **Raw - escape edilmez** |

> ⚠️ **Önemli**: `post.body_html` (eski ad `post.body`) ve `post.json_ld` `{{{ }}}` (raw) olarak kullanılır. Sunucuda zaten sanitize edilmiştir. Diğer tüm değişkenler `{{ }}` (escape) ile kullanılır.

### Liste Değişkenleri

| Değişken | Kullanım Alanı | İçerik |
|----------|----------------|--------|
| `{{ posts }}` | `posts.html` | Yazı nesneleri dizisi |
| `{{ categories }}` | Tüm şablonlar | Kategori adları dizisi |
| `{{ related_posts }}` | `post.html` | İlgili yazılar (max 3) |
| `{{ navigation }}` | Tüm şablonlar | Menü öğeleri |

---

## 3. Şablon Sözdizimi

### Temel Çıktı (Escape'li)
```html
<title>{{ page.title }} - {{ site.name }}</title>
<h1>{{ post.title }}</h1>
<p>{{ post.description }}</p>
```

### Raw HTML Çıktı (Sadece izinli alanlar)
```html
<div class="post-content">
  {{{ post.body_html }}}
</div>
```

### Döngü (Listeler)
```html
{{#posts}}
<article>
  <img src="{{ cover_image }}" alt="{{ cover_alt }}" loading="lazy">
  <h2><a href="{{ url }}">{{ title }}</a></h2>
  <p>{{ description }}</p>
  <time datetime="{{ published_at }}">{{ published_at_formatted }}</time>
  <span>{{ reading_minutes }} dk</span>
</article>
{{/posts}}
```

### Koşullu Blok
```html
{{#post.cover_image}}
<img src="{{ post.cover_image }}" alt="{{ post.cover_alt }}">
{{/post.cover_image}}

{{^post.cover_image}}
<div class="placeholder">Görsel eklenmemiş</div>
{{/post.cover_image}}
```

---

## 4. Zorunlu Şablon Dosyaları

### 4.1 index.html (Ana Sayfa)
```html
<!doctype html>
<html lang="{{ site.language }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ site.name }} - {{ site.description }}</title>
  <link rel="canonical" href="{{ site.domain }}/">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <!-- Header -->
  <header>
    <a href="{{ site.domain }}/"><img src="{{ site.logo }}" alt="{{ site.name }}"></a>
    <nav>
      {{#navigation}}
      <a href="{{ url }}">{{ label }}</a>
      {{/navigation}}
    </nav>
  </header>

  <main>
    <!-- Hero / Öne Çıkan Yazı -->
    {{#posts}}
      {{#is_first}}
      <article class="featured">
        <img src="{{ cover_image }}" alt="{{ cover_alt }}">
        <h2><a href="{{ url }}">{{ title }}</a></h2>
        <p>{{ description }}</p>
      </article>
      {{/is_first}}
    {{/posts}}

    <!-- Yazı Grid -->
    <div class="posts-grid">
      {{#posts}}
        {{^is_first}}
        <article class="card">
          <img src="{{ cover_image }}" alt="{{ cover_alt }}" loading="lazy">
          <h3><a href="{{ url }}">{{ title }}</a></h3>
          <p>{{ description }}</p>
        </article>
        {{/is_first}}
      {{/posts}}
    </div>
  </main>

  <footer>
    <p>&copy; {{ site.name }} {{ current_year }}</p>
  </footer>

  <!-- scriptsiz varsayılan: <script> YASAK (yalnızca JSON-LD serbest) -->
</body>
</html>
```

> **Not**: `is_first` gibi yardımcı değişkenler sunucu tarafında eklenir. Eğer yoksa CSS `:first-child` kullanın.

### 4.2 posts.html (Yazı Listesi / Blog)
```html
<!doctype html>
<html lang="{{ site.language }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Notlar - {{ site.name }}</title>
  <link rel="canonical" href="{{ site.domain }}/notlar.html">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header>
    <a href="{{ site.domain }}/"><img src="{{ site.logo }}" alt="{{ site.name }}"></a>
    <nav>{{#navigation}}<a href="{{ url }}">{{ label }}</a>{{/navigation}}</nav>
  </header>

  <main>
    <h1>Notlar</h1>
    
    <!-- Kategori Filtre (opsiyonel JS ile) -->
    <div class="categories">
      {{#categories}}
      <button data-cat="{{ . }}">{{ . }}</button>
      {{/categories}}
    </div>

    <div class="posts-grid" id="postsGrid">
      {{#posts}}
      <article class="card" data-category="{{ category }}">
        <img src="{{ cover_image }}" alt="{{ cover_alt }}" loading="lazy">
        <div class="card-body">
          <span class="cat">{{ category }}</span>
          <h2><a href="{{ url }}">{{ title }}</a></h2>
          <p>{{ description }}</p>
          <div class="meta">
            <time>{{ published_at_formatted }}</time>
            <span>{{ reading_minutes }} dk</span>
          </div>
        </div>
      </article>
      {{/posts}}
    </div>

    <!-- Sayfalama (opsiyonel) -->
    <nav class="pagination" aria-label="Sayfalar">
      <!-- Sunucu tarafında sayfa linkleri eklenir -->
    </nav>
  </main>

  <footer>
    <p>&copy; {{ site.name }} {{ current_year }}</p>
  </footer>

  <!-- scriptsiz varsayılan: <script> YASAK (yalnızca JSON-LD serbest) -->
</body>
</html>
```

### 4.3 post.html (Tek Yazı)
```html
<!doctype html>
<html lang="{{ page.language }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ post.title }} - {{ site.name }}</title>
  <meta name="description" content="{{ post.description }}">
  <link rel="canonical" href="{{ post.url }}">
  <meta property="og:title" content="{{ post.title }}">
  <meta property="og:description" content="{{ post.description }}">
  <meta property="og:image" content="{{ post.cover_image }}">
  <meta property="og:type" content="article">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header>
    <a href="{{ site.domain }}/"><img src="{{ site.logo }}" alt="{{ site.name }}"></a>
    <nav>{{#navigation}}<a href="{{ url }}">{{ label }}</a>{{/navigation}}</nav>
  </header>

  <main>
    <article class="post-detail">
      <nav class="breadcrumb">
        <a href="{{ site.domain }}/notlar.html">Notlar</a> / {{ post.category }}
      </nav>

      <span class="tag">Öne çıkan • {{ post.category }}</span>
      <h1>{{ post.title }}</h1>
      <p class="lede">{{ post.description }}</p>

      <div class="author-meta">
        <img src="{{ site.author.avatar }}" alt="{{ site.author.name }}">
        <div>
          <strong>{{ site.author.name }}</strong>
          <time datetime="{{ post.published_at }}">{{ post.published_at_formatted }}</time>
          <span>{{ post.reading_minutes }} dk</span>
        </div>
      </div>

      {{#post.cover_image}}
      <figure class="hero-image">
        <img src="{{ post.cover_image }}" alt="{{ post.cover_alt }}">
        {{#post.cover_alt}}<figcaption>{{ post.cover_alt }}</figcaption>{{/post.cover_alt}}
      </figure>
      {{/post.cover_image}}

      <div class="post-content">
        {{{ post.body_html }}}
      </div>

      <!-- Yazar Kartı -->
      <div class="author-card">
        <img src="{{ site.author.avatar }}" alt="{{ site.author.name }}">
        <div>
          <strong>{{ site.author.name }}</strong>
          <p>{{ site.author.bio }}</p>
        </div>
      </div>

      <!-- İlgili Yazılar -->
      {{#related_posts}}
      <section class="related">
        <h2>Sonraki Notlar</h2>
        <div class="related-grid">
          <a href="{{ url }}" class="related-card">
            <img src="{{ cover_image }}" alt="{{ cover_alt }}" loading="lazy">
            <span>{{ title }}</span>
          </a>
        </div>
      </section>
      {{/related_posts}}
    </article>
  </main>

  <footer>
    <p>&copy; {{ site.name }} {{ current_year }}</p>
  </footer>

  <!-- scriptsiz varsayılan: <script> YASAK (yalnızca JSON-LD serbest) -->
</body>
</html>
```

---

## 5. Assets Klasörü Kuralları

### Yerel Varlıklar (Şart)
- Tüm CSS, font, görseller (ve riskli modda JS) `assets/` altına yerleştirilmeli
- **Harici CDN ve uzak JavaScript YASAK (Google Fonts serbest: `fonts.googleapis.com` / `fonts.gstatic.com` allowlist)**
- Font dosyaları: `assets/fonts/` (woff2 önerilir)
- Görseller: `assets/images/`
- CSS: `assets/css/style.css`
- JS (yalnızca riskli mod): `assets/js/main.js` + `scripts_enabled:true`
- Güvenli varsayılan `scripts_enabled:false`: pakette `.js` OLAMAZ, şablonlarda `<script>` YASAK (yalnızca `<script type="application/ld+json">` serbest)

### HTML'de Referans
```html
<!-- Doğru -->
<link rel="stylesheet" href="assets/css/style.css">
<!-- scriptsiz varsayılan: <script> YASAK (yalnızca JSON-LD serbest) -->
<img src="assets/images/hero.jpg" alt="...">

<!-- Yanlış - Reddedilecek -->
<script src="https://cdn.jsdelivr.net/..."></script>

<!-- Serbest: Google Fonts (allowlist: fonts.googleapis.com / fonts.gstatic.com) -->
<link href="https://fonts.googleapis.com/css2?family=Inter&display=swap" rel="stylesheet">
```

---

## 6. theme.json Örneği

```json
{
  "schema_version": 1,
  "name": "Minimal Blog",
  "slug": "minimal-blog",
  "version": "1.0.0",
  "author": "Tema Geliştirici",
  "description": "Temiz, hızlı, responsive blog teması",
  "preview_image": "preview.png",
  "engine": "mustache",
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
  "scripts_enabled": false
}
```

### 6.1 Yayın Çıktısı (Ölü Bağlantı Kuralı)

Yayınlarken **otomatik** üretilen dosyalar şunlardır:

- `index.html` - ana sayfa (home şablonu)
- `notlar.html` - yazı listesi (posts şablonu; çıktı adı her zaman `notlar.html`'dir, `notes.html`/`posts.html` değil)
- `article-<slug>.html` - her bir yazı (post şablonu); yazının gerçek adını `{{ url }}` değişkeninden alın
- `kategori/<slug>.html` - yazısı olan her kategori için otomatik arşiv (posts şablonu, filtreli)
- `404.html`, `sitemap.xml`, `robots.txt`

Özel sayfalar (hakkinda.html, hizmetler.html, kvkk.html vb.) **yalnızca** yönetim panelindeki "Sayfalar" modülünde içerikle kayıtlıysa üretilir ve iki tipi vardır:

- **`template = "document"`**: Sayfa gövdesi başlı başına tam bir HTML belgedir (DOCTYPE'dan `</html>`'e kadar). `page.html` şablonuna ihtiyaç duymaz; gövde aynen yayınlanır.
- **`template = "page"`** (standart): `page.html` şablonu + kısmi gövde ile render edilir; bu tip için `page.html` şablonu ve `"page": "page.html"` anahtarı zorunludur.
- Hiyerarşik sayfalar `ebeveyn/cocuk.html` gibi alt klasör üretir.

> Menüye/footera yalnızca gerçekte var olacak hedeflere (index.html, notlar.html, panelde içerik girilmiş sayfalar, ana sayfa anchor'ları `index.html#contact`) bağlantı verin; `"page": "page.html"` anahtarı temada yokken `template = "page"` sayfa üretilemez, ancak `template = "document"` sayfalar page.html olmadan da üretilir.

---

## 7. Sık Yapılan Hatalar ve Çözümleri

| Hata | Neden | Çözüm |
|------|-------|-------|
| `EXTERNAL_RESOURCE` | Harici CDN/JS/CSS kullanımı (Google Fonts hariç - serbest) | Bağımlılıkları `assets/` altına gömün; font için Google Fonts veya `assets/fonts/` + `@font-face` kullanın |
| `RAW_VAR_NOT_ALLOWED` | Bilinmeyen `{{{ }}}` kullanımı | Raw çıktıyı yalnızca `post.body`, `post.body_html`, `post.faq`, `post.faq_html`, `post.json_ld`, `page.body`, `page.faq`, `page.faq_html`, `page.intro`, `page.json_ld` ve `blocks.<rol>` için kullanın |
| `FORBIDDEN_EXTENSION` | `.php` dosyası ekleme | PHP yalnızca `engine=php` + `php_enabled:true` ile kabul edilir; diğer motorlarda sunucu kodu yasaktır |
| `PATH_TRAVERSAL` | `../` yolu | Tüm yollar paket içinden başlasın |
| `MISSING_TEMPLATE` | `posts.html` veya `404.html` eksik | 4 zorunlu şablon + `templates.not_found` anahtarını mutlaka ekleyin |
| `ZIP_BOMB` | Çok büyük dosya | Toplam <50MB, tek dosya <10MB, dosya sayısı <500 |

---

## 8. Test Etme

### Yerel Test (PHP sunucusu ile)
```bash
# Tema klasöründe
php -S localhost:8000
# Tarayıcıda http://localhost:8000/index.html açın
# Değişkenler boş görünecek (sunucu render etmediği için) - bu normaldir
```

### CMS'de Test
1. ZIP'i panelden yükleyin
2. Doğrulama raporunu kontrol edin
3. Masaüstü/Tablet/Mobil önizleme yapın
4. "Etkinleştir" butonuna basın
5. Siteyi ziyaret edin (`/index.html`, `/notlar.html`, `/article-*.html`)

---

## 9. Performans İpuçları

1. **CSS/JS minify etmeyin** - CMS bunu yapmaz, tema davranışını bozabilir
2. **Görselleri optimize edin** - WebP/AVIF kullanın, `width`/`height` ekleyin
3. **Lazy loading** - `loading="lazy"` ekleyin (ilk ekran hariç)
4. **CSS değişkenleri** - Renkler, spacing için CSS custom properties kullanın
4. **Font subset** - Sadece kullanılan karakterleri içeren subset font kullanın

---

## 10. Destek

- **Sorun mu var?** Panel → Temalar → hata mesajını okuyun
- **Değişken eksik mi?** Bu belgedeki tabloya bakın
- **Raw HTML mi gerekiyor?** Sadece `post.body_html` / `post.json_ld` için `{{{ }}}` kullanın

---

*Bu rehber `docs/THEMES.md` teknik sözleşmesi ile uyumludur. Her iki belgeyi birlikte okuyun.*