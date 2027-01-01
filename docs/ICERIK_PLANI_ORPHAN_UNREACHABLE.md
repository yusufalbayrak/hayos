# Orphan / unreachable içerik planı

Tarih: 30 Aralık 2026

## Durum

Motor tarafında iki false positive düzeltildi:

- Arama motoru doğrulama dosyaları (`google*.html`, `yandex_*.html`, `BingSiteAuth.xml`) SeoAudit ve GeoAudit ortalamalarından çıkarıldı.
- `.redirects.json` içindeki 301 kaynakları SeoAudit ve GeoAudit taramasından çıkarıldı.

Sonuç:

- senoloptik.com.tr: orphan 0, unreachable 0.
- yusufalbayrak.dev: `/kategori/hizmet` canlıda 301 → `/notlar` dönüyor; motor artık bu dosyayı saymıyor. Orphan 0, unreachable 0.
- ibayboya.com: kalan 3 gerçek sayfa var.

## İbayboya içerik planı

### 1. `/elektrostatik-toz-boya`

Kanıt: SeoAudit skoru 57; 277 kelime; `orphan` ve `unreachable`; hiçbir sayfadan bu sayfaya `<a href>` yok.

Yapılacaklar:

1. `/hizmetler` sayfasındaki hizmet kartlarına veya açıklama bölümüne `/elektrostatik-toz-boya` bağlantısı ekle. Bağlantı metni: `Elektrostatik toz boya`.
2. Ana sayfadaki hizmetler bölümünde varsa aynı sayfaya bir bağlantı ekle; yoksa `/hizmetler` üzerinden erişim yeterli.
3. `/toz-boya-rehberi-ve-atolye-notlari` ve `/elektrostatik-toz-boya-renk-hakimiyeti` sayfalarının ilgili yazı veya CTA bölümünden bu sayfaya geri bağlantı ver.
4. `/hizmetler` sayfasındaki hatalı `hreflang` etiketlerini düzelt. Şu anda `hreflang="tr"` ve `hreflang="x-default"` adresleri `/elektrostatik-toz-boya` gösteriyor; `/hizmetler` sayfası için `/hizmetler` olmalı veya tek dilli sayfada hreflang kaldırılmalı. Bu düzeltme `/hizmetler` üzerindeki `hreflang_no_return` sorununu da kapatır.
5. İçerik 300 kelimenin altında olduğu için hizmet açıklamasına kısa bir süreç, uygulama alanı veya SSS bölümü eklenmeli.

Kabul ölçütü: `/elektrostatik-toz-boya` için inbound en az 1, ana sayfadan derinlik en fazla 2, `orphan` ve `unreachable` yok.

### 2. `/toz-boya-rehberi-ve-atolye-notlari`

Kanıt: SeoAudit skoru 61; 149 kelime; `unreachable`; sadece `/elektrostatik-toz-boya-renk-hakimiyeti` sayfasından link alıyor ve o sayfa da sadece bu sayfaya link veriyor. İki sayfa kapalı bir ada oluşturuyor.

Yapılacaklar:

1. Ana sayfaya veya `/hizmetler` sayfasına `Yazılar` ya da `Toz boya rehberi` başlıklı bir bağlantı ekle: `/toz-boya-rehberi-ve-atolye-notlari`.
2. Site footer'ına veya üst menüye `Yazılar` bağlantısı eklemek bu hub sayfasını kalıcı olarak ana siteden erişilebilir yapar.
3. Sayfa başlığı şu anda `Yazılar | İbay Boya` ve başlık uzunluğu sorunu var. Öneri: `Toz Boya Rehberi ve Atölye Notları | İbay Boya`.
4. İçerik 300 kelimenin altında; rehber sayfasına kısa bir giriş, konu başlıkları ve ilgili yazı listesi ekle.

Kabul ölçütü: hub sayfası ana sayfadan en fazla 2 tıkla erişilebilir, inbound en az 1, `unreachable` yok.

### 3. `/elektrostatik-toz-boya-renk-hakimiyeti`

Kanıt: SeoAudit skoru 84; 393 kelime; `unreachable`; sadece hub sayfasından link alıyor. Hub sayfası ana siteden erişilebilir hale gelince bu sayfa da erişilebilir olacak.

Yapılacaklar:

1. Bu sayfaya `/elektrostatik-toz-boya` hizmet sayfasından ilgili içerik bağlantısı ekle.
2. Sayfadaki görsellerin alt metinlerini doldur.
3. Hub sayfasındaki listede bu yazının başlığı ve kısa açıklaması görünür olsun.

Kabul ölçütü: inbound en az 2, ana sayfadan derinlik en fazla 3, `unreachable` yok.

### 4. İlgili kırık bağlantı

LinkChecker ibayboya.com üzerinde `/notlar.html` hedefli 1 kırık bağlantı buldu. Bu bağlantı `/toz-boya-rehberi-ve-atolye-notlari` sayfasına yönlendirilmeli veya kaldırılmalı. Bu, yeni rehber hub bağlantısıyla aynı içerik düzenlemesinde çözülebilir.

## Yusufalbayrak.dev

`/kategori/hizmet` için içerik değişikliği gerekmiyor. Canlı adres zaten 301 ile `/notlar` sayfasına gidiyor ve `.htaccess` içinde kural mevcut. Motor artık yönlendirme kaynağını denetim dışında tutuyor.

Kalan içerik notları ayrı iş kalemi:

- Hukuki sayfalar (`/gizlilik-politikasi`, `/kvkk`, `/sartlar-kosullar`, `/mesafeli-sozlesme`) 300 kelimenin altında.
- GEO tarafında hukuki sayfalarda FAQ, sayısal kanıt ve liste eksikleri var.

## Uygulama sırası

1. İbayboya `/hizmetler` sayfasına `/elektrostatik-toz-boya` linkini ve doğru hreflang etiketlerini ekle.
2. İbayboya ana sayfa veya footer üzerinden `/toz-boya-rehberi-ve-atolye-notlari` hub bağlantısını ekle.
3. Hub sayfasından ve hizmet sayfasından ilgili yazıya geri bağlantı ekle.
4. `/notlar.html` bağlantısını düzelt.
5. Yayınla ve doğrula: SeoAudit `orphan=0`, `unreachable=0`, `hreflang_no_return=0`; LinkChecker `broken_links=0`.
