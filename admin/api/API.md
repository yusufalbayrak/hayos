# Admin API sozlesmesi (madde 4)

Taban: `/admin/api/`. Tum cevaplar JSON: `{ok:true, ...}` veya `{ok:false, error}`.
Mutasyonlar (POST): oturum cerezi + `X-CSRF` basligi zorunlu. Hata kodlari:
`auth`(401, giris yok), `expired`(401, sure doldu), `csrf`(403),
`required`(422), `slug`(422), `slug_taken`(409), `email_taken`(409),
`notfound`(404), `method`(405), `publish_rules`(422),
`file|type|size|store`(422/500), `rate_limit`(429).

Ziyaretçi iletişim ucu admin API'sinden ayrıdır: `POST /api/contact`. JSON veya standart form verisi kabul eder; IP başına saatte 5 istekle sınırlıdır.

## Auth
- POST `auth_login.php` {username,password} -> {ok, csrf}
- POST `auth_logout.php` -> {ok}
- GET `auth_me.php` -> {ok, admin:{id,username}}

## Yazilar (status: draft|scheduled|published|archived)
- GET `posts_list.php`[`?q=&status=&category=&sort=&direction=&page=&per_page=`] -> `{posts:[...],pagination:{page,per_page,total,pages}}`; sıralama allowlist'tir, `per_page` yalnızca 10/25/50 olabilir.
- GET `posts_get.php?id=` -> {post:{... tum alanlar, faq dizi}}
- POST `posts_publish.php` {id?,title,slug,short,descr,category,cover_alt,ozet,body,faq:[[soru,cevap]],words,reading_min,seo_score,target,published_at?} -> {id,status,published_at}
- POST `posts_delete.php` {id} -> {id}
- POST `posts_archive.php` {id} -> {id,status:"archived"}; mevcut satırlar silinmez.
- GET `posts_slug.php?slug=&ignore_id=` -> {available}

## Medya (dosyalar: storage/uploads/; dış URL: /uploads/)
- GET `media_list.php` -> {media:[...]}
- POST `media_upload.php` (multipart, alan: file; jpg/png/webp/gif, <=5MB) -> {id,filename}
- POST `media_save.php` {id,alt,caption,orig_name} -> {id}
- POST `media_delete.php` {id} -> {id}

## Ayarlar (anahtarlar: site_name,domain,role,email,phone,location,ga_id)
- GET `settings_get.php` -> {settings:{...}}
- POST `settings_save.php` {k:v} -> {saved}

## Aboneler
- GET `subs_list.php` -> {subscribers:[...]}
- POST `subs_save.php` {id?,name,email,role,plan,bill,status} -> {id}
- POST `subs_delete.php` {id} -> {id}

## İletişim talepleri
- POST `/api/contact` {name,phone,email,need,message,website?} -> JSON için `{ok}`, HTML formu için güvenli yönlendirme (herkese açık, IP başına 5/saat)
- GET `mails_list.php` -> {mails:[...]} (oturum gerekli)
- POST `mails_note.php` {id,note} -> {ok} (yalnızca iç not; e-posta göndermez)
- POST `mails_delete.php` {id} -> {id}

## Operasyon
- POST `track.php` {path} -> {tracked} (oturum başına aynı yol 30 dakikada bir)
- Zamanı gelen yayınlar cron üzerinden atomik olarak üretilir.
