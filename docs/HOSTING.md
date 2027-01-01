# Hosting örnekleri

## Apache
- DocumentRoot yalnızca `public/` olmalıdır; depo kökünü internete açmayın.
- `public/.htaccess` front controller ve hassas dosya engellerini uygular.
- Canlı ortamda HTTPS zorunludur.

## Nginx örneği
```
server {
  listen 80; server_name ornek.com;
  root /var/www/mini-cms/public;
  location / { try_files $uri /router.php$is_args$args; }
  location ~ ^/(router|admin/(index|login))\.php$ {
    include fastcgi_params;
    fastcgi_pass php:9000;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
  }
  location ~ \.php$ { return 404; }
}
```

## Cron (zamanlanmış yayın, dakikada bir)
```
* * * * * /usr/bin/php /var/www/mini-cms/admin/lib/publish-due.php
```

## Cron (canlı izleme, günlük)
Kırık link ve yavaş sayfa taraması; rapor `storage/seo/live-monitor-latest.json`
dosyasına yazılır ve panelde Sistem sayfasında görünür.
```
15 4 * * * /usr/bin/php /var/www/mini-cms/scripts/monitor-live.php --url=https://ornek.com --max=80
```
Çoklu site: her site için aynı satırı kendi `--url` değeriyle ekleyin.

## Destek matrisi
- PHP 8.1+, MySQL 8 / MariaDB 11, 100 MB boş disk; `storage/` yazılabilir olmalıdır.

## Iki host modeli (ONERILEN)

Tema JS'i yalnızca site ve panel **ayrı host** olduğunda normal CSP
ile sunulur. Aynı hostta
`ThemePolicy` belgeyi `sandbox` (opak origin) altına alır; bu modda
**web fontları ve localStorage çalışmaz** (font-src 'self' opak origin
ile eşleşmez). Yani tek hostta yayınlamak = fontların ve tema
tercihinin sessizce kırılması.

```
site  vhost: www.ornek.com   -> DocumentRoot  .../public/site/
panel vhost: panel.ornek.com -> DocumentRoot  .../public/
```

`public/site/.htaccess` yayında otomatik üretilir ve şunları yapar
(gerçek Apache 2.4.67 ile doğrulandı):

| Kural | Sonuç |
|---|---|
| HTTPS | `http://` → 301 `https://` |
| Kanonik host | `www` ↔ tepe alan, ayardaki `domain` ile aynı yönde |
| Eski adresler | `settings.redirects_json` → `RewriteRule ... [L,R=301,NC]` |
| Kuyruk eğik | `/hakkimizda/` → 301 `/hakkimizda` |
| `.html` | `/hakkimizda.html` → 301 `/hakkimizda` |
| Temiz URL | `/hakkimizda` → `hakkimizda.html` (iç rewrite, `[L]`) |
| Korumalar | `*.php` 403, `lock/sql/tgz/log/env` 403 |

Yayın sonrası kontrol (hepsi 200 dönmeli):
```
curl -sI https://www.ornek.com/ https://www.ornek.com/hakkimizda \
     https://www.ornek.com/assets/css/fonts.css https://www.ornek.com/sitemap.xml
curl -sI https://www.ornek.com/hakkimizda/   # 301 -> /hakkimizda
```

### Yönlendirmeleri yönetmek

`admin/api/redirects.php` (GET/POST) `settings.redirects_json` tutar;
yayın sırasında hem `.redirects.json` (PHP router) hem `.htaccess`
(mod_rewrite) üretilir. Panelde ayrı ekran yok, API ile yönetilir.
Kural biçimi: `{"from":"/eski-yol/","to":"/yeni-yol"}` (site içi yol veya
`https://` hedef). Kaynak=hedef kurallar yayında **atlanır** (kendi
kendine 301 = kusaf oburma).

### `deploy_two_host` ayarı

Yayın CSP'si bu ayardan karar verir (CLI süreci ortam değişkenlerini
görmediği için). Varsayılan `1` = iki host, `script-src 'self'`.
Tek hostta yayınlayacaksan `deploy_two_host=0` yap; sandbox devreye
girer (güvenlik doğru, ancak fontlar/localStorage çalışmaz).

