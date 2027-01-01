# Kancalar ve yerel eklentiler

Olay kataloğu (tek kaynak: `WebhookService::EVENTS`):

| Olay | Yük |
|---|---|
| `post.published` | `{id, slug, title}` |
| `contact.received` | `{name, email, need}` |
| `comment.received` | `{post, name}` |
| `form.submitted` | `{form, fields}` |

Akış: `Events::emit()` önce yerel dinleyicileri (`Hooks::doAction`), sonra
giden webhookları çalıştırır. Dinleyici hatası olayı düşürmez (loglanır).

## Manifestli eklentiler (panel: Eklentiler)

Klasor bicimi: `storage/plugins/<slug>/plugin.json` + giris dosyasi. Panelden
**Eklentiler** ekraninda ZIP kurulur, etkinlestirilir, ayarlari (manifestteki
`settings` alanlari) duzenlenir, kaldirilir. Manifest semasi, yetenekler
(`capabilities`) ve yasam dongusu: `docs/PLUGINS.md`. Ornek paket:
`examples/plugins/ornek-eklenti/`.

`hooks` yetenegi olmayan eklentinin `addAction/addFilter` cagrilari yok sayilir.

## Yerel eklenti ekleme (eski tek dosya yolu)

1. `storage/plugins/benim-eklentim.php` dosyası açın (küçük harf, tire/altçizgi).
2. `~/.panel-secrets/config.php` içine `['features' => ['plugins' => true]]` yazın.
3. Dinleyici kaydedin:

```php
<?php
declare(strict_types=1);

MiniCms\Support\Hooks::addAction('post.published', function (array $payload): void {
    // Or: harici CRM'e kuyruga yaz, dosyaya logla, vb.
});
```

Kurallar: alt dizin yok, `.php` dışı yok, dosya adı deseni
`^[a-z0-9][a-z0-9_-]{0,64}\.php$`. Hata veren eklenti atlanır, loga düşer.
Filtreler: `Hooks::addFilter('ad', fn($v) => ...)` + `Hooks::applyFilters('ad', $v)`.

## Güvenlik modeli

Yalnız site sahibinin dosyası çalışır (tema PHP ile aynı güven seviyesi).
Pazaryeri, uzak kod, otomatik kurulum bilerek YOKTUR. Sistem Durumu
ekranındaki `plugins` satırı bayrak + dosya sayısını gösterir.
