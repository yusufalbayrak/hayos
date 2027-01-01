# HayOS Hız Motoru (RUM + Edge Önbellek)

İki parça: **Core Web Vitals gerçek kullanıcı ölçümü** ve **Cloudflare edge
önbellek temizliği**. Panel: **Sistem → Hız Motoru** (`/hiz-motoru`).

## Core Web Vitals (RUM)

- Yayındaki `assets/js/hayos-track.js` (her yayında sayfalara `defer` ile eklenir,
  `feature_analytics` açıkken) sayfa açılışında `track.php`'ye path/referrer/utm,
  kapanırken (`pagehide` / `visibilitychange hidden` / 15 sn yedek) `vitals.php`'ye
  LCP/CLS/INP gönderir. Ölçüm `PerformanceObserver` ile:
  - `largest-contentful-paint` (son girişin startTime'ı, ms)
  - `layout-shift` (hadRecentInput hariç toplam, oran)
  - `event` (durationThreshold 40; en uzun duration, ms → INP yaklaşımı)
  - Cihaz: `innerWidth < 768` → `mobile`, değilse `desktop`.
- `admin/api/vitals.php` (herkese açık, anonym): bot UA filtresi, IP başına
  saatte 120 istek (`RateLimit`), temiz path doğrulaması; metrikleri
  `WebVitals::record()` ile `web_vitals` tablosuna yazar (metrik başına üst sınır:
  LCP 60.000, CLS 10, INP 120.000).
- Migration `066_web_vitals`: `web_vitals(id, path, metric, value, rating, device,
  viewed_at)` + indeksler `(metric, viewed_at)` ve `(path)`.
- Eşikler (Google CWV): LCP iyi ≤2500 ms, zayıf >4000; CLS iyi ≤0.10, zayıf >0.25;
  INP iyi ≤200 ms, zayıf >500. `WebVitals::rating()` 'good' | 'ni' | 'poor' üretir.
- Özet (`WebVitals::summary($pdo, $days)`): metrik başına **p75** (değerler
  sıralanır, `floor(0.75*(n-1))` indeksi), örnek sayısı, iyi/orta/zayıf dağılımı;
  genel durum (`overall_rating`: good | ni | poor | none) ve en yavaş LCP'li 10
  sayfanın p75 değerleri. Tavan: metrik başına 20.000 örnek, sayfa son 20.000 satır.
- API: `GET admin/api/perf_vitals.php?days=30` → `{summary, ratings, cloudflare}`
  (`requireAuth`). Panelde 7/30/90 gün seçimi, metrik kartları, sayfa listesi.

## Cloudflare önbellek temizliği

- Entegrasyon kasasındaki `cloudflare` kaydı (`api_token`, `zone_id`) kullanılır:
  `POST https://api.cloudflare.com/client/v4/zones/{zone}/purge_cache`
  gövdesi `{"purge_everything":true}`, başlık `Authorization: Bearer ...`.
- `CachePurge::purge($pdo, $storageDir, $http = null)` sonucu
  `storage/cache/purge-latest.json`'a yazar; `last()` okur. Tanımlı değilse
  `skipped: true, error: not_configured` döner (ağ çağrısı yapılmaz).
- Her başarılı yayın sonunda `ThemePublisher` (IndexNow adımından sonra, terminal
  adım) otomatik `CachePurge::purge()` çağırır; hata yayını geri almaz, loga yazar.
- Elle: `POST admin/api/perf_purge.php` (admin, saatte 10, `audit('cache_purge')`).
- Panel "Hız Motoru" → Cloudflare kartı: bağlı mı, son temizleme sonucu, onaylı
  "Önbelleği temizle" düğmesi; bağlı değilse Entegrasyonlar'a bağlantı.

## PerfGate katı modu

Ayar: `perf_gate_mode` → `warn` (varsayılan, yalnız rapor), `strict`
(bütçe uyarısı varsa yayını durdurur), `off` (ölçüm yapılmaz). Ayarlar →
"Performans kapısı" alanı; `settings_save.php` yalnız `off|warn|strict`
kabul eder.

- Yayın sırasında `PerfGate::checkRelease()` her zaman `storage/seo/perf-latest.json`
  yazar (mod `off` değilse).
- `PerfGate::strictBlock(?array $report, string $mode)` karar verir: `strict`
  değilse ya da rapor temizse `null`; aksi halde
  `Performans kapısı (katı mod): <N> sayfada <M> performans bütçesi uyarısı: dosya [kod] mesaj; ...`
  metnini döndürür. Rapor `null` (ölçülemedi) ise fail-closed durdurur.
- `PerfGate::warningSummary($report)` ilk 3 uyarıyı dosya + kod + mesajla
  özetler (SEO kapısı özetiyle aynı üslup).
- Katı modda durdurma `ThemePublisher` içinde RuntimeException ile yayını
  geri alır (eski release yayında kalır); hata raporu `theme_releases` ve
  tema hata alanına yazılır.

## Sıradaki hız adımları

- Kritik CSS inline + kalan CSS'in defer yüklenmesi (yayın çıktısında CSS kullanım analizi).
- AVIF üretimi + `prefetch`/`preconnect` önerileri; JS parçalama ve defer denetimi.
- PerfGate için katı mod (`perf_gate_mode=strict`) ve bütçe aşımında yayın engeli.
- Edge cache hit oranı / CDN raporu (Cloudflare Analytics API).
