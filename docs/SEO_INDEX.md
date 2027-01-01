# SEO İndeks Takibi (GSC + Bing + Yandex) ve Skor Eşiği

## İndeks takibi

Entegrasyon kasasındaki kimlik bilgileriyle üç motordan özet çekilir
(`admin/lib/SeoIndex.php`, rapor `storage/seo/index-latest.json`):

| Motor | Kasa sağlayıcısı | Çekilenler |
|---|---|---|
| Google Search Console | `google_search_console` | Son 28 gün tıklama/gösterim/CTR/pozisyon, öne çıkan sorgular, Sitemaps API'den gönderilen/indekslenen sayfa |
| Bing Webmaster | `bing_webmaster` | `GetCrawlStats` → indeksteki sayfa (`InIndex`), taranan sayfa, tarama hataları; `GetQueryStats` → sorgu trafiği; `GetUrlSubmissionQuota` → günlük/aylık kota |
| Yandex Webmaster | `yandex_webmaster` | OAuth token, `/user` + `/hosts` keşfi, `/search-urls/in-search/history` → aramadaki sayfa, `/indexing/history` → HTTP 2XX/3XX/4XX/5XX/OTHER |

- Panel: **Sistem → İndeks Takibi** (`/seo-indeks`), yalnız admin. "Verileri tazele"
  `POST admin/api/seo_index.php` çağırır (saatte 10), `audit('seo_index_refresh')` yazar.
- `GET admin/api/seo_index.php` → `{report, configured:{gsc,bing,yandex}, domain}`.
- Yandex `user_id`/`host_id` boş bırakılırsa API'den bulunur (`hosts` içinde
  `ascii_host_url` alan adıyla eşleşen kayıt; yoksa `https:<alan>:443` denenir).
- GSC mevcut `gsc.php` bağlantısından bağımsız çalışır: servis hesabı JSON'u
  doğrudan kasada saklanır (`GscClient::fetchWithCredential`).
- Ağ çağrıları testlerde enjekte edilebilir `$http` katmanından geçer.

## Skor eşiği (yayın kapısı)

- Ayar: `seo_score_min` (0-100, varsayılan `0` = kapalı). Ayarlar → SEO skor
  eşiği alanı; `settings_save.php` 0-100 dışını 422 ile reddeder.
- Her yayında `SeoAudit::run()` release klasöründe çalışır, rapor
  `storage/seo/audit-latest.json` tazelenir ve `threshold: {enabled,min,score,passed,mode}`
  alanı eklenir.
- `seo_gate_mode=strict` iken skor < eşik ise yayın
  `SEO skoru eşiği: puan X, en az Y gerekli.` hatasıyla durur (eski release yayında kalır).
  `warn` modunda yalnızca rapora yazılır; `off` modunda engelleme yapılmaz.
- Deneysel/kademeli açılış için öneri: önce `warn` + eşik 60, raporlara bakıp
  eşiği yükseltin; hazır olunca `strict`.
