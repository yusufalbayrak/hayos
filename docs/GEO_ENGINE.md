# HayOS GEO Motoru (AI arama görünürlüğü)

İki parça: **yayında otomatik GEO varlıkları** (`GeoAssets`) ve **GEO denetimi**
(`GeoAudit`). Panel: **Sistem → GEO Motoru** (`/geo-motoru`).

## Yayın çıktısı: llms.txt + llms-full.txt

Her yayında `ThemePublisher::generateRobots()` sonrasında release klasörüne yazılır:

- `llms.txt`: `# Site adı`, `> açıklama`, `## Sayfalar` altında
  `- [Başlık](https://alan/sayfa): açıklama` listesi (ana sayfa ilk, 404/noindex
  sayfalar hariç).
- `llms-full.txt`: aynı başlık + her sayfanın temizlenmiş gövde metni
  (sayfa başına en fazla 4000 karakter, dosya tavanı 200 KB).
- Site arama motorlarına kapalıysa (`seo_robots=0`) yazılmaz.
- `GeoAssets::build($releasePath, $domain, $siteName, $siteDesc)` içeriği üretir,
  `write(...)` dosyaları yazar.

## GEO denetimi (`GeoAudit::run($siteDir)`)

Rapor: `storage/seo/geo-audit-latest.json`; API `admin/api/geo_engine.php`
(GET son rapor / POST tarama, dakikada 10, `not_published` 409).

Sayfa başına sorun kodları ve puan düşüşleri (`GeoAudit::ISSUE_LABELS`):

| Kod | Ne arar | Düşüş |
|---|---|---|
| `no_faq` | FAQPage/QAPage/Question şeması ya da 2+ soru başlığı (?) | -15 |
| `no_answer_first` | İlk paragraf 8-75 kelime cevap önce ve cümle ortalaması ≤ 28 kelime | -12 |
| `no_structured_data` | Hiç JSON-LD yok | -10 |
| `no_entity` | Organization / LocalBusiness / Person vb. şema yok | -8 |
| `no_data` | Rakam/yüzde/yıl/tarih/ölçü kanıtı yok | -10 |
| `no_lists` | `<ul>/<ol>/<table>` yok | -6 |
| `no_citations` | Dış alan adına bağlantı yok | -8 |
| `no_freshness` | `dateModified`/`datePublished`/`<time datetime>` yok | -6 |
| `long_paragraphs` | 120+ kelimelik paragraf | -6 |
| `desc_missing` | Meta açıklama yok | -8 |
| `thin_content` | 200 kelimeden az | -12 |

Site seviyesi (sayfa ortalamasından düşülür):

| Kod | Koşul | Düşüş |
|---|---|---|
| `llms_missing` | `llms.txt` yok ya da boş | -10 |
| `ai_policy_missing` | `robots.txt` içinde `RobotsPolicy::BOTS` botlarından hiçbiri yok | -8 |

Site GEO puanı 0-100, harf notu A ≥ 90 / B ≥ 75 / C ≥ 60 / D < 60. Rapor
`recommendations` alanında sorunları `count × weight` ile etki sırasına dizer;
panelde puan kartları, llms/AI politikası durumu, öneriler ve sayfa bazlı
sonuçlar gösterilir.

## Otomatik görünürlük ölçümü (`GeoProbe`)

- Entegrasyon kasasında **AI Görünürlük (GEO)** sağlayıcısı (`ai_visibility`):
  OpenAI uyumlu `base_url` + `api_key` + `model` + kayıt `engine` (chatgpt/gemini/…).
- `GeoProbe::runDue()` aktif soruları sırayla `/chat/completions` ucuna sorar
  (20 sn zaman aşımı, tek çalıştırmada en fazla 12 soru); cevapta marka adı ya da
  site alan adı geçiyorsa `mentioned`, cevapta siteye ait bir URL varsa `source_url`
  olarak `geo_runs`'a yazar (upsert).
- Panel: **GEO Takibi** sayfasındaki "AI ile otomatik ölç" düğmesi
  (`POST geo.php {action:"auto_run", period}`; dakikada 3 sınırı; entegrasyon yoksa
  409 `not_configured`).

## SSS taslakları

- `GeoAudit` raporunda `faq_drafts`: `no_faq` sorunu olan sayfalar için başlıktan
  türetilen 4 soru önerisi (`X nedir?`, `X nasıl yapılır?`, `X kimler için uygun?`,
  `X ne kadar sürer?`). Panelde GEO Motoru sayfasında listelenir; cevaplar sayfa
  düzenleyicideki SSS alanına yazılınca FAQPage şeması otomatik basılır.

## SEO/GEO sağlığı

- `admin/api/seo_health.php` + `SeoHealth`: SEO denetimi, GEO denetimi, hız
  bütçesi ve SEO kapısı raporlarını 0-100 puana indirir, ortalamasını alır;
  Web Vitals p75 özetini de döndürür. Panel ana sayfasındaki "SEO & GEO sağlığı"
  kartı bunu gösterir.

## Haftalık otomatik ölçüm (zamanlayıcı)

- Panel: GEO Takibi sayfasındaki "Haftalık otomatiği aç" anahtarı
  (`settings.geo_auto_weekly = 1`; POST `geo.php {action:"auto_weekly", enabled}`).
- `admin/lib/geo-probe-due.php` → `hayos_geo_probe_due()`: açıksa ve son
  çalışmadan bu yana 7 gün geçtiyse `GeoProbe::runDue()` çalıştırır; sonuç
  `geo_auto_last_run` (unix zaman) + `geo_auto_last_result` (JSON özet) olarak
  ayarlara yazılır. Entegrasyon tanımlı değilse damga yazılmaz (eklenir eklenmez
  bir sonraki turda çalışır).
- Cron: `publish-due.php` aynı turda çağırır (ek satır gerekmez); istenirse
  ayrı satır: `0 6 * * 1 php /YOL/admin/lib/geo-probe-due.php`.
- Panelde `auto` alanı: açık/kapalı, aralık, son çalışma, sonuç özeti.

## Haftalık özet bildirimi (`GeoNotify`)

- Panel: GEO Takibi çubuğundaki "Telegram özeti" / "E-posta özeti" kutuları
  (`settings.geo_auto_notify = "telegram,email"`, POST `geo.php {action:"auto_notify"}`).
- Haftalık otomatik ölçüm sonrası `GeoNotify::send()` özet gönderir:
  Telegram → entegrasyon kasasındaki `telegram` (bot_token + chat_id) Bot API
  `sendMessage`; e-posta → `settings.email` (yoksa admin e-postası) + `Mailer::send`.
- Teslim sonucu (`ok` / kısa hata) `geo_auto_last_result.notify` alanına yazılır;
  bildirim hatası ölçümü bozmaz.

## Dönem trendi

- `GeoStore::trend($pdo, 8)`: dönem bazlı soru sayısı, marka geçen sayısı ve oran;
  `geo.php` GET çıktısında `trend` alanı olarak döner. Panelde GEO Takibi
  sayfasında oran çubukları görünür (harici grafik kütüphanesi yok).
- Haftalık otomasyon ilk açıldığında bildirim kanalı seçilmemişse ikisi birden
  (Telegram + e-posta) varsayılan olur; kullanıcı sonra tek tek kapatabilir.

## Çoklu AI sağlayıcı profilleri

- `geo_providers` tablosu (migration 076) + `GeoProviders`: her motor için
  (ChatGPT, Gemini, Perplexity, Copilot, Diğer) ayrı OpenAI uyumlu uç: ad,
  engine, https base_url, model, API anahtarı (IntegrationVault şifrelemesi).
  Aktif profiller arasında aynı motor iki kez olamaz (geo_runs tekil anahtarı
  prompt_id+period+engine).
- `GeoProbe::runDue()`: aktif profilleri sırayla sorar; soru bütçesi (12)
  profillere bölünür, her profil kendi motor sütununa yazar, profil başına
  `last_run` / `last_result` güncellenir. Aktif profil yoksa eski tek kayıt
  IntegrationVault `ai_visibility` geriye uyumlu kullanılır.
- Panel: GEO Takibi → "AI sağlayıcı profilleri" kartı (ekle, aktif/kapat, sil;
  API anahtarı bir daha gösterilmez). API: `geo.php` GET `providers`,
  POST `provider_save` / `provider_toggle` / `provider_delete`.
- Haftalık özet bildirimine profil başına satır eklenir (`per_provider`).

## Düşen sorular uyarısı

- `GeoStore::dropped()`: son iki dönemi karşılaştırır; önceki dönemde en az bir
  motorda marka geçen, güncel dönemde sorulduğu halde hiçbir motorda geçmeyen
  soruları döndürür (`prev`, `latest`, `items[{id,prompt,category,prev_hits,asked}]`).
- `geo.php` GET `dropped`; panel GEO Takibi'nde sarı "Düşen sorular
  (önceki → güncel)" kartı listeler. Haftalık Telegram/e-posta özetine de
  "Düşen sorular: N" + ilk 3 soru eklenir.

## Profil bağlantı testi

- `GeoProbe::test($pdo, $storage, $id)`: profili tek soruyla dener
  ("Kısaca kendini tanıt"); ölçüm kaydı yazmaz, `{ok, answer?, model?, ms?, error?}`
  döndürür (401/403 → "anahtar reddedildi", bağlantı yok → "bağlantı kurulamadı").
- Panel: her profil satırında "Test" düğmesi (toast: yanıt özeti veya hata).
  API: `geo.php {action:"provider_test", id}` (dakikada 10 sınırı, audit log).

## Düşen soru → içerik brifi & test kaydı

- `geo.php` GET `dropped` öğeleri `brief` alanıyla döner:
  `ContentBrief::fromGeoQuestion($prompt, $brand)` → başlık, hedef ~250 kelime,
  3 H2 önerisi, SSS kaydı ve ipucu. Panelde her düşen sorunun altında açılır
  "İçerik brifi" bloğu.
- Profil testi sonucu profilde saklanır: `GeoProviders::markTest()` →
  `last_test` ("test ok · 412 ms · model" / "test hata: ...") + `last_test_at`
  (migration 077; `ensure()` eski kurulumlara kolonu ekler). Panelde profil
  satırında görünür; ölçüm alanlarına (last_run/last_result) dokunmaz.

## Sıradaki GEO adımları

- Düşen soru brifini doğrudan sayfa düzenleyicide yeni sayfa taslağı olarak açmak.
- Profil testi geçmişi (son N test).

## Sağlayıcı uyumu (reasoning modelleri)
- `GeoProbe::ask` isteği `max_tokens=1500`, zaman aşımı 30 sn gönderir. Düşünen modellerde `reasoning_content` token bütçesini yiyip `content` boş kalabildiği için 500 yetersizdi; maliyet yalnızca üretilen token kadardır, üst sınır ücretlendirilmez. Motorun `other` listesi, OpenAI uyumlu herhangi bir uç (ör. LongCat) için profil eklemeyi destekler.

## Görünürlük kalibrasyonu
- Marka adı geçen sorularda model adı sorudan tekrar ettiği için 'bahsedildi' oranı şişiyordu. Çözüm: `{sektor}` yer tutuculu markasız keşif soruları (5 adet, `geo_sector` ayarıyla doldurulur) önce sorulur; marka geçen sorular hafta numarasıyla döndürülür. Panel ve API `open_rate` (açık uçlu görünürlük), `cite_rate` (kaynak URL oranı) ve `visibility_score` (0.7 açık + 0.3 atıf) döner.
