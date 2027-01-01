# AI Yönlendirme Takibi

AI asistanlarından (ChatGPT, Perplexity, Gemini, Copilot, Claude, Grok, Meta AI,
DeepSeek, You.com, Phind, Poe) gelen ziyaretçileri sınıflandırır. Kayıtlar
kimliksizdir: yalnızca referrer **alan adı host'u** ve kaynak kodu saklanır.

## Veri akışı

1. Yayın sırasında `AnalyticsBeacon::inject()` (ThemePublisher içinde,
   `feature_analytics` açıkken) her sayfaya `/assets/js/hayos-track.js` betiğini
   ve `defer` script etiketini ekler; `404.html`, partial'lar ve varlık dizinleri hariç.
2. Betik sayfa açılışında `navigator.sendBeacon` ile
   `{path, referrer, utm_source}` gönderir (`text/plain`, CORS preflight yok).
   Endpoint: `MINICMS_ADMIN_HOST` tanımlıysa `https://<panel-host>/admin/api/track.php`,
   değilse göreli `/admin/api/track.php` (iki host kurulumunda panel host'una gider).
3. `admin/api/track.php`:
   - Path doğrulaması artık temiz URL'leri de kabul eder
     (`^/(?:[a-z0-9][a-z0-9/_-]{0,180}(?:\.html)?)?$`), eski `.html` yolları da geçerli.
   - Referrer başlığı/gövdesi + `utm_source` `AiReferral::classify()` ile çözülür.
   - `pageviews` tablosuna `referrer_host` (yalnız host, ≤120) ve `ai_source`
     (yoksa NULL) yazılır. Migration `065_pageviews_ai` kolonları + indeksi ekler;
     `AiReferral::ensure($pdo)` çalışma anında da şemayı tamamlar.
4. Panel: **Sistem → AI Yönlendirmeleri** (`/ai-yonlendirmeleri`), API
   `admin/api/ai_referrals.php?days=30` (1-365; `requireAuth`).

## Sınıflandırma

- Host eşleşmesi suffix ile: `chatgpt.com`, `chat.openai.com`, `perplexity.ai`,
  `gemini.google.com`, `bard.google.com`, `copilot.microsoft.com`,
  `copilot.cloud.microsoft`, `claude.ai`, `grok.com`, `x.ai`, `meta.ai`,
  `chat.deepseek.com`, `you.com`, `phind.com`, `poe.com`.
- Referrer yoksa `utm_source` / `utm_medium` içinde anahtar kelime (`chatgpt`,
  `openai`, `perplexity`, `gemini`, `bidchat`..., `claude`, `grok`, `metaai`,
  `deepseek`, `phind`, `poe`, `you.com`) aranır (`poe` dışında substring serbest).
- Eşleşmezse ziyaret normal sayılır (`ai_source` NULL).

## Rapor (`AiReferral::summary`)

Dönen alanlar: `days`, `since`, `total_views`, `ai_total`, `ai_share` (%),
`sources` (kaynak, etiket, sayı, pay), `top_pages` (AI'dan gelen ilk 10 sayfa),
`daily` (gün gün sıfır doldurulmuş seri), `recent` (son 15 yönlendirme:
path, viewed_at, source, label, referrer_host).

## Doğrulama ipuçları

- Yerel API testi: `POST /admin/api/track.php` gövdesine `{"path":"/hizmetler","referrer":"https://chatgpt.com/c/abc","utm_source":""}` ve bot olmayan bir `User-Agent` başlığı gönderin; yanıtta `ai_source: "chatgpt"` döner; aynı IP+path için 30 dk çift sayım kuralı geçerlidir.
- `feature_analytics` kapalıysa beacon eklenmez; sayfalar ziyaret saymaz.
