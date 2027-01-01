export type InspectHit = { start: number; end: number; label: string }
export type InspectInfo = { tag: string; id: string; classes: string[]; text: string; link?: boolean }

// Denetciden gelen ata zinciri + secici sayimlari. Zincir ham hedeften
// baslar (saf metin tiklamasinda etiket/metin buradadir), disari dogru
// en fazla 5 duzey gider.
export type InspectTrailLevel = { tag: string; id: string; classes: string[] }

// Jenerik duzen kancasi esigi: bir secici sayfada bundan fazla ogeyle
// eslesiyorsa duzey atlanir (wrap/reveal ~15-25; bilesen siniflari ~1-6).
export const INSPECT_GENERIC_THRESHOLD = 8

const IDENT_RE = /^[A-Za-z_-][\w-]*$/
const TAG_RE = /^[a-z][\w-]*$/

export function normalizeInspectTrail(value: unknown): InspectTrailLevel[] {
  if (!Array.isArray(value)) return []
  const out: InspectTrailLevel[] = []
  for (const item of value.slice(0, 5)) {
    if (!item || typeof item !== 'object') continue
    const rec = item as Record<string, unknown>
    const tag = typeof rec.tag === 'string' && TAG_RE.test(rec.tag) ? rec.tag : ''
    if (!tag) continue
    const id = typeof rec.id === 'string' && IDENT_RE.test(rec.id) ? rec.id : ''
    const classes = Array.isArray(rec.classes)
      ? rec.classes.filter((c): c is string => typeof c === 'string' && IDENT_RE.test(c)).slice(0, 8)
      : []
    out.push({ tag, id, classes })
  }
  return out
}

export function normalizeInspectCounts(value: unknown): Record<string, number> {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return {}
  const out: Record<string, number> = {}
  for (const [key, val] of Object.entries(value as Record<string, unknown>)) {
    if (key.length === 0 || key.length > 64) continue
    if (typeof val !== 'number' || !Number.isFinite(val) || val < 0) continue
    out[key] = Math.floor(val)
    if (Object.keys(out).length >= 64) break
  }
  return out
}

/**
 * Iz uzerinde disari dogru ilk "ozgun" (jenerik olmayan) duzeyi secer.
 * Her duzey mevcut findCssRule ile degerlenir; isabetin kural sahibi
 * (etiket ya da `.sinif` / `#id` / bilesik capasi) sayfada esikten fazla
 * eslesiyorsa duzey atlanir. Hicbir duzey ozgun degilse en icteki isabet
 * (eski davranis), hic isabet yoksa null doner. Sayimlar yoksa (eski
 * denetci) ilk isabette durulur.
 */
export function pickTrailLevel(
  content: string,
  trail: InspectTrailLevel[],
  counts: Record<string, number>,
  threshold = INSPECT_GENERIC_THRESHOLD,
): { hit: InspectHit; level: number } | null {
  const levels = (Array.isArray(trail) ? trail : []).slice(0, 5)
  const hasCounts = counts != null && Object.keys(counts).length > 0
  let fallback: { hit: InspectHit; level: number } | null = null
  for (let i = 0; i < levels.length; i++) {
    const lv = levels[i]
    if (!lv || !TAG_RE.test(lv.tag)) continue
    const info: InspectInfo = { tag: lv.tag, id: lv.id, classes: lv.classes, text: '' }
    const hit = findCssRule(content, info)
    if (!hit) continue
    if (!fallback) fallback = { hit, level: i }
    if (!hasCounts) return fallback
    // Kural sahibinin sayfadaki karsiligi; capada izde yoksa tiklanan
    // duzeyin ilk sinifi (or. body[data-page] capasi) kullanilir.
    const owner = counts[hit.label] ?? (lv.classes.length > 0 ? counts[`.${lv.classes[0]}`] : undefined) ?? counts[lv.tag]
    if (typeof owner !== 'number') return fallback
    if (owner <= threshold) return { hit, level: i }
  }
  return fallback
}

function escapeRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

// CSS dosyasında tıklanan öğenin kuralını bul: önce #id, sonra sınıflar
// (seçici sınırına dikkat: .logo, .logo-mark ile eşleşmez).
export function findCssRule(content: string, info: InspectInfo): InspectHit | null {
  if (info.id && /^[A-Za-z_-][\w-]*$/.test(info.id)) {
    const m = new RegExp(`(^|[}\\n;,])\\s*${escapeRegExp(`#${info.id}`)}(?![\\w-])`).exec(content)
    if (m) {
      const start = m.index + m[0].length - info.id.length - 1
      return { start, end: start + info.id.length + 1, label: `#${info.id}` }
    }
  }
  let best: InspectHit | null = null
  for (const cls of info.classes) {
    if (!/^[A-Za-z_-][\w-]*$/.test(cls)) continue
    const m = new RegExp(`(^|[}\\n;,])\\s*${escapeRegExp(`.${cls}`)}(?![\\w-])`).exec(content)
    if (!m) continue
    const start = m.index + m[0].length - cls.length - 1
    if (!best || start < best.start) best = { start, end: start + cls.length + 1, label: `.${cls}` }
  }
  if (best) return best
  // Birleşik seçici: bağımsız `.accent {` kuralı yoksa `.hero-pr .accent {`
  // gibi bir üst seçicinin İÇİNDE tanımlanmış olabilir. Bu tema sık kullanır
  // (accent, ic-burger, arrow-btn, is-soon, n, k, meta, thumb, about).
  // Bunlar yalnız üst seçici içinde geçtiği için önceki tur "bulunamadı"
  // diyordu; şimdi kuralın kendisine (sol üst) gidiyoruz.
  for (const cls of info.classes) {
    if (!/^[A-Za-z_-][\w-]*$/.test(cls)) continue
    const m = new RegExp(`[^{}\\n]*${escapeRegExp(`.${cls}`)}(?![\\w-])[^{}]*\\{`, 'm').exec(content)
    if (!m) continue
    const sel = m[0]
    // Seçicinin sol tarafındaki ilk basamaç (en dıştaki kural sahibi).
    const anchor = /(^|[}\\n;,])\s*([.#]?[A-Za-z_-][\w-]*)/.exec(sel)
    if (!anchor) continue
    const token = anchor[2]
    const start = m.index + anchor.index + anchor[0].length - token.length
    return { start, end: start + token.length, label: token }
  }
  // Son çare: etiket seçici (p { ... }, a:hover { ... } gibi).
  if (info.tag && /^[a-z][\w-]*$/.test(info.tag)) {
    const m = new RegExp(`(^|[}\\n;,])\\s*${escapeRegExp(info.tag)}(?![\\w-])\\s*[{,:]`).exec(content)
    if (m) {
      const start = m.index + m[0].lastIndexOf(info.tag)
      return { start, end: start + info.tag.length, label: info.tag }
    }
    // Etiket de birleşik seçicinin içinde kalmış olabilir (`.btn svg {`,
    // `.sec-head h2 {`). Kuralın sol tarafına git.
    const chain = new RegExp(`[^{}\\n]*\\b${escapeRegExp(info.tag)}(?![\\w-])[^{}]*\\{`, 'm').exec(content)
    if (chain) {
      const anchor = /(^|[}\\n;,])\s*([.#]?[A-Za-z_-][\w-]*)/.exec(chain[0])
      if (anchor) {
        const token = anchor[2]
        const start = chain.index + anchor.index + anchor[0].length - token.length
        return { start, end: start + token.length, label: token }
      }
    }
  }
  return null
}

// Şablon dosyasında tıklanan öğenin etiketini bul:
// id > katı metin (yaprak; JSON-LD/script içine taşmaz) > tam sınıf kümesi
// (kapsayıcı) > esnek metin > kısmi sınıf > gevşek metin > etiket.
function textHit(content: string, text: string, minWords: number, minLen: number, allowTags = false): InspectHit | null {
  const norm = text.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim()
  const words = norm.split(' ').filter(Boolean)
  if (words.length < minWords || norm.length < minLen) return null
  // Kelimeler arası kaynak-içi boşluklar (satır kayma, girinti) esnek eşleşir;
  // HTML kaçışları (amp/lt/gt/nbsp) tolere edilir. Kapsayıcı tıklamasında
  // işlenmiş metin iç içe etiketlerle bölünür (</h2>...<a>); allowTags açıkken
  // etiketler de ayraç sayılır. Kapalıyken JSON-LD/script içine taşılmaz.
  const SEP = allowTags ? '(?:\\s|&nbsp;|<[^>]*>)+' : '(?:\\s|&nbsp;)+'
  const tok = (w: string) => escapeRegExp(w)
    .replace(/&/g, '(?:&amp;|&)')
    .replace(/</g, '(?:&lt;|<)')
    .replace(/>/g, '(?:&gt;|>)')
  // Tiklanan oge her zaman govdededir; baslik (title/meta/JSON-LD) eslesmesi
  // isareti saptirmasin diye metin aramasi govdede yapilir (govde yoksa tum).
  const bodyAt = content.search(/<body[\s>]/i)
  const hay = bodyAt >= 0 ? content.slice(bodyAt) : content
  const off = bodyAt >= 0 ? bodyAt : 0
  let m: RegExpExecArray | null = null
  try {
    m = new RegExp(words.slice(0, 8).map(tok).join(SEP)).exec(hay)
  } catch {
    return null
  }
  if (!m) return null
  return { start: m.index + off, end: m.index + off + m[0].length, label: 'metin' }
}

// Sablonun blok referanslari: {{{ blocks.x }}} yer tutucularindan
// blocks/x.html listesi (gorunum sirasi, tekil). Incele isabeti baska
// dosyadaysa editör o bloga atlar.
export function blockRefsOf(template: string): string[] {
  const out: string[] = []
  for (const chunk of template.split('{{{').slice(1)) {
    const end = chunk.indexOf('}}}')
    if (end < 0) continue
    const tag = chunk.slice(0, end).trim()
    if (!tag.startsWith('blocks.')) continue
    const name = tag.slice('blocks.'.length).trim()
    if (!/^[A-Za-z0-9_-]+$/.test(name)) continue
    const p = `blocks/${name}.html`
    if (!out.includes(p)) out.push(p)
  }
  return out
}

// Taslak gercekten yuklendi mi: '' deger de yuklenmis sayilir (bilerek
// bosaltilmis dosya), anahtar yoksa yuklenmemistir. Yuklenmemis dosya kirli
// sayilmaz; yoksa hayalet kirli 422 dongusune girer (bos kaydet tekrari).
export function isDraftLoaded(drafts: Record<string, string> | null, path: string): boolean {
  return !!drafts && path !== '' && Object.prototype.hasOwnProperty.call(drafts, path)
}

// Sayfanin gercekten yuklu bloklari (olu referanslar elenir). Serit
// uzerinden tek tikla bloga gidilir (kirliyse onay sorulur).
export function usedBlocksOf(templateBody: string, drafts: Record<string, string>): string[] {
  return blockRefsOf(templateBody).filter((r) => typeof drafts[r] === 'string')
}

// Bloklar arasi atlama: ilk-isabet-kazanir DEGIL, en-iyi-kanit-kazanir.
// Puan = sinif ortusmesi + metin kaniti (kati 3 / esnek 2) + id (100).
// Atlama: en iyi >= 3 ise (guclu kanit) ya da tam 2 olup rakipsizse
// (benzersiz cift). Tek paylasilan sinif (reveal = 1) ya da berabere
// cift (2-2) atlatmaz; yanlis bloga dusmektense durust toast cikar.
export function pickCrossFileHit(blocks: { ref: string; body: string }[], info: InspectInfo): { ref: string; hit: InspectHit } | null {
  let best: { ref: string; hit: InspectHit; score: number } | null = null
  let runnerUp = 0
  for (const { ref, body } of blocks) {
    const hit = findHtmlNode(body, info, true)
    if (!hit) continue
    let score = hit.label.startsWith('.') ? hit.label.split('.').length - 1 : 0
    if (info.id && /^[A-Za-z_-][\w-]*$/.test(info.id) && body.includes(`id="${info.id}"`)) score += 100
    if (textHit(body, info.text, 2, 10, false)) score += 3
    else if (textHit(body, info.text, 2, 10, true)) score += 2
    if (!best || score > best.score) { runnerUp = best ? best.score : 0; best = { ref, hit, score } }
    else if (score > runnerUp) runnerUp = score
  }
  if (!best || best.score < 2) return null
  if (best.score >= 3 || runnerUp < best.score) return { ref: best.ref, hit: best.hit }
  return null
}

export function findHtmlNode(content: string, info: InspectInfo, strongOnly = false): InspectHit | null {
  if (info.id && /^[A-Za-z_-][\w-]*$/.test(info.id)) {
    const at = content.indexOf(`id="${info.id}"`)
    if (at >= 0) return { start: at, end: at + info.id.length + 4, label: `#${info.id}` }
  }
  const strict = textHit(content, info.text, 2, 10, false)
  if (strict) return strict
  let best: { overlap: number; start: number; end: number; label: string } | null = null
  let full: { start: number; end: number; label: string } | null = null
  const wanted = info.classes.filter((c) => /^[A-Za-z_-][\w-]*$/.test(c))
  if (wanted.length > 0) {
    // Sınıf kümesi skorlanır: reveal gibi paylaşılan tek sınıfla dosyanın
    // ilk eşleşmesine atlanmaz; en çok sınıfı tutan aday kazanır (beraberlik
    // ilk sıradaki). İşaret açılış etiketinin tamamıdır.
    const re = /<[a-zA-Z][\w-]*[^>]*\bclass=(["'])([^"']*)\1/g
    let m: RegExpExecArray | null
    while ((m = re.exec(content)) !== null) {
      const tokens = m[2].split(/\s+/).filter(Boolean)
      const matched = wanted.filter((c) => tokens.includes(c))
      if (matched.length === 0) continue
      const tagEnd = content.indexOf('>', m.index)
      if (tagEnd < 0) continue
      if (!best || matched.length > best.overlap) {
        best = { overlap: matched.length, start: m.index, end: tagEnd + 1, label: `.${matched.join('.')}` }
      }
      if (!full && matched.length === wanted.length) {
        full = { start: m.index, end: tagEnd + 1, label: `.${matched.join('.')}` }
      }
    }
    if (full) return full
  }
  const tolerant = textHit(content, info.text, 2, 10, true)
  if (tolerant) return tolerant
  if (strongOnly) return null
  if (best) return { start: best.start, end: best.end, label: best.label }
  const loose = textHit(content, info.text, 1, 4, true)
  if (loose) return loose
  // Son çare: etiket.
  if (info.tag && /^[a-z][\w-]*$/.test(info.tag)) {
    const m = new RegExp(`<${escapeRegExp(info.tag)}(?![\\w-])`).exec(content)
    if (m) return { start: m.index, end: m.index + info.tag.length + 1, label: info.tag }
  }
  return null
}
