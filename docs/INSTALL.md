# Kurulum (paylaşımlı hosting)

1. Release ZIP'ini uygulama dizinine aç ve hosting panelinde alan adının document root'unu paketteki `public/` klasörüne yönlendir. Bu ayarı yapamayan paketler desteklenmez; depo kökünü `public_html/` olarak açmak güvenli değildir.
2. MySQL/MariaDB veritabanı + kullanıcısı oluştur.
3. `https://siten.com/admin/install.php` adresini aç.
4. Ortam kontrollerinde kırmızı EKSİK varsa hosting panelinden tamamla (PHP 8.1+, pdo_mysql, mbstring, dom, curl, fileinfo, json).
5. VT + yönetici (en az 12 karakter parola) + marka (site/yazar/alan adı) gir, KUR.
6. `admin/install.php` artık 403 verir (kilit: `admin/.installed` + config). Ek güvenlik için dosyayı silebilirsin.
7. `/admin/login.php` ile giriş yap. Eksik marka ayarı varsa Sistem Sağlığı ekranı söyler.

Güncelleme: dosyaları üzerine yaz, `php admin/db/migrate.php` ve ardından `php admin/lib/publish-site.php` çalıştır.
Geri yükleme: `storage/backups/*.sql` dosyasını içe aktar, `storage/uploads/` klasörünü geri koy.

## Roller ve kullanıcılar

- Roller: **Yönetici** (her şey), **Editör** (içerik + abone/ileti), **Yazar** (yalnız kendi yazıları; yayınlayamaz, silemez, başkasının yazısını açamaz). Sahipsiz eski yazılar en eski yöneticiye geçer. Kurulumda açılan ilk hesap yöneticidir.
- Davet: Kullanıcılar sayfasından kullanıcı adı + isteğe bağlı e-posta (benzersiz) + en az 12 karakter parola + rol ver. Kendi rolünü düşürmen veya hesabını pasifleştirmen engellenir (`self_lock`).
- Yeni davetlerde TOTP kurulumu zorunludur: kurulum bitmeden panel uçları `totp_setup` ile kapalıdır (kurulum + kendi bilgisi + çıkış açık). Mevcut hesaplar muaftır; isteyen Hesap ve Güvenlik'ten açar.
- Parola sıfırlama giriş ekranındaki "Şifremi Unuttum" adımından yapılır: kullanıcı adı veya e-posta → jeton isteği (1 saat geçerli, tek kullanımlık) → jeton + yeni parola. Jeton önce kişinin kendi e-postasına gider (yoksa yönetici bildirim adresine, o da yoksa sessiz).
- SMTP: Hesap ve Güvenlik sayfasından sunucu/port/kullanıcı/parola/gönderen adresi girilir; boşsa PHP `mail()` kullanılır. Parola DB'ye yazılmaz: `HAYOS_SMTP_PASS` ortam değişkeni > `~/.panel-secrets/smtp_pass` (0600) > eski DB değeri (tek seferlik taşınır). Ayarlar API'si parolayı değil `smtp_pass_set` bayrağını döner; Ayarlar yalnız yöneticilere açıktır.

## İçerik aktarımı

- Sistem Durumu sayfasından JSON indirilir, başka HayOS kurulumuna yüklenir. Önce önizleme sayımı gösterir, onaylayınca yazar.
- Var olan kayıtlar ezilmez (slug tutarsa atlanır); menü/etiket/çeviri bağları yeni id'lere eşlenir; içe aktarma tek transaction'dadır.
- Dışarıda: kullanıcılar, aboneler, gizli ayarlar, çöp/denetim geçmişi. Medya dosyaları dahil değildir; `storage/uploads/` ayrıca kopyalanır.

## Güncelleme

- Sistem Durumu sayfasından release ZIP adresi (`hayos-vX.Y.Z.zip`) + SHA-256 verilir; önce DB yedeği alınır, site bakım moduna geçer.
- `storage/`, `public/site/` korunarak açılır; migration + site üretimi çalışır; hata olursa kod geri yüklenir. Eski sürüme dönüş engellenir.

## API ve webhook

- API ve Webhook sayfasından salt-okunur anahtar üretilir (`hayos_…`, ham değer bir kez gösterilir): `GET /api/v1/posts`, `/api/v1/pages` (yalnız yayındakiler, dakikada 60 istek).
- `post.published` ve `contact.received` olaylarında HTTPS uçlara HMAC imzalı POST gider (`X-Hayos-Signature`). İç ağ/özel adresler reddedilir.

## Yorumlar

- `POST /api/comments` her zaman beklemede açar (honeypot + saatte 5 istek + 3+ bağlantı spam sayılır); Yorumlar sayfasından onayla/spam/sil.
- `GET /api/comments?post=slug` yalnız onaylıları döner (şablonlar için).

## Formlar

- Formlar sayfasından alan kurucusu (metin/e-posta/uzun metin/seçim, zorunluluk): `GET /api/forms?slug=` tanımı, `POST /api/forms` gönderimi alır (honeypot + saatte 5 istek).
- Gönderimler panelden okunur/silinir; `form.submitted` webhook olayını tetikler.

## Site profili ve klonlama

- Sistem Durumu > Site profili: boş kur...[truncated]
