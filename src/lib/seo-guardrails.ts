import { pt } from '@/lib/i18n'

// Canlı yayın öncesi uyarılar (editör guardrail'ları).
// Yayın anındaki SeoGate eşikleriyle birebir aynı aralıkları kullanır:
// başlık 25-65, meta açıklama 70-155, görsel alt metni zorunlu, tek H1.
// Saf fonksiyondur; editörler her değişiklikte çağırır, test edilebilir.
export const GUARD_LIMITS = {
  titleMin: 25,
  titleMax: 65,
  descMin: 70,
  descMax: 155,
  slugMax: 60,
} as const

export type GuardrailInput = {
  title: string
  metaTitle?: string
  descr: string
  metaDescription?: string
  slug: string
  body: string
  coverImage?: string
  coverAlt?: string
  noIndex?: boolean
}

export type Guardrail = {
  id: string
  severity: 'warn'
  message: string
}

export function checkGuardrails(input: GuardrailInput): Guardrail[] {
  const out: Guardrail[] = []
  const title = (input.metaTitle ?? '').trim() || (input.title ?? '').trim()
  if (title.length > 0 && title.length < GUARD_LIMITS.titleMin) {
    out.push({ id: 'title_short', severity: 'warn', message: pt('guard_title_kisa', { uzunluk: title.length }) })
  } else if (title.length > GUARD_LIMITS.titleMax) {
    out.push({ id: 'title_long', severity: 'warn', message: pt('guard_title_uzun', { uzunluk: title.length }) })
  }

  const desc = (input.metaDescription ?? '').trim() || (input.descr ?? '').trim()
  if (desc.length === 0) {
    out.push({ id: 'desc_missing', severity: 'warn', message: pt('guard_desc_yok') })
  } else if (desc.length < GUARD_LIMITS.descMin) {
    out.push({ id: 'desc_short', severity: 'warn', message: pt('guard_desc_kisa', { uzunluk: desc.length }) })
  } else if (desc.length > GUARD_LIMITS.descMax) {
    out.push({ id: 'desc_long', severity: 'warn', message: pt('guard_desc_uzun', { uzunluk: desc.length }) })
  }

  const body = input.body ?? ''
  const h1 = (body.match(/<h1[\s>]/gi) ?? []).length
  if (h1 > 0) {
    out.push({ id: 'h1_in_body', severity: 'warn', message: pt('guard_h1_govde', { sayi: h1 }) })
  }

  const imgs = body.match(/<img\b[^>]*>/gi) ?? []
  const noAlt = imgs.filter((tag) => !/\balt\s*=/i.test(tag) || /\balt\s*=\s*["']\s*["']/i.test(tag)).length
  if (noAlt > 0) {
    out.push({ id: 'img_alt', severity: 'warn', message: pt('guard_img_alt', { sayi: noAlt }) })
  }

  const deadLinks = (body.match(/<a\b[^>]*href\s*=\s*["'](?:#|javascript:[^"']*)["']/gi) ?? []).length
  if (deadLinks > 0) {
    out.push({ id: 'dead_link', severity: 'warn', message: pt('guard_baglanti_bos', { sayi: deadLinks }) })
  }

  const slug = (input.slug ?? '').trim()
  if (slug.length > GUARD_LIMITS.slugMax) {
    out.push({ id: 'slug_long', severity: 'warn', message: pt('guard_slug_uzun', { uzunluk: slug.length }) })
  }

  if ((input.coverImage ?? '').trim() !== '' && (input.coverAlt ?? '').trim().length < 10) {
    out.push({ id: 'cover_alt', severity: 'warn', message: pt('guard_kapak_alt') })
  }
  if (input.noIndex) {
    out.push({ id: 'noindex', severity: 'warn', message: pt('guard_noindex') })
  }
  return out
}
