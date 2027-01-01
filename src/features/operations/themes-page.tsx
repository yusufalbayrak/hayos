import { ChangeEvent, DragEvent, useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertCircle, Clipboard, DatabaseBackup, FilePlus2, LoaderCircle, Repeat2, RotateCcw, Sparkles, Upload, X } from 'lucide-react'
import { ApiError, api, type ExistingTheme } from '@/lib/api/client'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { THEME_CHECKLIST_PROMPT, THEME_CONTRACT_JSON, THEME_CONTRACT_VERSION, THEME_LLMS_TEXT, THEME_MIGRATION_PROMPT, THEME_ROADMAP_PROMPT } from '@/features/operations/themes-prompts'
import { ThemesGallery, type InstalledTheme } from '@/features/operations/themes-gallery'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { Textarea } from '@/components/ui/textarea'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type Theme = InstalledTheme

type ThemeBackup = { app: string; schema_version: number; exported_at: string; theme: { slug: string; name: string; version: string; description: string; engine: string; manifest_json: string }; blocks: { role: string; content: string; checksum: string }[]; files: { path: string; content: string }[] }

// Sunucu sınırı (ThemeValidator::MAX_ZIP_BYTES) ile birebir: 10 MB.
const MAX_THEME_ZIP_BYTES = 10 * 1024 * 1024

export default function ThemesPage() {
  const [preview, setPreview] = useState<Theme | null>(null)
  const [aiOpen, setAiOpen] = useState(false)
  const [importOpen, setImportOpen] = useState(false)
  const [uploadIssues, setUploadIssues] = useState<string[] | null>(null)
  const [activateError, setActivateError] = useState<string | null>(null)
  const fileRef = useRef<HTMLInputElement | null>(null)
  const dragCount = useRef(0)
  const [dragOver, setDragOver] = useState(false)
  const pendingFile = useRef<File | null>(null)
  const [pendingReplace, setPendingReplace] = useState<ExistingTheme | null>(null)
  const client = useQueryClient()
  const themes = useQuery({ queryKey: ['themes'], queryFn: () => api.get<{ themes: Theme[]; can_rollback: boolean }>('themes_list.php') })
  const activate = useMutation({
    mutationFn: (theme: Theme) => api.post('themes_activate.php', { slug: theme.slug, version: theme.version }),
    onMutate: () => setActivateError(null),
    onSuccess: () => { setActivateError(null); toast.success(pt('tema_yayinlandi')); void client.invalidateQueries({ queryKey: ['themes'] }); void client.invalidateQueries({ queryKey: ['themes-gallery'] }) },
    onError: (error: Error) => { setActivateError(error.message); toast.error(error.message) },
  })
  const remove = useMutation({ mutationFn: (id: number) => api.post('themes_delete.php', { id }), onSuccess: () => { toast.success('Tema silindi.'); void client.invalidateQueries({ queryKey: ['themes'] }); void client.invalidateQueries({ queryKey: ['themes-gallery'] }) }, onError: (error: Error) => toast.error(error.message) })
  const rollback = useMutation({ mutationFn: () => api.post('themes_rollback.php', {}), onSuccess: () => { toast.success(pt('onceki_tema_geri_yuklendi')); void client.invalidateQueries({ queryKey: ['themes'] }) }, onError: (error: Error) => toast.error(error.message) })
  // replace=1: ayni slug+version uzerine yaz. Onceki surum sunucuda yedeklenir
  // ve DB satiri guncellenir (aktif temada id korunur).
  const upload = useMutation({
    mutationFn: ({ file, replace }: { file: File; replace?: boolean }) => {
      const data = new FormData()
      data.set('theme_zip', file)
      if (replace) data.set('replace', '1')
      return api.upload<{ theme?: { warnings?: { code: string; message: string }[] }; replaced?: boolean }>('themes_upload.php', data)
    },
    onSuccess: (result) => {
      setUploadIssues(null)
      const warnings = result.theme?.warnings ?? []
      if (warnings.length > 0) { toast.success(pt('tema_yuklendi_uyari', { sayi: warnings.length })); for (const warning of warnings.slice(0, 4)) toast.warning(warning.message) }
      else toast.success(pt('tema_dogrulandi_ve_yuklendi'))
      void client.invalidateQueries({ queryKey: ['themes'] })
    },
    onError: (error: Error) => {
      // 409 ayni surum: kullaniciya "degistir" secenegi sun (eski surum
      // sessizce duruyordu, kullanici ne oldugunu anlamiyordu).
      if (error instanceof ApiError && error.code === 'THEME_EXISTS' && pendingFile.current) {
        setPendingReplace(error.existing ?? null)
        return
      }
      const issues = error instanceof ApiError ? (error.issues ?? []) : []
      setUploadIssues(issues.length > 0 ? issues : [error.message])
      toast.error(error.message)
    },
  })
  function confirmReplace(): void {
    const file = pendingFile.current
    if (!file) return
    setPendingReplace(null)
    pendingFile.current = null
    upload.mutate({ file, replace: true })
  }
  const activeTheme = themes.data?.themes.find((theme) => theme.is_active) ?? null
  const backup = useMutation({
    mutationFn: async () => {
      if (!activeTheme) throw new Error(pt('yedek_tema_yok'))
      const result = await api.get<{ export: ThemeBackup }>(`themes_export.php?id=${activeTheme.id}`)
      const blob = new Blob([JSON.stringify(result.export, null, 2)], { type: 'application/json' })
      const url = URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url
      a.download = `hayos-theme-${activeTheme.slug}-${new Date().toISOString().slice(0, 10)}.json`
      a.click()
      URL.revokeObjectURL(url)
    },
    onSuccess: () => toast.success(pt('yedek_indirildi')),
    onError: (error: Error) => toast.error(error.message),
  })
  function openFileDialog(): void {
    // NOT: value sıfırlama input'un kendi onClick'inde yapılır (Vazgeç
    // durumunda da tutarlı kalır). Input ekran dışında gerçek kutuyla durur;
    // dosya diyaloğu sorun çıkarırsa sürükle-bırak alternatifi vardır.
    fileRef.current?.click()
  }
  function handleZipFile(file: File | null | undefined): void {
    if (!file) return
    if (!file.name.toLowerCase().endsWith('.zip')) {
      const message = pt('yalnizca_zip_uzantili_tema_paketi_yukley')
      setUploadIssues([message])
      toast.error(message)
      return
    }
    if (file.size > MAX_THEME_ZIP_BYTES) {
      const message = pt('dosya_cok_buyuk_boyut', { boyut: (file.size / 1048576).toFixed(1) })
      setUploadIssues([message])
      toast.error(message)
      return
    }
    setUploadIssues(null)
    pendingFile.current = file
    upload.mutate({ file })
  }
  function selectFile(event: ChangeEvent<HTMLInputElement>): void {
    handleZipFile(event.target.files?.[0])
  }
  function onDropZoneDragEnter(event: DragEvent<HTMLDivElement>): void {
    event.preventDefault()
    dragCount.current++
    setDragOver(true)
  }
  function onDropZoneDragOver(event: DragEvent<HTMLDivElement>): void {
    event.preventDefault()
    event.dataTransfer.dropEffect = 'copy'
  }
  function onDropZoneDragLeave(): void {
    dragCount.current = Math.max(0, dragCount.current - 1)
    if (dragCount.current === 0) setDragOver(false)
  }
  function onDropZoneDrop(event: DragEvent<HTMLDivElement>): void {
    event.preventDefault()
    dragCount.current = 0
    setDragOver(false)
    handleZipFile(event.dataTransfer.files?.[0])
  }
  if (themes.isLoading) return <PageBody><LoadingState /></PageBody>; if (themes.error) return <PageBody><ErrorState error={themes.error} retry={() => void themes.refetch()} /></PageBody>
  return <PageBody><PageHeader className="shrink-0" title="Temalar" action={<div className="flex flex-wrap items-center gap-2"><Button variant="outline" onClick={() => setAiOpen(true)}><Sparkles aria-hidden="true" />{pt('ai_promptlari')}</Button><Button variant="outline" onClick={() => backup.mutate()} disabled={!activeTheme || backup.isPending}><DatabaseBackup aria-hidden="true" />{backup.isPending ? pt('yedek_alinirken') : pt('tema_veri_yedegi')}</Button><Button variant="outline" onClick={() => setImportOpen(true)}><Upload aria-hidden="true" />{pt('yedekten_geriyukle')}</Button><AlertDialog><AlertDialogTrigger asChild><Button variant="outline" disabled={!themes.data?.can_rollback || rollback.isPending}><RotateCcw aria-hidden="true" />{pt('geri_al')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('onceki_tema_geri_getirilsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('etkin_tema_bir_onceki_guvenli_surume_don')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => rollback.mutate()}>{pt('geri_al')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog><Button onClick={openFileDialog} disabled={upload.isPending}><Upload aria-hidden="true" />{upload.isPending ? pt('yukleniyor') : pt('tema_yukle')}</Button><input ref={fileRef} className="fixed top-0 left-[-9999px] h-px w-px opacity-0" type="file" accept=".zip,.html" onClick={(event) => { event.currentTarget.value = '' }} onChange={selectFile} tabIndex={-1} aria-hidden="true" /></div>} /><div onDragEnter={onDropZoneDragEnter} onDragOver={onDropZoneDragOver} onDragLeave={onDropZoneDragLeave} onDrop={onDropZoneDrop} className="flex flex-col gap-[13px]"><ThemesGallery installedThemes={themes.data?.themes ?? []} onPreview={setPreview} onActivate={(theme) => activate.mutate(theme)} onDelete={(id) => remove.mutate(id)} activatePendingId={activate.isPending ? (activate.variables?.id ?? null) : null} deletePendingId={remove.isPending ? (remove.variables ?? null) : null} />{uploadIssues ? <div role="alert" className="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm"><div className="flex items-start justify-between gap-3"><p className="flex items-center gap-2 font-medium text-destructive"><AlertCircle className="size-4" />{pt('tema_yuklenemedi')}</p><Button variant="ghost" size="icon" className="size-7 shrink-0" aria-label={pt("yukleme_hatasini_kapat")} onClick={() => setUploadIssues(null)}><X className="size-4" /></Button></div><ul className="mt-2 list-disc space-y-1 pl-5 text-muted-foreground">{uploadIssues.slice(0, 8).map((issue, index) => <li key={`${index}-${issue.slice(0, 24)}`}>{issue}</li>)}</ul></div> : null}{activateError ? <div role="alert" className="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm"><div className="flex items-start justify-between gap-3"><p className="flex items-center gap-2 font-medium text-destructive"><AlertCircle className="size-4" />{pt('tema_yayinlanamadi')}</p><Button variant="ghost" size="icon" className="size-7 shrink-0" aria-label={pt("yayinlama_hatasini_kapat")} onClick={() => setActivateError(null)}><X className="size-4" /></Button></div><p className="mt-2 text-muted-foreground">{activateError}</p></div> : null}<AlertDialog open={pendingReplace !== null} onOpenChange={(open) => { if (!open) { setPendingReplace(null); pendingFile.current = null } }}><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>Bu surum zaten yuklu</AlertDialogTitle><AlertDialogDescription>{pendingReplace ? `${pendingReplace.name} v${pendingReplace.version}${pendingReplace.installed_at ? ` (${pendingReplace.installed_at})` : ''} kurulu. Ayni surumun uzerine yazilsin mi?` : 'Ayni slug ve surum zaten kurulu. Uzerine yazilsin mi?'} Mevcut dosyalar sunucuda yedeklenir; yukleme basarisiz olursa geri yuklenir.</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={confirmReplace}>Degistir ve yukle</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog><PreviewDialog theme={preview} onClose={() => setPreview(null)} /><PromptDialog open={aiOpen} onOpenChange={setAiOpen} /><ImportDialog open={importOpen} onOpenChange={setImportOpen} themes={themes.data?.themes ?? []} /></div>{dragOver ? <div className="pointer-events-none fixed inset-0 z-50 flex items-center justify-center bg-background/80 p-6"><div className="rounded-xl border-2 border-dashed border-primary bg-card p-8 text-center shadow-lg"><p className="flex items-center justify-center gap-2 text-lg font-medium"><Upload className="size-5 text-primary" aria-hidden="true" />{pt('zip_dosyasini_birakin')}</p><p className="mt-1 text-sm text-muted-foreground">{pt('tema_paketi_otomatik_dogrulanip_yuklenec')}</p></div></div> : null}</PageBody>
}
const DEVICE_WIDTHS = { desktop: 1280, tablet: 768, mobile: 375 } as const
function PreviewDialog({ theme, onClose }: { theme: Theme | null; onClose: () => void }) {
  const [mode, setMode] = useState<'desktop' | 'tablet' | 'mobile'>('desktop')
  const [pvToken, setPvToken] = useState<string | null>(null)
  useEffect(() => {
    if (!theme) { setPvToken(null); return }
    let cancelled = false
    api.post<{ token: string }>('themes_preview.php', { slug: theme.slug, version: theme.version })
      .then((result) => { if (!cancelled) setPvToken(result.token) })
      .catch(() => { if (!cancelled) setPvToken(null) })
    return () => { cancelled = true }
  }, [theme])
  const wrapRef = useRef<HTMLDivElement>(null)
  const roRef = useRef<ResizeObserver | null>(null)
  const [wrapWidth, setWrapWidth] = useState(0)
  const [wrapHeight, setWrapHeight] = useState(0)
  // Olcum geri-cagrimli ref ile: portal icerigi gec monte oldugunda effect
  // ref'i bos yakalayip bir daha denemezdi; baglanma aninda olculur ve
  // pencere/dialog boyut degisiminde yeniden olculur (bayat olcek onlenir).
  const attachWrap = (el: HTMLDivElement | null) => {
    wrapRef.current = el
    roRef.current?.disconnect()
    roRef.current = null
    if (!el) return
    setWrapWidth(el.clientWidth)
    setWrapHeight(el.clientHeight)
    const ro = new ResizeObserver(() => {
      setWrapWidth(el.clientWidth)
      setWrapHeight(el.clientHeight)
    })
    ro.observe(el)
    roRef.current = ro
  }
  useEffect(() => () => roRef.current?.disconnect(), [])
  const deviceWidth = DEVICE_WIDTHS[mode]
  const scale = wrapWidth > 0 ? Math.min(1, wrapWidth / deviceWidth) : 1
  // Onizleme alaninin (kapsayicinin) yuksekligi doldugu icin altta beyaz
  // bosluk kalmaz; cerceve icinde sayfa kendisi kayar.
  const frameVisualHeight = wrapHeight > 0 ? wrapHeight : 600
  const frameStyle = { width: deviceWidth, height: `calc(${String(frameVisualHeight)}px / ${scale})`, transform: `translateX(-50%) scale(${scale})`, transformOrigin: 'top center', border: 0, display: 'block' } as const
  // eslint-disable-next-line no-restricted-syntax -- cihaz cercevesi olcegi dinamik px, tokenla ifade edilemez
  return <Dialog open={Boolean(theme)} onOpenChange={(open) => { if (!open) onClose() }}><DialogContent className="h-[750px] w-[1000px] max-h-[calc(100dvh_-_2rem)] max-w-[calc(100%_-_2rem)] sm:max-w-[calc(100%_-_2rem)] overflow-hidden flex flex-col"><DialogHeader className="shrink-0"><DialogTitle>{pt('tg_gallery_preview_title', { ad: theme?.name || pt('tema') })}</DialogTitle></DialogHeader><div className="flex gap-2 border-b border-border bg-background pb-3 pt-1 shrink-0"><Button variant={mode === 'desktop' ? 'default' : 'outline'} size="sm" onClick={() => setMode('desktop')}>{pt('masaustu_1280')}</Button><Button variant={mode === 'tablet' ? 'default' : 'outline'} size="sm" onClick={() => setMode('tablet')}>Tablet (768)</Button><Button variant={mode === 'mobile' ? 'default' : 'outline'} size="sm" onClick={() => setMode('mobile')}>Mobil (375)</Button></div>    <div ref={attachWrap} className="relative flex-1 min-h-0 overflow-auto rounded-lg border border-border bg-white">{theme && pvToken ? <iframe title={pt('theme_preview_iframe', { ad: theme.name })} sandbox={theme.scripts_enabled ? 'allow-scripts' : 'allow-same-origin'} width={deviceWidth} style={frameStyle} className="absolute top-0 left-1/2 bg-white" src={`/admin/api/themes_preview.php?theme=${encodeURIComponent(theme.slug)}&version=${encodeURIComponent(theme.version)}&mode=${mode}&t=${pvToken}`} /> : <div className="flex h-full items-center justify-center text-sm text-muted-foreground">{pt('onizleme_hazirlaniyor')}</div>}</div></DialogContent></Dialog>
}

function PromptDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
  const [roadmap, setRoadmap] = useState(THEME_ROADMAP_PROMPT)
  const [migration, setMigration] = useState(THEME_MIGRATION_PROMPT)
  const client = useQueryClient()
  const prompts = useQuery({
    queryKey: ['prompts'],
    queryFn: () => api.get<{ prompts: { roadmap?: string | null; migration?: string | null } }>('prompts.php').then((response) => response.prompts),
    enabled: open,
    staleTime: 60_000,
  })
  // Sunucu artlari (override) varsa sozlesmeden uretilen varsayilanin yerini alir.
  useEffect(() => {
    if (!prompts.data) return
    setRoadmap(prompts.data.roadmap ?? THEME_ROADMAP_PROMPT)
    setMigration(prompts.data.migration ?? THEME_MIGRATION_PROMPT)
  }, [prompts.data, open])
  function copyPrompt(text: string): void {
    navigator.clipboard?.writeText(text).then(
      () => toast.success(pt('prompt_panoya_kopyalandi')),
      () => toast.error(pt('kopyalanamadi_metni_secerek_kopyalayin'))
    )
  }
  function copyLink(path: string): void {
    const url = `${window.location.origin}${path}`
    navigator.clipboard?.writeText(url).then(
      () => toast.success(pt('baglanti_kopyalandi')),
      () => toast.error(pt('kopyalanamadi_metni_secerek_kopyalayin'))
    )
  }
  const save = useMutation({
    mutationFn: () => api.post('prompts.php', { roadmap, migration }),
    onSuccess: () => { toast.success(pt('promptlar_kaydedildi')); void client.invalidateQueries({ queryKey: ['prompts'] }) },
    onError: (error: Error) => { toast.error(error.message) },
  })
  return <Dialog open={open} onOpenChange={onOpenChange}>
    <DialogContent className="sm:max-w-3xl">
      <DialogHeader>
        <DialogTitle>{pt('ai_tema_olusturma_promptlari')}</DialogTitle>
      </DialogHeader>
      <Tabs defaultValue="roadmap" className="min-w-0">
        <div className="-mx-1 min-w-0 max-w-full overflow-x-auto px-1">
          <TabsList className="w-max">
            <TabsTrigger value="roadmap" className="gap-1.5"><FilePlus2 aria-hidden="true" />{pt('sifirdan')}</TabsTrigger>
            <TabsTrigger value="migrate" className="gap-1.5"><Repeat2 aria-hidden="true" />{pt('donustur')}</TabsTrigger>
            <TabsTrigger value="checklist" className="gap-1.5"><Sparkles aria-hidden="true" />{pt('ai_kontrol_listesi')}</TabsTrigger>
            <TabsTrigger value="contract" className="gap-1.5">{pt('tema_sozlesmesi')}</TabsTrigger>
          </TabsList>
        </div>
        <TabsContent value="roadmap">
          <div className="mt-3 overflow-hidden rounded-lg border border-border bg-card">
            <div className="flex items-start justify-between gap-3 border-b border-border bg-muted/30 p-3">
              <p className="text-sm text-muted-foreground">{pt('sifirdan_tema_uret')}</p>
              <Button size="sm" className="shrink-0" onClick={() => copyPrompt(roadmap)}><Clipboard aria-hidden="true" />{pt('kopyala')}</Button>
            </div>
            <Textarea aria-label={pt('prompt_metni')} value={roadmap} onChange={(event) => setRoadmap(event.target.value)} className="max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0" />
          </div>
        </TabsContent>
        <TabsContent value="migrate">
          <div className="mt-3 overflow-hidden rounded-lg border border-border bg-card">
            <div className="flex items-start justify-between gap-3 border-b border-border bg-muted/30 p-3">
              <p className="text-sm text-muted-foreground">{pt('mevcut_html_css_yi_hayos_a_donustur')}</p>
              <Button size="sm" className="shrink-0" onClick={() => copyPrompt(migration)}><Clipboard aria-hidden="true" />{pt('kopyala')}</Button>
            </div>
            <Textarea aria-label={pt('prompt_metni')} value={migration} onChange={(event) => setMigration(event.target.value)} className="max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0" />
          </div>
        </TabsContent>
        <TabsContent value="checklist">
          <div className="mt-3 overflow-hidden rounded-lg border border-border bg-card">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border bg-muted/30 p-3">
              <div className="min-w-0 flex-1">
                <p className="text-sm text-muted-foreground">{pt('ai_kontrol_listesi_aciklama')}</p>
                <p className="mt-1 text-xs text-muted-foreground">{pt('sozlesme_surumu', { surum: String(THEME_CONTRACT_VERSION) })}</p>
              </div>
              <Button size="sm" className="shrink-0" onClick={() => copyPrompt(THEME_CHECKLIST_PROMPT)}><Clipboard aria-hidden="true" />{pt('kopyala')}</Button>
            </div>
            <Textarea readOnly aria-label={pt('ai_kontrol_listesi')} value={THEME_CHECKLIST_PROMPT} className="max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0" />
          </div>
        </TabsContent>
        <TabsContent value="contract">
          <div className="mt-3 overflow-hidden rounded-lg border border-border bg-card">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border bg-muted/30 p-3">
              <div className="min-w-0 flex-1">
                <p className="text-sm text-muted-foreground">{pt('tema_sozlesmesi_aciklama')}</p>
                <p className="mt-1 text-xs text-muted-foreground">{pt('sozlesme_surumu', { surum: String(THEME_CONTRACT_VERSION) })}</p>
              </div>
              <div className="flex shrink-0 flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={() => copyPrompt(THEME_CONTRACT_JSON)}><Clipboard aria-hidden="true" />{pt('json_kopyala')}</Button>
                <Button size="sm" variant="outline" onClick={() => copyPrompt(THEME_LLMS_TEXT)}><Clipboard aria-hidden="true" />{pt('llms_kopyala')}</Button>
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-2 border-b border-border px-3 py-2 text-xs">
              <span className="font-medium text-muted-foreground">{pt('herkese_acik_baglanti')}</span>
              <code className="rounded bg-muted px-1.5 py-0.5">/theme-contract.json</code>
              <Button size="xs" variant="outline" asChild><a href="/theme-contract.json" download="theme-contract.json">{pt('sozlesme_json_indir')}</a></Button>
              <Button size="xs" variant="ghost" onClick={() => copyLink('/theme-contract.json')}>{pt('linki_kopyala')}</Button>
              <code className="rounded bg-muted px-1.5 py-0.5">/llms.txt</code>
              <Button size="xs" variant="ghost" onClick={() => copyLink('/llms.txt')}>{pt('linki_kopyala')}</Button>
              <Button size="xs" variant="ghost" asChild><a href="/theme-example.zip">{pt('ornek_tema_paketi')}</a></Button>
            </div>
            <Textarea readOnly aria-label={pt('tema_sozlesmesi')} value={THEME_CONTRACT_JSON} className="max-h-72 min-h-64 resize-y rounded-none border-0 font-mono text-xs leading-relaxed shadow-none focus-visible:ring-0" />
          </div>
        </TabsContent>
      </Tabs>
      <DialogFooter>
        <Button variant="outline" onClick={() => onOpenChange(false)}>{pt('vazgec')}</Button>
        <Button onClick={() => save.mutate()} disabled={save.isPending}>{save.isPending ? <><LoaderCircle className="size-4 animate-spin" aria-hidden="true" />{pt('kaydediliyor')}</> : pt('kaydet')}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
}

function ImportDialog({ open, onOpenChange, themes }: { open: boolean; onOpenChange: (open: boolean) => void; themes: Theme[] }) {
  const [payload, setPayload] = useState<ThemeBackup | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)
  const [target, setTarget] = useState('')
  const [fileKey, setFileKey] = useState(0)
  const client = useQueryClient()
  function pickFile(file: File | null | undefined): void {
    setFileError(null)
    setPayload(null)
    if (!file) return
    if (!file.name.toLowerCase().endsWith('.json')) { setFileError(pt('yalnizca_json_dosyasi_secin')); return }
    void file.text().then((text) => {
      try {
        const parsed = JSON.parse(text) as ThemeBackup
        if (!parsed || parsed.schema_version !== 1 || typeof parsed?.theme?.slug !== 'string') throw new Error('bad')
        setPayload(parsed)
        setTarget(parsed.theme.slug)
      } catch { setFileError(pt('gecersiz_yedek_dosyasi')) }
    }).catch(() => setFileError(pt('gecersiz_yedek_dosyasi')))
  }
  const save = useMutation({
    mutationFn: () => { if (!payload || !target) throw new Error(pt('gecersiz_yedek_dosyasi')); return api.post<{ imported: { blocks: number; files: number }; publication?: { ok?: boolean; message?: string } }>('themes_import.php', { slug: target, export: payload }) },
    onSuccess: (result) => {
      toast.success(pt('yedek_geriyuklendi', { blok: result.imported.blocks, dosya: result.imported.files }))
      if (result.publication && result.publication.ok === false && result.publication.message) toast.warning(result.publication.message)
      void client.invalidateQueries({ queryKey: ['themes'] })
      onOpenChange(false)
      setPayload(null)
      setFileError(null)
      setFileKey((key) => key + 1)
    },
    onError: (error: Error) => toast.error(error.message),
  })
  return <Dialog open={open} onOpenChange={(next) => { onOpenChange(next); if (!next) { setPayload(null); setFileError(null) } }}><DialogContent className="max-w-md"><DialogHeader><DialogTitle>{pt('yedekten_geriyukle')}</DialogTitle></DialogHeader><div className="space-y-4"><div><p className="mb-1.5 text-xs font-medium text-muted-foreground">{pt('yedek_dosyasi')}</p><input key={fileKey} type="file" accept=".json" onChange={(event) => pickFile(event.target.files?.[0])} className="block w-full text-xs text-muted-foreground file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-xs file:font-medium" />{fileError && <p className="mt-1.5 flex items-center gap-1.5 text-xs text-destructive"><AlertCircle className="size-3.5" />{fileError}</p>}</div><div><p className="mb-1.5 text-xs font-medium text-muted-foreground">{pt('hedef_tema')}</p><select value={target} onChange={(event) => setTarget(event.target.value)} className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-ring" disabled={!payload}>{themes.length === 0 ? <option>{pt('tema_yok')}</option> : themes.map((theme) => <option key={theme.id} value={theme.slug}>{theme.name} (v{theme.version}){theme.is_active ? ' • ' + pt('aktif') : ''}</option>)}</select>{payload && <p className="mt-1.5 text-xs text-muted-foreground">{payload.theme.name} v{payload.theme.version} — {payload.blocks.length} blok, {payload.files.length} dosya</p>}</div></div><DialogFooter><Button variant="outline" onClick={() => onOpenChange(false)}>{pt('vazgec')}</Button><Button onClick={() => save.mutate()} disabled={!payload || !target || save.isPending}>{save.isPending ? <><LoaderCircle className="size-4 animate-spin" aria-hidden="true" />{pt('yukleniyor')}</> : pt('yedekten_geriyukle')}</Button></DialogFooter></DialogContent></Dialog>
}
