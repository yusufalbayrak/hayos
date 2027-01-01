# Changelog

## [1.1.0] - 2026-12-30 — SEO/GEO motoru ve panel denetimi

### SEO motoru (yayın hattı + panel)
- **GEO Probe dayanıklılık**: geçici API hatalarında (`HTTP 408/425/429/5xx`, boş yanıt, bağlantı hatası) 600ms/1200ms artan bekleme ile en fazla 3 deneme (bağlantı hatasında 2); kalıcı hatalar (401/403/400) tekrar denenmez. Profil özeti hatanın türünü de yazar (`3 hata (HTTP 429)` gibi).
- **JS tekrar temizliği + küçük görsel varyantı**: `pruneRedundantScripts` bir script'in içeriği başka bir script'e gömülüyse (ör. `i18n.js` → `main.js`) veya script iki kez çağrılıyorsa gereksiz etiketi kaldırır; `PerfGate` video/svg `img` etiketlerini görsel bütçesinden çıkarır; 200px üstü tek dosya görseller de WebP varyantlarını alır. İbay Boya JS 37.1→23.6 KB gzip.
- **CSS tekilleştirme**: `CssPipeline::dedupe` yayında aynı selector+gövde kurallarını, tekrar eden `@font-face` ve `@media` bloklarını temizler (WoodMart gibi birleştirilmiş temalarda 317 KB gzip CSS → 27 KB gzip). Adana Kulak İşitme ve Ses Duyu sitelerinde devreye alındı.
- **Font eşlemesi CSS değişkenleri, `font:` kısayolu + HTML inline stiller**: `applyFamilyMap` `--*-font-family` özel değişkenlerini, `font:` kısayolunu ve HTML `style="..."` / `<style>` içeriklerini (HTML entity'li `&quot;Roboto Condensed&quot;` dahil) çevirir. Grafinmedya'da `Roboto` + `Roboto Condensed` → `Poppins` eşlemesiyle yalnızca Poppins kaldı; `PerfGate` font dosyası bütçesi 8'e çıkarıldı (tek aile 4 ağırlık × 2 alt küme).
- **İkon fontları → SVG sprite**: `storage/icon-sprite.json` + `icon-sprite.svg` + `icon-sprite.css` varsa yayın hattı ikon `<i>/<span>` etiketlerini `<svg><use href="#sembol">` ile değiştirir; sınıf eşlemesi, Font Awesome taban sınıfı (`fas`/`fab`) ve sosyal ikon bağlamı desteklenir. İkon font aileleri CSS/@font-face'ten temizlenir, sprite + override CSS release'e kopyalanır ve sayfa `<head>`ine eklenir. Grafinmedya'da 6 ikon font ailesi (icomoon, Font Awesome 6, Defaults, WooCommerce) SVG sprite'a çevrildi; font dosyası 16→10 (kalan Poppins/Roboto metin aileleri).
- **Font aile eşlemesi**: `settings.font_family_map` JSON'u (ör. `{"Poppins":"Plus Jakarta Sans"}`) yayın CSS hattında `font-family` değerlerini yeniden yazar (`FontPipeline::applyFamilyMap`); eski ailenin `@font-face` yüzleri kullanılmayınca temizlenir. Panel/DB ayarıyla tema dosyasına dokunmadan font ailesi konsolide edilir.
- **Performans**: `injectHeroPreloads` artık alt dizinlerdeki sayfalara da LCP preload/fetchpriority ekler. Tek dosya kalan yerel tema görselleri için yayın klasöründe küçük WebP varyantları üretilip `srcset`e eklenir (kaynak temaya dokunulmaz); 100px altı UI görselleri LCP/srcset bütçesinden çıkarılır.
- **Performans kapısı**: logo/avatar/aria-hidden/küçük UI görselleri (`alt` logo, 64px altı) içerik görseli sayılmaz; LCP preload ve srcset uyarıları bunlardan tetiklenmez. Tema doğrudan `-WxH` varyantını `src` yapıyorsa (`...-1536x768.webp`) aynı kökün kardeş varyantları otomatik `srcset`e eklenir; `imageTokens` ve `optimizeImages` aynı `namedVariantSrcset()` yardımcısını kullanır.
- **Anasayfa SSS akışı**: GEO içerik brifi `/` için `home` olarak işaretlenir; `geo_engine.php` GET `home_page` (static_page_home sayfa id/başlık) döndürür. Panelde anasayfa brifi "Taslak oluştur" yerine "Anasayfa SSS’sini düzenle" düğmesiyle mevcut sayfa editörüne gider; `brief_draft` ve `brief_drafts_bulk` anasayfa için yeni taslak açmaz.
- **GEO içerik brifleri**: puanı 80 altındaki sayfaların yanı sıra `no_faq` sorunu olan tüm gerçek içerik sayfaları da brif alır (arşiv/listeleme ve yasal/yardımcı sayfalar hariç, en fazla 40). `GeoAudit` özeti `content_pages` ve `listing_pages` sayılarını verir; panelde gösterilir. `/blog` ve iptal/iade gibi yasal yollar da brif dışı.
- **GEO brifleri**: listeleme/arşiv sayfaları (`archive`, `category`, `shop`, `blog`, WooCommerce vb.) ve yasal/yardımcı sayfalar (`iade`, `şartlar`, `koşullar`, `gizlilik`...) GEO içerik brifi/SSS taslağı hedefi olmaktan çıkarıldı; `GeoAudit` sayfa satırında `listing` alanı taşır. Panelde "Tüm briflerden taslak oluştur" toplu aksiyonu (`brief_drafts_bulk`) aynı başlıkta var olan taslakları atlar.
- **Arşiv/kategori şeması**: `CollectionPage` artık `@id` ve en yeni yazıdan gelen `dateModified` taşır; `ItemList` `@id` alır. GEO denetimindeki arşiv sayfası "güncelleme tarihi yok" uyarısı kapanır.
- **GEO içerik brifleri**: GeoAudit, puanı 80 altındaki içerik sayfaları için `content_briefs` üretir (sorun başına yapılacak iş listesi, hedef kelime, önerilen H2'ler, SSS soruları). Panel GEO Motoru sayfasında brifler listelenir; "Taslak oluştur" `geo_engine.php` `action=brief_draft` ile `PageDraft` üzerinden yayınlanmayan sayfa taslağı açar. API GET `fixes` eşlemesini de döndürür.
- **Zengin sonuç şeması**: yakalanmış sitelerin blog yazıları (kendi kategori adlarıyla) artık `Article` olarak çıkar; `Article` dugumune `image`, `publisher`, `dateModified`, `articleSection`, `wordCount` ve `mainEntityOfPage` (@id) eklendi. Hizmet sayfaları (kategori `Hizmet`/`Hizmetler`) `Service` dugumu + `provider` kuruluş bağlantısı alır; `WebPage` düğümüne `@id`, `primaryImageOfPage`, `dateModified` ve Service için `about` bağlantısı eklendi.
- **Google Analytics 4**: `ensureGa4Tag` site ayarındaki `ga_id` (`G-...`) için gtag.js snippet'ini sayfa `<head>`ine ekler (analitik kapalıysa/aynı kimlik varsa tekrar eklemez). `Ga4Client` Data API'den (GSC servis hesabı Viewer) son 28 gün aktif kullanıcı/oturum/sayfa görüntüleme + en iyi sayfa/kanal özetini çeker (`storage/seo/ga4-latest.json`); `SeoIndex` ve İndeks Takibi panosu GA4 kartı + günlük otomatik tazeleme zamanlaması gösterir. Entegrasyon kasasında `google_analytics` için isteğe bağlı `property_id` alanı.
- Kayıp URL (404) izleme: 404 sayfasına `data-404` beacon'u, `missing_urls` tablosu (migration 075), panelde tek tıkla yönlendir/yoksay (`redirects_json` + otomatik yayın).
- Başlık 25-65 (`SeoTitle`) ve meta açıklama 70-155 (`SeoDescription`) yayın çıktısında normalizasyon; arşiv ve yazı listesi açıklamaları.
- `IndexPolicy`: yardımcı sayfalar (sepet/ödeme/hesap/…) ve ince kategori arşivleri noindex; sitemap dışı, puan dışı.
- hreflang: `x-default`/tekrar/karşılıklılık denetimi (`hreflang_no_return`), çeviri varyantlarına otomatik hreflang çıktısı (`injectHreflangs`), SEO kapısı uyarıları (`hreflang_xdefault`, `hreflang_dup`).
- Görsel alt metni (`ImageHelper`; süs görsellere `alt="" aria-hidden`), arşiv iç linkleri (`ArchiveLinks`), yinelenen başlık çözümü.
- SEO Denetimi panel: noindex sayfalar kartı + "İndekslenebilir yap" (`allow_index`), hreflang filtresi, göreli puan/kapı akışı.
- `SeoHealth` + `seo_health.php`: tek SEO/GEO sağlık kartı (SEO, GEO, hız bütçesi, SEO kapısı, Web Vitals p75).
- Günlük SEO indeks/trafik otomatik tazeleme (`seo-index-due`, `publish-due` cron'una bağlı): GSC + Bing + Yandex raporları 24 saatte bir yenilenir; `seo_index_auto_daily='1'` iken, sağlayıcı yoksa damga yazılmaz. Panel için `hayos_seo_index_schedule` özeti.

### İçerik brifleri (tek çatı)
- `ContentBrief`: ince/düşük puanlı sayfalar için hedef kelime, H2, SSS, iç link fikirleri; GEO düşen soruları aynı şablonda (`fromGeoDropped`, `unified`).
- `PageDraft`: brifi sayfa taslağı olarak açar (`status=draft`), H2 gövdeleri + SSS soruları ön dolu (cevaplar editörde); yarım SSS kaydetme/yayın kuralı hizalandı.

### GEO motoru
- `GeoProbe` otomatik ölçüm: OpenAI uyumlu uçlara soru seti, marka/alan adı ve kaynak URL kaydı.
- Haftalık cron (`geo-probe-due`, `publish-due` ile), Telegram + e-posta özeti (`GeoNotify`), panel GEO Takibi durum çubuğu.
- Çoklu sağlayıcı profili (`geo_providers`, migration 076/077): motor başına uç, şifreli API anahtarı, bağlantı testi ve sonuç kaydı.
- Dönem trendi (`GeoStore::trend`), düşen sorular uyarısı (`dropped`), GEO denetimi SSS taslakları (`faq_drafts`).

### Veritabanı
- Yeni migration'lar: `074_category_descr_text`, `075_missing_urls`, `076_geo_providers`, `077_geo_provider_last_test`.

### Düzeltmeler
- **Entegrasyon kasası OpenSSL yedeği**: Üretim PHP'sinde `sodium` uzantısı kapalı olduğundan kimlik bilgileri OpenSSL AES-256-GCM ile `HS2` önekli zarf olarak şifrelenir; eski libsodium secretbox kayıtları sodium varsa geriye uyumlu okunur. Böylece panelde ve CLI cron'da entegrasyon/indeks tazeleme sodium'suz çalışır.
- **CLI cron host eşiği**: `publish-due.php` / `seo-index-due.php` CLI'de `.env` içindeki `MINICMS_ADMIN_HOST` değerini `HTTP_HOST` olarak kullanır; admin-host koruması CLI cron'u bloklamaz.
- **IndexNow anahtar doğrulaması**: `pingIndexNow` ping atmadan önce `<anahtar>.txt` dosyasının canlı adreste 200 döndüğünü ve içeriğin anahtarla aynı olduğunu doğrular (3 denemeli kısa polling); doğrulanamazsa ping ertelenir (`reason=key_not_live`), böylece IndexNow tarafında 403 / negatif önbellek oluşmaz.
- **İçerik brifi/SSS taslağı gürültüsü**: `ContentBrief::isNonContentPath()` arşiv/sayfalama (`/notlar-2`, `/kategori/...`), yardımcı (`/sepet`, `/shop`, `/my-account`, `/bakim-modu`) ve yasal/iletişim sayfalarını (iletişim, gizlilik, kvkk, çerez, şartlar) brif ve GEO SSS taslağı hedeflerinden çıkarır; böylece sınırlı brif kontenjanı gerçek içerik sayfalarına kalır.
- **GEO kalibrasyonu**: marka adı geçmeyen 5 keşif sorusu (`{sektor}` yer tutuculu, `GeoStore::defaultOpenPrompts` + `ensureOpenPrompts`) eklendi; `GeoProbe::runDue` önce keşif sorularını sorar, marka geçen soruları haftalık dönüşümle kaydırır, `{sektor}` ayarını (`geo_sector`) kullanır. `GeoStore::stats/trend` artık açık uçlu görünürlük (`open_rate`), atıf oranı (`cite_rate`) ve bileşik `visibility_score` (0.7 açık + 0.3 atıf) döner; panelde "Açık uçlu görünürlük", "Atıf oranı" kartları ve sektör alanı var (`geo.php action=sector`).
- **GEO ölçümü reasoning modellerde**: `GeoProbe::ask` `max_tokens` 500 → 1500 ve zaman aşımı 20 → 30 sn; düşünen modeller (ör. LongCat 2.6 Flash) token bütçesini önce reasoning'e harcadığı için yanıt boş kalıyordu.
- **Kalan SEO uyarıları kapatıldı**: `404.html` artık `noindex` ile çıkar; `SeoGate` noindex sayfalarda (sepet/ödeme/hesap) title/description uzunluk uyarısı üretmez ve marka adını taşıyan 15+ karakterli kısa başlığı uyarmaz (`site_name` seçeneği); `SeoDescription` çok kısa açıklamaları ve cümle sonundan kırpıldığı için 70 altına düşen uzun açıklamaları yedeklerle 70-155 aralığına tamamlar (site açıklaması varsa önce o kullanılır).
- **Otomatik Open Graph**: `ensureOgMeta` tema eksik `og:title`, `og:description`, `og:url`, `og:image` alanlarını tamamlar (başlık `<title>`/meta başlıktan, açıklama sayfa açıklamasından (yoksa özet/kısa/site açıklaması; son hatta `SeoDescription` meta açıklamadan üretip eksik `og:description`'ı da ekler), ufuk canonical'dan, görsel `og_image` > `seo_default_image` > kapak > logo sırasıyla). Mevcut dolu og alanlarına dokunulmaz; görsel kaynağı yoksa og:image uydurulmaz.
- **H1 düzeni (otomatik)**: `applyPageSeo` çıktıda tam 1 H1 bırakır: çift H1'de fazlası H2'ye indirilir (attr/class korunur), H1 yoksa ilk H2 H1'e terfi eder, hiç başlık yoksa sayfa başlığından `<main>`/`<body>` başına H1 eklenir.
- **Sayfalı arşiv başlıkları**: `notlar-2.html`, `kategori/<slug>-2.html` gibi sayfalara ` - Sayfa N` eklenir; sayfa 1'le aynı `<title>` (dup_title) oluşmaz, `h1` sayfa 1 başlığı olarak kalır.
- **Otomatik canonical**: `applyPageSeo` artık tema canonical etiketi basmadıysa (özellikle başlı başına HTML gövdeden üretilen `document` sayfaları ve yakalanmış gövdeler) sayfanın kendi URL'sini `<link rel="canonical">` olarak `<head>`e yazar; mevcut canonical'a dokunulmaz. Çevrilmiş sayfa varyantları kendi URL'lerini alır; yazı listesi/kategori arşivleri ve ana sayfa yedeği de canonical taşır.
- SEO/GEO denetimi yanlış pozitifleri: arama motoru doğrulama dosyaları (`google*.html`, `yandex_*.html`, `BingSiteAuth.xml`) ve `.redirects.json` içindeki 301 kaynakları `SeoAudit`/`GeoAudit` sayfa listesinden düşülür.
- Uzun yayınlarda (CPU ağırlıklı 10+ dk) MySQL bağlantısı kopunca ("2006 gone away") release doğrulaması yanlışlıkla "Sitemap eksik URL" veriyordu: `ResilientPdo` (otomatik yeniden bağlanma, `publish-cli` kullanır) + `validateRelease` artık noindex dosyaları HTML'den de okur; doğrulama hataları error_log'a yazılır.

### Dokümanlar
- `docs/DEPLOY-v1.1.0-20261230.md`: sürüm yayın adımları (yedek, kod/panel güncelleme, migration 074-077, yayın, doğrulama, geri dönüş).

### Araçlar
- `scripts/preflight-deploy.php`: `--site=<dizin|kisa-ad>` ve `--domain=https://...` parametreleri; verilmezse `public/site` alan adı canonical'dan algılanır, yanlış site/alan adı karşılaştırması olmaz.

### Test
- PHP: 1263 test / 0 hata · smoke 5/5 · vitest 2 yeni test · `npm run typecheck` + eslint temiz.
- Panel assetleri yeniden derlendi (`public/admin`).

## [Unreleased] — React + shadcn/ui admin + public/site sınırı
- Tek admin: `src/` React/TypeScript modülleri (Vite build → manifestli `public/admin/assets/`, self-host).
- Resmî shadcn/ui Radix bileşenleri, Lucide, React Hook Form+Zod ve TanStack Query/Table kullanılır; önceki panel kaynakları tamamen kaldırıldı.
- Eski Tailwind monolit (`admin/app.js|themes.js|style.css|css|vendor`), `resources/admin` kopyaları, `bin/build-admin.sh`, eski seed kaldırıldı.
- Yayın sınırı: `public/site/` atomik switch; `public/admin/` + giriş noktaları temadan etkilenmez (E2E kanıtlı).
- Tek `ThemePublisher` yayın hattı; eski sitegen, paralel admin ve statik portföy çıktıları kaldırıldı.
- Tema JS'i yalnızca ayrı admin/site alan adlarıyla çalışır; scriptsiz temalarda JS kopyalanmaz, harici kaynaklar reddedilir.
- Kurulum başlangıç temasını otomatik yayınlar; medya yalnızca yeniden kodlanmış güvenli `/uploads/` dosyaları olarak sunulur.
- Editöre Önizle butonu (`preview.php` + `preview-view.php`); backup restore transaction + pre-snapshot; bülten token hash/süre/tek-kullanımlık (015).
- CI: PHP 8.1-8.4 matrisi + `npm ci/typecheck/lint/build:admin`; release temiz-dizin smoke; healthcheck gerçek uca bağlı.

## [0.1.0] - 2026-09-09 — HayOS ilk kararlı iskelet (tema sistemi)
- Temiz kurulum: tek migration kaynagi (database/migrations), installer notr + zip/gd kontrolu.
- Guvenli tema hatti: allowlist ZIP validasyon, kotu-paket ret testleri, izole onizleme (sandbox+siki CSP).
- Sablon motoru: MustacheLite alt kumesi (escape/raw-beyazliste/dongu/kosul), ornek tema + SEO sozlesmesi.
- Atomik yayin: hedef-tema param, kilit, once-kaydet, public/ canonical, DB-sonrasi, 3-release, tek-tik rollback.
- Admin tema ekrani: dnd+ilerleme, kartlar, sandbox onizleme, modal, ARIA, audit.
- Diger: double opt-in mail, track rate/bot, SEO 4 ek kontrol, subs SaaS temizligi, takvim ev_time.
- CI (PHP 8.1/8.2/8.3 matris) + Dockerfile (pdo_mysql/mbstring/dom/curl/fileinfo/gd/zip) + release workflow + checksum.


## [1.0.0-dev] - product-core dalı
- Marka (site/yazar/logo/favicon/dil/saat dilimi/sosyal) ayarlara taşındı; üretici ve panel kodu ayarlardan okuyor.
- Installer: ortam kontrolleri (PHP/ext, uploads/backups yazılabilirlik, HTTPS bilgisi), marka adımı, uygulama anahtarı, `baseline-1.0.0-schema.sql` işareti, kilit.
- `schema.sql` 1.0.0 başlangıç şeması ilan edildi; demo içerik `seed_demo.php` paketine ayrıldı.
- Sistem Sağlığı: sürüm + şema + üretim + cron + yedek + disk + yükleme + yazılabilirlik + eksik ayar uyarısı.
- Ürün iskeleti: `.env.example`, `composer.json` (PSR-4), `docker-compose.yml`, README/LICENSE/CHANGELOG/CONTRIBUTING/SECURITY.
