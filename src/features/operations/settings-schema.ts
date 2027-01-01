import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { pt } from '@/lib/i18n'

const longText = (max: number) => z.string().max(max)
const urlOrEmpty = () => z.string().max(500).refine((value) => value === '' || /^https:\/\//i.test(value), pt('gecerli_bir_https_adresi_girin'))
// Koordinat: bos gecerli (alan opsiyonel), doluysa sayi ve aralik icinde olmali.
// PHP tarafi `is_numeric` + aralik ile ayni kurali uygular (settings_save.php).
const coordinate = (min: number, max: number) =>
  z.string().max(20).refine(
    (value) => value.trim() === '' || (Number.isFinite(Number(value)) && Number(value) >= min && Number(value) <= max),
    pt('koordinat_gecersiz'),
  )
const countryCode = () => z.string().max(2).refine((value) => value === '' || /^[A-Za-z]{2}$/.test(value), pt('ulke_kodu_iki_harf'))
const flag = z.literal('1').or(z.literal('0'))
const staticPageSchema = z.string().max(10)
const postsSlug = z.string().max(80).refine((value) => value === '' || /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value), pt('yazi_arsivi_adresi_gecersiz'))

// RobotsPolicy::BOTS ile birebir aynı sıra/anahtarlar (admin/lib/RobotsPolicy.php).
export const AI_BOTS = [
  { key: 'gptbot', agent: 'GPTBot', desc: 'ai_bot_desc_gptbot' },
  { key: 'oaisearchbot', agent: 'OAI-SearchBot', desc: 'ai_bot_desc_oaisearchbot' },
  { key: 'chatgptuser', agent: 'ChatGPT-User', desc: 'ai_bot_desc_chatgptuser' },
  { key: 'claudebot', agent: 'ClaudeBot', desc: 'ai_bot_desc_claudebot' },
  { key: 'perplexitybot', agent: 'PerplexityBot', desc: 'ai_bot_desc_perplexitybot' },
  { key: 'googleextended', agent: 'Google-Extended', desc: 'ai_bot_desc_googleextended' },
  { key: 'ccbot', agent: 'CCBot', desc: 'ai_bot_desc_ccbot' },
  { key: 'bytespider', agent: 'Bytespider', desc: 'ai_bot_desc_bytespider' },
] as const
export const parseBotCsv = (value: string) => value.split(',').map((item) => item.trim().toLowerCase()).filter(Boolean)

export const schema = z.object({
  site_name: z.string().trim().min(1, pt('site_adi_zorunludur')).max(120),
  site_desc: z.string().max(300),
  role: z.enum(['Marka Danışmanı', 'SEO Danışmanı', 'Web Stratejisti', 'Dijital Pazarlama Danışmanı', 'İçerik Stratejisti', 'Yönetici']),
  domain: z.string().trim().min(1, pt('alan_adi_zorunludur')).max(200),
  email: z.string().email(pt('gecerli_bir_e_posta_girin')).or(z.literal('')),
  phone: longText(40), location: longText(160), ga_id: longText(80),
  author_name: z.string().trim().min(1, pt('yazar_adi_zorunludur')).max(200),
  author_bio: z.string().max(500),
  author_avatar: longText(500), logo: longText(500), favicon: longText(500),
  default_lang: z.enum(['tr', 'en']),
  timezone: z.string().max(64),
  social_x: urlOrEmpty(), social_linkedin: urlOrEmpty(), social_instagram: urlOrEmpty(),
  // Yerel is (schema.org LocalBusiness): hepsi opsiyonel; bos alan JSON-LD'ye
  // yazilmaz (bos deger schema.org'da gurultudur).
  address_street: longText(255), address_locality: longText(120), address_region: longText(120),
  postal_code: longText(20), address_country: countryCode(),
  geo_lat: coordinate(-90, 90), geo_lng: coordinate(-180, 180),
  opening_hours: longText(300), price_range: longText(16), area_served: longText(255),
  newsletter_provider: z.string().max(20),
  newsletter_webhook: urlOrEmpty(),
  feature_translate: flag, feature_newsletter: flag, feature_analytics: flag,
  feature_contact_form: flag, feature_scheduled_publish: flag, feature_comments: flag,
  seo_robots: flag,
  indexnow_enabled: flag,
  seo_default_image: z.string().max(500).refine((value) => value === '' || /^https:\/\//i.test(value) || (!value.startsWith('/') && !value.includes('..')), pt('gecerli_bir_gorsel_girin')),
  // SEO kapısı: sunucu allowlist'i ile birebir (off | warn | strict).
  seo_gate_mode: z.enum(['off', 'warn', 'strict']),
  seo_score_min: z.string().regex(/^(?:100|[0-9]{1,2})$/, 'SEO skor eşiği 0-100 arası sayı olmalı.'),
  perf_gate_mode: z.enum(['off', 'warn', 'strict']),
  // AI tarayıcı politikası: robots.txt'te engellenecek bot anahtarları (CSV).
  seo_ai_disallow: z.string().max(200),
  gsc_property: z.string().max(200),
  static_page_home: staticPageSchema,
  // Yazilar sayfasi opsiyoneldir: bos birakilirsa tema varsayilan arsivi
  // (/notlar + settings.posts_page_title) kullanilir; doluysa kayitli olmalidir.
  static_page_posts: staticPageSchema,
  static_page_checkout: staticPageSchema,
  static_page_privacy: staticPageSchema,
  static_page_terms: staticPageSchema,
  static_page_distance: staticPageSchema,
  posts_page_title: longText(120),
  posts_page_slug: postsSlug,
  posts_page_subtitle: longText(200),
  posts_page_description: longText(300),
  panel_edition: z.enum(['core', 'pro', 'commerce']),
})
export type Settings = z.infer<typeof schema>
export type Register = ReturnType<ReturnType<typeof useForm<Settings>>['register']>

export const defaultSettings: Settings = {
  site_name: '', site_desc: '', role: 'Marka Danışmanı', domain: '', email: '', phone: '', location: '', ga_id: '',
  author_name: '', author_bio: '', author_avatar: '', logo: '', favicon: '',
  default_lang: 'tr', timezone: 'Europe/Istanbul',
  social_x: '', social_linkedin: '', social_instagram: '',
  address_street: '', address_locality: '', address_region: '', postal_code: '', address_country: '',
  geo_lat: '', geo_lng: '', opening_hours: '', price_range: '', area_served: '',
  newsletter_provider: '', newsletter_webhook: '',
  feature_translate: '0', feature_newsletter: '0', feature_analytics: '0',
  feature_contact_form: '1', feature_scheduled_publish: '1', feature_comments: '1',
  seo_robots: '1', indexnow_enabled: '1', seo_default_image: '', seo_gate_mode: 'warn', seo_score_min: '0', perf_gate_mode: 'warn', seo_ai_disallow: '', gsc_property: '',
  static_page_home: '',
  static_page_posts: '',
  static_page_checkout: '',
  static_page_privacy: '',
  static_page_terms: '',
  static_page_distance: '',
  posts_page_title: '',
  posts_page_slug: '',
  posts_page_subtitle: '',
  posts_page_description: '',
  panel_edition: 'commerce',
}
// Sunucudan gelen ayarlari forma koyar. ALAN BAZLI dogrulama: gecersiz olan
// alan default'a duser, GECERLI digerleri korunur.
// Once toplu iki kademeli dogrulama vardi; `static_page_posts` bos gelen
// (atanmamis sayfa) bir kurulumda iki kademe de basarisiz olup TUM ayarlar
// default'a donuyordu -> kullanicinin site adi/domain/SEO/feature bayraklari
// sessizce siliniyordu. Artik tek alan bozuksa tek alan etkilenir.
// Sonuc `Settings` tipinde olsa da dogrulamaya gecmez; form resolver'i
// submit'te zaten hata gosterir (sunucu da 422 ile reddeder).
export const mergeSettings = (data: Record<string, string | undefined>): Settings => {
  const shape = schema.shape as Record<string, z.ZodTypeAny>
  const out = { ...defaultSettings }
  for (const key of Object.keys(defaultSettings) as Array<keyof Settings>) {
    const value = data[key]
    if (typeof value !== 'string') continue
    const field = shape[key]
    if (field && field.safeParse(value).success) (out as Record<string, string>)[key] = value
  }
  return out
}
