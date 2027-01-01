export type FindMatch = { start: number; end: number }

export function escapeRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

export function findMatches(code: string, query: string, caseSensitive: boolean): FindMatch[] {
  if (!query) return []
  // NOT: toLowerCase + indexOf kullanılmaz - 'İ'.toLowerCase() === 'i̇'
  // (2 karakter) olur ve küçük harfe çevrilmiş kopyadaki indeksler orijinal
  // metindeki indekslerle 1 kayar. RegExp ile orijinal metinde arama yapınca
  // match.index her zaman doğru konumu verir.
  try {
    const re = new RegExp(escapeRegExp(query), caseSensitive ? 'g' : 'gi')
    const matches: FindMatch[] = []
    let m: RegExpExecArray | null
    while ((m = re.exec(code)) !== null) {
      if (m[0].length === 0) {
        re.lastIndex++
        continue
      }
      matches.push({ start: m.index, end: m.index + m[0].length })
      if (matches.length > 5000) break
    }
    return matches
  } catch {
    const matches: FindMatch[] = []
    let from = 0
    while (from < code.length) {
      const at = code.indexOf(query, from)
      if (at === -1) break
      matches.push({ start: at, end: at + query.length })
      from = at + Math.max(1, query.length)
    }
    return matches
  }
}


export type RevealRequest = { start: number; end: number; nonce: number }

const VOID_TAGS = new Set([
  'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
  'meta', 'param', 'source', 'track', 'wbr',
])

export type TagSpan = { start: number; end: number }

// İmlecin üstündeki HTML etiketinin açılış/kapanış çiftini bulur.
// Açılışın '<' inden kapanışın '>' sonrasına kadar aralıklar döner.
export function findTagPair(code: string, caret: number): { open: TagSpan; close: TagSpan } | null {
  if (caret < 0 || caret > code.length) return null
  const lt = code.lastIndexOf('<', Math.max(0, caret - 1))
  if (lt < 0) return null
  // Yorum/bildirim/içerik dışı: <!--, <!, <? ile başlayanlar eşleşmez.
  if (code.startsWith('<!--', lt) || code.startsWith('<!', lt) || code.startsWith('<?', lt)) return null
  const gt = code.indexOf('>', lt + 1)
  if (gt < 0 || caret < lt || caret > gt + 1) return null
  const inner = code.slice(lt + 1, gt)
  const closing = /^\s*\//.test(inner)
  const nameMatch = (closing ? /^\s*\/\s*([A-Za-z][\w-]*)/ : /^\s*([A-Za-z][\w-]*)/).exec(inner)
  if (!nameMatch) return null
  const name = nameMatch[1].toLowerCase()
  if (VOID_TAGS.has(name)) return null
  if (!closing && /\/\s*$/.test(inner)) return null // <br/> gibi: çifti yok
  // Aynı adlı etiketleri derinlikle tara (yorumlar atlanır).
  const tagRe = new RegExp(`<!--[\\s\\S]*?-->|<\\s*(\\/?)\\s*(${escapeRegExp(name)})(?![\\w-])[^>]*?(\\/?)>`, 'gi')
  const spanOf = (m: RegExpExecArray): TagSpan => ({ start: m.index, end: m.index + m[0].length })
  const selfClosing = (m: RegExpExecArray): boolean => (m[3] ?? '') !== '' || VOID_TAGS.has(name)
  if (!closing) {
    let depth = 1
    tagRe.lastIndex = gt + 1
    let m: RegExpExecArray | null
    while ((m = tagRe.exec(code)) !== null) {
      if (m[0].startsWith('<!--')) continue
      if (selfClosing(m)) continue
      if (m[1] === '/') {
        depth--
        if (depth === 0) return { open: { start: lt, end: gt + 1 }, close: spanOf(m) }
      } else {
        depth++
      }
      if (m.index === tagRe.lastIndex) tagRe.lastIndex++
    }
    return null
  }
  let depth = 1
  // Geriye tarama: regex geriye yürümez, adayları toplayıp sondan başa bak.
  const cands: RegExpExecArray[] = []
  tagRe.lastIndex = 0
  let m: RegExpExecArray | null
  while ((m = tagRe.exec(code)) !== null) {
    if (m.index >= lt) break
    if (m[0].startsWith('<!--')) continue
    if (selfClosing(m)) continue
    cands.push(m)
    if (m.index === tagRe.lastIndex) tagRe.lastIndex++
  }
  for (let i = cands.length - 1; i >= 0; i--) {
    const c = cands[i]
    if (c[1] === '/') {
      depth++
    } else {
      depth--
      if (depth === 0) return { open: spanOf(c), close: { start: lt, end: gt + 1 } }
    }
  }
  return null
}

// İnceleyle bulunan aralığın kalıcı işareti: bul kutusundan bağımsız,
