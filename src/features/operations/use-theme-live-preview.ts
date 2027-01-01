import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import type { RevealRequest } from '@/components/shared/code-editor'
import {
  EDITOR_PREVIEW_STORE,
  isCssFile,
  isJsFile,
  livePathForTemplate,
  livePathFromReady,
  previewPageFor,
  readEditorState,
  resolveStoredPreviewPage,
  writeEditorState,
  type ThemeFile,
  type ThemeInfo,
} from './theme-editor-utils'
import {
  blockRefsOf,
  findCssRule,
  findHtmlNode,
  normalizeInspectCounts,
  normalizeInspectTrail,
  pickCrossFileHit,
  pickTrailLevel,
  usedBlocksOf,
  type InspectInfo,
} from './theme-editor-inspect'

type PreviewMode = 'desktop' | 'tablet' | 'mobile'

type Args = {
  files: ThemeFile[]
  theme: ThemeInfo | null
  drafts: Record<string, string> | null
  activePath: string
  setActivePath: (path: string) => void
  shownPath: string
  content: string
  isTemplate: boolean
  homeTemplate: string
  chooseFile: (path: string) => void
  setCursor: (pos: { line: number; column: number }) => void
  setValidationIssues: (issues: string[] | null) => void
}

export function useThemeLivePreview({
  files,
  theme,
  drafts,
  activePath,
  setActivePath,
  shownPath,
  content,
  isTemplate,
  homeTemplate,
  chooseFile,
  setCursor,
  setValidationIssues,
}: Args) {
  const [live, setLive] = useState(false)
  const [previewMode, setPreviewMode] = useState<PreviewMode>('desktop')
  const [inspectOn, setInspectOn] = useState(false)
  const [previewPage, setPreviewPage] = useState('')
  const [frameToken, setFrameToken] = useState('')
  const [frameError, setFrameError] = useState('')
  const [liveBusy, setLiveBusy] = useState(false)
  const [liveAt, setLiveAt] = useState('')
  const [reveal, setReveal] = useState<RevealRequest | null>(null)
  const [pendingReveal, setPendingReveal] = useState<{ path: string; start: number; end: number; label: string } | null>(null)
  const revealNonce = useRef(0)
  const inspectFrameRef = useRef<HTMLIFrameElement | null>(null)
  const setInspectFrame = useCallback((el: HTMLIFrameElement | null) => {
    inspectFrameRef.current = el
  }, [])
  // Önizleme kaydırma konumu: belge her yenilendiğinde kaldığı yere dönsün.
  const lastPreviewScroll = useRef(0)
  // Cercevenin icinde bulundugu yol (/hizmetler gibi). Cerceve her CSS
  // kaydinda yeniden kurulur; bu yol olmadan kullanici her kayitta ana
  // sayfaya atilir. Ref tutulur (state degil): src yalnizca token
  // degistiginde yeniden hesaplanir, ready mesaji ek render tetiklemesin.
  const frameLivePath = useRef('')
  const lastHtmlTemplate = useRef('')
  const previewStoreKey = `${EDITOR_PREVIEW_STORE}.${theme?.slug ?? 'none'}`
  const previewTemplatePath = !theme ? '' : previewPageFor(shownPath, isTemplate, previewPage, homeTemplate)
  const previewDrafts = useMemo(() => {
    const out: { path: string; content: string }[] = []
    for (const file of files) {
      const value = drafts?.[file.path] ?? ''
      if (value !== '') out.push({ path: file.path, content: value })
    }
    return out
  }, [files, drafts])
  // Acik sayfanin blok seridi: {{{ blocks.x }}} yer tutuculari tiklanabilir
  // cip olur; salt gorunum degil, tek tikla bloga gider.
  const usedBlocks = useMemo(() => {
    if (!drafts || !shownPath.toLowerCase().endsWith('.html')) return []
    return usedBlocksOf(drafts[shownPath] ?? '', drafts)
  }, [drafts, shownPath])

  // Editor ilk acildiginda yayinda GERCEKTE kullanilan anasayfa sablonunu
  // gostermeli. Dosya sirasi ilk dosyayi (index.html) one cikarir ve o sablon
  // blok tabanli demo kabuktur; yayin ise static_page_home sayfasi varsa
  // page.html'i basar. Kapsam sorgusu gercek sablonu dondurdugu icin ilk
  // secim burada yapilir; demo kabuk acmadan panel canli siteyi gosterir.
  //
  // ANCAK ayni oturumda daha once baska bir sayfa acilip panelden cikip
  // geri gelindiyse o dosya hatirlanir: her geri donusde anasayfaya dusmek
  // (ve onizlemenin de anasayfaya atmak) kullaniciyi yorar.
  useEffect(() => {
    if (!theme) return
    if (!shownPath) return
    if (activePath === '') return
    const next = previewPageFor(shownPath, isTemplate, previewPage, homeTemplate)
    if (next === previewPage) return
    setPreviewPage(next)
  }, [shownPath, isTemplate, previewPage, homeTemplate, theme, activePath])

  // Oturum geri-yukleme tek noktadan: acik dosya + onizlenen sayfa + Canli
  // Onizleme / Incele anahtarlari sessionStorage'dan gelir.
  useEffect(() => {
    if (activePath !== '' || files.length === 0 || !theme?.slug) return
    const saved = readEditorState(previewStoreKey)
    const storedFile = saved.file !== '' && files.some((f) => f.path === saved.file) ? saved.file : ''
    const fallback = homeTemplate !== '' && files.some((f) => f.path === homeTemplate) ? homeTemplate : ''
    const file = storedFile || fallback
    if (file === '') return
    const storedPage = resolveStoredPreviewPage(saved.page, files)
    if (storedPage !== '' && !file.toLowerCase().endsWith('.html')) setPreviewPage(storedPage)
    setActivePath(file)
    if (saved.live) setLive(true)
    if (saved.inspect) setInspectOn(true)
  }, [activePath, files, homeTemplate, previewStoreKey, theme?.slug, setActivePath])

  // Kalici onizleme durumu: dosya + sayfa + Canli/Incele anahtarlari her
  // degisimde yazilir, yenilemede geri yuklenir.
  useEffect(() => {
    if (!theme?.slug || activePath === '' || shownPath === '') return
    writeEditorState(previewStoreKey, { file: shownPath, page: previewPage, live, inspect: inspectOn })
  }, [previewStoreKey, shownPath, previewPage, live, inspectOn, theme?.slug, activePath])

  // Onizleme hangi sayfada durmali?
  useEffect(() => {
    if (activePath === '') return
    if (isCssFile(shownPath) || isJsFile(shownPath)) {
      if (!frameLivePath.current) frameLivePath.current = livePathForTemplate(lastHtmlTemplate.current)
    } else {
      lastHtmlTemplate.current = previewTemplatePath
      frameLivePath.current = ''
    }
  }, [previewTemplatePath, shownPath, activePath])

  const inspectOnRef = useRef(inspectOn)
  useEffect(() => {
    inspectOnRef.current = inspectOn
  }, [inspectOn])
  // Baglanti-gezinme ipucu her kol-cevirmede bir kez gosterilir.
  const linkHintShown = useRef(false)
  const postToFrame = useCallback((msg: object) => {
    try {
      inspectFrameRef.current?.contentWindow?.postMessage(msg, '*')
    } catch {
      /* yoksay */
    }
  }, [])
  const handleFrameLoad = useCallback(() => {
    postToFrame({ type: 'hayos-scroll-restore', top: lastPreviewScroll.current })
    if (inspectOnRef.current) postToFrame({ type: 'hayos-inspect-arm', on: true })
  }, [postToFrame])

  const previewWrapRef = useRef<HTMLDivElement>(null)
  const [previewWrap, setPreviewWrap] = useState({ w: 0, h: 0 })
  useEffect(() => {
    if (!live) return
    let ro: ResizeObserver | null = null
    let timer: number | undefined
    let tries = 0
    const attach = () => {
      const el = previewWrapRef.current
      if (!el) {
        tries += 1
        if (tries < 100) timer = window.setTimeout(attach, 100)
        return
      }
      const measure = () => {
        setPreviewWrap((prev) => (prev.w === el.clientWidth && prev.h === el.clientHeight ? prev : { w: el.clientWidth, h: el.clientHeight }))
      }
      measure()
      ro = new ResizeObserver(measure)
      ro.observe(el)
    }
    attach()
    return () => {
      window.clearTimeout(timer)
      ro?.disconnect()
    }
  }, [live])
  const previewModeW = previewMode === 'mobile' ? 375 : previewMode === 'tablet' ? 768 : 1280
  const previewScale = previewWrap.w > 0 ? Math.min(1, previewWrap.w / previewModeW) : 1
  const previewFrameH = previewWrap.h > 0 ? Math.max(1, Math.round(previewWrap.h / previewScale)) : 700
  const previewFrameRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = previewFrameRef.current
    if (!el || previewWrap.w <= 0) return
    const visibleW = previewModeW * previewScale
    el.style.width = `${previewModeW}px`
    el.style.height = `${previewFrameH}px`
    // Ortala: görünür alanın ortasına hizala (layout kutusu ölçülmez, sadece görsel)
    el.style.marginLeft = `${(previewWrap.w - visibleW) / 2}px`
    el.style.transformOrigin = 'top left'
    el.style.transform = `scale(${previewScale})`
  }, [previewModeW, previewFrameH, previewScale, previewWrap.w])

  useEffect(() => {
    if (!live) { setFrameToken(''); setFrameError(''); setLiveBusy(false); return }
    if (!theme) return
    let cancelled = false
    const timer = window.setTimeout(() => {
      if (cancelled) return
      setFrameError('')
      setLiveBusy(true)
      api.post<{ token: string }>('themes_live_frame.php', { path: previewTemplatePath, drafts: previewDrafts })
        .then((result) => { if (!cancelled) { setFrameToken(result.token); setFrameError(''); setLiveAt(new Date().toLocaleTimeString(panelLocale(), { hour: '2-digit', minute: '2-digit', second: '2-digit' })) } })
        .catch((error: Error) => { if (!cancelled) { setFrameError(error.message); setFrameToken('') } })
        .finally(() => { if (!cancelled) setLiveBusy(false) })
    }, 600)
    return () => { cancelled = true; window.clearTimeout(timer) }
  }, [live, previewTemplatePath, previewDrafts, theme])

  useEffect(() => {
    setValidationIssues(null)
    setCursor({ line: 1, column: 1 })
    setReveal(null)
  }, [shownPath, setCursor, setValidationIssues])

  // İncele kolu periyodik tazelenir: çerçeve yeniden kurulduğunda
  // (jeton değişimi, geç yüklenen betik) kol en geç 3sn içinde yerine oturur.
  useEffect(() => {
    if (!live || !inspectOn) return
    postToFrame({ type: 'hayos-inspect-arm', on: true })
    const timer = window.setInterval(() => {
      postToFrame({ type: 'hayos-inspect-arm', on: true })
    }, 3000)
    return () => window.clearInterval(timer)
  }, [live, inspectOn, postToFrame])

  // İncele modu + kaydırma takibi: önizlemede tıklanan öğe editörde ilgili
  // konuma gider; kaydırma konumu belge yenilense de korunur.
  useEffect(() => {
    if (!live) return
    const onMessage = (event: MessageEvent) => {
      const frame = inspectFrameRef.current
      if (!frame || event.source !== frame.contentWindow) return
      const data = event.data as { type?: string } & Partial<InspectInfo> & { top?: number; path?: string; trail?: unknown; counts?: unknown } | null
      if (!data || typeof data !== 'object') return
      if (data.type === 'hayos-scroll') {
        if (typeof data.top === 'number' && Number.isFinite(data.top)) {
          lastPreviewScroll.current = Math.max(0, data.top)
        }
        return
      }
      if (data.type === 'hayos-ready') {
        const readyPath = livePathFromReady(typeof data.path === 'string' ? data.path : '')
        if (readyPath) {
          frameLivePath.current = readyPath
          writeEditorState(previewStoreKey, { file: shownPath, page: readyPath, live: true, inspect: inspectOnRef.current })
        }
        postToFrame({ type: 'hayos-scroll-restore', top: lastPreviewScroll.current })
        if (inspectOnRef.current) postToFrame({ type: 'hayos-inspect-arm', on: true })
        return
      }
      if (data.type !== 'hayos-inspect' || !inspectOnRef.current) return
      const info: InspectInfo = {
        tag: typeof data.tag === 'string' ? data.tag : '',
        id: typeof data.id === 'string' ? data.id : '',
        classes: Array.isArray(data.classes) ? data.classes.filter((c): c is string => typeof c === 'string').slice(0, 12) : [],
        text: typeof data.text === 'string' ? data.text : '',
        link: data.link === true,
      }
      if (info.link && !linkHintShown.current) {
        linkHintShown.current = true
        toast.info(pt('incele_acikken_baglanti_gezinmez'))
      }
      const isCode = isCssFile(shownPath) || isJsFile(shownPath)
      const trail = normalizeInspectTrail(data.trail)
      const counts = normalizeInspectCounts(data.counts)
      const cssPick = isCssFile(shownPath)
        ? (trail.length > 0 && Object.keys(counts).length > 0
          ? pickTrailLevel(content, trail, counts)
          : (() => { const h = findCssRule(content, info); return h ? { hit: h, level: 0 } : null })())
        : null
      const hit = cssPick
        ? cssPick.hit
        : isJsFile(shownPath)
          ? null
          : (findHtmlNode(content, info, true) ?? findHtmlNode(content, info))
      if (!hit && !isCode && drafts) {
        const candidates = blockRefsOf(content)
          .map((ref) => ({ ref, body: drafts[ref] }))
          .filter((c): c is { ref: string; body: string } => typeof c.body === 'string')
        const jump = pickCrossFileHit(candidates, info)
        if (jump) {
          setPendingReveal({ path: jump.ref, start: jump.hit.start, end: jump.hit.end, label: jump.hit.label })
          chooseFile(jump.ref)
          return
        }
      }
      if (!hit) {
        toast.info(isJsFile(shownPath) ? pt('betik_dosyasinda_konum_atlama_yok') : pt('bu_ogenin_karsiligi_bu_dosyada_bulunamad'))
        return
      }
      revealNonce.current += 1
      setReveal({ start: hit.start, end: hit.end, nonce: revealNonce.current })
      const line = content.slice(0, hit.start).split('\n').length
      toast.success(pt('arama_sonuc_satir', { etiket: hit.label, satir: line }))
    }
    window.addEventListener('message', onMessage)
    return () => window.removeEventListener('message', onMessage)
  }, [live, content, shownPath, drafts, chooseFile, postToFrame, previewStoreKey])

  // Capraz dosya isareti: hedef dosya acilinca konur.
  useEffect(() => {
    if (!pendingReveal || shownPath !== pendingReveal.path || !drafts) return
    const body = drafts[pendingReveal.path] ?? ''
    const line = body.slice(0, pendingReveal.start).split('\n').length
    revealNonce.current += 1
    setReveal({ start: pendingReveal.start, end: pendingReveal.end, nonce: revealNonce.current })
    toast.success(pt('arama_sonuc_satir', { etiket: pendingReveal.label, satir: line }))
    setPendingReveal(null)
  }, [pendingReveal, shownPath, drafts])

  const clearPendingReveal = useCallback(() => setPendingReveal(null), [])

  const toggleInspect = useCallback(() => {
    const next = !inspectOn
    setInspectOn(next)
    postToFrame({ type: 'hayos-inspect-arm', on: next })
    if (next) {
      linkHintShown.current = false
      toast.info(pt('incele_acik_onizlemede_bir_ogeye_tikla_e'))
    }
  }, [inspectOn, postToFrame])

  return {
    live,
    setLive,
    previewMode,
    setPreviewMode,
    inspectOn,
    setInspectOn,
    toggleInspect,
    clearPendingReveal,
    reveal,
    previewWrapRef,
    previewFrameRef,
    frameToken,
    frameError,
    liveBusy,
    liveAt,
    frameLivePath,
    postToFrame,
    handleFrameLoad,
    setInspectFrame,
    usedBlocks,
  }
}
