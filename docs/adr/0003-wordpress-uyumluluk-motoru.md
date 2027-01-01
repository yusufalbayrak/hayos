# ADR 0003: WordPress Uyumluluk Motoru (Reddedildi)

Tarih: 2026-12-29
Durum: Reddedildi, ADR 0004 ile değiştirildi

## Karar

HayOS'a opsiyonel bir **WordPress uyumluluk motoru** eklenecek. Bu mod, bir WordPress sitesinin temasını, alt temasını, eklentilerini, customizer ayarlarını, sayfa yapıcı CSS'lerini ve WooCommerce şablonlarını değiştirmeden çalıştırır. Amaç, her WordPress temasında tasarım kaybı olmadan taşıma sağlamaktır.

HayOS çekirdeği hafif ve MIT lisanslı kalır; WordPress uyumluluk motoru ayrı, opsiyonel ve GPL uyumlu bir bileşen olarak paketlenir.

## Neden

- WordPress teması PHP şablonları, hook'lar, customizer, widget'lar, sayfa yapıcılar ve eklenti API'lerinden oluşan bir çalışma zamanıdır; statik Mustache temasına otomatik ve kayıpsız çevrilemez.
- `example.com` örneği: Astra 4.8.9 (29 MB), 213 KB `astra-settings`, ayrı UAGB CSS'leri, özel CSS, WooCommerce ve Astra Sites içeriği. Bunların Mustache karşılığına otomatik çevrilmesi garanti edilemez.
- "Her tema, sıfır tasarım kaybı" ancak temayı çalıştıran bir WordPress runtime ile mümkündür.

## Mimari

Her legacy site için:

- `compat-wp/` altında WordPress çekirdeği, `wp-content/` (tema, eklenti, uploads) ve üretilmiş `wp-config.php`
- Ayrı WordPress veritabanı (HayOS veritabanı ile karışmaz)
- HayOS ayarı: `site_engine = wordpress`, `compat_path`, `compat_db_*`
- Yönlendirme:
  - Site ön yüzü (`/`) WordPress `index.php` tarafından sunulur
  - HayOS paneli (`/panel` veya ayrı admin host) HayOS'ta kalır
  - WordPress admin (`/wp-admin`) ayrı erişim politikası ve güvenlik sıkılaştırmasıyla açılır
- Sağlama (provisioning):
  - SQL dump veya `.wpress`/zip içinden veritabanı + `wp-content` alınır
  - `wp-config.php` üretilir, tuzlar yenilenir, `siteurl`/`home` hedef alan adına çevrilir
  - Permalink ve rewrite kuralları kurulur
  - Tema dosyalarına hiç dokunulmaz
- İzolasyon: Her site kendi docroot'unda ve kendi PHP sürecinde çalışır; HayOS storage ve admin dosyalarına erişemez.

## Lisans sınırı

- HayOS çekirdeği: MIT
- WordPress uyumluluk motoru: WordPress GPLv2 bileşenleri içerir; çekirdek dağıtımdan ayrı indirilir veya ayrı paket olarak sunulur
- Bu ayrım `THIRD-PARTY-LICENSES.md` ve release dokümantasyonunda açıkça belirtilir

## Aşamalar

### W0: Spike

- `example.com` için WordPress çekirdeği + `wp-content` + veritabanı dump'ı yerel staging'e alınır
- Site değiştirilmiş tema/eklenti olmadan çalıştırılır
- Canlı ve staging ekran görüntüleri desktop/mobilde pixel-diff ile karşılaştırılır
- Çıktı: tasarım farkı raporu

### W1: HayOS entegrasyonu

- `settings` üzerinde `site_engine=wordpress` ve compat alanları
- Router'da site engine yönlendirmesi; `/panel` korunur
- CLI: `compat-wp:provision`, `compat-wp:status`
- Panelde site türü ve durum göstergesi

### W2: Otomatik göç

- SQL dump, `.wpress` veya zip arşivinden otomatik kurulum
- `siteurl`/`home` değişimi, arama-değiştirme, medya yolları
- Yedekleme ve geri alma
- SSRF ve arşiv güvenliği (zip traversal, boyut sınırı)

### W3: Güvenlik, performans ve yayın

- Sayfa önbelleği, object cache uyumu
- WordPress güncelleme politikası ve kilitleme
- GPL bileşen paketleme ve lisans dokümantasyonu
- 11 site hedefi bu modla tek tek taşınabilir

## Kabul kriterleri

- Tema ve eklenti dosyaları kaynakla byte düzeyinde aynı
- Test edilen sayfalarda desktop ve mobil pixel-diff farkı yok veya yalnız yazı tipi yumuşatması seviyesinde
- Formlar, menüler, WooCommerce sayfaları, sayfa yapıcı blokları çalışıyor
- HayOS paneli ve WordPress admin birbirinin oturumunu ezmiyor
- Yedekten geri dönüş çalışıyor

## Sonuçlar

- HayOS artık "her siteyi Mustache temasına çeviren" bir araç değil; WordPress sitelerini değiştirmeden barındıran, kontrol panelini HayOS'ta tutan hibrit bir platform olur.
- Tema uyumluluğu sınırsız hale gelir; karşılığında her legacy site için WordPress bakımı, güncelleme ve güvenlik yükü de taşınır.
- Yeni HayOS siteleri hafif Mustache temaslarıyla, eski WordPress siteleri compat runtime ile çalışabilir; iki mod aynı panelden yönetilir.
