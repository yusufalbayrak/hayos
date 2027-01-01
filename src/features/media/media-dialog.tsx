import { ChangeEvent, PointerEvent as ReactPointerEvent, useEffect, useRef, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Copy, Crop, ExternalLink, FlipHorizontal2, FlipVertical2, Loader2, RefreshCw, RotateCcw, RotateCw, Trash2 } from 'lucide-react'
import { api, uploadWithProgress } from '@/lib/api/client'
import { copyText } from '@/lib/clipboard'
import type { MediaFolder, MediaRow } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'
import { MediaPreview } from './media-preview'
import { KIND_LIMIT_KB, NONE, REPLACE_ACCEPT, fileNameOnly, formatKb, kindLabel, kindOf, limitBytes, mimeOf, type EditPayload, type EditResult } from './media-utils'

export function MediaDialog({ item, folders, onClose, onSave, onDelete }: { item: MediaRow | null; folders: MediaFolder[]; onClose: () => void; onSave: (id: number) => void; onDelete: (id: number) => void }) {
  const [alt, setAlt] = useState('')
  const [caption, setCaption] = useState('')
  const [description, setDescription] = useState('')
  const [name, setName] = useState('')
  const [folder, setFolder] = useState('')
  const [tags, setTags] = useState<string[]>([])
  const [baseline, setBaseline] = useState<MediaRow | null>(null)
  const [rev, setRev] = useState(0)
  const [dims, setDims] = useState({ w: 0, h: 0 })
  const [replacing, setReplacing] = useState(false)
  const [cropMode, setCropMode] = useState(false)
  const [cropRect, setCropRect] = useState<{ x: number; y: number; w: number; h: number } | null>(null)
  const dragRef = useRef<{ x: number; y: number } | null>(null)
  const mediaBoxRef = useRef<HTMLDivElement>(null)
  const selectionRef = useRef<HTMLDivElement>(null)
  const replaceInputRef = useRef<HTMLInputElement>(null)

  useEffect(() => {
    if (item) {
      setAlt(item.alt ?? ''); setCaption(item.caption ?? ''); setDescription(item.description ?? ''); setName(fileNameOnly(item.orig_name ?? item.filename)); setFolder(item.folder ?? ''); setTags(item.tags ?? []); setBaseline(item)
      setRev(0); setDims({ w: item.width, h: item.height }); setCropMode(false); setCropRect(null); setReplacing(false)
    }
  }, [item])

  // Kirpma secim dikdortgenini konumlandir (inline style yasagi: imperatif DOM).
  useEffect(() => {
    const el = selectionRef.current
    if (!el) return
    if (!cropMode || !cropRect) { el.style.display = 'none'; return }
    el.style.display = 'block'
    el.style.left = `${cropRect.x}px`
    el.style.top = `${cropRect.y}px`
    el.style.width = `${cropRect.w}px`
    el.style.height = `${cropRect.h}px`
  }, [cropMode, cropRect])

  const save = useMutation({
    mutationFn: (payload: { id: number; alt: string; caption: string; description: string; orig_name: string; folder: string; tags: string[] }) => api.post<{ ok: true }>('media_save.php', payload),
    onSuccess: (_data, variables) => { setBaseline((prev) => prev ? { ...prev, ...variables } : prev); if (item) onSave(item.id) },
    onError: (error: Error) => toast.error(error.message),
  })
  const edit = useMutation({
    mutationFn: (payload: EditPayload) => api.post<EditResult>('media_edit.php', payload),
    onSuccess: (data) => { setRev((value) => value + 1); if (typeof data.width === 'number') setDims({ w: data.width, h: data.height }); setCropMode(false); setCropRect(null); toast.success(pt('gorsel_guncellendi')); if (item) onSave(item.id) },
    onError: (error: Error) => toast.error(error.message),
  })

  function changed(): boolean {
    if (!baseline) return false
    // name alani dosya adidir (uzanti dahil); baseline ile ayni sozlesmeyle karsilastir
    // yoksa dialog acilir acilmaz "degisiklik var" sanar ve uzantisiz kaydeder.
    const baseName = fileNameOnly(baseline.orig_name || baseline.filename)
    return alt !== (baseline.alt ?? '') || caption !== (baseline.caption ?? '') || description !== (baseline.description ?? '') || name !== baseName || folder !== (baseline.folder ?? '') || tags.join(',') !== (baseline.tags ?? []).join(',')
  }
  // WordPress gibi: alanlar blur'da otomatik kaydedilir; kapatirken de bekleyen degisiklik kaydedilir.
  function commit(): void {
    if (!item || !changed() || save.isPending) return
    save.mutate({ id: item.id, alt, caption, description, orig_name: name, folder, tags })
  }
  function openChange(open: boolean): void { if (!open) { commit(); onClose() } }

  async function copyUrl(): Promise<void> {
    if (!item) return
    const ok = await copyText(`${window.location.origin}/uploads/${item.filename}`)
    if (ok) toast.success(pt('baglanti_kopyalandi'))
    else toast.error(pt('kopyalanamadi_adresi_elle_secip_kopyalay'))
  }

  const kind = item ? kindOf(item.mime) : 'other'
  const src = item ? `/uploads/${item.filename}${rev ? `?v=${rev}` : ''}` : ''

  async function replaceFile(event: ChangeEvent<HTMLInputElement>): Promise<void> {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!item || !file) return
    if (kindOf(mimeOf(file)) !== kind) { toast.error(pt('yalnizca_ayni_tur', { tur: kindLabel(kind) })); return }
    if (file.size > limitBytes(mimeOf(file))) { toast.error(pt('dosya_boyut_siniri', { sinir: formatKb(KIND_LIMIT_KB[kind] ?? 5120) })); return }
    const data = new FormData()
    data.set('id', String(item.id))
    data.set('file', file)
    setReplacing(true)
    try {
      const result = await uploadWithProgress<EditResult>('media_replace.php', data, () => {})
      setRev((value) => value + 1)
      if (result.width > 0) setDims({ w: result.width, h: result.height })
      if (result.theme_sync === 'updated') {
        toast.success(result.publication && result.publication.ok === false ? pt('dosya_degistirildi_site_yayini_basarisiz') : pt('dosya_degistirildi_site_guncellendi'))
      } else {
        toast.success(pt('dosya_degistirildi'))
      }
      if (item) onSave(item.id)
    } catch (error) {
      toast.error(error instanceof Error ? error.message : pt('degistirme_basarisiz'))
    } finally {
      setReplacing(false)
    }
  }

  function cropPoint(event: ReactPointerEvent<HTMLDivElement>): { x: number; y: number } {
    const rect = mediaBoxRef.current?.getBoundingClientRect()
    if (!rect) return { x: 0, y: 0 }
    return { x: Math.min(Math.max(0, event.clientX - rect.left), rect.width), y: Math.min(Math.max(0, event.clientY - rect.top), rect.height) }
  }
  function cropDown(event: ReactPointerEvent<HTMLDivElement>): void {
    event.preventDefault()
    const point = cropPoint(event)
    dragRef.current = point
    setCropRect({ x: point.x, y: point.y, w: 0, h: 0 })
    event.currentTarget.setPointerCapture(event.pointerId)
  }
  function cropMove(event: ReactPointerEvent<HTMLDivElement>): void {
    if (!dragRef.current) return
    const point = cropPoint(event)
    const start = dragRef.current
    setCropRect({ x: Math.min(start.x, point.x), y: Math.min(start.y, point.y), w: Math.abs(point.x - start.x), h: Math.abs(point.y - start.y) })
  }
  function cropUp(): void { dragRef.current = null }
  function applyCrop(): void {
    if (!item || !cropRect) return
    const box = mediaBoxRef.current?.getBoundingClientRect()
    if (!box || box.width <= 0 || box.height <= 0 || dims.w <= 0 || dims.h <= 0) { toast.error(pt('gorsel_olcusu_bilinmiyor')); return }
    // object-contain letterbox: kutu oran ile goruntu orani farkliysa icerik
    // kutunun ortasina siginir. Koordinatlarin gercek piksele dogru oturmasi
    // icin once gorunur icerik dikdortgeni hesaplanir (kutu orani varsayilmaz).
    const scale = Math.min(box.width / dims.w, box.height / dims.h)
    const offsetX = (box.width - dims.w * scale) / 2
    const offsetY = (box.height - dims.h * scale) / 2
    const toPx = (p: number, offset: number, dim: number) => Math.min(Math.max(0, (p - offset) / scale), dim)
    const x = toPx(cropRect.x, offsetX, dims.w)
    const y = toPx(cropRect.y, offsetY, dims.h)
    const x2 = toPx(cropRect.x + cropRect.w, offsetX, dims.w)
    const y2 = toPx(cropRect.y + cropRect.h, offsetY, dims.h)
    const crop = { x: Math.round(x), y: Math.round(y), w: Math.round(Math.max(0, x2 - x)), h: Math.round(Math.max(0, y2 - y)) }
    if (crop.w < 8 || crop.h < 8) { toast.error(pt('kirpma_alani_cok_kucuk')); return }
    edit.mutate({ id: item.id, crop })
  }

  const busy = edit.isPending || replacing
  return (
    <Dialog open={Boolean(item)} onOpenChange={openChange}>
      <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-2xl">
        <DialogHeader><DialogTitle className="sr-only">{pt('medya_detaylari')}</DialogTitle>{save.isPending || changed() ? <DialogDescription>{save.isPending ? 'Kaydediliyor…' : cropMode ? pt('kirpma_alanini_secin_sonra_uygula_ya_bas') : pt('kaydedilmemis_degisiklikler_var')}</DialogDescription> : null}</DialogHeader>
        {item ? (
          <div className="grid gap-5 sm:grid-cols-2 sm:gap-0">
            <div className="space-y-3 sm:pr-5">
              <div className="flex justify-center">
                <div ref={mediaBoxRef} className="relative inline-block select-none">
                  <MediaPreview item={item} src={src} />
                  {cropMode && kind === 'image' ? (
                    <>
                      <div className="absolute inset-0 cursor-crosshair" onPointerDown={cropDown} onPointerMove={cropMove} onPointerUp={cropUp} onPointerCancel={cropUp} />
                      <div ref={selectionRef} className="pointer-events-none absolute hidden border-2 border-primary bg-primary/20" />
                    </>
                  ) : null}
                </div>
              </div>
              {kind === 'image' ? (
                <>
                <div className="flex flex-wrap items-center justify-center gap-1">
                  <Button type="button" variant="outline" size="icon" title={pt("sola_dondur")} aria-label={pt("sola_dondur")} disabled={busy || cropMode} onClick={() => edit.mutate({ id: item.id, rotate: -90 })}><RotateCcw className="size-4" /></Button>
                  <Button type="button" variant="outline" size="icon" title={pt("saga_dondur")} aria-label={pt("saga_dondur")} disabled={busy || cropMode} onClick={() => edit.mutate({ id: item.id, rotate: 90 })}><RotateCw className="size-4" /></Button>
                  <Button type="button" variant="outline" size="icon" title={pt("yatay_cevir")} aria-label={pt("yatay_cevir")} disabled={busy || cropMode} onClick={() => edit.mutate({ id: item.id, flip_h: true })}><FlipHorizontal2 className="size-4" /></Button>
                  <Button type="button" variant="outline" size="icon" title={pt("dikey_cevir")} aria-label={pt("dikey_cevir")} disabled={busy || cropMode} onClick={() => edit.mutate({ id: item.id, flip_v: true })}><FlipVertical2 className="size-4" /></Button>
                  <Button type="button" variant={cropMode ? 'secondary' : 'outline'} size="sm" title={pt("kirpma_alanini_fareyle_sec")} disabled={busy} onClick={() => { setCropMode((value) => !value); setCropRect(null) }}><Crop className="size-4" />{cropMode ? pt('kirpmayi_birak') : pt('kirp')}</Button>
                  {cropMode ? <Button type="button" size="sm" disabled={!cropRect || cropRect.w < 4 || cropRect.h < 4 || busy} onClick={applyCrop}>{pt('uygula')}</Button> : null}
                </div>
                <div aria-hidden="true" className="border-t border-border" />
                </>
              ) : null}
              <dl className="space-y-1 text-xs text-muted-foreground">
                <div className="flex justify-between gap-2"><dt>{pt('dosya_adi')}</dt><dd className="truncate font-mono">{fileNameOnly(item.orig_name || item.filename)}</dd></div>
                <div className="flex justify-between gap-2"><dt>{pt('tur')}</dt><dd>{item.mime}</dd></div>
                <div className="flex justify-between gap-2"><dt>{pt('boyut')}</dt><dd>{formatKb(item.size_kb)}</dd></div>
                <div className="flex justify-between gap-2"><dt>{pt('olculer')}</dt><dd>{dims.w > 0 ? `${dims.w}×${dims.h}` : '·'}</dd></div>
                <div className="flex justify-between gap-2"><dt>{pt('yuklendi')}</dt><dd>{formatWhen(item.created_at)}</dd></div>
                <div className="flex justify-between gap-2"><dt>{pt('kullanim')}</dt><dd className={item.used_in.length > 0 || item.on_site ? 'font-medium text-foreground' : undefined}>{item.used_in.length > 0 || item.on_site ? pt('kullaniliyor') : pt('kullanilmiyor')}</dd></div>
              </dl>
              {item.used_in.length > 0 ? (
                <ul className="mt-1 space-y-1">
                  {item.used_in.map((post) => <li key={`${post.scope ?? 'post'}-${post.id}-${post.title}`}>{(post.scope ?? 'post') === 'setting' ? <span className="text-sm text-muted-foreground">{post.title}</span> : <Link className="text-sm text-primary hover:underline" to={`/${(post.scope ?? 'post') === 'page' ? 'pages' : 'posts'}/${post.id}`}>{post.title || ((post.scope ?? 'post') === 'page' ? pt('basliksiz_sayfa') : pt('basliksiz_yazi'))}</Link>}</li>)}
                </ul>
              ) : null}
            </div>
            <div className="space-y-[13px] sm:border-l sm:border-border sm:pl-5">
              <div className="space-y-[5px]"><Label>{pt('klasor')}</Label><Select value={folder || NONE} onValueChange={(value) => setFolder(value === NONE ? '' : value)}><SelectTrigger className="w-full pr-[5px]"><SelectValue /></SelectTrigger><SelectContent position="popper" side="bottom" align="end" avoidCollisions={false} sideOffset={4} className="w-(--radix-select-trigger-width) media-flush-menu [&_span]:truncate"><SelectItem value={NONE}>{pt('klasorsuz')}</SelectItem>{folders.map((f) => <SelectItem key={f.name} value={f.name}>{f.name}</SelectItem>)}</SelectContent></Select></div>
              <div className="space-y-[5px]"><Label>{pt('dosya_adi')}</Label><Input value={name} onChange={(event) => setName(event.target.value)} onBlur={() => commit()} /></div>
              <div className="space-y-[5px]"><Label>{pt('alt_metin')}</Label><Input value={alt} onChange={(event) => setAlt(event.target.value)} onBlur={() => commit()} placeholder={pt("ekran_okuyucular_icin_icerik_aciklamasi")} /></div>
              <div className="space-y-[5px]"><Label>{pt('aciklama_caption')}</Label><Textarea rows={2} value={caption} onChange={(event) => setCaption(event.target.value)} onBlur={() => commit()} className="h-[60px] min-h-[60px]" placeholder={pt("sitede_gorselin_altinda_gorunur")} /></div>
              <div className="space-y-[5px]"><Label>{pt('uzun_aciklama')}</Label><Textarea rows={3} value={description} onChange={(event) => setDescription(event.target.value)} onBlur={() => commit()} className="h-[77px] min-h-[77px]" /></div>
              <div className="space-y-[5px]">
                <Label>{pt('baglanti_url')}</Label>
                <div className="flex gap-2"><Input readOnly value={`/uploads/${item.filename}`} className="font-mono text-xs" /><Button type="button" variant="outline" size="icon" aria-label={pt("baglantiyi_kopyala")} onClick={() => void copyUrl()}><Copy className="size-4" /></Button></div>
              </div>
            </div>
          </div>
        ) : null}
        <DialogFooter className="flex-wrap gap-2 sm:justify-between">
          <AlertDialog>
            <AlertDialogTrigger asChild><Button variant="destructive" type="button"><Trash2 aria-hidden="true" />{pt('sil')}</Button></AlertDialogTrigger>
            <AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('medya_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('dosya_ve_iliskili_medya_kaydi_silinecek_2')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => item && onDelete(item.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent>
          </AlertDialog>
          <div className="flex flex-wrap gap-2">
            {changed() ? <Button type="button" disabled={save.isPending} onClick={() => commit()}>{save.isPending ? 'Kaydediliyor…' : pt('kaydet')}</Button> : null}
            <input ref={replaceInputRef} type="file" accept={REPLACE_ACCEPT[kind]} className="sr-only" onChange={(event) => void replaceFile(event)} />
            <Button variant="outline" type="button" disabled={busy} onClick={() => replaceInputRef.current?.click()}>{replacing ? <Loader2 className="size-4 animate-spin" /> : <RefreshCw className="size-4" />}{pt('md_replace')}</Button>
            {item ? <Button variant="outline" asChild><a href={src} target="_blank" rel="noreferrer"><ExternalLink aria-hidden="true" />{pt('ac')}</a></Button> : null}
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
