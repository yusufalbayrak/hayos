import { useCallback, useEffect, useRef, useState } from 'react'
import type { PointerEvent as ReactPointerEvent, ReactNode } from 'react'
import { useBlocker } from 'react-router-dom'
import { Bold, Code, GripHorizontal, Heading2, Heading3, Image, Italic, Link2, List, ListOrdered, Quote, RemoveFormatting, Underline } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { MediaDialog, mediaUrl } from '@/components/shared/media-picker'
import { pt } from '@/lib/i18n'

export function UnsavedDialog({ blocker }: { blocker: ReturnType<typeof useBlocker> }) { return <Dialog open={blocker.state === 'blocked'} onOpenChange={(open) => { if (!open) blocker.reset?.() }}><DialogContent><DialogHeader><DialogTitle>{pt('kaydedilmemis_degisiklikler_var')}</DialogTitle><DialogDescription>{pt('bu_sayfadan_ayrilirsaniz_son_degisiklikl')}</DialogDescription></DialogHeader><DialogFooter><Button variant="outline" onClick={() => blocker.reset?.()}>{pt('sayfada_kal')}</Button><Button variant="destructive" onClick={() => blocker.proceed?.()}>{pt('ayril')}</Button></DialogFooter></DialogContent></Dialog> }

type FormatState = Record<'bold' | 'italic' | 'underline' | 'ul' | 'ol' | 'h2' | 'h3' | 'quote' | 'code', boolean>
const EMPTY_FMT: FormatState = { bold: false, italic: false, underline: false, ul: false, ol: false, h2: false, h3: false, quote: false, code: false }

export function RichTextEditor({ value, onChange, id, label }: { value: string; onChange: (html: string) => void; id?: string; label?: string }) {
  const ref = useRef<HTMLDivElement>(null)
  const [active, setActive] = useState<FormatState>(EMPTY_FMT)
  const [linkOpen, setLinkOpen] = useState(false)
  const [linkUrl, setLinkUrl] = useState('')
  const [imageOpen, setImageOpen] = useState(false)
  const [imageAlt, setImageAlt] = useState('')
  const savedRange = useRef<Range | null>(null)
  const [height, setHeight] = useState(500)
  const drag = useRef<{ startY: number; startHeight: number } | null>(null)
  const moveResize = (event: PointerEvent) => {
    const state = drag.current
    if (!state) return
    setHeight(Math.min(2000, Math.max(240, state.startHeight + (event.clientY - state.startY))))
  }
  const endResize = () => {
    if (!drag.current) return
    drag.current = null
    window.removeEventListener('pointermove', moveResize)
    window.removeEventListener('pointerup', endResize)
  }
  const startResize = (event: ReactPointerEvent<HTMLButtonElement>) => {
    event.preventDefault()
    drag.current = { startY: event.clientY, startHeight: height }
    window.addEventListener('pointermove', moveResize)
    window.addEventListener('pointerup', endResize)
  }
  const refresh = useCallback(() => {
    if (!ref.current) return
    // Kutu/kısmı desteklemeyen ortamlar (eski tarayıcı, jsdom) komut
    // API'sinde fırlatabilir; durum tahmini kaybolsa da düzenleme sürer.
    try {
      const block = String(document.queryCommandValue('formatBlock') ?? '').toLowerCase()
      setActive({
        bold: !!document.queryCommandState('bold'),
        italic: !!document.queryCommandState('italic'),
        underline: !!document.queryCommandState('underline'),
        ul: !!document.queryCommandState('insertUnorderedList'),
        ol: !!document.queryCommandState('insertOrderedList'),
        h2: block === 'h2',
        h3: block === 'h3',
        quote: block === 'blockquote',
        code: block === 'pre' || block === 'code',
      })
    } catch {
    }
  }, [])
  const emit = useCallback(() => {
    if (ref.current && ref.current.innerHTML !== value) onChange(ref.current.innerHTML)
  }, [onChange, value])
  const run = (command: string, option?: string) => {
    ref.current?.focus()
    document.execCommand(command, false, option)
    emit()
    refresh()
  }
  const runLink = () => {
    setLinkUrl('')
    setLinkOpen(true)
  }
  const confirmLink = () => {
    const url = linkUrl.trim()
    if (!/^https?:\/\/.+/i.test(url)) return
    setLinkOpen(false)
    run('createLink', url)
  }
  const openImage = () => {
    const selection = window.getSelection()
    const inside = selection && selection.rangeCount > 0 && selection.anchorNode ? ref.current?.contains(selection.anchorNode) : false
    savedRange.current = inside && selection ? selection.getRangeAt(0).cloneRange() : null
    setImageAlt(selection && inside ? selection.toString().trim() : '')
    setImageOpen(true)
  }
  const insertImage = (url: string) => {
    setImageOpen(false)
    const el = ref.current
    if (!el) return
    el.focus()
    const selection = window.getSelection()
    let range = savedRange.current
    savedRange.current = null
    if (!range || !el.contains(range.commonAncestorContainer)) {
      if (!selection || selection.rangeCount === 0) return
      range = selection.getRangeAt(0).cloneRange()
    }
    range.collapse(true)
    const img = document.createElement('img')
    img.src = mediaUrl(url)
    img.alt = imageAlt
    range.insertNode(img)
    const spacer = document.createTextNode('\u00a0')
    range.setStartAfter(img)
    range.insertNode(spacer)
    range.setStartAfter(spacer)
    range.collapse(true)
    selection?.removeAllRanges()
    selection?.addRange(range)
    emit()
    refresh()
  }
  useEffect(() => {
    const el = ref.current
    if (!el || el.innerHTML === value) return
    const fragment = document.createDocumentFragment()
    const parsed = new DOMParser().parseFromString(value, 'text/html')
    // Editor /admin/ altinda calisir; goreceli `uploads/...` / `assets/...`
    // kaynaklari kok-mutlak yapilmazsa parcali gorunur (yarim URL admin'e dibe
    // duser). Yayinda da ayni normalizasyon clean_body ile uygulanir.
    for (const img of Array.from(parsed.body.querySelectorAll('img'))) {
      const s = img.getAttribute('src') ?? ''
      if (/^uploads\//.test(s) || /^assets\//.test(s)) img.setAttribute('src', '/' + s)
    }
    fragment.append(...Array.from(parsed.body.childNodes))
    el.replaceChildren(fragment)
  }, [value])
  useEffect(() => {
    const listener = () => refresh()
    document.addEventListener('selectionchange', listener)
    return () => document.removeEventListener('selectionchange', listener)
  }, [refresh])
  const tool = (key: keyof FormatState, label: string, icon: ReactNode, doRun: () => void) => (
    <button key={key} type="button" title={label} aria-label={label} aria-pressed={active[key]} onMouseDown={(event) => event.preventDefault()} onClick={doRun} className={`inline-flex h-8 w-8 items-center justify-center rounded-md transition-colors ${active[key] ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'}`}>{icon}</button>
  )
  const em = <span className="h-5 w-px shrink-0 bg-border" aria-hidden="true" />
  return (
    // eslint-disable-next-line no-restricted-syntax -- kullanici suruklemesiyle degisen yukseklik (dinamik px), tokenla ifade edilemez
    <div style={{ height }} className="relative flex min-h-[240px] flex-col overflow-hidden rounded-md border border-border">
      <div className="flex shrink-0 flex-wrap items-center gap-1 border-b border-border bg-muted/40 p-1.5">
        {tool('bold', pt('kalin'), <Bold className="size-4" aria-hidden="true" />, () => run('bold'))}
        {tool('italic', pt('italik'), <Italic className="size-4" aria-hidden="true" />, () => run('italic'))}
        {tool('underline', pt('alti_cizili'), <Underline className="size-4" aria-hidden="true" />, () => run('underline'))}
        {em}
        {tool('h2', pt('baslik_2'), <Heading2 className="size-4" aria-hidden="true" />, () => run('formatBlock', 'H2'))}
        {tool('h3', pt('baslik_3'), <Heading3 className="size-4" aria-hidden="true" />, () => run('formatBlock', 'H3'))}
        {em}
        {tool('ul', 'Madde listesi', <List className="size-4" aria-hidden="true" />, () => run('insertUnorderedList'))}
        {tool('ol', pt('numarali_liste'), <ListOrdered className="size-4" aria-hidden="true" />, () => run('insertOrderedList'))}
        {em}
        {tool('quote', pt('alinti'), <Quote className="size-4" aria-hidden="true" />, () => run('formatBlock', 'BLOCKQUOTE'))}
        {tool('code', pt('kod_blogu'), <Code className="size-4" aria-hidden="true" />, () => run('formatBlock', 'PRE'))}
        <button type="button" title={pt("baglanti")} aria-label={pt("baglanti")} onMouseDown={(event) => event.preventDefault()} onClick={runLink} className="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"><Link2 className="size-4" aria-hidden="true" /></button>
        {em}
        <button type="button" title={pt("gorsel_ekle")} aria-label={pt("gorsel_ekle")} onMouseDown={(event) => event.preventDefault()} onClick={openImage} className="inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"><Image className="size-4" aria-hidden="true" /></button>
        <button type="button" title={pt("bicimi_temizle")} aria-label={pt("bicimi_temizle")} onMouseDown={(event) => event.preventDefault()} onClick={() => run('removeFormat')} className="ml-auto inline-flex h-8 items-center justify-center gap-1.5 rounded-md px-2 text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"><RemoveFormatting className="size-4" aria-hidden="true" /></button>
      </div>
      <div id={id} ref={ref} contentEditable suppressContentEditableWarning role="textbox" aria-multiline="true" aria-label={label ?? 'Zengin metin'} onInput={emit} onBlur={emit} className="min-h-0 flex-1 overflow-y-auto p-5 text-sm leading-6 focus:outline-none [&>*:first-child]:mt-0 [&>*:last-child]:mb-0 [&_ul]:my-2 [&_ul]:ml-5 [&_ul]:list-outside [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-2 [&_ol]:ml-5 [&_ol]:list-outside [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:py-0.5 [&_li]:pl-1 [&_blockquote]:border-l-2 [&_blockquote]:border-border [&_blockquote]:pl-3 [&_h2]:mb-2 [&_h2]:mt-4 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:mb-1 [&_h3]:mt-3 [&_h3]:text-lg [&_h3]:font-medium [&_a]:text-primary [&_a]:underline [&_pre]:rounded [&_pre]:bg-muted [&_pre]:p-2 [&_pre]:font-mono [&_pre]:text-xs" />
      <Dialog open={linkOpen} onOpenChange={setLinkOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{pt('baglanti_ekle')}</DialogTitle>
            <DialogDescription>{pt('baglanti_adresi_https')}</DialogDescription>
          </DialogHeader>
          <div className="space-y-2">
            <Label htmlFor="rich-link-url">{pt('adres')}</Label>
            <Input id="rich-link-url" value={linkUrl} onChange={(event) => setLinkUrl(event.target.value)} placeholder="https://…" inputMode="url" />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setLinkOpen(false)}>{pt('vazgec')}</Button>
            <Button onClick={confirmLink} disabled={!/^https?:\/\/.+/i.test(linkUrl.trim())}>{pt('ekle')}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      <MediaDialog open={imageOpen} onOpenChange={setImageOpen} value="" onPick={(picked) => insertImage(picked)} />
      <button
        type="button"
        onPointerDown={startResize}
        onDoubleClick={() => setHeight(500)}
        title={pt("surukleyerek_boyutu_degistir_cift_tiklay_2")}
        aria-label={pt("editoru_yeniden_boyutlandir")}
        className="absolute right-1 bottom-1 z-10 flex h-5 w-7 cursor-ns-resize touch-none items-center justify-center rounded text-muted-foreground/40 select-none transition-colors hover:text-muted-foreground"
      >
        <GripHorizontal className="size-4" aria-hidden="true" />
      </button>
    </div>
  )
}
