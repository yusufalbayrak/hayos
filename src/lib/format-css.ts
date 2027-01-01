export function formatCss(source: string): string {
  const out: string[] = []
  const len = source.length
  let i = 0
  let depth = 0
  let pendingSpace = false
  let forceSpaceAfterColon = false

  const nl = (level: number) => {
    out.push('\n' + '  '.repeat(Math.max(level, 0)))
    pendingSpace = false
    forceSpaceAfterColon = false
  }
  const stripTrail = () => {
    const last = out[out.length - 1] || ''
    if (/[ \t]$/.test(last)) out[out.length - 1] = last.replace(/[ \t]+$/, '')
  }
  const upsertSpace = () => {
    const wantsSpace = pendingSpace || forceSpaceAfterColon
    if (wantsSpace) {
      const last = out[out.length - 1] || ''
      if (last && !/[\s]$/.test(last)) return true
    }
    pendingSpace = false
    forceSpaceAfterColon = false
    return false
  }
  const addSpace = () => {
    if (pendingSpace || forceSpaceAfterColon) {
      stripTrail()
      if (out.length) out.push(' ')
      pendingSpace = false
      forceSpaceAfterColon = false
    }
  }

  while (i < len) {
    const c = source[i]
    if (c === '/' && source[i + 1] === '*') {
      const end = source.indexOf('*/', i + 2)
      const fin = end === -1 ? len : end + 2
      addSpace()
      out.push(source.slice(i, fin))
      i = fin
      continue
    }
    if (c === '"' || c === "'") {
      let j = i + 1
      while (j < len) { if (source[j] === '\\') j += 2; else if (source[j] === c) break; else j++ }
      const fin = j < len ? j + 1 : len
      addSpace()
      out.push(source.slice(i, fin))
      i = fin
      continue
    }
    if (c === 'u' && /url\(/i.test(source.slice(i, i + 4))) {
      let j = i + 4
      let par = 1
      let quote = ''
      while (j < len && par > 0) {
        const ch = source[j]
        if (quote) { if (ch === quote) quote = '' }
        else if (ch === '"' || ch === "'") quote = ch
        else if (ch === '(') par++
        else if (ch === ')') par--
        j++
      }
      addSpace()
      out.push(source.slice(i, j))
      i = j
      continue
    }
    if (c === '{') {
      stripTrail()
      out.push('{')
      depth++
      nl(depth)
      i++
      continue
    }
    if (c === '}') {
      depth = Math.max(depth - 1, 0)
      nl(depth)
      out.push('}')
      nl(depth)
      i++
      continue
    }
    if (c === ';') {
      stripTrail()
      out.push(';')
      nl(depth)
      i++
      continue
    }
    if (c === ':') {
      stripTrail()
      const isPseudoColon = (out[out.length - 1] || '').endsWith(':')
      out.push(':')
      forceSpaceAfterColon = depth > 0 && !isPseudoColon
      pendingSpace = false
      i++
      continue
    }
    if (c === ',') {
      stripTrail()
      out.push(c)
      pendingSpace = true
      forceSpaceAfterColon = false
      i++
      continue
    }
    if (c === '>' || c === '+' || c === '~') {
      stripTrail()
      const last = out[out.length - 1] || ''
      if (last && !/[ \t\n{(]/.test(last.slice(-1))) out.push(' ')
      out.push(c)
      pendingSpace = true
      forceSpaceAfterColon = false
      i++
      continue
    }
    if (c === '(') {
      addSpace()
      out.push(c)
      pendingSpace = false
      forceSpaceAfterColon = false
      i++
      continue
    }
    if (c === ')') {
      stripTrail()
      out.push(c)
      pendingSpace = false
      forceSpaceAfterColon = false
      i++
      continue
    }
    if (/\s/.test(c)) {
      pendingSpace = true
      i++
      continue
    }
    if (/[\w.\-#%]/.test(c)) {
      if (upsertSpace()) out.push(' ')
      out.push(c)
      pendingSpace = false
      forceSpaceAfterColon = false
      i++
      continue
    }
    stripTrail()
    out.push(c)
    pendingSpace = false
    forceSpaceAfterColon = false
    i++
  }
  return out.join('').replace(/[ \t]+\n/g, '\n').replace(/\n\s*\n+/g, '\n').trim() + '\n'
}

const STRUCT_CHARS = new Set(['{', '}', '(', ')', ',', ';', ':', '<', '>', '+', '~'])
const CALC_OPS = new Set(['+', '-', '*', '/'])

function keepShortSpace(left: string, right: string, inParen: boolean): boolean {
  const leftStruct = STRUCT_CHARS.has(left)
  const rightStruct = STRUCT_CHARS.has(right)
  if (inParen && (CALC_OPS.has(right) || CALC_OPS.has(left)) && !(leftStruct && rightStruct)) return true
  if (leftStruct || rightStruct) return false
  return true
}

export function minifyCss(source: string): string {
  const src = source.replace(/\/\*[\s\S]*?\*\//g, ' ')
  const len = src.length
  const tokens: string[] = []
  let i = 0
  while (i < len) {
    const c = src[i]
    if (c === '"' || c === "'") {
      let j = i + 1
      while (j < len) { if (src[j] === '\\') j += 2; else if (src[j] === c) break; else j++ }
      tokens.push(src.slice(i, j < len ? j + 1 : len))
      i = j < len ? j + 1 : len
      continue
    }
    if (c === 'u' && /url\(/i.test(src.slice(i, i + 4))) {
      let j = i + 4
      let par = 1
      let quote = ''
      while (j < len && par > 0) {
        const ch = src[j]
        if (quote) { if (ch === quote) quote = '' }
        else if (ch === '"' || ch === "'") quote = ch
        else if (ch === '(') par++
        else if (ch === ')') par--
        j++
      }
      tokens.push(src.slice(i, j))
      i = j
      continue
    }
    if (/\s/.test(c)) {
      tokens.push(' ')
      i++
      while (i < len && /\s/.test(src[i])) i++
      continue
    }
    tokens.push(c)
    i++
  }

  const out: string[] = []
  let depth = 0
  let nextNonSpaceIndex = 0
  for (let k = 0; k < tokens.length; k++) {
    const t = tokens[k]
    if (t === ' ') {
      while (nextNonSpaceIndex <= k) nextNonSpaceIndex++
      while (nextNonSpaceIndex < tokens.length && tokens[nextNonSpaceIndex] === ' ') nextNonSpaceIndex++
      const right = nextNonSpaceIndex < tokens.length ? tokens[nextNonSpaceIndex][0] : ''
      const left = out.length > 0 ? (out[out.length - 1] || '').slice(-1) : ''
      if (left && right && keepShortSpace(left, right, depth > 0)) out.push(' ')
      continue
    }
    if (t === '(') { depth++; out.push(t); continue }
    if (t === ')') { depth = depth > 0 ? depth - 1 : 0; out.push(t); continue }
    out.push(t)
  }
  return out.join('').replace(/;}/g, '}').trim()
}