# Dagitim Notlari

## Gereksinim
- PHP 8+, MySQL 8+, HTTPS (uretimde zorunlu)

## Ilk kurulum
1. Dosyalari web kokune kopyala.
2. Tarayicidan `/admin/install.php` ac: VT bilgileri + yonetici hesabi gir.
3. Kurulum bitince `admin/install.php` dosyasini sunucudan sil.
4. Yapilandirma web koku DISINDA tutulur: `~/.panel-secrets/config.php` (0600).
   Alternatif: `PANEL_DB_HOST/NAME/USER/PASS` ortam degiskenleri.

## Gunluk calisma
- Panel: `/admin/login.php` uzerinden giris. Oturum en fazla 12 saat, 1 saat hareketsizlikte kapanır.
- Yazi akisi: Taslak Kaydet (draft) / Yayinla (published) tek istek `posts_publish.php`.
- Zamanlanmis yayin yalnızca cron ile çalışır: `* * * * * php /YOL/admin/lib/publish-due.php`
- Site uretimi otomatik: yayin/durum/silme sonrasi `notlar.html`, `index.html`,
  `article-*.html`, `sitemap.xml` yeniden yazilir.
- Iletisim formu panelde talep acar. Paneldeki not alani e-posta gondermez; yalnizca dahili not tutar.

## Operasyon
- Test: `sh admin/test.sh`. Kimlikli test icin `PANEL_TEST_USER` ve `PANEL_TEST_PASS` ortam degiskenlerini ver.
- Migration: `php admin/db/migrate.php` (migrations dizini sirasiyla).
- Yedek: `sh admin/backup.sh [klasor]` (db.sql + uploads.tgz).
- Geri yukleme: dogru veritabanini secerek `mysql VERITABANI < yedek/db.sql`, sonra `uploads.tgz` arsivini `storage/` altina ac.

## Guvenlik
- Login: 5 hata / 15 dk -> IP+kullanici 15 dk kilit (429).
- HTTPS uretimde Secure cerez otomatik acilir.
- Yuklemeler: `storage/uploads/` içinde rastgele adla ve yeniden kodlanmış olarak tutulur; yalnızca güvenli görseller `/uploads/` üzerinden sunulur.
- Kurulum tamamsa `install.php` kendini 403 ile kilitler; yine de uretimde silinmesi onerilir.
- Gizli yapilandirma klasoru 0700, dosyalari 0600 tutulmalidir.
