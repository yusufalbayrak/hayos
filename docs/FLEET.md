# Fleet (Çok Site Konsolu)

Her HayOS sitesi kendi Fleet anahtarıyla `/api/fleet/agent` ucunda durum özeti
yayınlar; merkezi panel (hub) diğer siteleri bu uçtan yoklar ve tek ekranda
gösterir. Panel: **Sistem → Fleet** (`/fleet`, admin).

## Tablo (migration 071)

`fleet_sites`: name, url (tekil, https; yerel geliştirme için http loopback),
panel_url (opsiyonel), key_enc (IntegrationVault secretbox ile şifreli Fleet
anahtarı), status (`pending|online|offline`), last_seen_at, last_error,
meta_json (agent yanıtı), created_at, updated_at. `FleetManager::ensure()`
tabloyu idempotent oluşturur.

## Site tarafı (agent)

- Fleet anahtarı `settings.fleet_key` içinde tutulur; `FleetManager::rotateKey()`
  `hf_<48 hex>` üretir (eski anahtar geçersiz olur). Panelden kopyalanır.
- Uç: `GET /api/fleet/agent` (router → `public/fleet-agent.php`,
  `Middleware` bu yolu site hostunda admin kuralından muaf tutar).
  - Header: `X-Fleet-Key: <anahtar>`; anahtar yoksa 409 `fleet_key_missing`,
    yanlışsa 401 `fleet_auth`; rate limit `fleet_agent` 120/saat.
  - Yanıt: `{ok:true, data:{site_name, domain, version, theme, release,
    release_at, plugins_enabled, seo_score, geo_score, orders_paid,
    pending_submissions, pending_payouts, time}}`.
  - `release`: `storage/releases/` altındaki en yeni dizin + mtime; SEO/GEO
    puanı `storage/seo/{audit,geo-audit}-latest.json`; tablolar yoksa sıfır/null.
  - Anonim istekte oturum büyümesin diye session abort + çerez temizliği.

## Hub tarafı (`FleetManager`)

- `normalizeUrl($url)`: şema yoksa `https://` ekler; `https` her yerde,
  `http` yalnız loopback için kabul edilir (`localhost`, `*.localhost`,
  `127.0.0.1`, `::1`; yerel geliştirme). User/pass, geçersiz host reddedilir; site URL en fazla 190.
- `addSite($pdo,$storage,['name','url','panel_url','key'])`: anahtar 16-200
  karakter, IntegrationVault ile şifreli kayıt, aynı URL ikinci kez reddedilir.
- `pingSite($pdo,$storage,$id,$http=null,$endpoint=null)`: GET agent ucuna
  `X-Fleet-Key`; 200 + `{ok,data}` → `online`, meta_json kaydı, `last_seen_at`;
  aksi halde `offline` + `last_error` (HTTP kodu / mesaj / bağlantı hatası).
  HTTP katmanı enjekte edilebilir (testler mock kullanır).
- `pingAll()` tüm siteleri sırayla yoklar; `deleteSite`, `listSites` (anahtar
  maskeli `…son6`), `getSite`, `agentPayload()`.
- API `admin/api/fleet.php` + `public/admin/api/fleet.php`:
  - `GET` → `{sites, config:{site_key, endpoint, domain}}`
  - `POST key_rotate` → yeni anahtar; `add` → ekler ve hemen bir kez yoklar;
    `ping {id}`, `ping_all`, `delete {id}`. Tümü audit kaydına girer.
  - `endpoint` görünümü `settings.domain` üzerinden `https://<domain>/api/fleet/agent`.
- Panel `fleet-page.tsx`: bu sitenin agent adresi + anahtarı (kopyala / üret /
  yenile), özet kartları (toplam/çevrimiçi/çevrimdışı/bekleyen), site ekleme
  formu (ad, adres, panel adresi, anahtar), site kartları (durum, son görülme,
  hata, sürüm/tema/yayın/eklenti/SEO/GEO/özet sayaçlar; Kontrol et, Sil).

## Toplu işlemler (uzaktan aksiyonlar)

Agent ucu `POST /api/fleet/agent` gövdesi `{action}` ile izinli aksiyonlar sunar:

- `ping` (varsayılan) → yalnız durum özeti (`GET` ile aynı).
- `rebuild` → `site_rebuild()` (`PublicationService::rebuild()`); mevcut içerik/tema
  yeniden yayınlanır. SEO/performans kapıları devrededir; kapı hatasında işlem
  `ok:false` döner ve eski yayın korunur.
- `cache_purge` → `CachePurge::purge()`; Cloudflare tanımlı değilse
  `skipped:true` ile atlanmış sayılır.

`ping` dışı aksiyonlar ayrıca `fleet_action` hız sınırına (20/saat) tabidir.
Yanıt biçimi: `{ok:true, data:{...agentPayload}, action:{action, ok, skipped,
message, result}}`. Bilinmeyen aksiyon 422 `unknown_action` döner.

Hub tarafı:

- `FleetManager::runAction($pdo,$storage,$id,$action,$http=null,$endpoint=null)`:
  `POST <site>/api/fleet/agent` (`Content-Type: application/json` + `X-Fleet-Key`,
  zaman aşımı 60 sn). `action.ok` → `success`, `skipped` → `skipped`, aksi
  `failed`; yanıttaki `data` varsa site `online` + meta + `last_seen_at`
  güncellenir. Bağlantı hatasında site `offline` + `last_error` işaretlenir.
  Sonuç: `{site_id, site_name, action, status, message, release?}`.
- `runActionAll($pdo,$storage,$ids,$action,$http=null)` seçili sitelerde sırayla
  çalıştırır (en fazla 50 site, en az 1); `summarizeResults()` → `{total,
  success, skipped, failed}`.
- API `fleet.php` `POST {action:'run_action', batch_action:'rebuild'|'cache_purge',
  ids:[...]}` → `{results, summary, sites}`; `audit('fleet_batch_action', ...)`.
- Panel Fleet ekranı: her site kartında seçim kutusu, "Toplu işlem" kartında
  aksiyon seçimi + "Seçili sitelerde çalıştır" (onay diyaloğu) + "Tümünü seç" /
  "Seçimi temizle"; çalıştırma sonrası her site için durum rozeti (Başarılı /
  Atlandı / Başarısız), mesaj ve varsa yeni yayın adı listelenir.

## Zamanlanmış toplu işlemler

Planlar `fleet_schedules` tablosunda tutulur (migration 072):

- `name`, `action` (`rebuild|cache_purge`), `site_ids_json`, `frequency`
  (`once|interval|daily|weekly`), `run_at` (tek seferlik), `time_of_day` (GG:SS,
  gunluk/haftalik), `weekday` (1=Pazartesi..7=Pazar), `interval_minutes`
  (15-10080), `next_run_at`, `status` (`active|paused|done`), `last_run_at`,
  `last_status` (`success|partial|failed|skipped`), `last_summary_json`,
  `last_results_json`, `run_count`.
- `FleetSchedules::create()`: ad, aksiyon, en az 1 en fazla 50 **mevcut**
  Fleet sitesi, sıklık doğrulaması; tek seferlik plan gelecekte olmalıdır;
  günlük/haftalık için saat HH:MM, haftalık için gün 1-7. `next_run_at` sunucu
  tarafında hesaplanır.
- `nextAfterRow(row, nowTs)`: once→null; interval→now+dk; daily→bugün/yarın
  saat; weekly→sonraki uygun gün+saat. `runDue()` vadesi gelen `active`
  planları transaction + `FOR UPDATE` ile kilitler, sonraki çalışma zamanını
  önceden yazar (çift çalışma koruması), ardından `FleetManager::runActionAll`
  ile seçili sitelerde aksiyonu çalıştırır ve `last_*` alanlarını günceller;
  tek seferlik planlar `done` olur. Dönüş: `{due, ran, items, summary}`.
- `runNow()`: planı vadesini beklemeden çalıştırır; etkin tekrarlı planın
  sonraki çalışmasını ileri alır, tek seferlik etkin planı `done` yapar;
  duraklatılmış planın `next_run_at` alanına dokunmaz.
- `toggle()`: active↔paused; etkinleştirirken geçmiş kalmış tekrarlı planın
  sonraki çalışmasını yeniden hesaplar; `done` plan geri açılamaz.
- Zamanlayıcı: mevcut cron `admin/lib/publish-due.php` içerik yayınından sonra
  `FleetSchedules::runDue()` çağırır; istenirse aynı cron satırı yeterlidir.
  Bağımsız CLI: `php admin/lib/fleet-due.php` (vadesi gelenleri çalıştırır,
  özet basar). Panelden "Vadesi gelenleri çalıştır" da aynı `runDue`'yu tetikler.
- API `fleet.php`: `GET` → `{sites, schedules, config}`; `POST schedule_create
  {name, batch_action, site_ids, frequency, run_at?, time_of_day?, weekday?,
  interval_minutes?}`, `schedule_toggle {id}`, `schedule_run {id}`,
  `schedule_run_due`, `schedule_delete {id}`; audit karşılıkları.
- Panel Fleet ekranı "Zamanlanmış işlemler" kartı: yeni plan formu (ad, aksiyon,
  sıklık, koşullu tarih/saat/aralık/gün, site kutuları), plan kartlarında durum
  / sıklık / sonraki çalışma / son sonuç özeti ve bekleyen hata mesajları;
  "Şimdi çalıştır" (onaylı), "Duraklat/Etkinleştir", "Sil"; üstte "Vadesi
  gelenleri çalıştır".

## Test notları

- Unit: `normalizeUrl` (https, semasız=https, http loopback, http dışı ret),
  `rotateKey`/`verifyKey`, `agentPayload` alanları, `addSite` şifreli anahtar +
  maske + tekil URL, `pingSite` mock (başarı → online/meta; HTTP 500 → offline;
  geçersiz JSON → offline), `pingAll`, `deleteSite`, wiring.
- Canlı: yerel hub kendi sitesini ekler (`http://127.0.0.1:8090` loopback),
  agent ucu 200 döner, site **online** olur; meta alanları dolar; tarayıcıda
  Fleet ekranı hatasız açılır.
