import { pt } from '@/lib/i18n'
// Gercek SEO olcumu: icerigi sabit kurallara gore puanlar (toplam 100).
// Saf fonksiyondur; editor disinda test edilebilir. Puan elle girilmez,
// her kayit/onizlemede bu fonksiyonun ciktisi gonderilir.

export type SeoInput = {
  title: string
  slug: string
  descr: string
  metaDescription?: string
  short?: string
  ozet?: string
  body: string
  coverImage?: string
  coverAlt?: string
  ogImage?: string
  faqCount: number
}

export type SeoCheck = {
  id: string
  label: string
  earned: number
  max: number
  hint: string
}

export type SeoResult = {
  score: number
  checks: SeoCheck[]
}

const stripTags = (html: string): string =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/&[a-z]+;/gi, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const countWords = (html: string): number => {
  const text = stripTags(html)
  return text === '' ? 0 : text.split(' ').length
}

const countTag = (html: string, tag: string): number =>
  (html.match(new RegExp(`<${tag}[\\s>]`, 'gi')) ?? []).length

export function scoreSeo(input: SeoInput): SeoResult {
  const checks: SeoCheck[] = []
  const title = input.title.trim()
  const slug = input.slug.trim()
  const meta = (input.metaDescription ?? '').trim() || input.descr.trim()
  const summary = (input.ozet ?? '').trim() || (input.short ?? '').trim()
  const words = countWords(input.body)
  const links = (input.body.match(/<a\s[^>]*href/gi) ?? []).length
  const structures = countTag(input.body, 'ul') + countTag(input.body, 'ol') + countTag(input.body, 'blockquote') + countTag(input.body, 'pre')
  const hasCover = (input.coverImage ?? '').trim() !== ''
  const hasOg = (input.ogImage ?? '').trim() !== ''

  // 1. Baslik uzunlugu (15)
  if (title.length >= 30 && title.length <= 60) {
    checks.push({ id: 'title', label: pt('baslik_uzunlugu'), earned: 15, max: 15, hint: pt('seo_chars_ok', { sayi: title.length }) })
  } else if (title.length >= 10) {
    checks.push({ id: 'title', label: pt('baslik_uzunlugu'), earned: 8, max: 15, hint: pt('seo_chars_title_range', { sayi: title.length }) })
  } else if (title.length > 0) {
    checks.push({ id: 'title', label: pt('baslik_uzunlugu'), earned: 4, max: 15, hint: pt('baslik_cok_kisa_10_karakter_alti') })
  } else {
    checks.push({ id: 'title', label: pt('baslik_uzunlugu'), earned: 0, max: 15, hint: pt('baslik_bos') })
  }

  // 2. Slug (10): gecerli + basliga benzer
  const slugOk = /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)
  const slugified = title
    .toLocaleLowerCase('tr')
    .replace(/[şçğöüı]/g, (ch) => ({ ş: 's', ç: 'c', ğ: 'g', ö: 'o', ü: 'u', ı: 'i' })[ch] ?? ch)
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
  const slugMatch = slugOk && slugified.length > 0 && (slug === slugified || slugified.startsWith(slug) || slug.startsWith(slugified.slice(0, 8)))
  if (slugMatch) {
    checks.push({ id: 'slug', label: 'Slug', earned: 10, max: 10, hint: pt('slug_baslikla_uyumlu') })
  } else if (slugOk) {
    checks.push({ id: 'slug', label: 'Slug', earned: 6, max: 10, hint: pt('slug_gecerli_ama_baslikla_uyumsuz') })
  } else {
    checks.push({ id: 'slug', label: 'Slug', earned: 0, max: 10, hint: pt('slug_gecersiz_veya_bos') })
  }

  // 3. Meta aciklama (15)
  if (meta.length >= 120 && meta.length <= 160) {
    checks.push({ id: 'meta', label: pt('meta_aciklama'), earned: 15, max: 15, hint: pt('seo_chars_ok', { sayi: meta.length }) })
  } else if (meta.length >= 50) {
    checks.push({ id: 'meta', label: pt('meta_aciklama'), earned: 10, max: 15, hint: pt('seo_chars_meta_range', { sayi: meta.length }) })
  } else if (meta.length > 0) {
    checks.push({ id: 'meta', label: pt('meta_aciklama'), earned: 5, max: 15, hint: pt('meta_aciklama_cok_kisa_50_karakter_alti') })
  } else {
    checks.push({ id: 'meta', label: pt('meta_aciklama'), earned: 0, max: 15, hint: pt('meta_aciklama_bos') })
  }

  // 4. Ozet (10): backend yayin kurali gibi kelime bazli (>=15 kelime).
  const summaryWords = summary === '' ? 0 : summary.split(/\s+/).length
  if (summaryWords >= 15) {
    checks.push({ id: 'summary', label: pt('ozet'), earned: 10, max: 10, hint: pt('summarywords_kelimelik_ozet', { summaryWords }) })
  } else if (summaryWords >= 5) {
    checks.push({ id: 'summary', label: pt('ozet'), earned: 5, max: 10, hint: pt('ozet_en_az_15_kelime_olmali') })
  } else {
    checks.push({ id: 'summary', label: pt('ozet'), earned: 0, max: 10, hint: summary === '' ? pt('ozet_bos') : pt('ozet_en_az_15_kelime_olmali') })
  }

  // 5. Icerik uzunlugu (15): backend yayin kurali gibi 200 kelime esigi.
  if (words >= 200) {
    checks.push({ id: 'words', label: pt('icerik_uzunlugu'), earned: 15, max: 15, hint: `${words} kelime.` })
  } else if (words >= 100) {
    checks.push({ id: 'words', label: pt('icerik_uzunlugu'), earned: 8, max: 15, hint: `${words} kelime, hedef 200+.` })
  } else if (words >= 50) {
    checks.push({ id: 'words', label: pt('icerik_uzunlugu'), earned: 4, max: 15, hint: `${words} kelime, hedef 200+.` })
  } else {
    checks.push({ id: 'words', label: pt('icerik_uzunlugu'), earned: 0, max: 15, hint: words === 0 ? pt('icerik_bos') : pt('words_kelime_cok_kisa', { words }) })
  }

  // 6. Alt basliklar (10): backend yayin kurali gibi en az 3 H2.
  const h2count = countTag(input.body, 'h2')
  if (h2count >= 3) {
    checks.push({ id: 'headings', label: pt('alt_basliklar'), earned: 10, max: 10, hint: pt('h2count_h2_baslik', { h2count }) })
  } else if (h2count >= 1) {
    checks.push({ id: 'headings', label: pt('alt_basliklar'), earned: 5, max: 10, hint: pt('en_az_3_h2_baslik_onerilir') })
  } else {
    checks.push({ id: 'headings', label: pt('alt_basliklar'), earned: 0, max: 10, hint: pt('h2_baslik_yok') })
  }

  // 7. Gorsel (10): backend yayin kurali kapak alt metnini (>=10 karakter)
  // sart kosar. Kapak alani iki editorde da girilebilir oldugu icin
  // tam puan her zaman erisilebilir.
  const altLen = (input.coverAlt ?? '').trim().length
  if (altLen >= 10) {
    checks.push({ id: 'cover', label: pt('gorsel'), earned: 10, max: 10, hint: 'Kapak alt metni yeterli.' })
  } else if (hasCover || hasOg) {
    checks.push({ id: 'cover', label: pt('gorsel'), earned: 5, max: 10, hint: pt('kapak_alt_metni_en_az_10_karakter_olmali') })
  } else {
    checks.push({ id: 'cover', label: pt('gorsel'), earned: 0, max: 10, hint: pt('gorsel_ve_alt_metin_yok') })
  }

  // 8. Baglanti (5)
  checks.push(
    links > 0
      ? { id: 'links', label: pt('baglanti'), earned: 5, max: 5, hint: pt('links_baglanti', { links }) }
      : { id: 'links', label: pt('baglanti'), earned: 0, max: 5, hint: pt('icerikte_baglanti_yok') },
  )

  // 9. Yapi (liste/alinti/kod) (5)
  checks.push(
    structures > 0
      ? { id: 'structure', label: pt('liste_alinti'), earned: 5, max: 5, hint: pt('liste_alinti_veya_kod_blogu_var') }
      : { id: 'structure', label: pt('liste_alinti'), earned: 0, max: 5, hint: pt('liste_alinti_veya_kod_blogu_yok') },
  )

  // 10. SSS (5)
  if (input.faqCount >= 3) {
    checks.push({ id: 'faq', label: 'SSS', earned: 5, max: 5, hint: `${input.faqCount} soru cevap.` })
  } else if (input.faqCount > 0) {
    checks.push({ id: 'faq', label: 'SSS', earned: 3, max: 5, hint: pt('en_az_3_soru_cevap_onerilir') })
  } else {
    checks.push({ id: 'faq', label: 'SSS', earned: 0, max: 5, hint: 'SSS yok.' })
  }

  const score = Math.min(100, Math.max(0, checks.reduce((sum, c) => sum + c.earned, 0)))
  return { score, checks }
}
