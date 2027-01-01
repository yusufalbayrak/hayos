import { startTransition, useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react'
import { cn } from '@/lib/utils'
import { HighlightedCode, type CodeLanguage } from './code-highlight'
import { findMatches, findTagPair, type RevealRequest } from './code-editor-find'
import { CodeFindBar } from './code-find-bar'
import { CodeResizeHandle } from './code-resize-handle'
import { CodeSurface } from './code-surface'

export type { CodeLanguage } from './code-highlight'
export { findTagPair } from './code-editor-find'
export type { RevealRequest } from './code-editor-find'

export function CodeEditor({ value, onChange, id, onCursorChange, language = 'html', fluid = false, reveal = null, fixedHeight }: { value: string; onChange: (value: string) => void; id?: string; onCursorChange?: (pos: { line: number; column: number }) => void; language?: CodeLanguage; fluid?: boolean; reveal?: RevealRequest | null; fixedHeight?: number }) {
  const areaRef = useRef<HTMLTextAreaElement>(null)
  const layerRef = useRef<HTMLPreElement>(null)
  const findInputRef = useRef<HTMLInputElement>(null)
  const replaceInputRef = useRef<HTMLInputElement>(null)
  const containerRef = useRef<HTMLDivElement>(null)
  const [findOpen, setFindOpen] = useState(false)
  const [findQuery, setFindQuery] = useState('')
  const [replaceQuery, setReplaceQuery] = useState('')
  const [showReplace, setShowReplace] = useState(false)
  const [caseSensitive, setCaseSensitive] = useState(false)
  const [activeMatch, setActiveMatch] = useState(0)
  const [height, setHeight] = useState(() => {
    if (typeof window === 'undefined') return 484
    if (fixedHeight) return fixedHeight
    return Math.min(900, Math.max(320, window.innerHeight - 230))
  })
  const drag = useRef<{ startY: number; startHeight: number } | null>(null)
  const userResized = useRef(false)
  const matches = useMemo(() => findMatches(value, findQuery, caseSensitive), [value, findQuery, caseSensitive])
  // Pahalı renklendirme yazıdan ayrık tutulur: textarea her tuşta anında
  // güncellenir, alt katmandaki renklendirme ise debounce'lu gelir. Böylece
  // 100KB+ dosyalarda (örn. site.css) yazı donmaz.
  // - find açıkken debounce yok: MatchLayer/scroll ölçümü taze DOM ister.
  // - Büyük sıçrama (dosya değişimi / büyük yapıştırma) anında yansır.
  const [highlightValue, setHighlightValue] = useState(value)
  const highlightRef = useRef(highlightValue)
  const prevValueRef = useRef(value)
  const prevLangRef = useRef(language)
  const HL_FULL_LIMIT = 40000
  const HL_MARGIN = 6000
  const HL_MIN_INTERVAL = 1200
  const [hlWin, setHlWin] = useState({ start: 0, end: HL_FULL_LIMIT })
  const hlWinRef = useRef(hlWin)
  const hlWinScheduled = useRef(false)
  const lastHlAt = useRef(0)
  const updateHlWin = useCallback(() => {
    const area = areaRef.current
    if (!area) return
    const text = highlightRef.current
    const len = text.length
    if (len <= HL_FULL_LIMIT) return
    const sh = area.scrollHeight
    const ch = area.clientHeight
    const st = area.scrollTop
    let start = 0
    let end = len
    if (sh > ch && len > 0) {
      const f0 = Math.max(0, Math.min(1, st / sh))
      const f1 = Math.max(0, Math.min(1, (st + ch) / sh))
      start = Math.max(0, Math.floor(f0 * len) - HL_MARGIN)
      end = Math.min(len, Math.ceil(f1 * len) + HL_MARGIN)
      // Satır sınırlarına yasla (jeton bölünmesin).
      const nl1 = text.lastIndexOf('\n', start)
      start = nl1 === -1 ? 0 : nl1 + 1
      const nl2 = text.indexOf('\n', end)
      end = nl2 === -1 ? len : nl2
    }
    const cur = hlWinRef.current
    // Histerezis: mevcut pencere hedefi sıkıca kapsıyorsa yerinde tut
    // (kaydırırken her karede yeniden renklendirme yok). Pencere hedeften
    // çok büyükse de küçült, yoksa tam-dosya pencere sonsuza dek korunur.
    const TOL = HL_MARGIN
    if (cur.start <= start && cur.end >= end && cur.end - cur.start > 0) {
      const slackTop = start - cur.start
      const slackBot = cur.end - end
      if (slackTop <= TOL && slackBot <= TOL) return
    }
    const next = { start, end }
    hlWinRef.current = next
    startTransition(() => setHlWin(next))
  }, [])
  const scheduleHlWin = useCallback(() => {
    if (hlWinScheduled.current) return
    hlWinScheduled.current = true
    requestAnimationFrame(() => {
      hlWinScheduled.current = false
      updateHlWin()
    })
  }, [updateHlWin])
  useEffect(() => {
    const prev = prevValueRef.current
    prevValueRef.current = value
    const langChanged = prevLangRef.current !== language
    prevLangRef.current = language
    scheduleHlWin()
    if (value === highlightRef.current && !langChanged) return
    // Dosya/dil değişimi: senkron yansıt (renk flaşı olmasın).
    if (langChanged || Math.abs(value.length - prev.length) > 1000) {
      highlightRef.current = value
      lastHlAt.current = Date.now()
      setHighlightValue(value)
      return
    }
    // Yazarken: seyreltilmiş transition commit, ağır renklendirme yazıyı ve
    // seçimi bloklamaz (React araya giren tuşu öne alır), en sık 1.2sn'de bir
    // koşar. Bul açıkken de aynı yol: kutular en geç bir commit sonra yerine oturur.
    const apply = () => {
      highlightRef.current = value
      lastHlAt.current = Date.now()
      startTransition(() => setHighlightValue(value))
    }
    const wait = Math.max(350, HL_MIN_INTERVAL - (Date.now() - lastHlAt.current))
    const timer = window.setTimeout(apply, wait)
    return () => window.clearTimeout(timer)
  }, [value, language, scheduleHlWin])
  // Çok büyük dosyada token renklendirme kapatılır (düz metin): bul kutusu
  // ve kaydırma tek metin düğümüyle çalışmaya devam eder.
  // Pencereli renklendirme: 60KB üstü dosyalarda yalnızca görünen bölge +
  // pay renklendirilir (ölçüm: 100KB CSS tam highlight = 32 bin düğüm).
  // Pencere dışı düz metin olarak kalır; toplam metin aynı olduğundan
  // kaydırma yüksekliği, kayma ve bul ölçümü bozulmaz.
  const highlighted = useMemo(() => {
    const code = highlightValue
    if (code.length > 250000) return <>{code}</>
    if (code.length <= HL_FULL_LIMIT) return <HighlightedCode code={code} language={language} />
    const s = Math.max(0, Math.min(hlWin.start, code.length))
    const e = Math.max(s, Math.min(hlWin.end, code.length))
    if (e - s >= code.length) return <HighlightedCode code={code} language={language} />
    return <>{code.slice(0, s)}<HighlightedCode code={code.slice(s, e)} language={language} />{code.slice(e)}</>
  }, [highlightValue, language, hlWin])

  const fitToViewport = useCallback(() => {
    if (fixedHeight) return
    const el = containerRef.current
    if (!el) return
    const top = el.getBoundingClientRect().top
    const next = el.nextElementSibling
    const inset = next ? next.getBoundingClientRect().height : 0
    const h = Math.min(2000, Math.max(240, window.innerHeight - top - inset - 28))
    // NOT: ResizeObserver geri-besleme dongusunu kir (yukseklik -> ebeveyn
    // olcusu -> tekrar fit): 2px altindaki farklari yoksay, boylece salinim
    // yakinseyip durur; sayfa 'overflow' telafisi kaldirildi cunku kaydirma
    // cubugunun gorunup kaybolmasi hesabi surekli ters yone itiyordu.
    setHeight((prev) => (Math.abs(prev - h) < 2 ? prev : h))
  }, [])

  useLayoutEffect(() => {
    // NOT: fluid kipte yuksekligi ebeveyn flex dagitir (canli onizleme
    // bolunmus ekran); viewport olcumu + resize gozlemcisi kapali.
    // fixedHeight kipte yukseklik sabittir (sayfa/yazi duzenle).
    if (fluid || fixedHeight) return
    fitToViewport()
    const onResize = () => {
      if (!userResized.current) fitToViewport()
    }
    window.addEventListener('resize', onResize)
    let observer: ResizeObserver | undefined
    const parent = containerRef.current?.parentElement
    if (parent) {
      observer = new ResizeObserver(() => {
        if (!userResized.current) fitToViewport()
      })
      observer.observe(parent)
    }
    return () => {
      window.removeEventListener('resize', onResize)
      observer?.disconnect()
    }
  }, [fitToViewport])

  const resetHeight = () => {
    userResized.current = false
    if (fixedHeight) {
      setHeight(fixedHeight)
      return
    }
    fitToViewport()
  }
  const startResize = (event: ReactPointerEvent<HTMLButtonElement>) => {
    event.preventDefault()
    drag.current = { startY: event.clientY, startHeight: height }
    window.addEventListener('pointermove', moveResize)
    window.addEventListener('pointerup', endResize)
  }
  const moveResize = (event: PointerEvent) => {
    const state = drag.current
    if (!state) return
    userResized.current = true
    setHeight(Math.min(2000, Math.max(240, state.startHeight + (event.clientY - state.startY))))
  }
  const endResize = () => {
    if (!drag.current) return
    drag.current = null
    window.removeEventListener('pointermove', moveResize)
    window.removeEventListener('pointerup', endResize)
  }

  const sync = () => {
    if (!areaRef.current || !layerRef.current) return
    layerRef.current.scrollTop = areaRef.current.scrollTop
    layerRef.current.scrollLeft = areaRef.current.scrollLeft
    scheduleHlWin()
  }
  const caretRef = useRef(0)
  const [caretTick, setCaretTick] = useState(0)
  const reportCursor = () => {
    const el = areaRef.current
    if (!el) return
    if (caretRef.current !== el.selectionStart) {
      caretRef.current = el.selectionStart
      setCaretTick((t) => t + 1)
    }
    // Önizleme işareti tek kullanımlık: kullanıcı başka yere tıklayınca
    // kalksın ki etiket kutularını bastırmasın.
    setMark((current) => {
      if (!current) return current
      const a = el.selectionStart
      const b = el.selectionEnd
      return a >= current.start && b <= current.end ? current : null
    })
    if (!onCursorChange) return
    const before = value.slice(0, el.selectionStart)
    const line = before.split('\n').length
    onCursorChange({ line, column: el.selectionStart - before.lastIndexOf('\n') })
  }
  // İmlecin üstündeki etiketin çifti (div/nav/span…): yalnızca taglar kutulanır.
  const tagPair = useMemo(() => {
    if (language !== 'html') return null
    return findTagPair(value, caretRef.current)
  }, [value, language, caretTick])

  const [scrollGen, setScrollGen] = useState(0)
  const [mark, setMark] = useState<{ start: number; end: number; nonce: number } | null>(null)
  // Geri al/ileri al: kontrollü textarea'da tarayıcı geçmişi programatik
  // value yazımında sıfırlanır; o yüzden kendi yığın (zaman-birleşimli).
  type HistEntry = { v: string; sel: number }
  const HIST_LIMIT = 50
  const HIST_BURST_MS = 800
  const histRef = useRef<{ stack: HistEntry[]; idx: number } | null>(null)
  if (histRef.current === null) histRef.current = { stack: [{ v: value, sel: 0 }], idx: 0 }
  const valueRef = useRef(value)
  valueRef.current = value
  const lastChangeAt = useRef(0)
  const suppressHistReset = useRef(false)
  const commitHistory = (prev: string, sel: number) => {
    const h = histRef.current
    if (!h) return
    h.stack.length = h.idx + 1
    h.stack.push({ v: prev, sel })
    if (h.stack.length > HIST_LIMIT) h.stack.shift()
    h.idx = h.stack.length - 1
  }
  const applyHist = useCallback((entry: HistEntry) => {
    suppressHistReset.current = true
    onChange(entry.v)
    const pos = Math.max(0, Math.min(entry.sel, entry.v.length))
    requestAnimationFrame(() => {
      const el = areaRef.current
      if (el) {
        try {
          el.setSelectionRange(pos, pos)
        } catch {
          /* yoksay */
        }
      }
      caretRef.current = pos
      setCaretTick((t) => t + 1)
      const before = entry.v.slice(0, pos)
      onCursorChange?.({ line: before.split('\n').length, column: pos - before.lastIndexOf('\n') })
    })
  }, [onChange, onCursorChange])
  const undoEdit = useCallback(() => {
    const h = histRef.current
    if (!h) return
    const live = valueRef.current
    if (h.idx === h.stack.length - 1 && live !== h.stack[h.idx].v) {
      h.stack.push({ v: live, sel: caretRef.current })
      if (h.stack.length > HIST_LIMIT) h.stack.shift()
      h.idx = h.stack.length - 1
    }
    if (h.idx <= 0) return
    h.idx -= 1
    applyHist(h.stack[h.idx])
  }, [applyHist])
  const redoEdit = useCallback(() => {
    const h = histRef.current
    if (!h || h.idx >= h.stack.length - 1) return
    h.idx += 1
    applyHist(h.stack[h.idx])
  }, [applyHist])
  const handleChange = (event: React.ChangeEvent<HTMLTextAreaElement>) => {
    const next = event.target.value
    const prev = valueRef.current
    if (Date.now() - lastChangeAt.current > HIST_BURST_MS) commitHistory(prev, caretRef.current)
    lastChangeAt.current = Date.now()
    const postSel = event.target.selectionStart ?? next.length
    caretRef.current = Math.max(0, postSel - Math.max(0, next.length - prev.length))
    onChange(next)
  }
  // Kaydırma izni: yalnızca gerçek gezinme (Enter/F3/ok/sorgu/panel) ve
  // Değiştir eylemleri kaydırır. Editörde yazmak asla kaydırmaz/seçmez.
  const scrollNonce = useRef(0)
  const goToMatch = useCallback(
    (direction: 1 | -1) => {
      const count = matches.length
      if (count === 0) return
      // activeMatch değişimi zaten scrollToMatch effect'ini tetikler.
      setActiveMatch((current) => (current + direction + count) % count)
      setMark(null)
    },
    [matches.length],
  )

  const replaceOne = useCallback(() => {
    const match = matches[activeMatch]
    if (!match || !findQuery) return
    const next = value.slice(0, match.start) + replaceQuery + value.slice(match.end)
    scrollNonce.current += 1
    onChange(next)
    // Aynı konumda kal: yerine konan metnin sonuna imleci koy, sonraki
    // eşleşmeye geçebilsin diye aktif indeksi koru (effect ortalar).
    requestAnimationFrame(() => {
      areaRef.current?.setSelectionRange(match.start, match.start + replaceQuery.length)
    })
  }, [matches, activeMatch, value, replaceQuery, findQuery, onChange])

  const replaceAll = useCallback(() => {
    if (matches.length === 0 || !findQuery) return
    let next = ''
    let cursor = 0
    for (const m of matches) {
      next += value.slice(cursor, m.start) + replaceQuery
      cursor = m.end
    }
    next += value.slice(cursor)
    scrollNonce.current += 1
    onChange(next)
    setActiveMatch(0)
  }, [matches, value, replaceQuery, findQuery, onChange])

  // Dış istekle (örn. önizlemede tıklanan öğe) verilen aralığı seçip
  // editörün ortasına getirir. Odak çalınmaz.
  const revealRange = useCallback(
    (start: number, end: number) => {
      const area = areaRef.current
      const layer = layerRef.current
      if (!area || !layer) return
      const s = Math.max(0, Math.min(start, value.length))
      const e = Math.max(s, Math.min(end, value.length))
      // Odağı ASLA çalma: kullanıcı bul kutusunda yazıyor olabilir.
      // setSelectionRange + scrollTop odaksız da çalışır.
      try {
        area.setSelectionRange(s, e)
        if (caretRef.current !== e) {
          caretRef.current = e
          setCaretTick((t) => t + 1)
        }
      } catch {
        /* eski tarayıcıda yoksay */
      }
      const textBefore = value.slice(0, s)
      const lineStart = textBefore.lastIndexOf('\n') + 1
      const col = s - lineStart

      // Gerçek geometri: <pre> katmanındaki aynı metnin Range kutusunu ölç,
      // seçili eşleşmeyi hem dikey hem yatay ortala. Böylece wrap'li
      // satırlarda bile (line * lineHeight tahmini bozulur) doğru ortalanır.
      let centered = false
      try {
        const walker = document.createTreeWalker(layer, NodeFilter.SHOW_TEXT)
        const nodes: Array<{ node: Text; start: number }> = []
        let total = 0
        let cur = walker.nextNode()
        while (cur) {
          nodes.push({ node: cur as Text, start: total })
          total += (cur as Text).textContent?.length ?? 0
          cur = walker.nextNode()
        }
        const nodeAt = (pos: number): number => {
          let lo = 0
          let hi = nodes.length - 1
          let best = -1
          while (lo <= hi) {
            const mid = (lo + hi) >> 1
            if (nodes[mid].start <= pos) {
              best = mid
              lo = mid + 1
            } else {
              hi = mid - 1
            }
          }
          return best
        }
        const sIdx = nodeAt(s)
        const eIdx = nodeAt(Math.max(s, e - 1))
        if (sIdx >= 0 && eIdx >= 0) {
          const range = document.createRange()
          range.setStart(nodes[sIdx].node, Math.min(s - nodes[sIdx].start, nodes[sIdx].node.textContent?.length ?? 0))
          range.setEnd(nodes[eIdx].node, Math.min(e - nodes[eIdx].start, nodes[eIdx].node.textContent?.length ?? 0))
          const rects = range.getClientRects()
          const r = rects.length > 0 ? rects[0] : null
          if (r && r.width >= 0 && r.height > 0) {
            const preRect = layer.getBoundingClientRect()
            const originLeft = preRect.left + layer.clientLeft
            const originTop = preRect.top + layer.clientTop
            const boxTop = r.top + layer.scrollTop - originTop
            const boxLeft = r.left + layer.scrollLeft - originLeft
            const targetTop = boxTop + r.height / 2 - area.clientHeight / 2
            const targetLeft = boxLeft + r.width / 2 - area.clientWidth / 2
            const maxTop = Math.max(0, area.scrollHeight - area.clientHeight)
            const maxLeft = Math.max(0, area.scrollWidth - area.clientWidth)
            area.scrollTop = Math.max(0, Math.min(maxTop, targetTop))
            area.scrollLeft = Math.max(0, Math.min(maxLeft, targetLeft))
            centered = true
          }
        }
      } catch {
        /* ölçüm başarısızsa tahmine düş */
      }
      if (!centered) {
        // Yedek: satır tabanlı dikey ortalama (wrapsiz içerikte doğru)
        const line = textBefore.split('\n').length - 1
        const lineHeight = 24
        const maxScrollTop = area.scrollHeight - area.clientHeight
        const targetTop = line * lineHeight - (area.clientHeight - lineHeight) / 2
        area.scrollTop = Math.max(0, Math.min(maxScrollTop, targetTop))
        area.scrollLeft = 0
      }
      layer.scrollTop = area.scrollTop
      layer.scrollLeft = area.scrollLeft
      // Async renderer bir kare gecikmeli uygulayabilir, aynı hedefi tekrar zorla.
      requestAnimationFrame(() => {
        if (!areaRef.current || !layerRef.current) return
        layerRef.current.scrollTop = areaRef.current.scrollTop
        layerRef.current.scrollLeft = areaRef.current.scrollLeft
        setScrollGen((g) => g + 1)
      })
      if (onCursorChange) {
        onCursorChange({ line: textBefore.split('\n').length, column: col + 1 })
      }
    },
    [value, onCursorChange],
  )

  const scrollToMatch = useCallback(
    (index: number) => {
      const match = matches[index]
      if (!match) return
      revealRange(match.start, match.end)
    },
    [matches, revealRange],
  )

  // Dış reveal isteği (önizlemede tıklanan öğe): nonce değişince aralığa git.
  // Tek kat boya: yalnızca bulunan token işaretlenir, seçim imlece daraltılır.
  const lastReveal = useRef(-1)
  useEffect(() => {
    if (!reveal || reveal.nonce < 0 || reveal.nonce === lastReveal.current) return
    lastReveal.current = reveal.nonce
    revealRange(reveal.start, reveal.end)
    const caret = Math.max(0, Math.min(reveal.end, value.length))
    try {
      areaRef.current?.setSelectionRange(caret, caret)
    } catch {
      /* yoksay */
    }
    caretRef.current = caret
    setCaretTick((t) => t + 1)
    if (onCursorChange) {
      const beforeEnd = value.slice(0, caret)
      onCursorChange({ line: beforeEnd.split('\n').length, column: caret - beforeEnd.lastIndexOf('\n') })
    }
    setMark({ start: reveal.start, end: reveal.end, nonce: reveal.nonce })
  })

  // Düzenleyince işaret bayatlar: kaldır (ofsetler kayar).
  const prevMarkValue = useRef(value)
  useEffect(() => {
    if (prevMarkValue.current === value) return
    prevMarkValue.current = value
    setMark(null)
  })

  // Dosya değişimi gibi toptan dış değişimde geçmişi sıfırla (geri alma
  // başka dosyaya taşmasın). undo/redo uygulamasının kendi yazımı hariç.
  const prevHistValue = useRef(value)
  useEffect(() => {
    if (prevHistValue.current === value) return
    const prev = prevHistValue.current
    prevHistValue.current = value
    if (suppressHistReset.current) {
      suppressHistReset.current = false
      return
    }
    if (Math.abs(value.length - prev.length) > 1000) {
      histRef.current = { stack: [{ v: value, sel: 0 }], idx: 0 }
      lastChangeAt.current = 0
    }
  })

  useEffect(() => {
    if (activeMatch >= matches.length) setActiveMatch(matches.length > 0 ? matches.length - 1 : 0)
  }, [activeMatch, matches.length])

  // NOT: scroll yalnızca gerçekten gezinince yapılır. scrollToMatch her
  // value değişiminde yeni kimlik alır; bağımlılığa koyulursa editörde
  // yazılan her tuş seçim+scroll+ölçüm döngüsüne girip büyük dosyayı dondurur.
  // Ayrıca yazmak eşleşme sayısını değiştirince seçim aktif eşleşmeye geri
  // çekilirdi (imleç atması); value değişmişse imlece dokunulmaz.
  const lastScrolled = useRef({ index: -1, count: -1, query: '', sensitive: false, open: false, nonce: -1 })
  const prevScrollValue = useRef(value)
  useEffect(() => {
    const prevVal = prevScrollValue.current
    prevScrollValue.current = value
    // Toptan içerik değişimi (dosya değişimi): sıfırla ki panel yeni
    // dosyada ilk eşleşmeye ortalasın.
    if (Math.abs(value.length - prevVal.length) > 1000) {
      lastScrolled.current = { index: -1, count: -1, query: '', sensitive: false, open: false, nonce: -1 }
    }
    if (!findOpen) {
      lastScrolled.current.open = false
      return
    }
    if (matches.length === 0) return
    const edited = prevVal !== value
    const prev = lastScrolled.current
    const key = { index: activeMatch, count: matches.length, query: findQuery, sensitive: caseSensitive, open: true, nonce: scrollNonce.current }
    if (prev.nonce !== key.nonce) {
      // Değiştir eylemi: sonucu göster.
      lastScrolled.current = key
      scrollToMatch(activeMatch)
      return
    }
    if (edited) {
      // Kullanıcı editörde yazıyor/düzenliyor: imlece ve scroll'a dokunma.
      lastScrolled.current = key
      return
    }
    if (!prev.open || prev.index !== activeMatch || prev.query !== findQuery || prev.sensitive !== caseSensitive) {
      lastScrolled.current = key
      scrollToMatch(activeMatch)
    }
  })

  useEffect(() => {
    if (findOpen && findInputRef.current) {
      findInputRef.current.focus()
      findInputRef.current.select()
    }
  }, [findOpen])

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      // NOT: sayfada birden fazla editör olabilir (dosya/blok sekmeleri).
      // Her örnek yalnızca odak kendi içindeyken tepki verir; yoksa gizli
      // örnek odağı çalıp Ctrl+F'yi çalışmıyor gibi gösterirdi.
      const target = event.target as Node | null
      if (!target || !containerRef.current?.contains(target)) return
      const mod = event.metaKey || event.ctrlKey
      // Geri al / ileri al: yalnızca metin alanında (bul/değiştir
      // kutularında tarayıcının native geçmişi çalışsın).
      if (mod && (event.key.toLowerCase() === 'z' || event.key.toLowerCase() === 'y')) {
        if (event.target !== areaRef.current) return
        event.preventDefault()
        if (event.key.toLowerCase() === 'y' || event.shiftKey) redoEdit()
        else undoEdit()
        return
      }
      if (mod && event.key.toLowerCase() === 'h') {
        event.preventDefault()
        setShowReplace(true)
        setFindOpen(true)
        // Seçiliyse bul kutusuna al
        const areaH = areaRef.current
        if (areaH && areaH.selectionStart !== areaH.selectionEnd) {
          setFindQuery(value.slice(areaH.selectionStart, areaH.selectionEnd))
        }
        requestAnimationFrame(() => replaceInputRef.current?.focus())
        return
      }
      if (mod && event.key.toLowerCase() === 'f') {
        event.preventDefault()
        const area = areaRef.current
        const caret = area ? area.selectionStart : 0
        const selection = area && area.selectionStart !== area.selectionEnd ? value.slice(area.selectionStart, area.selectionEnd) : ''
        const nextQuery = selection || findQuery
        if (selection) setFindQuery(selection)
        // Seçili kelime neredeyse orada kal: findMatches (RegExp, indeks
        // kaymasız) ile o konumu kapsayan eşleşmeyi aktif yap.
        if (nextQuery) {
          const list = findMatches(value, nextQuery, caseSensitive)
          let found = -1
          for (let i = 0; i < list.length; i++) {
            if (caret >= list[i].start && caret <= list[i].end) {
              found = i
              break
            }
            if (found === -1 && list[i].start >= caret) found = i
          }
          setActiveMatch(found >= 0 ? found : 0)
        } else {
          setActiveMatch(0)
        }
        if (findOpen) {
          findInputRef.current?.focus()
          findInputRef.current?.select()
        } else {
          setFindOpen(true)
        }
        return
      }
      if (!findOpen) return
      if (event.key === 'Escape') {
        event.preventDefault()
        setFindOpen(false)
        areaRef.current?.focus()
        return
      }
      if (event.key === 'F3') {
        event.preventDefault()
        goToMatch(event.shiftKey ? -1 : 1)
        return
      }
      if (mod && event.key.toLowerCase() === 'g') {
        event.preventDefault()
        goToMatch(event.shiftKey ? -1 : 1)
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [findOpen, value, goToMatch, findQuery, caseSensitive, undoEdit, redoEdit])

  return (
    // eslint-disable-next-line no-restricted-syntax -- viewport'a gore hesaplanan yukseklik (dinamik px), tokenla ifade edilemez
    <div ref={containerRef} style={fluid ? undefined : { height }} className={cn('relative overflow-hidden rounded-md border border-border', fluid ? 'h-full min-h-0' : 'min-h-[240px]')}>
      <CodeSurface
        id={id}
        areaRef={areaRef}
        layerRef={layerRef}
        value={value}
        highlighted={highlighted}
        highlightValue={highlightValue}
        findOpen={findOpen}
        findQuery={findQuery}
        caseSensitive={caseSensitive}
        activeMatch={activeMatch}
        scrollGen={scrollGen}
        mark={mark}
        tagPair={tagPair}
        onChange={handleChange}
        onSync={sync}
        onReportCursor={reportCursor}
      />
      {findOpen ? (
        <CodeFindBar
          findInputRef={findInputRef}
          replaceInputRef={replaceInputRef}
          findQuery={findQuery}
          setFindQuery={setFindQuery}
          replaceQuery={replaceQuery}
          setReplaceQuery={setReplaceQuery}
          showReplace={showReplace}
          setShowReplace={setShowReplace}
          caseSensitive={caseSensitive}
          setCaseSensitive={setCaseSensitive}
          activeMatch={activeMatch}
          setActiveMatch={setActiveMatch}
          matches={matches}
          goToMatch={goToMatch}
          replaceOne={replaceOne}
          replaceAll={replaceAll}
          closeFind={() => { setFindOpen(false); areaRef.current?.focus() }}
        />
      ) : null}
      {fluid ? null : <CodeResizeHandle onPointerDown={startResize} onDoubleClick={resetHeight} />}
    </div>
  )
}
