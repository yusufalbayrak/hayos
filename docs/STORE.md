# HayOS Mağaza ve Lisans Altyapısı

İki katman: **katalog** (https feed + önbellek + lisans kontrollü kurulum) ve
**lisans** (Ed25519 imzalı anahtarlar, şifreli saklama, alan adı/süre bağlama).
Panel: **Sistem → Mağaza** (`/magaza`), yalnız admin.

## Katalog feed'i

```json
{
  "schema_version": 1,
  "items": [
    {
      "slug": "envanter-raporu",
      "name": "Envanter Raporu",
      "version": "1.2.0",
      "description": "Stok ve envanter özeti.",
      "author": "HayOS Store",
      "type": "paid",
      "license_required": true,
      "price": "₺149 / yıl",
      "zip_url": "https://store.ornek.com/envanter-raporu-1.2.0.zip",
      "sha256": "<64 haneli hex>",
      "size": 12345,
      "homepage": "https://store.ornek.com/envanter-raporu",
      "requires": { "hayos": ">=0.1.0" }
    }
  ]
}
```

- `schema_version` 1, en fazla 200 öğe, slug tekil (`^[a-z0-9][a-z0-9_-]{0,63}$`).
- `zip_url` https ve güvenli host olmalı; `sha256` 64 haneli hex zorunlu.
- `type`: `free` | `paid` (varsayılan `free`). `license_required` verilmezse
  `paid` için true, `free` için false olur.
- `PluginStore::normalize()` doğrular; `PluginStore::refresh()` feed'i indirir
  (en fazla 512 KB, 15 sn), önbelleğe yazar: `storage/store/catalog-latest.json`.
- Panelde "Mağaza ayarları": katalog adresi (`store_catalog_url`) + mağaza açık
  anahtarı (`store_public_key`); "Kataloğu yenile" (saatte 20).

## Lisans anahtarları

- Biçim: `HAYOS-LIC-v1.<base64url(JSON payload)>.<base64url(Ed25519 imza)>`
- Payload: `{slug, plan, expires_at, domain}` (expires_at `YYYY-MM-DD`; domain
  boş veya `*` ise alan adına bağlı değildir; eşleşme host bazlı, `www.` soyulur).
- İmzalanan kanonik metin (`LicenseManager::payloadString`):
  ```
  HAYOS-LIC-v1
  slug=<slug>
  plan=<plan>
  expires_at=<YYYY-MM-DD>
  domain=<küçük harf domain>
  ```
- Doğrulama `store_public_key` ile yapılır; açık anahtar yoksa lisans geçersizdir.
- Üretme (satıcı tarafı):
  ```bash
  php scripts/store-license-sign.php --gen
  php scripts/store-license-sign.php --key=SECRET --slug=envanter-raporu \
      --plan=pro --expires=2027-12-31 --domain=ornek.com
  ```
- Saklama: `licenses` tablosu (migration 067); anahtar `IntegrationVault`
  secretbox anahtarıyla (`storage/integrations/.key`) şifrelenir, panelde yalnız
  son 6 karakter (`key_tail`) görünür. Durumlar: `unlicensed`, `active`,
  `expired`, `invalid`. "Yenile" (`license_revalidate`) kayıtlı anahtarı yeniden
  değerlendirir (süre dolabilir).

## Kurulum

`PluginStore::install($pdo, $storageDir, $pm, $slug, $catalog, $domain, $download=null)`:

1. Paket katalogda bulunur; `license_required` veya `type=paid` ise
   `LicenseManager::isActive()` şart (değilse: "Bu eklenti için geçerli bir
   lisans gerekli.").
2. ZIP indirilir (`UpdateService::downloadToTemp`; testte `$download` callable),
   sha256 katalogla karşılaştırılır (`checksum` hatası).
3. `PluginManager::installZip()` ile kurulur: eklenti **pasif** gelir
   (Eklentiler ekranından etkinleştirilir); geçici dosya silinir.

## API (`admin/api/store.php`, admin)

- `GET` → `{catalog, installed, licenses, config, domain}`
- `POST {action:"config", catalog_url, public_key}`
- `POST {action:"catalog_refresh"}`
- `POST {action:"license_save", slug, license_key}`
- `POST {action:"license_revalidate", slug}`
- `POST {action:"license_delete", slug}`
- `POST {action:"install", slug}`
Tüm işlemler `audit()` ile denetim kaydına yazılır.

## Sıradaki mağaza adımları

- Lisans sunucusu / aktivasyon API'si (cihaz sayısı, çevrimiçi doğrulama, iptal).
- Satıcı portalı, satın alma/ödeme akışı (Stripe/Paddle/iyzico), gelir paylaşımı.
- Katalog imzası (feed'in kendisinin Ed25519 imzası) ve yorum/puanlama.
