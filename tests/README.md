# HayOS testleri

## Tek komut (önerilen)

```bash
./tests/smoke.sh              # hepsi
./tests/smoke.sh run.php      # tek dosya
PHP=/yol/php ./tests/smoke.sh # PHP ikilisini elle ver
```

Koşucu şunları yapar:

1. Atılır VT kurar (`hayos_smoke`, `hayos_smoke` kullanıcısı). `root` şifresiz
   erişebiliyorsa kendisi oluşturur; olamazsa "VT hazır varsayılıyor" der.
2. `PANEL_DB_*` ortamını verir.
3. Testleri sırayla koşar, özet basar (geçti/kaldı + kısa özet).
4. `fresh-install-smoke.php`'ten **önce VT'yi sıfırlar**. Bu test gerçekten
   sıfırdan kurulmayı doğruluyor; önceki şema durursa `migrations=0` olur ve
   migration zinciri hiç test edilmemiş olur. Sıfırlama yalnızca VT adı
   `smoke` veya `_ci` ile bitiyorsa yapılır (aynı kural testlerde de var).

Çevre değişkenleri: `HAYOS_SMOKE_DB`, `HAYOS_SMOKE_USER`, `HAYOS_SMOKE_PASS`,
`HAYOS_SMOKE_HOST`, `MYSQL_BIN`, `PHP`.

## Kapsam

| Dosya | Ne yi? |
|---|---|
| `run.php` + `suites/*.php` | `run.php` ince koşucudur; 21 suite dosyası sırayla yüklenir: çekirdek/TOTP/tema doğrulama, içerik/Mustache/renderer, yayın/router/login, servisler, schema/ayarlar/asset, router/sahiplik/bütünlük, önizleme yayın paritesi, sayfalama/SEO/şema, medya/perf/font/CSS, robots/IndexNow/kontrast, linkler/eklentiler/güncellemeler, entegrasyon/SEO skoru, GEO/AI/hız, mağaza/ödeme/satıcı, Fleet/sözleşme/mimari, ilk yayın hazırlığı, paket/rol erişimi, resmi tema galerisi, E2E kalite kapıları, operasyon (preflight/yedek provası/canlı izleme), ilk yayın süresi ölçümü. Güncel sonuç: `1000 geçti, 0 hata` |
| `fresh-install-smoke.php` | Sıfır VT + schema + 67 migration + başlangıç teması + yayın dosyaları |
| `publish-rollback-smoke.php` | Yayın sonrası geri alma, admin/`index.php` koruması |
| `preview-isolation-check.php` | Önizleme CSP'si, sandbox modeli, uzak kaynak temizliği |
| `e2e-flows.php` | Menü, ayarlar, sistem sağlığı, bakım modu, RBAC, aktarım ve tema akışları (gerçek HTTP) |
| `release-smoke.php` | Release artefaktında sözleşme dosyaları, public uçlar ve örnek tema ZIP doğrulaması |

## Playwright E2E + erişilebilirlik + görsel regresyon

Tarayıcı kapıları ayrı bir pakettedir; PHP birim testlerine dahil değildir.

```bash
npm run build:admin
E2E_PHP_BIN="$HOME/hayos-local/php" npm run test:e2e
```

- `e2e/global-setup.ts` `e2e/seed.php` ile `hayos_smoke` veritabanına geçici
  admin/yazar hesapları koyar; `global-teardown` temizler.
- `e2e/server.mjs` PHP yerleşik sunucusunu `public/router.php` ile başlatır.
  Farklı veritabanı için `PANEL_DB_NAME`, farklı PHP için `E2E_PHP_BIN` verin.
- Kapsam: giriş, panel, resmi tema galerisi ve iframe önizlemeleri, yazar
  rolünde paket dışı rota/API 403 kapısı, mobil hızlı eylemler, Axe
  WCAG 2 A/AA serious/critical kapısı (giriş, panel, Temalar, Ayarlar,
  Sistem Durumu), giriş ve galeri görsel regresyonu.
- CI: `.github/workflows/ci.yml` içinde PHP 8.2 matris adımında `npm run test:e2e`
  çalışır; görsel baseline adımı `E2E_SKIP_VISUAL=1` ile atlanır.
- Görsel baseline'lar `e2e/__screenshots__/` altındadır; bilinçli tasarım
  değişiminde `npm run test:e2e:update` ile yenilenir. Görsel adımı atlamak
  için `E2E_SKIP_VISUAL=1` kullanılabilir. Chrome kurulu değilse
  `npx playwright install chrome` yeterlidir.

## Bilinen notlar

- **`migrations=0` görürsen** VT sıfırlanmamış demektir; `smoke.sh` bunu
  kendisi halleder.
- Router testleri geçici bir site dizini kurar (`HAYOS_SITE_DIR`), gerçek
  `public/site` üzerinde koşmaz. Önceki hali gerçek yayını okuyordu ve
  `kategori/icgoru.html` beklediği için kırmızıydı.
- Tema yapısına bakan iki blok durumuna göre atlanır ve kendi notunu basar:
  - "Büyüme Kanıtları / ed-card / exp-row" blogu yazarın geliştirme temasını
    bekler; başlangıç teması bunları içermez.
  - `editor extractBody` `e-kitaplar.html` ister; o da başka bir temanın dosyası.
  Bu bloklar önce her zaman kırmızıydı ve gerçek regresyonları gizliyordu.
- `php` komutu PATH'te olmayabilir (macOS'ta PHP yok). Testler PHP ikilisini
  `PHP_BINARY` ile başlatır; elle koşarken de aynı ikiliyi kullanın.

## Elle koşmak istersen

```bash
export PANEL_DB_HOST=127.0.0.1
export PANEL_DB_NAME=hayos_smoke
export PANEL_DB_USER=hayos_smoke
export PANEL_DB_PASS=smoke-parola
~/hayos-local/php tests/run.php
```

**DİKKAT:** Testler `hayos_smoke` dışında bir VT adıyla koşulursa
`fresh-install-smoke.php` ve `e2e-flows.php` "Refusing non disposable
database" diyerek çıkar; bu bir özellik, bir korumadır.
