import type { ReactNode } from 'react'

export type CodeLanguage = 'html' | 'css' | 'javascript'

function highlightHtml(code: string): ReactNode[] {
  const tokenSpans = (tag: string): ReactNode[] => {
    const match = /^(\s*)(<\/?)([\w-]+)((?:\s+[^\s="']+(?:=(?:"[^"]*"|'[^']*'|[^\s"'=<>`]+))?)*)(\s*)(\/?)(\s*)(>)$/.exec(tag)
    if (!match) return [<span key="plain" className="text-blue-400">{tag}</span>]
    const [, lead, open, name, attrsRaw, tail1, selfClose, tail2, close] = match
    const nodes: ReactNode[] = [
      <span key="lead" className="text-foreground/40">{lead}</span>,
      <span key="open" className="text-muted-foreground">{open}</span>,
      <span key="name" className="text-blue-400">{name}</span>,
    ]
    const attrRe = /(\s+)([^\s=<>"'`]+)(?:\s*=\s*("[^"]*"|'[^']*'|[^\s"'=<>`]+))?/g
    let part: RegExpExecArray | null
    let i = 0
    while ((part = attrRe.exec(attrsRaw))) {
      const [, ws, key, rawVal] = part
      nodes.push(<span key={`a${i}-ws`} className="text-foreground/40">{ws}</span>)
      nodes.push(<span key={`a${i}-k`} className="text-sky-300">{key}</span>)
      if (rawVal !== undefined) {
        nodes.push(<span key={`a${i}-eq`} className="text-muted-foreground">=</span>)
        nodes.push(<span key={`a${i}-v`} className="text-amber-300">{rawVal}</span>)
      }
      i++
    }
    nodes.push(<span key="tail" className="text-foreground/40">{tail1}{selfClose}{tail2}</span>)
    nodes.push(<span key="close" className="text-muted-foreground">{close}</span>)
    return nodes
  }
  const segments: ReactNode[] = []
  let cursor = 0
  let plainStart = 0
  const flushText = (end: number) => {
    if (end > plainStart) segments.push(code.slice(plainStart, end))
    plainStart = end
  }
  while (cursor < code.length) {
    if (code.startsWith('<!--', cursor)) {
      const end = code.indexOf('-->', cursor + 4)
      const finish = end === -1 ? code.length : end + 3
      flushText(cursor)
      segments.push(<span key={cursor} className="italic text-emerald-600 dark:text-emerald-400/80">{code.slice(cursor, finish)}</span>)
      cursor = finish
      plainStart = cursor
      continue
    }
    if (code[cursor] === '<' && (code.startsWith('</', cursor) || /<\w/i.test(code.slice(cursor, cursor + 2)))) {
      let end = cursor + 1
      let quote = ''
      while (end < code.length) {
        const ch = code[end]
        if (quote) { if (ch === quote) quote = '' }
        else if (ch === '"' || ch === "'") quote = ch
        else if (ch === '>') break
        end++
      }
      end = Math.min(end + 1, code.length)
      flushText(cursor)
      segments.push(<span key={cursor}>{tokenSpans(code.slice(cursor, end))}</span>)
      cursor = end
      plainStart = cursor
      continue
    }
    cursor++
  }
  flushText(code.length)
  return segments
}

function highlightCss(code: string): ReactNode[] {
  const segments: ReactNode[] = []
  const len = code.length
  let i = 0
  let plainStart = 0
  let depth = 0
  const flushText = (end: number) => {
    if (end > plainStart) segments.push(code.slice(plainStart, end))
    plainStart = end
  }
  const punct = (token: string, at: number) => {
    flushText(at)
    segments.push(<span key={at} className="text-foreground/40">{token}</span>)
  }
  while (i < len) {
    const ch = code[i]
    if (ch === '/' && code[i + 1] === '*') {
      const end = code.indexOf('*/', i + 2)
      const finish = end === -1 ? len : end + 2
      flushText(i)
      segments.push(<span key={i} className="italic text-emerald-600 dark:text-emerald-400/80">{code.slice(i, finish)}</span>)
      i = finish
      plainStart = i
      continue
    }
    if (ch === '"' || ch === "'") {
      let j = i + 1
      while (j < len) { if (code[j] === '\\') j += 2; else if (code[j] === ch) break; else j++ }
      const finish = j < len ? j + 1 : len
      flushText(i)
      segments.push(<span key={i} className="text-amber-300">{code.slice(i, finish)}</span>)
      i = finish
      plainStart = i
      continue
    }
    if (ch === '{') {
      punct('{', i); depth++; i++; plainStart = i; continue
    }
    if (ch === '}') {
      punct('}', i); depth = Math.max(0, depth - 1); i++; plainStart = i; continue
    }
    if (ch === ';') { punct(';', i); i++; plainStart = i; continue }
    if (ch === '@') {
      let j = i + 1
      while (j < len && /[\w-]/.test(code[j])) j++
      flushText(i)
      segments.push(<span key={i} className="text-violet-400">{code.slice(i, j)}</span>)
      i = j
      plainStart = i
      continue
    }
    if (ch === '#' && /[0-9a-fA-F]/.test(code[i + 1] || '')) {
      let j = i + 1
      while (j < len && /[0-9a-fA-F]/.test(code[j])) j++
      flushText(i)
      segments.push(<span key={i} className="text-fuchsia-300">{code.slice(i, j)}</span>)
      i = j
      plainStart = i
      continue
    }
    if (/\d/.test(ch) || (ch === '-' && /[\d.]/.test(code[i + 1] || ''))) {
      let j = i
      if (code[j] === '-' || code[j] === '+') j++
      while (j < len && /[\d.]/.test(code[j])) j++
      if (j <= i) { i++; continue }
      let u = j
      while (u < len && /[a-zA-Z%]/.test(code[u])) u++
      flushText(i)
      segments.push(<span key={i} className="text-orange-300">{code.slice(i, j)}</span>)
      if (u > j) segments.push(<span key={`u${j}`} className="text-orange-400/80">{code.slice(j, u)}</span>)
      i = u
      plainStart = i
      continue
    }
    if (/[a-zA-Z_]/.test(ch) || ch === '-') {
      let j = i
      while (j < len && /[\w-]/.test(code[j])) j++
      if (depth > 0) {
        if (code[j] === ':') {
          flushText(i)
          segments.push(<span key={i} className="text-sky-300">{code.slice(i, j)}</span>)
        } else {
          flushText(i)
          segments.push(<span key={i} className="text-teal-300/90">{code.slice(i, j)}</span>)
        }
      } else {
        flushText(i)
        segments.push(<span key={i} className="text-blue-300">{code.slice(i, j)}</span>)
      }
      i = j
      plainStart = i
      continue
    }
    if (ch === ':' && depth > 0) { punct(':', i); i++; plainStart = i; continue }
    if ((ch === '.' || ch === '#') && depth === 0 && /[a-zA-Z]/.test(code[i + 1] || '')) {
      let j = i + 1
      while (j < len && /[\w-]/.test(code[j])) j++
      flushText(i)
      segments.push(<span key={i} className="text-rose-300">{code.slice(i, j)}</span>)
      i = j
      plainStart = i
      continue
    }
    i++
  }
  flushText(len)
  return segments
}

export function HighlightedCode({ code, language }: { code: string; language: CodeLanguage }) {
  if (language === 'css') return <>{highlightCss(code)}</>
  if (language === 'javascript') return <>{highlightJs(code)}</>
  return <>{highlightHtml(code)}</>
}

const JS_KEYWORDS = new Set([
  'const', 'let', 'var', 'function', 'return', 'if', 'else', 'for', 'while', 'do',
  'switch', 'case', 'break', 'continue', 'new', 'typeof', 'instanceof', 'in', 'of',
  'try', 'catch', 'finally', 'throw', 'class', 'extends', 'import', 'export', 'from',
  'default', 'async', 'await', 'this', 'null', 'undefined', 'true', 'false',
])

function highlightJs(code: string): ReactNode[] {
  const segments: ReactNode[] = []
  const len = code.length
  let i = 0
  let plainStart = 0
  const flushText = (end: number) => {
    if (end > plainStart) segments.push(code.slice(plainStart, end))
    plainStart = end
  }
  // Template literal ici ${ ... } blogunu atla (ic ice suslu parantez derinlikli).
  const skipTemplateExpr = (from: number): number => {
    let j = from
    let depth = 0
    let quote = ''
    while (j < len) {
      const ch = code[j]
      if (quote) {
        if (ch === '\\') { j += 2; continue }
        if (ch === quote) quote = ''
        j++
        continue
      }
      if (ch === '"' || ch === "'" || ch === '`') { quote = ch; j++; continue }
      if (ch === '{') depth++
      else if (ch === '}') { if (depth === 0) return j + 1; depth-- }
      j++
    }
    return j
  }
  const readString = (from: number, quote: string): number => {
    let j = from + 1
    while (j < len) {
      if (code[j] === '\\') { j += 2; continue }
      if (quote === '`' && code[j] === '$' && code[j + 1] === '{') { j = skipTemplateExpr(j + 2); continue }
      if (code[j] === quote) return j + 1
      j++
    }
    return j
  }
  while (i < len) {
    const ch = code[i]
    if (ch === '/' && code[i + 1] === '/') {
      let j = code.indexOf('\n', i + 2)
      if (j === -1) j = len
      flushText(i)
      segments.push(<span key={i} className="italic text-emerald-600 dark:text-emerald-400/80">{code.slice(i, j)}</span>)
      i = j
      plainStart = i
      continue
    }
    if (ch === '/' && code[i + 1] === '*') {
      const end = code.indexOf('*/', i + 2)
      const finish = end === -1 ? len : end + 2
      flushText(i)
      segments.push(<span key={i} className="italic text-emerald-600 dark:text-emerald-400/80">{code.slice(i, finish)}</span>)
      i = finish
      plainStart = i
      continue
    }
    if (ch === '"' || ch === "'" || ch === '`') {
      const finish = readString(i, ch)
      flushText(i)
      segments.push(<span key={i} className="text-amber-300">{code.slice(i, finish)}</span>)
      i = finish
      plainStart = i
      continue
    }
    if (/\d/.test(ch)) {
      let j = i
      while (j < len && /[\w.]/.test(code[j])) j++
      flushText(i)
      segments.push(<span key={i} className="text-orange-300">{code.slice(i, j)}</span>)
      i = j
      plainStart = i
      continue
    }
    if (/[a-zA-Z_$]/.test(ch)) {
      let j = i + 1
      while (j < len && /[\w$]/.test(code[j])) j++
      const word = code.slice(i, j)
      // Fonksiyon cagrisi/tanimi: ardindan ( gelen isim.
      let k = j
      while (k < len && (code[k] === ' ' || code[k] === '\t')) k++
      flushText(i)
      if (code[k] === '(') {
        segments.push(<span key={i} className="text-teal-300/90">{word}</span>)
      } else if (JS_KEYWORDS.has(word)) {
        segments.push(<span key={i} className="text-violet-400">{word}</span>)
      } else {
        segments.push(word)
      }
      i = j
      plainStart = i
      continue
    }
    if ('{}()[];,.:?'.includes(ch)) {
      flushText(i)
      segments.push(<span key={i} className="text-foreground/40">{ch}</span>)
      i++
      plainStart = i
      continue
    }
    i++
  }
  flushText(len)
  return segments
}

