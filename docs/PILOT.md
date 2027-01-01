# İlk yayın pilotu

Amaç: yeni bir kullanıcının kurulumdan ilk başarılı yayına kadar geçen süreyi
ölçmek ve sürtünmeleri kapatmak.

## Ölçüm aracı

- Panel: İlk Yayın kartı (`stats_get.php` içindeki `first_run` alanı).
- CLI: `php scripts/first-run-report.php --json`
- Başlangıç anı `admin/install.php` içinde `FirstRunMetrics::ensureStarted()`
  ile bir kez yazılır; ilk başarılı yayın `ThemePublisher` tarafından
  `FirstRunMetrics::markPublished()` ile bir kez işaretlenir.

## 28 Aralık 2026 ölçümleri

| Site / kurulum | Başlangıç | İlk yayın | Süre |
|---|---|---|---|
| senoloptik.com.tr (canlı kurulum) | 2026-12-28 08:35 UTC | 2026-12-28 17:27 UTC | 8 sa 51 dk |
| ibayboya.com (canlı kurulum) | 2026-12-26 00:09 UTC | 2026-12-28 19:22 UTC | 2 gün 19 sa |
| `hayos_smoke` otomatik kurulum (CLI smoke) | aynı saniye | aynı saniye | 0 sn |
| Pilot Optik (otomatik yeni kullanıcı turu) | form açılışı 20:10:05 UTC | canlı site 20:10:10 UTC | 5 sn (duvar 9 sn) |

Canlı iki değer gerçek üretim kurulumlarını ölçer; içerik taşıma ve yayın
hazırlığı içerdiği için yeni kullanıcı hedefiyle doğrudan kıyaslanmamalı.
Otomatik smoke değeri insan akışını ölçmez, yalnızca ölçüm kancasının
çalıştığını kanıtlar.

## Pilot turu 1 (28 Aralık 2026)

Temiz veritabanı + sıfır kurulumla otomatik yeni kullanıcı turu çalıştırıldı:
kurulum formu dolduruldu, giriş yapıldı, panel kontrol listesi açıldı.
Sonuç: **5 sn** (3,2 sn okuma payı dahil; toplam duvar süresi 9 sn), kontrol
listesi **4/4**, site canlı.

Pilot üç sürtünme çıkardı ve hepsi düzeltildi:
1. Başlangıç UTC, yayın +03 yazıldığı için süre `null` dönüyordu; tüm damgalar UTC.
2. Kurucu başlangıç temasını kurmuyordu; artık `minimal-theme` otomatik geliyor.
3. Ölçüm başlangıcı tema provizyonundan sonra yazıldığı için süre 0 çıkıyordu;
   artık formun ilk açılışı başlangıç, provizyon yayını ise bitiş.

## Bağımsız insan turu için kontrol listesi

1. Temiz veritabanı + `admin/install.php` ile kurulumu başlat; kronometreyi
   başlat. Hedef: ilk yayına kadar < 10 dk.
2. Panelde ilk yayın kontrol listesini takip et (site adı, tema, ilk sayfa).
3. Hazır bir tema seç, bir sayfa ve bir yazı oluştur, yayınla.
4. `php scripts/first-run-report.php --json` çıktısını kaydet.
5. Sürtünme noktalarını (takılan adım, gereksiz alan, anlaşılmayan buton)
   not al ve aynı gün düzelt.
