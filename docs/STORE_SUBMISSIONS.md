# Satıcı Ürün Yükleme ve Moderasyon

Satıcılar portal üzerinden ZIP paketi yükler; admin başvuruyu indirip inceler,
fiyat/lisans bilgisini düzeltebilir, onaylar veya reddeder. Onaylanan ürünler
yerel kataloğa eklenir ve herkese açık indirme ucundan yayınlanır.

## Tablo (migration 069)

`store_submissions`: seller_slug, slug (tekil), name, version, description,
author (satıcı adı), type (`free|paid`), license_required, price_cents,
currency (`TRY|USD|EUR`), zip_file (`uploads/<random>.zip`), zip_sha256,
zip_size, status (`pending|approved|rejected`), review_note, submitted_at,
reviewed_at, updated_at. Dosyalar `storage/store/uploads/` altında tutulur.

## Paket doğrulama (`StoreSubmissions::inspectZip`)

`PluginManager` ile aynı sınırlar ve kurallar:
- en fazla 20 MB sıkıştırılmış, 50 MB açılmış, 2000 dosya;
- ZIP içi yollar güvenli olmalı (mutlak yol, `..`, sürücü harfi yok);
- tek `plugin.json` (kök ya da `<slug>/plugin.json`);
- geçici klasöre açılır, `PluginManager::normalizeManifest($slug,$raw,$tmp)` ile
  slug/isim/sürüm/giriş dosyası/yetenekler/ayarlar doğrulanır (PHP çalıştırılmaz);
- geçici klasör her durumda silinir.

## Satıcı akışı (`/admin/seller.php`)

- "Yeni Ürün Başvurusu" formu (multipart): `.zip` dosya + tür (ücretli/ücretsiz)
  + fiyat (TL, kuruşa çevrilir) + para birimi + lisans gerekli onay kutusu +
  opsiyonel açıklama (paketteki açıklamayı geçersiz kılar).
- Ürün adı/sürüm/slug manifestten alınır; `author` satıcı adıdır.
- Ücretli ürün için fiyat zorunlu (>0); ücretsizde fiyat 0 ve lisans zorunlu değil.
- Aynı satıcının reddedilmiş başvurusu yeni yüklemeyle güncellenir (durum
  `pending`'e döner, eski dosya silinir). Bekleyen/onaylı slug tekrar yüklenemez;
  başka satıcının slug'ı kullanılamaz.
- "Başvurularım" tablosunda durum (İncelemede/Onaylı/Reddedildi), admin notu ve
  bekleyen/reddedilen başvurular için "Geri çek" vardır (dosya + kayıt silinir).
  Onaylı ürün satıcı tarafından kaldırılamaz; admin yayından kaldırır.

## Admin moderasyonu (`/urun-moderasyonu`, `admin/api/store_submissions.php`)

- `GET` → başvurular (bekleyen → reddedilen → onaylı sırası), sayılar ve
  katalogdaki yerel ürün adedi.
- `GET ?download=<id>` → paketi ZIP olarak indirir (admin oturumu şart; inceleme için).
- `POST approve {id, type?, price_cents?, currency?, license_required?, description?}`
  — yalnız `pending`; katalog senkronlanır, `reviewed_at` dolar.
- `POST reject {id, note}` — neden zorunlu (2-500 karakter); onaylı ürün de
  reddedilirse katalogdan çıkarılır.
- `POST delete {id}` — kayıt + dosya silinir; onaylıysa katalog senkronlanır.
- `POST sync` — yerel katalog senkronu.

## Yerel katalog ve indirme uçları

- `PluginStore::localItems($pdo,$storageDir,?baseUrl)` onaylı başvuruları katalog
  öğesine çevirir: `zip_url = <domain>/store/download/<slug>`, `sha256` başvuru
  paketiyle aynı, `seller_slug`, `price_cents`, `currency`, `license_required`,
  `source: "local"`. Domain https değilse (urlAllowed) öğe üretilmez.
- `PluginStore::syncLocal($pdo,$storageDir)` önbellekteki (`catalog-latest.json`)
  remote öğeleri korur, `source=local` ve aynı slug'lı eski öğeleri kaldırıp
  güncel onaylıları ekler. `PluginStore::refresh()` uzak feed'i çekerken de
  yerel onaylı ürünleri birleştirir.
- Router rotaları: `GET /store/catalog.json` (`public/store-catalog.php`, her
  istekte syncLocal + JSON) ve `GET /store/download/<slug>`
  (`public/store-download.php`, yalnız `approved` paket; aksi 404).
  `app/Http/Middleware.php` bu iki site-hostu ucunu admin-host kuralından muaf tutar
  (aksi halde `require app/bootstrap.php` 404 `resource` döner).
- Onaylı ücretli ürünler `StoreOrders::createOrder` ile satın alınabilir; test
  sağlayıcısıyla anında lisans üretimi çalışır.

## Test notlari

- `tests/run.php`: inspectZip (geçerli paket, `../` güvenlik reddi, plugin.json yok,
  manifest slug uyuşmazlığı), submitFile akışı (ücretli fiyat zorunlu, ücretsiz,
  reddedilen başvurunun yeniden yüklenmesi, başka satıcı slug'ı reddi), approve
  (fiyat override + katalog item `source=local`, zip_url, sha), reject (not zorunlu,
  katalogdan çıkarma), withdraw (bekleyen silinir, onaylıya izin yok), delete,
  downloadPath yalnız approved, localItems/syncLocal, wiring.
- Canlı tur: migrate 069, build admin, satıcı hesabı + seller.php girişi (csrf),
  multipart yükleme, admin API list/approve, `/store/catalog.json`,
  `/store/download/<slug>` sha kontrolü, moderation ekranı; sonra temizlik.
