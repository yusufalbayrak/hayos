# HayOS Global Yol Haritası ve Öncelik Sırası

Bu dosya, 10/10 kapanışından sonraki global büyüme sırasını tek yerde tutar.
Sıra numarası çalışma sırasıdır; üstteki madde bitmeden alttakine geçilmez.

## P0, 10/10 kapanışı (hemen)

1. **Bağımsız insan pilotu:** yeni bir kullanıcının kurulumdan ilk yayına kadar
   geçen süresini ölç; `docs/PILOT.md` kontrol listesini uygula. Hedef: < 10 dk.
2. **Kurulu özel temaları dinamikleştir:** Senol Optik ve İbay Boya aktif
   temalarındaki sabit `/notlar` bağlantılarını `{{ site.posts_url }}` yap.
3. **Canlı izleme cron doğrulaması:** 29 Aralık 09:00 ilk raporunun panelde
   göründüğünü ve 0 kırık / 0 yavaş sonucunu teyit et.

## P1, küresel temel (0-30 gün)

4. **İngilizce öncelikli ürün:** admin, kurulum sihirbazı, hata mesajları,
   panel etiketleri, dokümantasyon ve pazarlama sitesi tamamen İngilizce;
   Türkçe ikinci dil olarak korunur. Eksik anahtar taraması ve i18n testi ekle.
5. **Global marka ve güven yüzeyi:** alan adı, tek sayfa ürün sitesi,
   doküman sitesi, sürüm notları/değişiklik günlüğü, durum/status sayfası.
6. **Satış ve faturalama:** Paddle veya Lemon Squeezy (Merchant of Record) ile
   lisans/abonelik, vergi/KDV, fatura, iptal ve geri ödeme akışı. Fiyatlar
   USD/EUR; ilk paket: ücretsiz çekirdek + Pro lisans.
7. **Hukuk ve uyum:** gizlilik politikası, veri işleme sözleşmesi (DPA),
   güvenlik açığı bildirim politikası, telemetri/veri politikası, WCAG hedefi.
8. **Demo ve tasarım ortakları:** ücretsiz dağıtılmış demo sandbox; İngilizce
   konuşan 10 ajansla tasarım ortağı pilotu ve geri bildirim döngüsü.

## P2, küresel ürün (31-60 gün)

9. **Kurulum seçenekleri:** Docker/VPS kurulumu, cPanel/Plesk/Hostinger tek tık,
   Cloudflare cache purge entegrasyonu.
10. **Resmî entegrasyonlar:** Stripe ödeme linki, Resend/SendGrid, GA4, GSC,
    Slack, Zapier/Make. Her biri için kurulum dokümanı ve duman testi.
11. **Tema ekosistemi MVP:** İngilizce tema pazarı, tema geliştirici CLI'sı,
    gelir paylaşımı ve doğrulama kontrolleri; mevcut 23 resmi tema başlangıç.
12. **Pro lisans paketi:** Fleet + SEO/GEO + Store + güncelleme/destek;
    çekirdek açık kaynak kalır, modül erişimi mevcut Core/Pro/Commerce
    politikasıyla uygulanır.

## P3, küresel kanıt ve dağıtım (61-90 gün)

13. **Göç vakaları:** WordPress/Webflow'dan taşınmış 5 gerçek site; önce/sonra
    hız, güvenlik ve SEO metrikleriyle vaka çalışması.
14. **Lansman ve dağıtım:** Product Hunt, GitHub, ajans toplulukları, tema
    satıcıları, affiliate ve ajans partner programı.
15. **Bağımsız güvenlik incelemesi:** dışarıdan sızma testi/inceleme ve
    erişilebilirlik (WCAG) raporu; bulgular kapatılmadan büyük lansman yok.
16. **Global ajans partner programı:** kurulum, tema, göç ve bakım geliri;
    partner portalı ve ortak pazarlama.

## Karar bekleyen 3 başlık

1. **İş modeli:** açık çekirdek + ücretli Pro (öneri) mi, tamamen ticari lisans mı?
2. **İlk hedef pazar:** İngilizce konuşan WordPress ajansları (öneri) mı,
   Avrupa'daki çok dilli KOBİ'ler mi?
3. **İlk öncelik:** WordPress göç paketi (öneri) mi, tema geliştirici ekosistemi mi?

## Bilinçli yapılmayacaklar

- Shopify'ın checkout/ödeme/vergi/kargo motoruyla doğrudan yarışmak.
- Tam fiziksel ürün ticaret platformu kurmak.
- No-code sayfa oluşturucu (Webflow/Framer) yarışına girmek.
- Eklenti ekosistemini güvenlik doğrulaması olmadan açmak.

## Başarı ölçütleri

- Kurulumdan ilk yayına süre: < 10 dk (otomatik pilot: 5 sn).
- İlk 90 günde 10 tasarım ortağı, 5 göç vakası, ilk 10 ücretli lisans.
- Yayınlanan sitede kırık link 0, yavaş sayfa 0 (izleme cron'u).
- Bağımsız güvenlik incelemesi ve WCAG raporu kapatılmış olmak.
