export type PageStatus = 'draft' | 'scheduled' | 'published' | 'archived'
export type PagePurpose = 'normal' | 'home' | 'posts' | 'checkout' | 'privacy' | 'terms' | 'distance'
export const PURPOSE_NOTE: Record<PagePurpose, string> = {
  normal: 'Sıradan içerik sayfası.',
  home: 'Alan adı kökünü temsil eder; yayında tek olur.',
  posts: 'Yazı listesini temsil eder; yayında tek olur.',
  checkout: 'Ödeme sayfası; yayında arama motoruna kapatılır (noindex).',
  privacy: 'Gizlilik politikası metni; yayında tek olur.',
  terms: 'Şartlar ve koşullar metni; yayında tek olur.',
  distance: 'Mesafeli satış sözleşmesi; yayında tek olur.',
}
export type PageDetail = {
  id: number; slug: string; title: string; short: string; body: string; status: string; template: string | null
  purpose?: string | null;
  category: string; category_id: number | null;
  cover_image: string | null; cover_alt: string; descr: string; ozet: string | null
  hero_title: string | null; hero_subtitle: string | null
  faq: Array<[string, string]> | null; seo_score: number | null; scheduled_at: string | null
  meta_title: string | null; meta_description: string | null; og_image: string | null; no_index: number | null
  cta_show: number | null;
  cta_title: string | null; cta_text: string | null; cta_button: string | null; cta_link: string | null;
  parent_id: number | null; sort_order: number
  path?: string; updated_at: string
}
export type FaqItem = { _uid: string; q: string; a: string }
// Tam belge iskelet koruması: görsel sekme yalnızca <body> içini düzenler,
// <head>/iskelet/mustache aynen korunur. Parçala→birleştir döngüsü kayıpsızdır.
export type DocParts = { prefix: string; inner: string; suffix: string }
export const splitDoc = (body: string): DocParts => {
  const open = /<body[^>]*>/i.exec(body)
  if (!open || open.index === undefined) return { prefix: '', inner: body, suffix: '' }
  const innerStart = open.index + open[0].length
  const closeIdx = body.toLowerCase().lastIndexOf('</body>')
  if (closeIdx < innerStart) return { prefix: '', inner: body, suffix: '' }
  return { prefix: body.slice(0, innerStart), inner: body.slice(innerStart, closeIdx), suffix: body.slice(closeIdx) }
}
export const joinDoc = (parts: DocParts): string => parts.prefix + parts.inner + parts.suffix
// SSS: briften on doldurulan sorular cevapsiz gelir; duzenleyici gostersin
// diye soru dolu olmasi yeterli. Sitede/FAQPage semasinda yalniz tam ciftler
// (soru+cevap) basilir; cevap bos satirlar yayina girmez.
export const toFaqItems = (faq: PageDetail['faq']): FaqItem[] => (faq ?? [])
  .filter((f) => Array.isArray(f) && f[0])
  .slice(0, 10)
  .map(([q, a]) => ({ _uid: crypto.randomUUID(), q: String(q).slice(0, 200), a: String(a ?? '').slice(0, 2000) }))
export const toFaqTuple = (items: FaqItem[]): Array<[string, string]> => items
  .filter((item) => item.q.trim() !== '')
  .map((item) => [item.q.trim().slice(0, 200), item.a.trim().slice(0, 2000)])
export const toInputDate = (db: string | null): string => (db ?? '').slice(0, 16).replace(' ', 'T')
export const toDbDate = (input: string): string => input.replace('T', ' ')
export type Revision = { id: number; title: string; created_at: string }

export const wordCount = (value: string) => { const text = value.replace(/<[^>]*>/g, ' ').replace(/&[a-z]+;/gi, ' '); return text.trim() === '' ? 0 : text.trim().split(/\s+/u).length }

export function slugifyTr(value: string): string {
  const tr: Record<string, string> = { ç: 'c', ğ: 'g', ı: 'i', İ: 'i', ö: 'o', ş: 's', ü: 'u' }
  const mapped = value.toLocaleLowerCase('tr').replace(/[çğıöşüİ]/g, (ch) => tr[ch] ?? ch)
  return mapped
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 64)
}
