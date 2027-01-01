# HayOS

Languages: [English](README.md) · [Türkçe](README.tr.md)

Tek site / tek yönetici odaklı, paylaşımlı hostingde kurulabilen açık kaynak mini CMS (PHP 8.1+ + MySQL/MariaDB). Statik HTML üretir; ziyaretçi sayfaları PHP/DB olmadan açılır.

Site: https://yusufalbayrak.dev

## Söz

GitHub'dan indir, kurucuyu çalıştır, çalışan CMS elde et. Başka bir yapay zekâ aracında hazırlattığın HTML/CSS/JS siteyi ZIP olarak yükle, önizle, etkinleştir; sorun çıkarsa tek işlemle önceki temaya dön.

## Kapsam

Çekirdek ürün tek site yönetimi, statik yayın, güvenli tema hattı, SEO/GEO ve yedek/geri yüklemedir. genişletilmiş ürün dalı şunları ekler:

- **Mağaza:** yerel katalog, lisans anahtarları, Stripe ödeme akışı, satıcı portalı, ürün moderasyonu ve satıcı hakedişleri.
- **Fleet:** merkezi panelden birden fazla HayOS sitesine erişim, toplu işlem ve zamanlanmış görevler.
- **Eklenti/entegrasyon:** yerel manifestli eklentiler (varsayılan kapalı), webhook'lar ve entegrasyon kasası.
- **Tema PHP motoru:** yalnızca `engine=php` + `php_enabled:true` ve `features.theme_php` açıkken; varsayılan güvenli motor Mustache'dir.

Kapsamın ayrıntılı matrisi `docs/PRODUCT.md` dosyasındadır. Çok kiracılı SaaS, kurumsal CRM ve genel amaçlı CMS yarışı hâlâ ürün hedefi değildir.

## Temiz kurulum

```bash
unzip hayos-v*.zip -d /var/www/hayos
# MariaDB'de boş veritabanı oluştur, sonra:
open https://siten/admin/install.php
```

1. Release ZIP'ini uygulama dizinine aç; alan adının DocumentRoot'unu bu dizindeki `public/` klasörüne yönlendir.
2. `https://siten/admin/install.php` adresini aç.
3. Ortam kontrolleri yeşilse VT + yönetici + marka bilgilerini gir.
4. `/admin/login.php` üzerinden giriş yap.
5. İsteğe bağlı demo veri: `php admin/db/seed_demo.php`.

Kurucu: temel şema (`database/schema-1.0.0.sql`) + tüm migration'lar (`database/migrations`, sırayla). Tekrar çalıştırma veri ezmez; yarıda kalırsa `ERR_INSTALL_FAILED` verir.

## Tema hazırlama ve yükleme

1. AI promptunu kopyala: panel **Temalar → AI Promptları** (kaynak: `docs/AI-THEME-GUIDE.md`; herkese açık uçlar: `/theme-contract.json`, `/llms.txt`, `/theme-example.zip`).
2. Başka bir yapay zekâ aracında ZIP'lenebilir klasör üret (`theme.json` + `index.html` + `posts.html` + `post.html` + `404.html` + `blocks/` + `assets/`; `preview.png` isteğe bağlıdır). Hazır örnek: `examples/theme-author-starter/`.
3. Panel **Temalar**: ZIP sürükle bırak (en fazla 10 MB) → manifest/validasyon raporu → masaüstü/tablet/mobil + şablon önizleme → **Etkinleştir**.
4. Sorun çıkarsa **Önceki temaya dön** (tek tık rollback).
5. Kurulumun kullandığı güvenli başlangıç teması `examples/minimal-theme/`; sözleşme `docs/theme-contract.json` ve `docs/THEMES.md` ile birlikte okunmalıdır. Satıcı portalındaki **Tema Yazarı Rehberi** de aynı kaynaklara bağlantı verir.

Güven modeli: tema dosyaları güvenilmeyen girdi; PHP yalnızca `engine=php` + `php_enabled:true` + `features.theme_php` açıkken; önizleme admin origininden izole; canlı JS kullanımı manifestte `scripts_enabled` ile beyanlı.

## Komutlar

- `php admin/db/migrate.php`, `php admin/lib/publish-site.php`, `php tests/run.php`, `php admin/lib/publish-due.php`
- Admin build: `npm ci && npm run typecheck && npm run lint && npm run build:admin` (tek kaynak `src/` React+TypeScript → `public/admin/assets/` hashli manifest, self host)
- Zamanlanmış yayın cron (dakikada bir): `php admin/lib/publish-due.php`
- Yönetici kurtarma: `php app/recover.php --user=KULLANICI --password='...' [--disable-2fa]`

## Yapı

- `app/` PSR 4 çekirdek (Controllers, Services, Repositories, Security, Support, Config, DB, Http, Theme)
- `config/defaults.php` ürün sözleşmesi
- `database/` tek migration kaynağı
- `examples/minimal-theme/` kurulumda otomatik kopyalanıp yayınlanan güvenli başlangıç teması
- `storage/` çıktı ve çalışma alanı (uploads, backups, cache, logs, themes, releases)
- `public/` tek canonical document root (`public/admin/` değişmez panel, `public/site/` atomik tema yayını)
- `src/` React+TypeScript panel kaynağı (Vite+Tailwind+shadcn/ui, self host build → `public/admin/assets/`)
- `admin/api/` panel API uçları (oturum+CSRF), `app/` PSR 4 çekirdek
- `admin/lib/ThemePublisher.php` + `admin/lib/ThemePublisher/*Trait.php` (yayın hattı) ve `admin/lib/ThemeValidator.php` + `admin/lib/ThemeValidator/*Trait.php` (tema güvenlik doğrulaması) ince giriş sınıfları ve trait gruplarıdır.

## Release oluşturma

```bash
git tag v0.1.0 && git push origin v0.1.0
# .github/workflows/release.yml: yalnızca gerekli runtime dosyaları + SHA 256 üretir.
```

CMS çalışma zamanında üçüncü taraf PHP paketi kullanmaz; kendi PSR 4 yükleyicisi vardır. `vendor/` ne kaynak depoya ne release ZIP'ine eklenir.

## Belgeler

- `CHANGELOG.md`, `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `LICENSE` (MIT)
- `docs/PRODUCT.md`, `docs/INSTALL.md`, `docs/HOSTING.md`, `docs/THEMES.md`, `docs/AI-THEME-GUIDE.md`, `docs/theme-contract.json`, `docs/llms.txt`, `docs/adr/`
