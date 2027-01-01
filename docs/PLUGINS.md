# HayOS Eklentileri

Eklentiler `storage/plugins/<slug>/` altinda yasar:

```
storage/plugins/benim-eklentim/
  plugin.json     # manifest (asagida)
  plugin.php      # giris dosyasi (entry)
  ...             # istege bagli dosyalar (sinir: ZIP 20 MB / 50 MB acilmis)
```

## Manifest (`plugin.json`)

```json
{
  "schema_version": 1,
  "slug": "benim-eklentim",
  "name": "Benim Eklentim",
  "version": "1.0.0",
  "author": "Elif",
  "description": "Ne yapar?",
  "entry": "plugin.php",
  "requires": { "hayos": ">=1.0.0" },
  "capabilities": ["hooks", "settings"],
  "settings": [
    { "key": "api_key", "type": "text", "label": "API Anahtari", "default": "" },
    { "key": "mod", "type": "select", "label": "Mod", "options": ["hizli", "tam"], "default": "hizli" },
    { "key": "bildir", "type": "toggle", "label": "Bildirim gonder", "default": true }
  ]
}
```

Kurallar: `slug` klasor adiyla ayni olmali (`^[a-z0-9][a-z0-9_-]{0,63}$`),
`version` semver benzeri (`1.0.0`), `entry` alt dizinsiz `.php` dosyasi.
Ayar tipleri: `text`, `textarea`, `toggle`, `number`, `select` (options zorunlu),
`url`, `email` (en fazla 20 alan).

## Yetenekler (capabilities)

`hooks`, `content.read`, `content.write`, `settings`, `http`, `assets`, `admin`.
`hooks` yoksa eklenti yuklenirken `Hooks::addAction/addFilter` cagrilari yok sayilir
(loga yazilir). Digerleri manifestte beyan edilen sozlesmedir; ilerleyen
surumlerde ek API yuzeyleri bu listeye gore kapilanacak.

## Yasam dongusu

- **Kur** (panelden ZIP ya da klasoru kopyala): `sync` diskle DB'yi eslestirir.
  Yeni eklenti pasif baslar, durumu `disabled`.
- **Etkinlestir**: `plugins.enabled=1`, her istekte `Plugins::boot()` yukler.
- **Hata**: yukleme/calisma hatasi eklentiyi bozmaz; durum `error`, mesaj panelde.
- **Ayarlar**: manifestteki `settings` alanina gore panel formu uretir, degerler
  tip guvenli dogrulanip `plugins.settings_json`'a yazilir.
- **Kaldir**: pasiflesir, klasor ve kayit silinir.

## Ornek

```php
<?php
declare(strict_types=1);

MiniCms\Support\Hooks::addAction('post.published', function (array $payload): void {
    // yayinlanan yazi bilgisi
});
```

Kancalar ve olay yuku: `docs/HOOKS.md`. Eski tek dosya eklentiler
(`storage/plugins/*.php`, `features.plugins` bayragi) geriye uyumlu kalir.
