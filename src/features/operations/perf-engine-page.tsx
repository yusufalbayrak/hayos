import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Gauge, RefreshCw, Trash2, Zap } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type Metric = { p75: number; rating: string; samples: number; distribution: { good: number; ni: number; poor: number } }
type PageRow = { path: string; samples: number; lcp_p75: number | null; lcp_rating: string | null; cls_p75: number | null; cls_rating: string | null; inp_p75: number | null; inp_rating: string | null }
type Summary = {
  days: number
  since: string
  has_data: boolean
  overall_rating: string
  totals: { lcp: Metric; cls: Metric; inp: Metric }
  pages: PageRow[]
}
type PurgeLast = { ok: boolean; at?: string; message?: string; http?: number; skipped?: boolean } | null
type Resp = { ok: true; summary: Summary; ratings: Record<string, string>; cloudflare: { configured: boolean; last: PurgeLast } }

const RANGES: Array<[number, string]> = [[7, '7 gün'], [30, '30 gün'], [90, '90 gün']]

const ratingMeta = (r: string): { label: string; cls: string } => {
  if (r === 'good') return { label: 'İyi', cls: 'bg-emerald-500/15 text-emerald-600' }
  if (r === 'ni') return { label: 'Geliştirilmeli', cls: 'bg-amber-500/15 text-amber-600' }
  if (r === 'poor') return { label: 'Zayıf', cls: 'bg-red-500/15 text-red-600' }
  return { label: 'Veri yok', cls: 'bg-muted text-muted-foreground' }
}
const ratingColor = (r: string | null): string => r === 'good' ? 'text-emerald-600' : r === 'ni' ? 'text-amber-600' : r === 'poor' ? 'text-red-600' : 'text-muted-foreground'

function MetricCard({ title, value, unit, metric }: { title: string; value: string; unit: string; metric: Metric }) {
  const rm = ratingMeta(metric.samples > 0 ? metric.rating : 'none')
  return (
    <Card className="shadow-none">
      <CardHeader className="pb-1"><CardTitle className="flex items-center justify-between text-sm text-muted-foreground">{title}<span className={`rounded px-2 py-0.5 text-[11px] font-medium ${rm.cls}`}>{rm.label}</span></CardTitle></CardHeader>
      <CardContent>
        <p className="text-3xl font-bold">{metric.samples > 0 ? value : '—'} <span className="text-sm font-normal text-muted-foreground">{metric.samples > 0 ? unit : ''}</span></p>
        <p className="text-xs text-muted-foreground">{metric.samples.toLocaleString('tr-TR')} örnek · iyi {metric.distribution.good} · orta {metric.distribution.ni} · zayıf {metric.distribution.poor}</p>
      </CardContent>
    </Card>
  )
}

export default function PerfEnginePage() {
  const client = useQueryClient()
  const [days, setDays] = useState(30)
  const q = useQuery({ queryKey: ['perf-vitals', days], queryFn: () => api.get<Resp>(`perf_vitals.php?days=${days}`) })
  const purge = useMutation({
    mutationFn: () => api.post<{ ok: true; result: { ok: boolean; skipped?: boolean; message: string } }>('perf_purge.php', {}),
    onSuccess: (res) => {
      if (res.result.ok) toast.success(res.result.message)
      else toast.error(res.result.message)
      void client.invalidateQueries({ queryKey: ['perf-vitals'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data) return null
  const s = data.summary
  const overall = ratingMeta(s.overall_rating)
  const cf = data.cloudflare

  return (
    <PageBody>
      <PageHeader
        title="Hız Motoru"
        action={
          <div className="flex gap-2">
            <div className="flex overflow-hidden rounded-md border border-input">
              {RANGES.map(([d, label]) => (
                <button key={d} type="button" onClick={() => setDays(d)} className={`px-3 py-1.5 text-xs ${days === d ? 'bg-primary text-primary-foreground' : 'bg-background text-muted-foreground hover:bg-muted'}`}>{label}</button>
              ))}
            </div>
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> Yenile</Button>
          </div>
        }
      />
      <p className="text-sm text-muted-foreground">Ziyaretçilerin gerçek sayfa hızı ölçümleri (LCP, CLS, INP) toplanır; panel seçilen dönemin p75 değerlerini ve sayfa bazlı yavaşlıkları gösterir. Eşikler: LCP 2,5 / 4 sn, CLS 0,1 / 0,25, INP 200 / 500 ms.</p>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <Card className="shadow-none">
          <CardHeader className="pb-1"><CardTitle className="flex items-center gap-2 text-sm text-muted-foreground"><Gauge className="h-4 w-4" /> Core Web Vitals</CardTitle></CardHeader>
          <CardContent>
            <span className={`rounded px-2 py-0.5 text-sm font-semibold ${overall.cls}`}>{overall.label}</span>
            <p className="mt-2 text-xs text-muted-foreground">Son {s.days} gün · {s.pages.length} sayfada veri</p>
          </CardContent>
        </Card>
        <MetricCard title="LCP (p75)" value={s.totals.lcp.p75.toLocaleString('tr-TR')} unit="ms" metric={s.totals.lcp} />
        <MetricCard title="CLS (p75)" value={s.totals.cls.p75.toFixed(3)} unit="" metric={s.totals.cls} />
        <MetricCard title="INP (p75)" value={s.totals.inp.p75.toLocaleString('tr-TR')} unit="ms" metric={s.totals.inp} />
      </div>

      {!s.has_data ? (
        <Card className="shadow-none"><CardContent className="py-5 text-sm text-muted-foreground">Son {s.days} günde Core Web Vitals örneği yok. Siteyi yeniden yayınlayın (ölçüm betiği güncellenir) ve ziyaretçiler geldikçe veriler burada birikir.</CardContent></Card>
      ) : (
        <Card className="shadow-none">
          <CardHeader><CardTitle className="text-base">Sayfa bazlı p75 (en yavaş LCP önce)</CardTitle></CardHeader>
          <CardContent className="space-y-2">
            {s.pages.map((p) => (
              <div key={p.path} className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border p-2.5 text-sm">
                <code className="min-w-0 flex-1 truncate">{p.path}</code>
                <div className="flex flex-wrap gap-3 text-xs">
                  <span className={ratingColor(p.lcp_rating)}>LCP {p.lcp_p75 === null ? '—' : `${p.lcp_p75.toLocaleString('tr-TR')} ms`}</span>
                  <span className={ratingColor(p.cls_rating)}>CLS {p.cls_p75 === null ? '—' : p.cls_p75.toFixed(3)}</span>
                  <span className={ratingColor(p.inp_rating)}>INP {p.inp_p75 === null ? '—' : `${p.inp_p75.toLocaleString('tr-TR')} ms`}</span>
                  <span className="text-muted-foreground">{p.samples} örnek</span>
                </div>
              </div>
            ))}
          </CardContent>
        </Card>
      )}

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Zap className="h-4 w-4" /> Cloudflare önbelleği</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {cf.configured ? (
            <>
              <p className="text-sm text-muted-foreground">Cloudflare entegrasyonu bağlı. Site yayınlandığında edge önbelleği otomatik temizlenir; buradan elle de temizleyebilirsiniz.</p>
              {cf.last ? (
                <p className={`text-xs ${cf.last.ok ? 'text-emerald-600' : 'text-red-600'}`}>Son temizleme: {cf.last.at ?? ''} · {cf.last.message ?? ''}</p>
              ) : <p className="text-xs text-muted-foreground">Henüz önbellek temizliği yapılmadı.</p>}
              <AlertDialog>
                <AlertDialogTrigger asChild>
                  <Button size="sm" variant="outline" disabled={purge.isPending}><Trash2 className="mr-1 h-4 w-4" /> {purge.isPending ? 'Temizleniyor…' : 'Önbelleği temizle'}</Button>
                </AlertDialogTrigger>
                <AlertDialogContent>
                  <AlertDialogHeader>
                    <AlertDialogTitle>Cloudflare önbelleği temizlensin mi?</AlertDialogTitle>
                    <AlertDialogDescription>Cloudflare bölge önbelleğinin tamamı temizlenecek; ilk ziyaretlerde içerik yeniden çekilir.</AlertDialogDescription>
                  </AlertDialogHeader>
                  <AlertDialogFooter>
                    <AlertDialogCancel>Vazgeç</AlertDialogCancel>
                    <AlertDialogAction onClick={() => purge.mutate()} disabled={purge.isPending}>Temizle</AlertDialogAction>
                  </AlertDialogFooter>
                </AlertDialogContent>
              </AlertDialog>
            </>
          ) : (
            <p className="text-sm text-muted-foreground">Cloudflare entegrasyonu tanımlı değil. Otomatik önbellek temizliği için <Link to="/integrations" className="font-medium text-primary hover:underline">Entegrasyonlar</Link> ekranından Cloudflare bağlantısını kurun.</p>
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
