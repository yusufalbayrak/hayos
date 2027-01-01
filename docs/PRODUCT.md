# HayOS Ürün Tanımı

## Konumlandırma

HayOS, tek site odaklı ve paylaşımlı hostingde çalışabilen bir mini CMS'dir. Yönetim paneli PHP + MySQL ile çalışır; ziyaretçi sayfaları `ThemePublisher` tarafından statik HTML olarak yayınlanır. Amaç, içerik ve tema işini bir ajansın/bağımsız geliştiricinin hızlı teslim edebilmesi; yayın çıktısının hızlı, güvenli ve SEO/GEO açısından denetlenebilir olmasıdır.

Kısa değer önerisi: **kur, tasarla, yayınla, ölç; statik hızı koru.**

## Hedef kullanıcı

- Tek sitesini yöneten kurumsal/kişisel marka sahibi
- Birden fazla müşteri sitesi işleten küçük ajanslar (Fleet ile)
- Tema üreten bağımsız geliştiriciler ve AI destekli tema iş akışı kullanan ekipler

## Ürün katmanları

| Katman | Durum | Kapsam |
|---|---|---|
| Çekirdek | Aktif | Sayfalar, yazılar, kategoriler, medya, menüler, şablonlar, yorumlar, formlar, bülten, analitik, ayarlar, kullanıcılar, güvenlik, yedek/geri yükleme, aktarım, güncelleme |
| Tema | Aktif | `theme.json` sözleşmesi, ZIP doğrulama, mustache/raw/php motorları (php varsayılan kapalı), atomik yayın, rollback, tema editörü, AI promptları ve herkese açık `theme-contract.json` |
| SEO/GEO | Aktif | Sitemap, robots, JSON-LD, canonical, yönlendirmeler, SEO skoru/kapısı, GEO motoru, AI yönlendirme takibi, `llms.txt`, IndexNow/GSC |
| Hız | Aktif | Web vitals, performans kapısı, tema CSS/font/görsel optimizasyonu, statik yayın |
| Mağaza | Modül | Yerel katalog, lisans anahtarları, satıcı portalı, ürün moderasyonu, hakedişler, Stripe webhook |
| Fleet | Modül | Site anahtarı, uzak ajan, toplu işlemler, zamanlanmış bakım/yayın |
| Eklenti/Entegrasyon | Deneysel | Yerel manifestli eklentiler (`features.plugins` kapalı varsayılan), webhook'lar, entegrasyon kasası |

## Özellik bayrakları

Varsayılanlar `config/defaults.php` içindedir; gizli yapılandırma (`~/.panel-secrets/config.php`) bunları geçersiz kılar:

- `features.theme_php`: tema içinde PHP yürütmeyi açar (varsayılan kapalı, yalnızca güvenilen yönetici kararı).
- `features.plugins`: yerel manifestli eklentileri açar (varsayılan kapalı; uzak pazaryeri kodu yoktur).
- `features.newsletter`, `feature_analytics`, `feature_comments`, `feature_translate`, `feature_scheduled_publish`: panelden açılıp kapatılır.

Mağaza ve Fleet modülleri `admin/api/modules_list.php` tarafından tema `supports` ve kullanım durumuna göre gösterilir; sayfa kullanılmadıysa sidebar'da gizlenebilir.

## Teslim standardı

- Tema ZIP'i doğrulanmadan yayınlanmaz; `public/site` atomik yazılır.
- Yayın öncesi SEO ve performans kapıları `warn` veya `strict` çalışır.
- Her değişiklik `tests/run.php` (birim/güvenlik), Vitest (panel), smoke ve gerekirse E2E akışlarıyla doğrulanır.
- Release artefaktı `tests/release-smoke.php` ile temiz dizinde doğrulanır.

## 10/10 yol haritası (özet)

1. **Sadeleştirme:** admin navigasyonunu rol ve iş akışına göre katmanlamak; ilk kurulum kontrol listesi (dashboards onboarding) ve mobil hızlı eylemler.
2. **Doküman ve release disiplini:** README/ADR/THEMES/test dokümanlarını kodla senkron tutmak; release smoke'u her üretilen artefaktta zorunlu kılmak.
3. **Tasarım sistemi:** admin için tek token seti; en az 2–3 resmi başlangıç teması; görsel regresyon ve erişilebilirlik testleri.
4. **Kalite kapıları:** kırık link, meta/alt metin, kontrast, schema ve Lighthouse kontrollerini yayın öncesi tek raporda toplamak.
5. **Operasyon:** tar/exec bağımlılıkları için fallback veya ortam ön kontrolü; yedek/geri yükleme provası; canlıda kırık link ve performans izleme.
6. **Gerçek kullanıcı kanıtı:** yeni kullanıcının ilk siteyi yayınlama süresini ölçmek ve sürtünmeleri kapatmak.

**Durum:** İlk yayın kontrol listesi ve sadeleştirme tamam. Paket ve rol bazlı modül erişimi (Core / Pro / Commerce) menü, rota ve API'de uygulandı. Resmi tema galerisi, arama ve sektör/kategori filtreleriyle 23 MIT lisanslı modern açık kaynak temaya genişletildi; tema kartları açıklamaları lisans/kaynak kalabalığından arındırıldı (DevTools, Cocoon, AstroWind, Pulse, Sprout, Ember & Olive, Meridian, Volt, Wildcard, Iris, SHIFT/26, Amelia & James, Mara Lind, Celestial, Law Group, SaaS AI, SaaSy Dark, Brick Property, Bistro, Nutrio, Jr Dev, Project Africa, Chat Origin); galeri önizlemesi temanın kendi HTML'ini örnek içerikle render ediyor, kartlarda 1280px masaüstü görünümü ölçekleniyor ve tema asset'leri bootstrap öncesi hafif uçtan sunuluyor. Her tema lisans dosyasını taşır ve ThemeValidator + tek tık kurulum akışından geçer. Şenol Optik panel önizlemesindeki kök-mutlak asset hatası giderildi. Playwright E2E, Axe WCAG erişilebilirlik kapısı ve görsel regresyon altyapısı eklendi; CI'da PHP 8.2 adımına bağlandı. Operasyon tarafında ortam ön kontrolü, tar/exec kapalıyken ZIP yedek fallback'i, geçici veritabanında yedek provası ve canlı kırık link/yavaş sayfa izleme eklendi. İlk yayın süresi ölçümü (kurulum başlangıcı → ilk başarılı yayın) dashboard'da gösteriliyor; `scripts/first-run-report.php` CLI raporu ve testleri eklendi. Yol haritasının altı dilimi de tamamlandı. Canlı izleme günlük cron ile iki canlı sitede çalışıyor (`scripts/monitor-live.php`; rapor `storage/seo/live-monitor-latest.json`). İlk yayın ölçümleri `docs/PILOT.md` içinde kayıtlı (senoloptik 8 sa 51 dk, ibayboya 2 gün 19 sa; otomatik pilot 5 sn); sıradaki adım bağımsız yeni kullanıcı pilotu ve ardından global yol haritası (`docs/GLOBAL-ROADMAP.md`).
