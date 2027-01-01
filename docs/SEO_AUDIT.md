# HayOS SEO Denetimi (SEO motoru)

`SeoAudit` yayınlanmış statik HTML çıktısını tarar; panelde **Sistem → SEO Denetimi**
ekranından çalıştırılır (`admin/api/seo_audit.php`, GET son rapor / POST tarama).
Rapor `storage/seo/audit-latest.json` dosyasına yazılır.

## Ne ölçer

- **Meta**: başlık yok / uzunluk 25-65 dışında, açıklama yok / 70-155 dışında,
  yinelenen başlık ve açıklamalar.
- **Yapı**: H1 yok / birden fazla H1, canonical eksik, `noindex`, görsel alt metni
  eksik, ince içerik (< 300 kelime).
- **İç bağlantı grafiği**: sayfa başına gelen/giden benzersiz iç bağlantı sayısı,
  ana sayfadan BFS derinliği (3+ derin uyarısı), **yetim sayfalar** (gelen bağlantı 0),
  ana sayfadan ulaşılamayanlar, kırık iç bağlantılar.
- **İç link önerileri**: yetim ya da zayıf (gelen < 2) sayfalar için; hedef başlık/slug
  anahtar kelimeleriyle kaynak sayfa metninde eşleşen (en az 2 kelime) ve zaten
  bağlantı vermeyen sayfalar önerilir (en fazla 30, skora göre sıralı).

## Puanlama

Her sayfa 100 puandan başlar, sorun kodlarına göre düşülür (ağırlıklar
`SeoAudit::ISSUE_LABELS` içinde: başlık yok -20, açıklama yok -15, ince içerik -15,
yetim -12, H1 yok -10, ulaşılamaz -10, başlık/açıklama uzunluğu -8/-6, yinelenen
başlık/açıklama -8/-6, görsel alt -6, derin -6, canonical -5, çoklu H1 -5).
Site puanı gerçek sayfaların ortalamasıdır (404 hariç); harf notu: A ≥ 90, B ≥ 75,
C ≥ 60, D < 60.

Not: sayfada hiç `<img>` yoksa alt metni uyarısı verilmez; `noindex` sayfalar
bilgi amaçlı listelenir, puan düşürmez. `assets/`, `blocks/` ve tam belge olmayan
tema parçaları taranmaz. Eşikler `SeoGate` ile aynıdır.

## API

- `GET admin/api/seo_audit.php` → `{ok, report|null, labels}`
- `POST admin/api/seo_audit.php` → taramayı çalıştırır, kaydeder (dakikada 10),
  `audit('seo_audit_run', ...)` yazar. Yayın yoksa 409 `not_published`.

## Kayıp URL (404) izleme

- Yayındaki `404.html`'e `data-404="1"` işaretli analytics beacon eklenir
  (`AnalyticsBeacon::inject`); sayfa açıldığında `track.php`'ye
  `{event: "404", path}` gider. Bot filtresi + yol başına saatte 5 sınır.
- `MissingUrls` (`missing_urls` tablosu, migration 075): yol normalize edilir
  (sorgu/blog atılır, `..` ve boşluk reddedilir), hit sayılır, son referrer host
  tutulur. `status`: open / ignored / redirected.
- Panel: **Sistem → SEO Denetimi** sayfasında "Kayıp URL'ler (404)" kartı.
  Tek tıkla "Yönlendir" (hedef yaz → `settings.redirects_json`'a kural eklenir +
  `site_rebuild()` ile yayına girer, satır `redirected` olur) ya da "Yoksay".
- API: `GET seo_audit.php` → `missing`, `missing_counts`; `POST` içinde
  `{action:"ignore", id}` / `{action:"redirect", id, to}`.

## SEO denetimi ek özellikleri

- **İçerik brifi** (`ContentBrief`): ince / düşük puanlı sayfalar için hedef
  kelimeler, önerilen başlıklar, SSS soruları, iç link fikirleri; raporda
  `briefs` alanı, panelde açılır kartlar.
- **Skor eşiği**: `seo_score_min` ayarı > 0 ve `seo_gate_mode = strict` ise
  yayın sonrası `SeoAudit` puanı eşiğin altındaysa yayın geri alınır.
- **Otomatik noindex** (`IndexPolicy`): yardımcı sayfalar (sepet, ödeme, hesap,
  istek listesi, teklif, 404 kopyası) ve 2'den az yazılı kategori arşivleri
  noindex alır; sitemap'e girmez, puan ortalamasına girmez.
- **Meta/başlık normalizasyonu**: `SeoTitle` (25-65) ve `SeoDescription`
  (70-155) yayın çıktısında her sayfaya uygulanır; arşivlere `ArchiveLinks`
  ile iç bağlantı ve kategori/blog giriş metni eklenir.

## hreflang denetimi ve otomatik çıktı

- Sayfada `<link rel="alternate" hreflang>` varsa üç kural denetlenir:
  `hreflang_no_xdefault` (x-default eksik, -3), `hreflang_duplicate`
  (aynı dil kodu iki kez, -3) ve `hreflang_no_return` (işaret edilen sayfa geri
  bağlantı vermiyor, -4). Sayfa satırında `hreflangs` (link sayısı) bulunur.
- Yayında: çeviri varyantı olan sayfa/yazıların HTML'ine `injectHreflangs` ile
  eksiksiz hreflang kümesi (dil varyantları + x-default) canonical'ın altına
  yazılır; şablonun bastığı eski hreflang linkleri temizlenir. Çevirisi olmayan
  sayfaya link eklenmez.

## SEO/GEO sağlık özeti

- `SeoHealth::collect()` (API `seo_health.php`): SeoAudit, GeoAudit, PerfGate,
  SeoGate raporlarını 0-100 puana indirip `overall` ortalaması ve harf notu
  üretir; Web Vitals p75 özetini ekler. Panel ana sayfası kartı bunu gösterir.

## Noindex gevşetme ("İndekslenebilir yap")

- Panel SEO Denetimi: "Noindex sayfalar" kartı, DB'de `no_index=1` olan
  sayfa/yazıları listeler; "İndekslenebilir yap" → `seo_audit.php
  {action:"allow_index", path}` → `pages`/`posts` üzerinde `no_index=0` +
  `site_rebuild()`. Yardımcı slug'lar ve `kategori/*` arşivleri politika gereği
  reddedilir (`policy_locked`); otomatik etiketlenmiş (DB'de bayraksız) sayfalar
  `not_found` döner.
- Denetim sayfasında sorun filtresi: "Tümü / Yalnız hreflang sorunları".
- SEO kapısı (`SeoGate::checkHtml`): hreflang kümesi varsa x-default eksikliği
  (`hreflang_xdefault`) ve tekrar eden dil kodu (`hreflang_dup`) uyarı olarak
  rapora girer (yayını durdurmaz).

## Tek çatı: içerik brifleri (SEO sayfaları + GEO soruları)

- `ContentBrief::fromGeoDropped($dropped, $brand)` GEO düşen sorularını sayfa
  brifiyle aynı alanlara çevirir (`source=geo`, `key=geo-<id>`, `question`,
  `headings`, `faq`, `keywords`, `notes`: düşen dönem + ipucu).
- `ContentBrief::unified($seoBriefs, $dropped, $brand)`: önce sayfa brifleri
  (`source=seo`, `key=seo-<path>`), sonra GEO soruları; `seo_audit.php` GET
  `briefs_all` alanında döner.
- Panel SEO Denetimi "İçerik brifleri" kartı bu birleşik listeyi gösterir;
  GEO soruları "GEO sorusu" etiketiyle aynı kartta yer alır.

## Briften sayfa taslağı

- Panel SEO Denetimi "İçerik brifleri" listesindeki her brifte (sayfa ya da GEO
  sorusu) "Taslak sayfa aç" düğmesi → `seo_audit.php {action:"brief_draft"}`.
- `PageDraft::fromBrief($pdo, $brief, $source)`: `pages` tablosuna `status=draft`
  satırı yazar (yayınlanmaz, `site_rebuild` çalışmaz). Başlık = brif başlığı;
  gövde = önerilen H2'ler + doldurma notu (GEO ise soru satırı); `faq` alanı
  brifteki SSS sorularıyla ön doldurulur (cevaplar boş, editör doldurur); slug
  Türkçe sadeleştirmeli ve çakışmada `-2`, `-3`… eki. Panel düzenleyiciye
  yönlendirir (`/pages/<id>`).
- Yarım SSS (soru var, cevap boş) taslakta saklanır: `pages_save` /
  `pages_autosave` soru dolu satırları kabul eder; yayın için en az 3 kuralı
  yalnız **tam çiftleri** sayar. Sitede `faqHtml` ve FAQPage şeması zaten tam
  cift ister, boş cevaplar yayına sızmaz. Düzenleyicide `toFaqItems` cevapsız
  satırları gösterir, `toFaqTuple` korur; SEO puanındaki `faqCount` tam çift sayar.

## Sıradaki SEO/GEO adımları

- Noindex sayfalar kartında "neden noindex" etiketi (politika / elle / arşiv).
- Kapı uyarılarına panelden aksiyon linki (denetim sayfasına derin bağlantı).

## Otomatik canonical (motor)
- `applyPageSeo` sayfada `<link rel="canonical">` yoksa `page.canonical` / `page.url` değerinden kendi canonical etiketini `<head>`e ekler (tema ya da yakalanmış tam HTML gövde basmadıysa). Mevcut canonical korunur; çeviri varyantları kendi URL'sini kullanır; arşivler ve ana sayfa da URL geçirir. Bu sayede captured WordPress gövdelerinde biriken `canonical` kapı hataları yayında kapanır.
- Denetim istisnaları: doğrulama dosyaları ve `.redirects.json` 301 kaynakları `SeoAudit`/`GeoAudit` taramasında sayfa sayılmaz.
## Otomatik H1 düzeni ve sayfa başlıkları (motor)
- `normalizeHeadings()` (applyPageSeo içinden): çift H1 → sonrakiler H2; H1 yoksa ilk H2 H1 olur; hiç başlık yoksa sayfa başlığından H1 eklenir (`<main>` ya da `<body>` başına). `h1` kapı hatası yakalanmış gövdelerde kapanır.
- Sayfalı yazı/kategori arşivlerinde `<title>` sonuna ` - Sayfa N` eklenir; `dup_title` hatası oluşmaz. `h1` değişmez.
## Otomatik Open Graph (motor)
- `ensureOgMeta()`: `<head>`te eksik `og:title`, `og:description`, `og:url`, `og:image` etiketlerini ekler. Değerler: başlık `<title>` veya sayfa başlığı, açıklama sayfa açıklaması/meta description/özet/kısa/site açıklaması, url canonical, görsel `og_image` → `seo_default_image` → `cover_image` → `logo` (göreli yollar canonical kökene göre mutlaklaştırılır, SVG atlanır). Dolu og alanları korunur; kaynak yoksa uydurulmaz. Gövde metninden kirli özet çıkarılmaz; açıklama hiç yoksa yayın sonundaki `SeoDescription` hattı temiz meta açıklamayı üretir ve eksik `og:description` etiketini ekler. `og` kapı uyarısını kapatır.
## Uyarı hijyeni (motor)
- `404.html` yayında `robots noindex` ile üretilir.
- `SeoGate::checkHtml` noindex sayfalarda `title_len`/`desc_len` uyarısı vermez; `site_name` seçeneğiyle marka adını taşıyan 15+ karakterli kısa başlık uyarılmaz.
- `SeoDescription::applyToHtml($html, $fallbacks)` cok kisa aciklamalari site aciklamasi ya da 'Güncel bilgiler, hizmetler ve iletişim bilgileri.' kuyrugu ile 70-155 araligina tamamlar; `normalizeDescriptions` site verisini gecirir.
