# Çekirdek ayrıştırma neden temiz kırılım?

> Kapsam genişlemesi (mağaza, Fleet, koşullu tema PHP motoru) için `0002-kapsam-ve-tema-php.md` kararına bakın. Bu belge temel mimari kararları korur.

- v1 çıkmadı; uyumluluk katmanı taşımak yeni ürüne eski borcu taşır.
- API uçları tek `app/bootstrap.php` sözleşmesini kullanır.
- Tek migration kaynağı `database/migrations/` dizinidir.
- Tema PHP çalıştırmaz. HTML şablonları sınırlı Mustache sözleşmesiyle render edilir; yüklenen paket doğrulanır ve yalnızca `public/site/` alanına yayınlanır.

# Neden bülten entegrasyon, kendi SMTP değil?

- Teslimat/itibar/bounce yönetimi ilk sürümü batırır.
- Çekirdek: yerel izin kaydı + double opt-in token + sağlayıcı webhook.
- Gönderim: Mailchimp/Brevo/custom.
