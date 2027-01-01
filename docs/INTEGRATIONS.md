# HayOS Entegrasyon Kasası

Panel: **Sistem → Entegrasyonlar**. Sağlayıcı bilgileri veritabanında
**şifreli** tutulur; panel API'si gizli alanların değerini asla geri döndürmez.

## Sağlayıcılar (ilk set)

| Sağlayıcı | Kategori | Alanlar |
|---|---|---|
| `indexnow` | SEO | `api_key` |
| `google_search_console` | SEO | `service_account_json`, `property` |
| `bing_webmaster` | SEO | `api_key`, `site_url` |
| `google_analytics` | Analitik | `measurement_id`, `api_secret` |
| `cloudflare` | Altyapı | `api_token`, `zone_id` |
| `smtp` | İletişim | `host`, `port`, `encryption` (tls/ssl/none), `username`, `password`, `from_email`, `from_name` |
| `resend` | İletişim | `api_key`, `from_email` |
| `telegram` | Bildirim | `bot_token`, `chat_id` |
| `whatsapp` | İletişim | `access_token`, `phone_number_id` |
| `yandex_webmaster` | SEO | `token`, `user_id` (opsiyonel), `host_id` (opsiyonel) |

Kayıt defteri `admin/lib/IntegrationVault.php` içindeki `providers()` metodudur;
yeni sağlayıcı eklemek için oraya alanları tanımlayıp `runTest()` içine doğrulama
ekleyin.

## Güvenlik modeli

- Şifreleme: libsodium `crypto_secretbox` (XSalsa20-Poly1305), anahtar
  `storage/integrations/.key` dosyasında (0600, ilk kayıtta üretilir).
  Anahtar dosyasını kaybederseniz kayıtlı gizli bilgiler çözülemez; kaynak
  yedeklerinde bu dosyayı da ayrı ve güvenli tutun.
- Alan tipleri: `text`, `textarea`, `secret` (parola), `url`, `email`, `select`.
  `secret: true` işaretli textarea'lar (ör. servis hesabı JSON'u) da gizli sayılır.
- Kaydederken boş bırakılan gizli alan mevcut değeri korur; değeri değiştirmek
  için yeni değer girin.
- `test` aksiyonu ağ çağrısı yapmaz; bicim/icerik doğrulamasıdır (IndexNow anahtar
  formatı, GSC servis hesabı JSON'u, GA4 ölçüm kimliği, Cloudflare zone hex'i,
  SMTP alanları, Telegram token'ı vb.) ve durumu `verified` / `error` yapar.
- Durum değerleri: `not_connected`, `configured`, `verified`, `error`.
  Her kayıt `audit()` ile denetim kaydına yazılır.

## API

`admin/api/integrations.php` (yalnız admin):

- `GET` → `{ok, providers:[...], statuses}` — her sağlayıcı için alanlar,
  `value` (sir alanlarda boş), `set` (kayıtlı mı), durum ve son hata.
- `POST {action:"save", provider, credentials:{...}}` → doğrular, şifreler, kaydeder.
- `POST {action:"test", provider}` → doğrulama testi, durum güncellemesi.
- `POST {action:"delete", provider}` → kayıt ve şifreli bilgiler silinir.

## Sıradaki adımlar

Bu kasa çekirdek altyapıdır: ilerleyen fazlarda buradaki bilgilerle gerçek API
çağrıları (GSC sorguları, Cloudflare cache purge, SMTP gönderimi, Telegram
bildirimi, GA4 Measurement Protocol) yapan servis istemcileri bağlanır.
