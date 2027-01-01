# ADR 0004: Görsel Tema Kopyalama ile HayOS Teması Üretimi

Tarih: 2026-12-29
Durum: Kabul edildi
İlgili: ADR 0003 (reddedildi)

## Karar

Göç sırasında kaynak sitenin **görünümü** otomatik olarak HayOS temasına aktarılır. WordPress çekirdeği, PHP teması, eklentileri veya sayfa yapıcı JS'i taşınmaz. Amaç, kullanıcının sitenin yeni HayOS kurulumunda aynı tasarımı görmesi; ek bir çalışma zamanı veya modül kurulmamasıdır.

Bu iş mevcut göç/transfer akışının bir adımıdır: içerik WXR ile gelir, tema ise görsel kopyalama ile HayOS teması olarak üretilir.

## Neden

- Kullanıcı eklenti ve PHP tema devralmak istemiyor; yalnızca görünümün korunmasını istiyor.
- WordPress uyumluluk motoru (ADR 0003) HayOS'u ikinci bir WordPress bakım yüküne sokuyordu; ürünün hafif yapısına aykırıydı.
- Tema görünümü, canlı sayfanın tarayıcıda hesaplanmış HTML/CSS/font/görsel çıktısından yeniden üretilebilir; PHP'nin nasıl çalıştığını taşımak gerekmez.

## Mimari

Göç hattına `ThemeCapture` adımı eklenir:

1. Kaynak sitenin temsilci sayfaları (home, page, post, arşiv, iletişim vb.) desktop ve mobil viewport'ta başsız tarayıcıyla açılır.
2. Sayfanın header/footer ve ana içerik bölgeleri HTML olarak çıkarılır; `script`, `noscript`, reklam ve eklenti artıkları temizlenir.
3. Kullanılan CSS dosyaları, satır içi stiller, fontlar, logolar ve arka plan görselleri indirilir; asset yolları HayOS `/assets/` yapısına çevrilir.
4. Header/footer HayOS bloklarına; ana içerik `page.html` / `post.html` içindeki içerik yuvasına yerleştirilir. Renk, tipografi ve boşluklar canlı hesaplanmış stillerden alınır.
5. Üretilen tema `storage/themes/<slug>_<version>/` altına yazılır, `themes` tablosuna kurulur ve aktif edilir.
6. Yayınlanan HayOS sayfası ile kaynak sayfa aynı viewport'larda ekran görüntüsü alınarak pixel diff karşılaştırılır. Fark eşiğin üzerindeyse tema yayına alınmaz; otomatik düzeltme veya rapor üretilir.

## Kapsam ve sınır

- Taşınan: logo, renkler, tipografi, header/footer düzeni, butonlar, kartlar, boşluklar, bölüm sırası, responsive görünüm, statik içerik HTML/CSS'i.
- Taşınmayan: WordPress PHP kodu, eklenti mantığı, form gönderim altyapısı, üyelik, sepet/ödeme, filtreler, slider/tab gibi etkileşimli eklenti davranışları. Görünümleri korunur; gerçek işlevleri HayOS modülleri veya sağlanan basit JS ile sonradan tamamlanır.
- WooCommerce sayfalarının görünümü taşınabilir; sipariş/sepet işlevi Commerce modülüne aittir.
- Kaynak sayfanın bot koruması, giriş gerektirmesi veya kişiselleştirilmiş içerik göstermesi durumunda o sayfa atlanır ve raporlanır.

## Kabul kriterleri

- Üretilen HayOS teması kaynak sayfayı ek bir WordPress bağımlılığı olmadan, aynı font ve görsellerle gösterir.
- Desktop ve mobil pixel diff sonuçları raporda görünür; eşik altındaki sayfalar yayına alınır.
- Kullanıcı panelden yazı/sayfa içeriğini düzenleyebilir; tema kaynağı bir Mustache temasıdır.
- Ek modül veya WordPress kurulumu gerekmez.

## Sonuçlar

- Herhangi bir WordPress teması için görsel süreklilik sağlanabilir; ancak eklenti davranışları taşınmaz.
- "Sıfır tasarım kaybı" iddiası pixel diff ölçümüyle sayfa bazında kanıtlanır; ölçülmeyen sayfa için iddia edilmez.
- ThemeCapture göç akışının parçasıdır; ayrı bir ürün modülü çıkarmaz.
