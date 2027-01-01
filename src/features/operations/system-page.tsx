import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, Bug, CheckCircle2, DatabaseBackup, Download, FileSearch, RefreshCcw, ShieldCheck, TriangleAlert, Upload, ArrowUpCircle, Sprout, Languages, Wrench, XCircle } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { cn } from '@/lib/utils'
import { pt } from '@/lib/i18n'

type HealthPhp = { version: string; ready: boolean; requirements: Record<string, boolean>; runtime_limits: Record<string, string> }
type HealthMaintenance = { enabled: boolean; message: string; updated_at?: string }
type HealthPreflight = { ok: boolean; checks: Array<{ key: string; label: string; label_code?: string; ok: boolean; detail: string; detail_code?: string }> }
type Rehearsal = { ok: boolean; stamp?: string; mode?: string; tables?: number; inserts?: number; required_missing?: string[]; uploads?: { ok: boolean; mode: string }; scratch_tables?: number; scratch_error?: string }
type LiveReport = { ok: boolean; base_url?: string; checked_at?: string; pages_checked?: number; avg_ms?: number; broken_count?: number; slow_count?: number; broken?: Array<{ url: string; status: number }>; slow?: Array<{ url: string; time_ms: number }>; error?: string }
type Health404 = { path: string; hits: number }
type Health = {
  app_version?: string; schema_version?: string; scheduled?: number
  publication?: string; backup?: string; cron_last?: string
  disk_free?: string; uploads?: string; writable?: string
  translate_provider?: string; newsletter_provider?: string
  base_url?: string; https?: string
  errors?: string[]; missing?: string[]
  php?: HealthPhp
  preflight?: HealthPreflight
  maintenance?: HealthMaintenance
  not_found_top?: Health404[]
  [key: string]: string | number | string[] | HealthPhp | HealthPreflight | HealthMaintenance | Health404[] | boolean | undefined
}

export default function SystemPage() {
  const client = useQueryClient()
  const [rehearsal, setRehearsal] = useState<Rehearsal | null>(null)
  const health = useQuery({ queryKey: ['system-health'], queryFn: () => api.get<{ health: Health }>('sys_health.php').then((r) => r.health) })
  const backups = useQuery({ queryKey: ['backups'], queryFn: () => api.get<{ backups: string[] }>('backups.php?action=list').then((r) => r.backups) })
  const createBackup = useMutation({ mutationFn: () => api.post('backups.php?action=run', {}), onSuccess: () => { toast.success(pt('yedek_olusturuldu')); void client.invalidateQueries({ queryKey: ['backups'] }) }, onError: (error: Error) => toast.error(error.message) })
  const rehearse = useMutation({ mutationFn: () => api.post<{ ok: true; rehearsal: Rehearsal }>('backups.php?action=rehearse', {}), onSuccess: (r) => { setRehearsal(r.rehearsal); toast.success(pt('yedek_provasi_tamam')) }, onError: (error: Error) => toast.error(error.message) })
  const restore = useMutation({ mutationFn: (stamp: string) => api.post('backups.php?action=restore', { stamp, confirm: 'GERI-YUKLE' }), onSuccess: () => toast.success(pt('yedek_geri_yuklendi')), onError: (error: Error) => toast.error(error.message) })
  if (health.isLoading || backups.isLoading) return <PageBody><LoadingState /></PageBody>
  if (health.error || backups.error) return <PageBody><ErrorState error={(health.error ?? backups.error) as Error} retry={() => { void health.refetch(); void backups.refetch() }} /></PageBody>
  const h = health.data
  return (
    <PageBody>
      <PageHeader title={pt("sistem_durumu")} action={<div className="flex flex-wrap gap-2"><Button variant="outline" onClick={() => { void health.refetch(); void backups.refetch() }} disabled={health.isFetching || backups.isFetching}><RefreshCcw aria-hidden="true" />{pt('yenile')}</Button><Button variant="outline" onClick={() => rehearse.mutate()} disabled={rehearse.isPending || (backups.data?.length ?? 0) === 0}><ShieldCheck aria-hidden="true" />{rehearse.isPending ? pt('yukleniyor') : pt('yedek_provasi')}</Button><Button onClick={() => createBackup.mutate()} disabled={createBackup.isPending}><DatabaseBackup aria-hidden="true" />{pt('yedek_olustur')}</Button></div>} />
      <InfoCard h={h} />
      {rehearsal ? <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><ShieldCheck aria-hidden="true" className={cn('size-4', rehearsal.ok ? 'text-emerald-600' : 'text-destructive')} />{pt('yedek_provasi')}</CardTitle></CardHeader><CardContent className="space-y-1 text-sm text-muted-foreground"><p>{rehearsal.ok ? pt('yedek_provasi_basarili') : pt('eksik')} · {rehearsal.stamp} · {rehearsal.mode}{typeof rehearsal.tables === 'number' ? ` · ${rehearsal.tables} tablo` : ''}{typeof rehearsal.inserts === 'number' ? ` · ${rehearsal.inserts} INSERT` : ''}{typeof rehearsal.scratch_tables === 'number' && rehearsal.mode === 'scratch_db' ? pt('sys_scratch_db', { sayi: rehearsal.scratch_tables }) : ''}</p>{rehearsal.scratch_error ? <p className="text-xs">{pt('sys_scratch_failed', { hata: rehearsal.scratch_error })}</p> : null}</CardContent></Card> : null}
      {Array.isArray(h?.missing) && h.missing.length ? <Card className="border-amber-500/40 shadow-none"><CardHeader><CardTitle className="flex items-center gap-2 text-amber-600"><TriangleAlert aria-hidden="true" className="size-4" />{pt('eksik_zorunlu_ayarlar')}</CardTitle></CardHeader><CardContent className="space-y-1">{h.missing.map((item) => <p key={item} className="text-sm text-muted-foreground">• {item}</p>)}</CardContent></Card> : null}
      {Array.isArray(h?.errors) && h.errors.length ? <Card className="border-destructive/30 shadow-none"><CardHeader><CardTitle className="flex items-center gap-2 text-destructive"><TriangleAlert aria-hidden="true" className="size-4" />{pt('son_uygulama_hatalari')}</CardTitle></CardHeader><CardContent className="space-y-2">{h.errors.map((line) => <pre key={line} className="overflow-x-auto whitespace-pre-wrap rounded-md border border-border bg-muted/50 p-2 font-mono text-xs">• {line}</pre>)}</CardContent></Card> : null}
      <div className="grid gap-[13px] sm:grid-cols-2 xl:grid-cols-3">
        <PreflightCard data={h?.preflight} />
        <PhpCard data={h?.php} />
        <NotFoundCard rows={h?.not_found_top} />
        <BackupsCard backups={backups.data ?? []} onRestore={(stamp) => restore.mutate(stamp)} />
      </div>
      <LiveMonitorCard />
      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2"><Wrench aria-hidden="true" className="size-4" />{pt('islem_araclari')}</CardTitle></CardHeader>
        <CardContent className="grid gap-[13px] xl:grid-cols-2">
          <DebugLogCard />
          <TranslateCard />
          <SeedCard />
          <TransferCard />
          <ChannelUpdateCard />
          <UpdateCard />
        </CardContent>
      </Card>
    </PageBody>
  )
}

const infoRows: Array<{ key: string; label: string }> = [
  { key: 'app_version', label: pt('sys_version') },
  { key: 'schema_version', label: pt('sys_schema_version') },
  { key: 'base_url', label: pt('sys_site_url') },
  { key: 'https', label: 'HTTPS' },
  { key: 'publication', label: pt('sys_last_publish') },
  { key: 'cron_last', label: pt('sys_last_cron') },
  { key: 'scheduled', label: pt('sys_scheduled') },
  { key: 'backup', label: pt('sys_last_backup') },
  { key: 'disk_free', label: pt('sys_free_disk') },
  { key: 'uploads', label: pt('sys_uploads') },
  { key: 'writable', label: pt('sys_writable') },
  { key: 'redirects', label: pt('sys_redirects') },
  { key: 'plugins', label: pt('eklentiler') },
  { key: 'translate_provider', label: pt('sys_translate_provider') },
  { key: 'newsletter_provider', label: pt('sys_newsletter_provider') },
  { key: 'content_pages', label: pt('sys_content_pages') },
  { key: 'content_posts', label: pt('sys_content_posts') },
  { key: 'content_categories', label: pt('sys_content_categories') },
  { key: 'content_media', label: pt('sys_content_media') },
]

function systemValue(raw: unknown): string {
  if (raw === true) return pt('evet')
  if (raw === false) return pt('hayir')
  const s = String(raw)
  if (s === 'yok') return pt('sysv_none')
  if (s === 'bilinmiyor') return pt('sysv_unknown')
  if (s === '(eksik)') return pt('sysv_missing_value')
  if (s === 'açık' || s === 'acik') return pt('sysv_on')
  if (s === 'kapalı' || s === 'kapali') return pt('sysv_off')
  if (s === 'tablo yok') return pt('sysv_table_missing')
  return s.replace(/ GB boş$/, ' GB ' + pt('sysv_free')).replace(/:HATA\b/g, ':' + pt('sysv_error'))
}

function InfoCard({ h }: { h?: Health }) {
  if (!h) return null
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle>{pt('sistem_bilgileri')}</CardTitle></CardHeader>
      <CardContent className="grid gap-x-8 gap-y-2 sm:grid-cols-2 xl:grid-cols-3">
        {infoRows.map(({ key, label }) => {
          if (!(key in h)) return null
          const value = h[key]
          if (value === undefined || value === null) return null
          return (
            <div key={key} className="flex items-baseline justify-between gap-3 border-b border-border py-1.5 last:border-0">
              <span className="text-sm text-muted-foreground">{label}</span>
              <span className="min-w-0 truncate text-right text-sm font-medium">{systemValue(value)}</span>
            </div>
          )
        })}
      </CardContent>
    </Card>
  )
}

function PhpCard({ data }: { data?: HealthPhp }) {
  if (!data) return null
  const okAll = data.ready
  return (
    <Card className="shadow-none sm:col-span-2 xl:col-span-1">
      <CardHeader><CardTitle className="flex items-center gap-2"><CheckCircle2 aria-hidden="true" className={cn('size-4', okAll ? 'text-emerald-600' : 'text-destructive')} />{pt('ortam_kontrolleri')}</CardTitle><CardDescription>PHP {data.version} · {okAll ? pt('hazir') : pt('eksik')}</CardDescription></CardHeader>
      <CardContent className="space-y-3">
        <div className="grid grid-cols-1 gap-1">
          {Object.entries(data.requirements).map(([ext, ok]) => (
            <div key={ext} className="flex items-center justify-between gap-2 text-sm">{ok ? <CheckCircle2 aria-hidden="true" className="size-4 text-emerald-600" /> : <XCircle aria-hidden="true" className="size-4 text-destructive" />}<span className="min-w-0 flex-1 flex items-center gap-2"><span className="truncate font-medium capitalize">{ext.replace(/_/g, ' ')}</span><span className="sr-only">{ok ? pt('hazir') : pt('eksik')}</span></span><span aria-hidden="true" className={ok ? 'text-emerald-600' : 'text-destructive'}>{ok ? 'OK' : 'HATA'}</span></div>
          ))}
        </div>
        <div className="grid grid-cols-1 gap-1">
          {Object.entries(data.runtime_limits).map(([key, value]) => (
            <div key={key} className="flex items-center justify-between gap-2 text-sm"><span className="text-muted-foreground">{key.replace(/_/g, ' ')}</span><span className="font-medium">{value}</span></div>
          ))}
        </div>
      </CardContent>
    </Card>
  )
}

function PreflightCard({ data }: { data?: HealthPreflight }) {
  if (!data) return null
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2"><ShieldCheck aria-hidden="true" className={cn('size-4', data.ok ? 'text-emerald-600' : 'text-destructive')} />{pt('ortam_on_kontrolu')}</CardTitle><CardDescription>{data.ok ? pt('hazir') : pt('eksik')}</CardDescription></CardHeader>
      <CardContent className="space-y-2">{data.checks.map((check) => <div key={check.key} className="flex items-start justify-between gap-3 border-b border-border py-1.5 text-sm last:border-0"><div className="min-w-0"><p className="font-medium">{check.label_code ? pt(check.label_code) : check.label}</p><p className="text-xs text-muted-foreground">{check.detail_code ? pt(check.detail_code, { deger: check.detail }) : check.detail}</p></div>{check.ok ? <CheckCircle2 aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-emerald-600" /> : <XCircle aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-destructive" />}</div>)}</CardContent>
    </Card>
  )
}

function LiveMonitorCard() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['live-monitor'], queryFn: () => api.get<{ domain: string; latest: LiveReport | null }>('live_monitor.php') })
  const run = useMutation({
    mutationFn: () => api.post<{ ok: true; report: LiveReport }>('live_monitor.php', { max_urls: 20 }),
    onSuccess: (r) => { toast.success(r.report.ok ? pt('canli_izleme_tamam') : pt('canli_izleme_sorun')); void client.invalidateQueries({ queryKey: ['live-monitor'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  const latest = q.data?.latest
  return (
    <Card className="shadow-none">
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div><CardTitle className="flex items-center gap-2"><Activity aria-hidden="true" className="size-4" />{pt('canli_izleme')}</CardTitle><CardDescription>{pt('canli_izleme_aciklama')}{q.data?.domain ? ` · ${q.data.domain}` : ''}</CardDescription></div>
          <Button size="sm" variant="outline" onClick={() => run.mutate()} disabled={run.isPending || q.isLoading}>{run.isPending ? pt('yukleniyor') : pt('canli_izleme_calistir')}</Button>
        </div>
      </CardHeader>
      <CardContent className="space-y-3">
        {q.isLoading ? <p className="text-sm text-muted-foreground">{pt('yukleniyor')}</p> : !latest ? <p className="text-sm text-muted-foreground">{pt('kayit_yok')}</p> : (
          <>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
              <div className="rounded-md border border-border p-2"><p className="text-xs text-muted-foreground">{pt('kontrol_edilen_sayfa')}</p><p className="text-lg font-semibold">{latest.pages_checked ?? 0}</p></div>
              <div className="rounded-md border border-border p-2"><p className="text-xs text-muted-foreground">{pt('kirik_baglanti')}</p><p className="text-lg font-semibold">{latest.broken_count ?? 0}</p></div>
              <div className="rounded-md border border-border p-2"><p className="text-xs text-muted-foreground">{pt('yavas_sayfa')}</p><p className="text-lg font-semibold">{latest.slow_count ?? 0}</p></div>
              <div className="rounded-md border border-border p-2"><p className="text-xs text-muted-foreground">{pt('ortalama_sure')}</p><p className="text-lg font-semibold">{latest.avg_ms ?? 0} ms</p></div>
            </div>
            <p className="text-xs text-muted-foreground">{latest.checked_at}{latest.ok ? '' : ` · ${pt('canli_izleme_sorun')}`}</p>
            {latest.broken?.length ? <div className="space-y-1">{latest.broken.slice(0, 6).map((item) => <p key={item.url} className="truncate font-mono text-xs text-destructive">{item.status} · {item.url}</p>)}</div> : null}
            {latest.slow?.length ? <div className="space-y-1">{latest.slow.slice(0, 6).map((item) => <p key={item.url} className="truncate font-mono text-xs text-amber-600">{item.time_ms} ms · {item.url}</p>)}</div> : null}
          </>
        )}
      </CardContent>
    </Card>
  )
}

function NotFoundCard({ rows }: { rows?: Health404[] }) {
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2"><FileSearch aria-hidden="true" className="size-4" />{pt('bulunamayan_yollar')}</CardTitle></CardHeader>
      <CardContent className="space-y-1">{!rows || rows.length === 0 ? <p className="text-sm text-muted-foreground">{pt('kayit_yok')}</p> : rows.map((row) => <div key={row.path} className="flex items-center justify-between gap-3 border-b border-border py-1.5 text-sm last:border-0"><span className="min-w-0 truncate font-mono text-xs">{row.path}</span><span className="shrink-0 text-muted-foreground">{row.hits}</span></div>)}</CardContent>
    </Card>
  )
}

function BackupsCard({ backups, onRestore }: { backups: string[]; onRestore: (stamp: string) => void }) {
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle>{pt('yedekler')}</CardTitle></CardHeader>
      <CardContent className="space-y-2">{backups.length ? backups.map((stamp) => (
        <div key={stamp} className="flex items-center justify-between gap-4 rounded-md border border-border p-3"><span className="min-w-0 truncate text-sm" title={stamp}>{stamp}</span><AlertDialog><AlertDialogTrigger asChild><Button variant="outline" size="sm" className="min-h-9 shrink-0" aria-label={`${pt('geri_yukle')}: ${stamp}`}><RefreshCcw aria-hidden="true" />{pt('geri_yukle')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('yedek_geri_yuklensin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('veritabani_secilen_yedekle_degistirilece')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => onRestore(stamp)}>{pt('geri_yukle')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></div>
      )) : <p className="text-sm text-muted-foreground">{pt('yedek_bulunamadi')}</p>}</CardContent>
    </Card>
  )
}

type DebugStatus = { enabled: boolean; path: string; bytes: number; lines: number }
type DebugRow = { ts?: string; channel?: string; message?: string }
function DebugLogCard() {
  const client = useQueryClient()
  const debug = useQuery({ queryKey: ['debug-log'], queryFn: () => api.get<{ status: DebugStatus; lines: string[] }>('debug_log.php?n=200'), refetchInterval: 10000 })
  const clear = useMutation({ mutationFn: () => api.post<{ status: DebugStatus }>('debug_log.php', { action: 'clear' }), onSuccess: () => { toast.success(pt('tanilama_kaydi_temizlendi')); void client.invalidateQueries({ queryKey: ['debug-log'] }) }, onError: (error: Error) => toast.error(error.message) })
  const rows: DebugRow[] = (debug.data?.lines ?? []).map((line) => { try { return JSON.parse(line) as DebugRow } catch { return { message: line } } }).reverse()
  return <Card className="shadow-none"><CardHeader><div className="flex flex-wrap items-center justify-between gap-2"><CardTitle className="flex items-center gap-2"><Bug aria-hidden="true" className="size-4" />{pt('tanilama_kaydi')}</CardTitle><div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => void debug.refetch()} disabled={debug.isFetching}><RefreshCcw aria-hidden="true" />{pt('yenile')}</Button><Button variant="outline" size="sm" onClick={() => clear.mutate()} disabled={clear.isPending || (debug.data?.status.lines ?? 0) === 0}>{pt('temizle_2')}</Button></div></div></CardHeader><CardContent className="space-y-2">{debug.isLoading ? <p className="text-sm text-muted-foreground">{pt('yukleniyor')}</p> : !debug.data?.status.enabled ? <p className="text-sm text-muted-foreground">{pt('tanilama_kapali_acmak_icin_sunucuda')}<code>HAYOS_DEBUG=1</code>{pt('ortam_degiskenini_verin_ardindan_basaris')}</p> : rows.length === 0 ? <p className="text-sm text-muted-foreground">{pt('kayit_yok')} ({debug.data?.status.path})</p> : <pre className="max-h-80 overflow-auto rounded-md border border-border bg-muted/50 p-3 font-mono text-xs leading-5">{rows.map((row, index) => <div key={index}><span className="text-muted-foreground">{row.ts ?? ''}</span> <span className="text-primary">[{row.channel ?? '?'}]</span> {row.message ?? ''}</div>)}</pre>}</CardContent></Card>
}

type TransferCounts = Record<string, { insert: number; skip: number }>
const siteLangOptions = () => [['en', pt('ingilizce')], ['ar', pt('arapca')], ['es', pt('ispanyolca')], ['fr', pt('fransizca')], ['it', pt('italyanca')], ['de', pt('sys_lang_de')], ['pt', pt('sys_lang_pt')], ['ru', pt('rusca')]] as const

type SiteTranslateReport = { translated: number; skipped: number; failed: string[]; quota_hit: boolean }

function TranslateCard() {
  const [lang, setLang] = useState<string>('en')
  const [summary, setSummary] = useState<string | null>(null)
  const run = useMutation({
    mutationFn: (publish: boolean) => api.post<{ lang: string; report: SiteTranslateReport }>('post_translate_auto.php', { action: 'site', lang, publish }),
    onSuccess: (data) => {
      const rep = data.report
      setSummary(`${pt('sys_translated_summary', { dil: data.lang, cevrilen: rep.translated, atlanan: rep.skipped })}${rep.quota_hit ? pt('gunluk_kota_doldu_kalan_yarin_devam_eder') : ''}${rep.failed.length ? `${pt('sys_error_prefix')}${rep.failed.join(', ')}` : ''}`)
      toast.success(pt('site_cevirisi_tamamlandi'))
    },
    onError: (error: Error) => toast.error(error.message),
  })
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Languages aria-hidden="true" className="size-4" />{pt('site_cevirisi')}</CardTitle></CardHeader><CardContent className="space-y-3"><p className="text-sm text-muted-foreground">{pt('tek_tusla_yayindaki_tum_yazi_ve_sayfalar')}</p><div className="space-y-2"><Label htmlFor="tr-lang">{pt('hedef_dil')}</Label><select id="tr-lang" value={lang} onChange={(event) => setLang(event.target.value)} className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs">{siteLangOptions().map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></div><div><AlertDialog><AlertDialogTrigger asChild><Button size="sm" disabled={run.isPending}><Languages aria-hidden="true" />{run.isPending ? pt('cevriliyor') : pt('siteyi_cevir_ve_yayinla')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('site_cevrilip_yayinlansin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('tum_yazi_ve_sayfalar_makine_cevirisiyle')}{siteLangOptions().find(([value]) => value === lang)?.[1]}{pt('diline_cevrilip_yayinlanir_gozden_geciri')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => run.mutate(true)}>{pt('evet_cevir')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></div>{summary ? <p className="text-sm text-muted-foreground">{summary}</p> : null}</CardContent></Card>
}

function SeedCard() {
  const client = useQueryClient()
  const [armed, setArmed] = useState(false)
  const seed = useMutation({ mutationFn: () => api.post<{ seeded: number }>('seed.php', {}), onSuccess: (r) => { toast.success(pt('demo_profili_yuklendi_sayi', { sayi: r.seeded })); setArmed(false); void client.invalidateQueries({ queryKey: ['system-health'] }) }, onError: (error: Error) => { toast.error(error.message); setArmed(false) } })
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Sprout aria-hidden="true" className="size-4" />{pt('site_profili')}</CardTitle></CardHeader><CardContent className="space-y-2"><p className="text-sm text-muted-foreground">{pt('bos_kurulumu_ornek_icerikle_doldurur_2_d')}</p>{armed ? <div className="flex gap-2"><Button variant="destructive" size="sm" onClick={() => seed.mutate()} disabled={seed.isPending}>{pt('evet_yukle')}</Button><Button variant="outline" size="sm" onClick={() => setArmed(false)}>{pt('vazgec')}</Button></div> : <Button variant="outline" size="sm" onClick={() => setArmed(true)}>{pt('demo_profilini_yukle')}</Button>}</CardContent></Card>
}

function TransferCard() {
  const [file, setFile] = useState<File | null>(null)
  const [sourceUrl, setSourceUrl] = useState('')
  const [preview, setPreview] = useState<TransferCounts | null>(null)
  const [warnings, setWarnings] = useState<string[]>([])
  const send = useMutation({
    mutationFn: (action: 'preview' | 'import') => {
      const form = new FormData()
      form.append('action', action)
      if (file) form.append('transfer', file)
      if (sourceUrl.trim() !== '') form.append('source_url', sourceUrl.trim())
      return api.upload<{ counts: TransferCounts; warnings?: string[]; theme_capture?: { ok: boolean; slug?: string; name?: string }; visual_diff?: { ok?: boolean; pass?: boolean; skipped?: boolean; changed_pct?: number; mean_abs?: number[]; error?: string } }>('transfer_import.php', form)
    },
    onSuccess: (data, action) => {
      setWarnings(Array.isArray(data.warnings) ? data.warnings : [])
      if (action === 'preview') { setPreview(data.counts); return }
      const added = Object.values(data.counts).reduce((n, c) => n + c.insert, 0)
      toast.success(pt('added_kayit_ice_aktarildi', { added }))
      setPreview(null); setFile(null)
      if (data.theme_capture?.ok) toast.success(pt('tema_otomatik_yakalandi'))
      if (data.visual_diff && !data.visual_diff.skipped) {
        if (data.visual_diff.pass) toast.success(pt('pixel_diff_gecti'))
        else toast.error(pt('pixel_diff_kaldi'))
      }
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const summary = preview ? Object.entries(preview).filter(([, c]) => c.insert + c.skip > 0).map(([k, c]) => pt('aktarim_ozet_satir', { ad: k, eklenen: c.insert, atlanan: c.skip })).join(' · ') : ''
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Upload aria-hidden="true" className="size-4" />{pt('icerik_aktarimi')}</CardTitle></CardHeader><CardContent className="space-y-3"><p className="text-sm text-muted-foreground">{pt('yazi_sayfa_kategori_menu_ve_medya_bilgis')}</p><div className="space-y-1.5"><Label htmlFor="transfer-source-url">{pt('kaynak_site_adresi_istege_bagli')}</Label><Input id="transfer-source-url" type="url" value={sourceUrl} onChange={(event) => setSourceUrl(event.target.value)} placeholder="https://ornek.com/" autoComplete="off" /><p className="text-xs text-muted-foreground">{pt('tema_otomatik_yakalanacak')}</p></div><div className="flex flex-wrap items-center gap-2"><Button variant="outline" size="sm" asChild><a href="/admin/api/transfer_export.php"><Download aria-hidden="true" />{pt('disari_aktar')}</a></Button><label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-input bg-background px-3 py-1.5 text-sm font-medium"><Upload aria-hidden="true" className="size-4" />{file ? file.name : pt('dosya_sec')}<input type="file" accept=".json,.xml,application/json,application/xml,text/xml" className="sr-only" onChange={(event) => { setFile(event.target.files?.[0] ?? null); setPreview(null); setWarnings([]) }} /></label><Button variant="outline" size="sm" onClick={() => send.mutate('preview')} disabled={!file || send.isPending}>{pt('onizle')}</Button>{preview ? <Button size="sm" onClick={() => send.mutate('import')} disabled={send.isPending}>{pt('ice_aktar')}</Button> : null}</div>{summary ? <p className="text-sm text-muted-foreground">{summary}</p> : null}{warnings.length > 0 ? <ul className="space-y-1 text-xs text-muted-foreground">{warnings.map((w) => <li key={w}>• {w}</li>)}</ul> : null}</CardContent></Card>
}

type UpdateResult = { version: string; steps: string[]; db_backup: string }
function UpdateCard() {
  const [zipUrl, setZipUrl] = useState('')
  const [sha, setSha] = useState('')
  const [result, setResult] = useState<UpdateResult | null>(null)
  const apply = useMutation({
    mutationFn: () => api.post<UpdateResult>('update_apply.php', { zip_url: zipUrl.trim(), sha256: sha.trim() === '' ? undefined : sha.trim() }),
    onSuccess: (data) => { setResult(data); toast.success(pt('surume_guncellendi', { surum: data.version })) },
    onError: (error: Error) => toast.error(error.message),
  })
  const urlOk = zipUrl.trim().startsWith('https://')
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><ArrowUpCircle aria-hidden="true" className="size-4" />{pt('guncelleme')}</CardTitle></CardHeader><CardContent className="space-y-3"><p className="text-sm text-muted-foreground">{pt('release_zip_adresini_yapistirin_orn_gith')}<span className="font-mono text-xs">hayos-vX.Y.Z.zip</span>{pt('once_veritabani_yedegi_alinir_dosyalar_k')}</p><div className="space-y-2"><Label htmlFor="upd-url">{pt('zip_adresi_https')}</Label><Input id="upd-url" value={zipUrl} onChange={(event) => setZipUrl(event.target.value)} placeholder="https://…/hayos-v1.0.0.zip" autoComplete="off" /></div><div className="space-y-2"><Label htmlFor="upd-sha">{pt('sha_256_onerilir')}</Label><Input id="upd-sha" value={sha} onChange={(event) => setSha(event.target.value.replace(/[^a-fA-F0-9]/g, ''))} placeholder={pt("64_karakter_hex")} autoComplete="off" className="font-mono text-xs" /></div><div><AlertDialog><AlertDialogTrigger asChild><Button size="sm" disabled={!urlOk || apply.isPending}><ArrowUpCircle aria-hidden="true" />{pt('guncellemeyi_uygula')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('guncelleme_uygulansin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('site_kisa_sureli_bakim_moduna_alinir_onc')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => apply.mutate()}>{pt('evet_uygula')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></div>{result ? <p className="text-sm text-muted-foreground">{pt('sys_result_line', { surum: result.version, adimlar: result.steps.join(' → '), yedek: result.db_backup })}</p> : null}</CardContent></Card>
}


type ChannelConfig = { feed_url: string; channel: string; public_key: string }
type ChannelRelease = { version: string; channel: string; released_at: string; notes: string; zip_url: string; sha256: string; size: number; signed: boolean }
type ChannelCheck = { ok: true; checked_at: string; current: string; channel: string; update_available: boolean; release: ChannelRelease | null }
type ChannelHistoryItem = { version: string; from?: string; at: string; channel?: string; steps?: string[] }
type ChannelData = { ok: true; current: string; config: ChannelConfig; last_check: ChannelCheck | null; history: ChannelHistoryItem[] }

function ChannelUpdateCard() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['update-channel'], queryFn: () => api.get<ChannelData>('update_channel.php') })
  const [form, setForm] = useState<ChannelConfig | null>(null)
  useEffect(() => {
    if (q.data?.config && form === null) setForm(q.data.config)
  }, [q.data, form])
  const ready = Boolean(form)
  const invalidate = () => void client.invalidateQueries({ queryKey: ['update-channel'] })
  const save = useMutation({
    mutationFn: () => api.post<{ ok: true; config: ChannelConfig }>('update_channel.php', { action: 'save', ...(form ?? {}) }),
    onSuccess: () => { toast.success(pt('sys_channel_saved')); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const check = useMutation({
    mutationFn: () => api.post<{ ok: true; result: ChannelCheck }>('update_channel.php', { action: 'check' }),
    onSuccess: (res) => {
      toast.success(res.result.update_available ? pt('sys_new_version', { surum: res.result.release?.version ?? '?' }) : pt('sys_up_to_date'))
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const apply = useMutation({
    mutationFn: () => api.post<{ ok: true; version: string; steps: string[]; db_backup: string }>('update_channel.php', { action: 'apply' }),
    onSuccess: (res) => { toast.success(pt('sys_installed_toast', { surum: res.version })); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  if (q.isLoading || !q.data || !form) return null
  const last = q.data.last_check
  const rel = last?.release ?? null
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2"><RefreshCcw aria-hidden="true" className="size-4" />{pt('sys_channel_title')}</CardTitle></CardHeader>
      <CardContent className="space-y-3">
        <p className="text-sm text-muted-foreground">{pt('sys_channel_intro')}</p>
        <div className="grid gap-2">
          <Label htmlFor="upd-feed">{pt('sys_feed_url')}</Label>
          <Input id="upd-feed" value={form.feed_url} placeholder="https://dl.ornek.com/feed.json" onChange={(e) => setForm((f) => f ? { ...f, feed_url: e.target.value } : f)} />
        </div>
        <div className="grid gap-2">
          <Label htmlFor="upd-channel">{pt('sys_channel_label')}</Label>
          <select id="upd-channel" value={form.channel} onChange={(e) => setForm((f) => f ? { ...f, channel: e.target.value } : f)} className="rounded-md border border-input bg-background px-3 py-2 text-sm">
            <option value="stable">{pt('sys_channel_stable')}</option>
            <option value="beta">{pt('sys_channel_beta')}</option>
          </select>
        </div>
        <div className="grid gap-2">
          <Label htmlFor="upd-key">{pt('sys_public_key')}</Label>
          <textarea id="upd-key" rows={2} value={form.public_key} placeholder="base64..." onChange={(e) => setForm((f) => f ? { ...f, public_key: e.target.value } : f)} className="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs" />
          <p className="text-xs text-muted-foreground">{pt('sys_public_key_note')}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button size="sm" variant="outline" onClick={() => save.mutate()} disabled={!ready || save.isPending}>{save.isPending ? pt('store_saving') : pt('kaydet')}</Button>
          <Button size="sm" onClick={() => check.mutate()} disabled={check.isPending || form.feed_url.trim() === '' || form.public_key.trim() === ''}>{check.isPending ? pt('sys_checking') : pt('sys_check')}</Button>
        </div>
        <p className="text-xs text-muted-foreground">{pt('sys_current_version', { surum: q.data.current })}{last ? pt('sys_last_check', { tarih: last.checked_at }) : pt('sys_never_checked')}</p>
        {last && rel ? (
          <div className="rounded-lg border border-emerald-500/40 bg-emerald-500/5 p-3">
            <p className="text-sm font-medium">{pt('sys_new_version_line', { surum: rel.version })} <span className="text-xs font-normal text-muted-foreground">({rel.channel}{rel.released_at ? ` · ${rel.released_at}` : ''})</span></p>
            {rel.notes ? <p className="mt-1 whitespace-pre-line text-sm text-muted-foreground">{rel.notes}</p> : null}
            <p className="mt-2 text-xs text-muted-foreground">SHA-256: <code>{rel.sha256.slice(0, 16)}…</code>{pt('sys_signature_ok')}</p>
            <div className="mt-3">
              <AlertDialog>
                <AlertDialogTrigger asChild>
                  <Button size="sm" disabled={apply.isPending}>{pt('sys_apply_update')}</Button>
                </AlertDialogTrigger>
                <AlertDialogContent>
                  <AlertDialogHeader>
                    <AlertDialogTitle>{pt('sys_apply_q')}</AlertDialogTitle>
                    <AlertDialogDescription>{pt('sys_apply_desc', { surum: rel.version })}</AlertDialogDescription>
                  </AlertDialogHeader>
                  <AlertDialogFooter>
                    <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                    <AlertDialogAction onClick={() => apply.mutate()} disabled={apply.isPending}>{apply.isPending ? pt('sys_applying') : pt('uygula')}</AlertDialogAction>
                  </AlertDialogFooter>
                </AlertDialogContent>
              </AlertDialog>
            </div>
          </div>
        ) : last ? (
          <p className="text-sm text-emerald-600">{pt('sys_current')}</p>
        ) : null}
        {q.data.history.length > 0 ? (
          <div className="space-y-1">
            <p className="text-xs font-medium text-muted-foreground">{pt('sys_recent')}</p>
            {q.data.history.slice(0, 3).map((h, i) => (
              <p key={`${h.at}-${i}`} className="text-xs text-muted-foreground">v{h.from ?? '?'} → v{h.version} · {h.at}</p>
            ))}
          </div>
        ) : null}
      </CardContent>
    </Card>
  )
}
