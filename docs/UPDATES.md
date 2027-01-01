# HayOS Güncelleme Kanalı (imzalı)

Panelden yönetilen sürüm akışı: **feed URL + kanal + Ed25519 açık anahtar**.
Kontrol (`action=check`) feed'i indirir, kanala uygun en yeni sürümü seçer,
**imzayı zorunlu olarak doğrular**, sonucu `storage/updates/check-latest.json`
dosyasına yazar. Uygulama (`action=apply`) önbellekteki sürümü **tekrar doğrular**
(imza + sürüm yeniliği + sha256), DB ve kod yedeği alır, indirir, uygular,
migrate eder, siteyi yeniden üretir; hata olursa kodu geri yükler.

## Feed biçimi (`feed.json`)

```json
{
  "schema_version": 1,
  "releases": [
    {
      "version": "0.2.0",
      "channel": "stable",
      "released_at": "2027-01-15",
      "notes": "Kısa sürüm notları (en fazla 4000 karakter).",
      "zip_url": "https://dl.ornek.com/hayos-v0.2.0.zip",
      "sha256": "<64 haneli hex>",
      "size": 1234567,
      "signature": "<base64 Ed25519 imzası>"
    }
  ]
}
```

Kurallar:
- `version` semver benzeri (`X.Y.Z`, ön ek olabilir). `zip_url` dosya adı
  `hayos-vX.Y.Z.zip` olmalı ve sürümle aynı olmalı; https zorunlu.
- `channel`: `stable` ya da `beta`. `stable` istemci yalnız `stable` sürüm alır;
  `beta` istemci ikisini de alır (en yüksek sürüm kazanır).
- `sha256`: 64 haneli hex zorunlu.
- `signature`: `hayos-update-v1` önekli kanonik metnin Ed25519 imzası:
  ```
  hayos-update-v1
  version=<version>
  channel=<channel>
  sha256=<küçük harf sha256>
  zip_url=<zip_url>
  ```
  (Her satır `\n` ile ayrılır, sonunda yeni satır yoktur.)
- Açık anahtar panel ayarında boşsa veya imza geçersizse kontrol **reddedilir**
  (fail closed). İmzasız paket kabul edilmez.

## Anahtar üretme ve imzalama

```bash
php scripts/update-feed-sign.php --gen
# {"public_key":"...","secret_key":"..."}  (secret_key'i asla repoya koymayın)

php scripts/update-feed-sign.php --key=SECRET_KEY --in=feed.json --out=feed.signed.json
```

Panel: **Sistem → Güncelleme → Güncelleme kanalı**. Açık anahtarı yapıştırın,
feed adresini girin, kanal seçin, Kaydet → Kontrol et. Güncelleme varsa
"Güncellemeyi uygula" düğmesi görünür.

## Uçlar

- `admin/api/update_channel.php`
  - `GET` → `{current, config:{feed_url,channel,public_key}, last_check, history}`
  - `POST {action:"save", feed_url, channel, public_key}`
  - `POST {action:"check"}` (saatte 20)
  - `POST {action:"apply"}` (saatte 3; önbellekteki imzalı sürümü uygular)
- `admin/api/update_apply.php` → elle ZIP URL + sha256 (eski yol, korunur).
- Geçmiş: `storage/updates/history.json` (son 20 kayıt), önbellek:
  `storage/updates/check-latest.json`.
