import { useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { BarChart3, CalendarRange, Eye, Info, TrendingUp } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import type { AnalyticsPeriod, Stats } from '@/lib/api/types'

type RangeKey = '24h' | '7d' | 'month' | '3m' | '1y' | 'all' | 'custom'

const PRESETS: Array<[RangeKey, string]> = [
  ['24h', 'son_24_saat'],
  ['7d', 'son_7_gun'],
  ['month', 'bu_ay'],
  ['3m', 'son_3_ay'],
  ['1y', 'son_1_yil'],
  ['all', 'tum_zamanlar'],
]

/** Yerel tarihi YYYY-MM-DD olarak verir (UTC degil).
 *  `toISOString()` UTC dondurdugu icin yerel saat 00:00-03:00 arasinda
 *  (TR = UTC+3) bir gun geri gosterirdi. */
function todayIso(): string {
  const now = new Date()
  const offset = now.getTimezoneOffset()
  const local = new Date(now.getTime() - offset * 60_000)
  return local.toISOString().slice(0, 10)
}

/** `daysOnce` gun once, YEREL tarih olarak. `from` da `to` ile ayni takvim
 *  gununde olmaliydi; `toISOString()` UTC oldugu icin saat 00:00-03:00
 *  arasinda 31+ gunluk bir aralik gonderiliyordu. */
function daysAgoIso(days: number): string {
  const now = new Date()
  const offset = now.getTimezoneOffset()
  const local = new Date(now.getTime() - offset * 60_000 - days * 86_400_000)
  return local.toISOString().slice(0, 10)
}

function Metric({ value, label, icon }: { value: string | number; label: string; icon?: ReactNode }) {
  return (
    <Card className="shadow-none">
      <CardContent className="flex items-center justify-between gap-3 p-4">
        <div className="min-w-0">
          <p className="text-xs font-medium text-muted-foreground">{label}</p>
          <p className="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{value}</p>
        </div>
        {icon ? <span className="text-muted-foreground" aria-hidden="true">{icon}</span> : null}
      </CardContent>
    </Card>
  )
}

function SeriesChart({ series }: { series: NonNullable<AnalyticsPeriod['series']> }) {
  const max = Math.max(1, ...series.map((point) => point.views))
  const peaks = series.map((point) => point.views).filter((v) => v > 0).length
  if (peaks === 0) return <p className="py-10 text-center text-sm text-muted-foreground">{pt('goruntulenme_yok')}</p>
  const labelIdx = series.length <= 7 ? series.map((_, i) => i) : [0, Math.floor((series.length - 1) / 2), series.length - 1]
  return (
    <div>
      <div className="flex h-40 items-end gap-[3px]">
        {series.map((point, i) => {
          const height = Math.max(point.views > 0 ? 1 : 0, Math.round((point.views / max) * 100))
          return (
            <div key={`${point.m ?? i}-${i}`} className="relative flex h-full flex-1 items-end" title={`${point.m ?? ''}: ${point.views}`}>
              {/* eslint-disable-next-line no-restricted-syntax -- bar yuksekligi veriden hesaplanan yuzde; Tailwind dinamik sinif uretemez, tokenla ifade edilemez */}
              <div className="w-full rounded-sm bg-primary/70 transition-[height] duration-200 hover:bg-primary" style={{ height: `${Math.round(height * 0.96)}%` }} />
            </div>
          )
        })}
      </div>
      <div className="mt-2 flex justify-between text-[11px] text-muted-foreground">
        {labelIdx.map((i) => <span key={i}>{series[i]?.m}</span>)}
      </div>
    </div>
  )
}

export default function AnalyticsPage() {
  const [range, setRange] = useState<RangeKey>('7d')
  const [customOpen, setCustomOpen] = useState(false)
  const [customFrom, setCustomFrom] = useState('')
  const [customTo, setCustomTo] = useState('')
  const [applied, setApplied] = useState<{ from: string; to: string } | null>(null)

  const stats = useQuery({
    queryKey: ['stats', 'period', range, applied?.from ?? '', applied?.to ?? ''],
    queryFn: () => {
      const params = new URLSearchParams({ range })
      if (range === 'custom' && applied) {
        params.set('from', applied.from)
        params.set('to', applied.to)
      }
      return api.get<{ ok: boolean; stats: Stats }>(`stats_get.php?${params.toString()}`).then((response) => response.stats)
    },
  })

  function selectPreset(key: RangeKey): void {
    setRange(key)
    setCustomOpen(key === 'custom')
    setApplied(null)
    if (key === 'custom') {
      const to = todayIso()
      const from = daysAgoIso(30)
      setCustomFrom(from)
      setCustomTo(to)
    }
  }
  function applyCustom(): void {
    if (!customFrom || !customTo || customFrom > customTo) return
    setApplied({ from: customFrom, to: customTo })
    setRange('custom')
  }

  const validCustom = customFrom !== '' && customTo !== '' && customFrom <= customTo
  const period = stats.data?.period

  return <PageBody className="flex min-h-0 flex-1 flex-col"><PageHeader className="shrink-0" title={pt('analiz')} description={pt('ziyaretci_trafigini_zaman_araligi_ile_gor')} action={<div className="flex flex-wrap items-center gap-1.5">
    {PRESETS.map(([key, label]) => (
      <Button key={key} size="sm" variant={range === key ? 'default' : 'outline'} onClick={() => selectPreset(key)}>{pt(label)}</Button>
    ))}
    <Button size="sm" variant={range === 'custom' ? 'default' : 'outline'} onClick={() => selectPreset('custom')}><CalendarRange aria-hidden="true" />{pt('ozel')}</Button>
  </div>} />
    <div className="min-h-0 flex-1 overflow-auto">
      {customOpen ? <div className="mb-[13px] flex flex-wrap items-end gap-2 rounded-lg border border-border bg-card px-4 py-3">
        <label className="text-xs font-medium text-muted-foreground">{pt('baslangic_tarihi')}<input type="date" value={customFrom} onChange={(event) => setCustomFrom(event.target.value)} className="mt-1 block rounded-md border border-border bg-background px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-ring" /></label>
        <label className="text-xs font-medium text-muted-foreground">{pt('bitis_tarihi')}<input type="date" value={customTo} onChange={(event) => setCustomTo(event.target.value)} className="mt-1 block rounded-md border border-border bg-background px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-ring" /></label>
        <Button size="sm" onClick={applyCustom} disabled={!validCustom}>{pt('uygula')}</Button>
        {!validCustom ? <p className="text-xs text-destructive">{pt('gecersiz_tarih_araligi')}</p> : null}
      </div> : null}
      {stats.isLoading ? <LoadingState />
        : stats.error ? <ErrorState error={stats.error} retry={() => void stats.refetch()} />
        : !stats.data?.analytics ? <Card><CardContent><div className="flex items-start gap-3 p-4"><Info className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" /><p className="text-sm">{pt('analitik_kapali')}</p></div></CardContent></Card>
        : period ? <div className="space-y-[13px]">
            <div className="grid grid-cols-2 gap-[13px] lg:grid-cols-4">
              <Metric value={period.total} label={pt('goruntulenme')} icon={<Eye className="size-4" aria-hidden="true" />} />
              <Metric value={period.avgPerDay} label={pt('gunluk_ortalama')} icon={<TrendingUp className="size-4" aria-hidden="true" />} />
              <Metric value={(period.top ?? []).length} label={pt('populer_icerikler')} icon={<BarChart3 className="size-4" aria-hidden="true" />} />
              <Metric value={`${period.start ?? '…'} → ${period.end ?? '…'}`} label={pt('tarih_araligi')} icon={<CalendarRange className="size-4" aria-hidden="true" />} />
            </div>
            <Card className="shadow-none"><CardHeader><CardTitle className="text-sm">{pt('ziyaretci_grafigi')}</CardTitle></CardHeader><CardContent><SeriesChart series={period.series ?? []} /></CardContent></Card>
            <Card className="shadow-none"><CardHeader><CardTitle className="text-sm">{pt('populer_icerikler')}</CardTitle></CardHeader><CardContent>{!period.top || period.top.length === 0 ? <p className="py-4 text-center text-sm text-muted-foreground">{pt('goruntulenme_yok')}</p> : <div className="space-y-1">
              {(() => { const max = Math.max(1, ...period.top.map((item) => item.views)); return period.top.map((item, i) => (
                <div key={`${item.slug}-${i}`} className="flex items-center gap-3 rounded-md px-2 py-1.5 hover:bg-muted/40">
                  <span className="w-5 shrink-0 text-right text-xs tabular-nums text-muted-foreground">{i + 1}</span>
                  {/* eslint-disable-next-line no-restricted-syntax -- bar genisligi veriden hesaplanan yuzde; Tailwind dinamik sinif uretemez, tokenla ifade edilemez */}
                  <div className="relative h-7 min-w-0 flex-1 overflow-hidden rounded-md bg-muted/50"><div className="absolute inset-y-0 left-0 rounded-md bg-primary/70" style={{ width: `${Math.round((item.views / max) * 100)}%` }} /><span className="absolute inset-y-0 left-2 inline-flex items-center truncate font-mono text-[11px]">{item.slug}</span></div>
                  <span className="shrink-0 text-sm tabular-nums">{item.views}</span>
                </div>
              )) })()}
            </div>}</CardContent></Card>
          </div>
        : <EmptyState title={pt('goruntulenme_yok')} detail="" />}
    </div>
  </PageBody>
}