import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, RefreshCw, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Progress } from '@/components/ui/progress'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type Engine = string
type GeoPrompt = { id: number; prompt: string; text: string; category: string; active: boolean }
type GeoRun = { id: number; prompt_id: number; period: string; engine: string; mentioned: boolean; source_url: string; note: string; recorded_at: string }
type GeoStats = {
  prompts: number
  active: number
  runs: number
  mentioned_prompts: number
  coverage: number
  open_prompts?: number
  open_asked?: number
  open_mentioned?: number
  open_rate?: number
  branded_asked?: number
  branded_mentioned?: number
  cited_runs?: number
  cite_rate?: number
  visibility_score?: number
  sources: { url: string; count: number }[]
}
type GeoAuto = {
  enabled: boolean
  interval_days: number
  last_run: number | null
  next_run: number | null
  last_result: { at?: string; asked?: number; mentioned?: number; errors?: number; engine?: string; notify?: Record<string, string> } | null
  notify?: { telegram: boolean; email: boolean }
}
type GeoTrend = { period: string; asked: number; mentioned: number; rate: number; open_asked?: number; open_mentioned?: number; open_rate?: number; cited?: number; cite_rate?: number; visibility_score?: number }
type GeoProvider = { id: number; name: string; engine: string; base_url: string; model: string; active: boolean; has_key: boolean; last_run: string | null; last_result: string; last_test?: string; last_test_at?: string | null }
type GeoDroppedBrief = { title: string; words: number; h2: string[]; hint: string }
type GeoDroppedItem = { id: number; prompt: string; category: string; prev_hits: number; asked: number; brief?: GeoDroppedBrief }
type GeoDropped = { prev: string; latest: string; items: GeoDroppedItem[] }
type GeoData = {
  dropped?: GeoDropped
  providers?: GeoProvider[]
  trend?: GeoTrend[]
  sector?: string
  period: string
  periods: string[]
  engines: Record<string, string>
  prompts: GeoPrompt[]
  runs: GeoRun[]
  stats: GeoStats
  auto?: GeoAuto
}

const currentMonth = () => new Date().toISOString().slice(0, 7)

export default function GeoPage() {
  const client = useQueryClient()
  const [period, setPeriod] = useState(currentMonth)
  const [newPrompt, setNewPrompt] = useState('')
  const [newCategory, setNewCategory] = useState('')
  const [promptId, setPromptId] = useState<number | ''>('')
  const [engine, setEngine] = useState('chatgpt')
  const [mentioned, setMentioned] = useState(true)
  const [sourceUrl, setSourceUrl] = useState('')
  const [note, setNote] = useState('')
  const [sector, setSector] = useState<string | null>(null)

  const geo = useQuery({
    queryKey: ['geo', period],
    queryFn: () => api.get<{ ok: true } & GeoData>(`geo.php?period=${encodeURIComponent(period)}`),
  })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['geo'] })

  const addPrompt = useMutation({
    mutationFn: () => api.post<{ ok: true }>('geo.php', { action: 'prompt_add', prompt: newPrompt.trim(), category: newCategory.trim() }),
    onSuccess: () => {
      toast.success(pt('geo_soru_eklendi'))
      setNewPrompt('')
      setNewCategory('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const togglePrompt = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('geo.php', { action: 'prompt_toggle', id }),
    onSuccess: invalidate,
    onError: (error: Error) => toast.error(error.message),
  })
  const deletePrompt = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('geo.php', { action: 'prompt_delete', id }),
    onSuccess: () => {
      toast.success(pt('geo_silindi'))
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const saveRun = useMutation({
    mutationFn: () =>
      api.post<{ ok: true }>('geo.php', {
        action: 'run_save',
        prompt_id: promptId,
        period,
        engine,
        mentioned,
        source_url: sourceUrl.trim(),
        note: note.trim(),
      }),
    onSuccess: () => {
      toast.success(pt('geo_kaydedildi'))
      setSourceUrl('')
      setNote('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const autoRun = useMutation({
    mutationFn: () =>
      api.post<{ ok: true; asked: number; mentioned: number; errors: number }>('geo.php', { action: 'auto_run', period }),
    onSuccess: (res) => {
      toast.success(`Otomatik ölçüm: ${res.asked} soru soruldu, ${res.mentioned} yanıtta marka geçti${res.errors ? ` (${res.errors} hata)` : ''}`)
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const sectorSave = useMutation({
    mutationFn: () => api.post<{ ok: true; sector: string }>('geo.php', { action: 'sector', sector: (sector ?? geo.data?.sector ?? '').trim() }),
    onSuccess: () => {
      toast.success('Sektör kaydedildi')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const autoWeekly = useMutation({
    mutationFn: (enabled: boolean) =>
      api.post<{ ok: true; auto: GeoAuto }>('geo.php', { action: 'auto_weekly', enabled }),
    onSuccess: (res) => {
      toast.success(res.auto.enabled ? 'Haftalık otomatik ölçüm açıldı' : 'Haftalık otomatik ölçüm kapatıldı')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const autoNotify = useMutation({
    mutationFn: (notify: { telegram: boolean; email: boolean }) =>
      api.post<{ ok: true; notify: { telegram: boolean; email: boolean } }>('geo.php', { action: 'auto_notify', ...notify }),
    onSuccess: () => {
      toast.success('Bildirim tercihi kaydedildi')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const [pvName, setPvName] = useState('')
  const [pvEngine, setPvEngine] = useState('chatgpt')
  const [pvBase, setPvBase] = useState('')
  const [pvModel, setPvModel] = useState('')
  const [pvKey, setPvKey] = useState('')
  const providerSave = useMutation({
    mutationFn: () =>
      api.post<{ ok: true }>('geo.php', { action: 'provider_save', name: pvName, engine: pvEngine, base_url: pvBase, model: pvModel, api_key: pvKey }),
    onSuccess: () => {
      toast.success('Sağlayıcı profili eklendi')
      setPvName('')
      setPvBase('')
      setPvModel('')
      setPvKey('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const providerToggle = useMutation({
    mutationFn: (p: { id: number; active: boolean }) => api.post<{ ok: true }>('geo.php', { action: 'provider_toggle', ...p }),
    onSuccess: () => {
      toast.success('Profil güncellendi')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const providerDelete = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('geo.php', { action: 'provider_delete', id }),
    onSuccess: () => {
      toast.success('Profil silindi')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const providerTest = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; answer?: string; error?: string; ms?: number }>('geo.php', { action: 'provider_test', id }),
    onSuccess: (res) => {
      if (res.ok) toast.success(`Bağlantı tamam (${res.ms ?? 0} ms): ${(res.answer ?? '').slice(0, 80)}`)
      else toast.error(`Test başarısız: ${res.error ?? 'bilinmeyen hata'}`)
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const deleteRun = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('geo.php', { action: 'run_delete', id }),
    onSuccess: () => {
      toast.success(pt('geo_silindi'))
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  if (geo.isLoading) return <LoadingState />
  if (geo.isError) return <ErrorState error={geo.error as Error} retry={() => void geo.refetch()} />
  if (!geo.data) return <LoadingState />

  const data = geo.data
  const engines = Object.entries(data.engines)
  const runKey = (pid: number, eng: Engine) => `${pid}|${eng}`
  const runMap = new Map<string, GeoRun>()
  for (const r of data.runs) runMap.set(runKey(r.prompt_id, r.engine), r)
  const promptById = new Map(data.prompts.map((p) => [p.id, p]))
  const activePrompts = data.prompts.filter((p) => p.active)
  const selectedPrompt: number | '' = promptId !== '' && promptById.has(promptId) ? promptId : (activePrompts[0]?.id ?? '')

  return (
    <PageBody>
      <PageHeader
        title={pt('geo_takibi')}
        action={
          <div className="flex items-center gap-2">
            <Input type="month" value={period} onChange={(e) => setPeriod(e.target.value || currentMonth())} className="w-40" aria-label={pt('geo_donem')} />
            <Button variant="outline" onClick={() => autoRun.mutate()} disabled={autoRun.isPending} title="Entegrasyonlar → AI Görünürlük (GEO) tanımlıysa aktif sorular otomatik sorulur">
              {autoRun.isPending ? 'Ölçülüyor…' : 'AI ile otomatik ölç'}
            </Button>
            <Button variant="outline" onClick={() => void geo.refetch()}><RefreshCw aria-hidden="true" />{pt('yenile')}</Button>
          </div>
        }
      />
      <p className="text-sm text-muted-foreground">{pt('geo_aciklama')}</p>

      {geo.data?.auto ? (
        <div className="flex flex-wrap items-center gap-3 rounded-md border border-border px-3 py-2 text-xs">
          <span className={`font-medium ${geo.data.auto.enabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}>
            {geo.data.auto.enabled ? 'Haftalık otomatik ölçüm açık' : 'Haftalık otomatik ölçüm kapalı'}
          </span>
          <span className="text-muted-foreground">
            {geo.data.auto.enabled
              ? `Her ${geo.data.auto.interval_days} günde bir cron ile çalışır${geo.data.auto.last_run ? ` · son: ${new Date(geo.data.auto.last_run * 1000).toLocaleString('tr-TR')}` : ' · henüz çalışmadı'}`
              : 'Açtığınızda cron aynı gün içinde ilk ölçümü yapar (Entegrasyonlar → AI Görünürlük gerekli).'}
          </span>
          {geo.data.auto.last_result && (geo.data.auto.last_result.asked ?? 0) > 0 ? (
            <span className="text-muted-foreground">· son sonuç: {geo.data.auto.last_result.asked} soru, {geo.data.auto.last_result.mentioned ?? 0} marka</span>
          ) : null}
          <label className="flex items-center gap-1.5">
            <input
              type="checkbox"
              checked={!!geo.data.auto.notify?.telegram}
              onChange={(e) => autoNotify.mutate({ telegram: e.target.checked, email: !!geo.data?.auto?.notify?.email })}
              disabled={autoNotify.isPending}
            />
            Telegram özeti
          </label>
          <label className="flex items-center gap-1.5">
            <input
              type="checkbox"
              checked={!!geo.data.auto.notify?.email}
              onChange={(e) => autoNotify.mutate({ telegram: !!geo.data?.auto?.notify?.telegram, email: e.target.checked })}
              disabled={autoNotify.isPending}
            />
            E-posta özeti
          </label>
          <Button
            variant="outline"
            size="sm"
            className="ml-auto"
            onClick={() => autoWeekly.mutate(!geo.data?.auto?.enabled)}
            disabled={autoWeekly.isPending}
          >
            {geo.data.auto.enabled ? 'Kapat' : 'Haftalık otomatiği aç'}
          </Button>
        </div>
      ) : null}

      {data.dropped && data.dropped.items.length > 0 ? (
        <Card className="shadow-none">
          <CardHeader><CardTitle className="text-base text-amber-600 dark:text-amber-400">Düşen sorular ({data.dropped.prev} → {data.dropped.latest})</CardTitle></CardHeader>
          <CardContent className="space-y-1.5 text-xs">
            <p className="text-muted-foreground">Önceki dönemde yanıtta marka geçen, bu dönem geçmeyen sorular. Cevabı güçlendirmek için ilgili sayfaya içerik/SSS ekleyin.</p>
            {data.dropped.items.map((d) => (
              <div key={d.id} className="rounded-md border border-border p-2">
                <div className="flex items-start gap-2">
                  <span className="mt-1 inline-block size-1.5 shrink-0 rounded-full bg-amber-500" />
                  <span className="flex-1">{d.prompt}</span>
                  <span className="text-muted-foreground">{d.category}</span>
                  <span className="tabular-nums text-muted-foreground">önceki {d.prev_hits} motor</span>
                </div>
                {d.brief ? (
                  <details className="mt-1.5 pl-3.5 text-muted-foreground">
                    <summary className="cursor-pointer">İçerik brifi</summary>
                    <ul className="mt-1 list-inside list-disc space-y-0.5">
                      <li>{d.brief.title} · hedef ~{d.brief.words} kelime</li>
                      {d.brief.h2.map((h) => <li key={h}>{h}</li>)}
                      <li>{d.brief.hint}</li>
                    </ul>
                  </details>
                ) : null}
              </div>
            ))}
          </CardContent>
        </Card>
      ) : null}

      <Card className="shadow-none">
        <CardHeader><CardTitle className="text-base">AI sağlayıcı profilleri</CardTitle></CardHeader>
        <CardContent className="space-y-2 text-sm">
          <p className="text-xs text-muted-foreground">Her motor (ChatGPT, Gemini, Perplexity, Copilot) için ayrı OpenAI uyumlu uç tanımlayın; otomatik ölçüm hepsini sırayla sorar. Burada profil yoksa Entegrasyonlar → AI Görünürlük (GEO) kaydı kullanılır.</p>
          {(data.providers ?? []).length === 0 ? <p className="text-xs text-muted-foreground">Henüz profil yok.</p> : null}
          {(data.providers ?? []).map((p) => (
            <div key={p.id} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2 text-xs">
              <span className="font-medium">{p.name}</span>
              <span className="text-muted-foreground">{data.engines[p.engine] ?? p.engine}</span>
              <code className="min-w-0 truncate">{p.base_url}</code>
              <span className="text-muted-foreground">{p.model}</span>
              {!p.has_key ? <span className="text-amber-600">anahtar yok</span> : null}
              {p.last_result ? <span className="text-muted-foreground">· son: {p.last_result}</span> : null}
              {p.last_test ? <span className="text-muted-foreground">· {p.last_test}</span> : null}
              <label className="ml-auto flex items-center gap-1">
                <input
                  type="checkbox"
                  checked={p.active}
                  onChange={(e) => providerToggle.mutate({ id: p.id, active: e.target.checked })}
                  disabled={providerToggle.isPending}
                />
                aktif
              </label>
              <Button variant="outline" size="sm" onClick={() => providerTest.mutate(p.id)} disabled={providerTest.isPending}>Test</Button>
              <Button variant="ghost" size="sm" onClick={() => providerDelete.mutate(p.id)} disabled={providerDelete.isPending}>Sil</Button>
            </div>
          ))}
          <div className="flex flex-wrap items-center gap-2 pt-1">
            <Input className="h-8 w-36 text-xs" placeholder="Profil adı" value={pvName} onChange={(e) => setPvName(e.target.value)} />
            <select className="h-8 rounded-md border border-border bg-background px-2 text-xs" value={pvEngine} onChange={(e) => setPvEngine(e.target.value)}>
              {engines.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </select>
            <Input className="h-8 w-56 text-xs" placeholder="https://api.openai.com/v1" value={pvBase} onChange={(e) => setPvBase(e.target.value)} />
            <Input className="h-8 w-36 text-xs" placeholder="model (gpt-4o-mini)" value={pvModel} onChange={(e) => setPvModel(e.target.value)} />
            <Input className="h-8 w-40 text-xs" type="password" placeholder="API anahtarı" value={pvKey} onChange={(e) => setPvKey(e.target.value)} />
            <Button size="sm" onClick={() => providerSave.mutate()} disabled={providerSave.isPending}>Profil ekle</Button>
          </div>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="text-base">Keşif soruları için sektör</CardTitle></CardHeader>
        <CardContent className="flex flex-wrap items-center gap-2">
          <Input
            className="h-8 max-w-md text-xs"
            placeholder="ör. işitme cihazları"
            value={sector ?? data.sector ?? ''}
            onChange={(e) => setSector(e.target.value)}
          />
          <Button size="sm" variant="outline" onClick={() => sectorSave.mutate()} disabled={sectorSave.isPending}>Sektörü kaydet</Button>
          <span className="text-xs text-muted-foreground">Marka adı geçmeyen keşif sorularında {'{sektor}'} yerine yazılır.</span>
        </CardContent>
      </Card>

      {(data.trend ?? []).length > 0 ? (
        <Card className="shadow-none">
          <CardHeader><CardTitle className="text-base">Dönem trendi (açık uçlu görünürlük ve atıf)</CardTitle></CardHeader>
          <CardContent className="space-y-2">
            {(data.trend ?? []).map((t) => (
              <div key={t.period} className="flex items-center gap-3 text-xs">
                <span className="w-16 tabular-nums text-muted-foreground">{t.period}</span>
                <Progress value={t.visibility_score ?? t.rate} className="flex-1" aria-label={`${t.period} görünürlük skoru`} />
                <span className="w-44 text-right tabular-nums text-muted-foreground">{t.open_mentioned ?? 0}/{t.open_asked ?? 0} açık · {t.cited ?? 0}/{t.asked} atıf · %{t.visibility_score ?? t.rate}</span>
              </div>
            ))}
          </CardContent>
        </Card>
      ) : null}

      <div className="grid gap-3 md:grid-cols-5">
        <Card className="shadow-none"><CardHeader><CardTitle className="text-base">{pt('geo_ozet_soru')}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{data.stats.active} / {data.stats.prompts}</p></CardContent></Card>
        <Card className="shadow-none"><CardHeader><CardTitle className="text-base">{pt('geo_ozet_kayit')}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{data.stats.runs}</p></CardContent></Card>
        <Card className="shadow-none"><CardHeader><CardTitle className="text-base">{pt('geo_ozet_acik')}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{((data.stats.open_rate ?? 0) * 100).toFixed(0)}%</p><p className="text-xs text-muted-foreground">{data.stats.open_mentioned ?? 0}/{data.stats.open_asked ?? 0} açık uçlu soru</p></CardContent></Card>
        <Card className="shadow-none"><CardHeader><CardTitle className="text-base">{pt('geo_ozet_atif')}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{((data.stats.cite_rate ?? 0) * 100).toFixed(0)}%</p><p className="text-xs text-muted-foreground">{data.stats.cited_runs ?? 0} kayıtta URL</p></CardContent></Card>
        <Card className="shadow-none"><CardHeader><CardTitle className="text-base">{pt('geo_ozet_kaynak')}</CardTitle></CardHeader><CardContent><p className="text-2xl font-semibold">{data.stats.sources.length}</p></CardContent></Card>
      </div>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('geo_matris')}</CardTitle>
          <p className="text-sm text-muted-foreground">{data.period} · {pt('geo_matris_aciklama')}</p>
        </CardHeader>
        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{pt('geo_soru')}</TableHead>
                {engines.map(([key, label]) => <TableHead key={key}>{label}</TableHead>)}
              </TableRow>
            </TableHeader>
            <TableBody>
              {data.prompts.map((p) => (
                <TableRow key={p.id} className={p.active ? '' : 'opacity-50'}>
                  <TableCell className="max-w-[360px] whitespace-normal">
                    <span className="font-medium">{p.text}</span>
                    {p.category ? <span className="ml-2 text-xs text-muted-foreground">({p.category})</span> : null}
                  </TableCell>
                  {engines.map(([key]) => {
                    const run = runMap.get(runKey(p.id, key))
                    return (
                      <TableCell key={key} title={run ? `${run.source_url}${run.note ? ' · ' + run.note : ''}` : ''}>
                        {run
                          ? (run.mentioned
                              ? <span className="font-semibold text-emerald-600">✓</span>
                              : <span className="font-semibold text-destructive">✗</span>)
                          : <span className="text-muted-foreground">–</span>}
                      </TableCell>
                    )
                  })}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="text-base">{pt('geo_kayit_ekle')}</CardTitle></CardHeader>
        <CardContent>
          <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
            <label className="text-xs text-muted-foreground md:col-span-2 xl:col-span-2">{pt('geo_soru')}
              <select
                value={selectedPrompt}
                onChange={(e) => setPromptId(Number(e.target.value))}
                className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
              >
                {activePrompts.map((p) => <option key={p.id} value={p.id}>{p.text}</option>)}
              </select>
            </label>
            <label className="text-xs text-muted-foreground">{pt('geo_motor')}
              <select
                value={engine}
                onChange={(e) => setEngine(e.target.value)}
                className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
              >
                {engines.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
              </select>
            </label>
            <label className="flex items-end gap-2 pb-2 text-sm">
              <input type="checkbox" checked={mentioned} onChange={(e) => setMentioned(e.target.checked)} />
              {pt('geo_marka_gecti')}
            </label>
            <label className="text-xs text-muted-foreground">{pt('geo_kaynak_url')}
              <Input className="mt-1 h-9" value={sourceUrl} onChange={(e) => setSourceUrl(e.target.value)} placeholder="https://…" />
            </label>
            <label className="text-xs text-muted-foreground">{pt('geo_not')}
              <Input className="mt-1 h-9" value={note} onChange={(e) => setNote(e.target.value)} placeholder={pt('geo_not')} />
            </label>
          </div>
          <div className="mt-3">
            <Button size="sm" onClick={() => saveRun.mutate()} disabled={saveRun.isPending || !selectedPrompt}>
              <Plus aria-hidden="true" />{pt('geo_kaydet')}
            </Button>
          </div>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="text-base">{pt('geo_kayitlar')}</CardTitle></CardHeader>
        <CardContent className="p-0">
          {data.runs.length > 0 ? (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('geo_soru')}</TableHead>
                  <TableHead>{pt('geo_motor')}</TableHead>
                  <TableHead>{pt('geo_marka_gecti')}</TableHead>
                  <TableHead>{pt('geo_kaynak_url')}</TableHead>
                  <TableHead>{pt('geo_not')}</TableHead>
                  <TableHead />
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.runs.map((r) => (
                  <TableRow key={r.id}>
                    <TableCell className="max-w-[300px] truncate">{promptById.get(r.prompt_id)?.text ?? `#${r.prompt_id}`}</TableCell>
                    <TableCell>{data.engines[r.engine] ?? r.engine}</TableCell>
                    <TableCell>{r.mentioned ? '✓' : '✗'}</TableCell>
                    <TableCell className="max-w-[260px] truncate">
                      {r.source_url ? <a className="underline" href={r.source_url} target="_blank" rel="noopener noreferrer">{r.source_url}</a> : '–'}
                    </TableCell>
                    <TableCell className="max-w-[200px] truncate">{r.note || '–'}</TableCell>
                    <TableCell className="text-right">
                      <Button variant="ghost" size="icon" aria-label={pt('sil')} onClick={() => deleteRun.mutate(r.id)} disabled={deleteRun.isPending}>
                        <Trash2 className="size-4 text-destructive" />
                      </Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          ) : <p className="p-4 text-sm text-muted-foreground">{pt('geo_kayit_yok')}</p>}
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('geo_sorular')}</CardTitle>
          <p className="text-sm text-muted-foreground">{pt('geo_sorular_aciklama')}</p>
        </CardHeader>
        <CardContent className="space-y-3">
          <div className="flex flex-wrap items-end gap-2">
            <label className="min-w-[220px] flex-1 text-xs text-muted-foreground">{pt('geo_soru')}
              <Input value={newPrompt} onChange={(e) => setNewPrompt(e.target.value)} placeholder={pt('geo_soru_placeholder')} className="mt-1" />
            </label>
            <label className="w-40 text-xs text-muted-foreground">{pt('geo_kategori')}
              <Input value={newCategory} onChange={(e) => setNewCategory(e.target.value)} placeholder={pt('geo_kategori')} className="mt-1" />
            </label>
            <Button size="sm" onClick={() => addPrompt.mutate()} disabled={addPrompt.isPending || newPrompt.trim() === ''}>
              <Plus aria-hidden="true" />{pt('geo_soru_ekle')}
            </Button>
          </div>
          <Table>
            <TableBody>
              {data.prompts.map((p) => (
                <TableRow key={p.id}>
                  <TableCell className="whitespace-normal">{p.text}</TableCell>
                  <TableCell className="w-28 text-sm text-muted-foreground">{p.category || '–'}</TableCell>
                  <TableCell className="w-28 text-right">
                    <Button variant="ghost" size="sm" aria-label={`${p.text}: ${p.active ? 'pasifleştir' : 'aktifleştir'}`} onClick={() => togglePrompt.mutate(p.id)}>
                      {p.active ? pt('geo_aktif') : pt('geo_pasif')}
                    </Button>
                  </TableCell>
                  <TableCell className="w-12 text-right">
                    <Button variant="ghost" size="icon" aria-label={pt('sil')} onClick={() => deletePrompt.mutate(p.id)} disabled={deletePrompt.isPending}>
                      <Trash2 className="size-4 text-destructive" />
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </PageBody>
  )
}
