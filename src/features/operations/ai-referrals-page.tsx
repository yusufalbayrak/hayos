import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Bot, RefreshCw } from 'lucide-react'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type SourceRow = { source: string; label: string; count: number; share: number }
type TopPage = { path: string; count: number }
type DailyPoint = { date: string; label: string; count: number }
type RecentRow = { path: string; viewed_at: string; source: string; label: string; referrer_host: string }
type Summary = {
  days: number
  since: string
  total_views: number
  ai_total: number
  ai_share: number
  sources: SourceRow[]
  top_pages: TopPage[]
  daily: DailyPoint[]
  recent: RecentRow[]
}
type Resp = { ok: true; summary: Summary; sources: Record<string, string> }

const RANGES: Array<[number, string]> = [[7, pt('perf_range_7')], [30, pt('perf_range_30')], [90, pt('perf_range_90')]]

const barWidth = (share: number): string =>
  share >= 60 ? 'w-full' : share >= 30 ? 'w-3/4' : share >= 15 ? 'w-1/2' : share >= 5 ? 'w-1/4' : 'w-1/8'
const barHeight = (count: number, max: number): string => {
  if (count <= 0 || max <= 0) return 'h-0.5'
  const r = count / max
  return r >= 0.8 ? 'h-20' : r >= 0.55 ? 'h-14' : r >= 0.3 ? 'h-10' : 'h-5'
}

export default function AiReferralsPage() {
  const [days, setDays] = useState(30)
  const q = useQuery({
    queryKey: ['ai-referrals', days],
    queryFn: () => api.get<Resp>(`ai_referrals.php?days=${days}`),
  })
  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const s = q.data?.summary
  if (!s) return null
  const maxDay = Math.max(1, ...s.daily.map((d) => d.count))
  const top = s.sources[0]

  return (
    <PageBody>
      <PageHeader
        title={pt('ai_yonlendirmeleri')}
        action={
          <div className="flex gap-2">
            <div className="flex overflow-hidden rounded-md border border-input">
              {RANGES.map(([d, label]) => (
                <button
                  key={d}
                  type="button"
                  onClick={() => setDays(d)}
                  className={`px-3 py-1.5 text-xs ${days === d ? 'bg-primary text-primary-foreground' : 'bg-background text-muted-foreground hover:bg-muted'}`}
                >
                  {label}
                </button>
              ))}
            </div>
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> {pt('yenile')}</Button>
          </div>
        }
      />
      <p className="text-sm text-muted-foreground">{pt('ai_intro')}</p>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <Card className="shadow-none">
          <CardHeader className="pb-1"><CardTitle className="flex items-center gap-2 text-sm text-muted-foreground"><Bot className="h-4 w-4" /> {pt('ai_visit_label')}</CardTitle></CardHeader>
          <CardContent>
            <p className="text-3xl font-bold">{s.ai_total.toLocaleString(panelLocale())}</p>
            <p className="text-xs text-muted-foreground">{pt('idx_last_days', { gun: s.days })}</p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('ai_total_visits')}</CardTitle></CardHeader>
          <CardContent>
            <p className="text-3xl font-bold">{s.total_views.toLocaleString(panelLocale())}</p>
            <p className="text-xs text-muted-foreground">{pt('ai_all_views')}</p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('ai_share')}</CardTitle></CardHeader>
          <CardContent>
            <p className="text-3xl font-bold">%{s.ai_share}</p>
            <p className="text-xs text-muted-foreground">{pt('ai_share_desc')}</p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('ai_top_source')}</CardTitle></CardHeader>
          <CardContent>
            <p className="text-2xl font-bold">{top ? top.label : '-'}</p>
            <p className="text-xs text-muted-foreground">{top ? pt('ai_visits', { sayi: top.count.toLocaleString(panelLocale()) }) : pt('ai_no_referral')}</p>
          </CardContent>
        </Card>
      </div>

      {s.ai_total === 0 ? (
        <Card className="shadow-none">
          <CardContent className="py-5 text-sm text-muted-foreground">
            {pt('ai_empty', { gun: s.days })}
          </CardContent>
        </Card>
      ) : (
        <>
          <div className="grid gap-4 xl:grid-cols-2">
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('ai_sources')}</CardTitle></CardHeader>
              <CardContent className="space-y-2.5">
                {s.sources.map((row) => (
                  <div key={row.source}>
                    <div className="flex justify-between text-sm">
                      <span className="font-medium">{row.label}</span>
                      <span className="text-muted-foreground">{row.count.toLocaleString(panelLocale())} · %{row.share}</span>
                    </div>
                    <div className="mt-1 h-2 overflow-hidden rounded bg-muted">
                      <div className={`h-full rounded bg-primary ${barWidth(row.share)}`} />
                    </div>
                  </div>
                ))}
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('ai_daily')}</CardTitle></CardHeader>
              <CardContent>
                <div className="flex h-24 items-end gap-1 overflow-x-auto">
                  {s.daily.map((d) => (
                    <div key={d.date} className="flex min-w-[6px] flex-1 flex-col items-center justify-end" title={`${d.label}: ${d.count}`}>
                      <div className={`w-full rounded-t ${d.count > 0 ? 'bg-primary' : 'bg-muted'} ${barHeight(d.count, maxDay)}`} />
                    </div>
                  ))}
                </div>
                <p className="mt-2 flex justify-between text-[11px] text-muted-foreground"><span>{s.daily[0]?.label}</span><span>{s.daily[s.daily.length - 1]?.label}</span></p>
              </CardContent>
            </Card>
          </div>

          <div className="grid gap-4 xl:grid-cols-2">
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('ai_pages_from')}</CardTitle></CardHeader>
              <CardContent className="space-y-1.5">
                {s.top_pages.map((p) => (
                  <div key={p.path} className="flex justify-between gap-3 text-sm">
                    <code className="truncate">{p.path}</code>
                    <span className="shrink-0 text-muted-foreground">{p.count.toLocaleString(panelLocale())}</span>
                  </div>
                ))}
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('ai_recent')}</CardTitle></CardHeader>
              <CardContent className="space-y-1.5">
                {s.recent.map((r, i) => (
                  <div key={`${r.viewed_at}-${i}`} className="flex flex-wrap items-baseline justify-between gap-2 text-xs">
                    <span className="min-w-0 flex-1"><span className="font-medium text-foreground">{r.label}</span> <span className="text-muted-foreground">→</span> <code>{r.path}</code></span>
                    <span className="shrink-0 text-muted-foreground">{new Date(r.viewed_at.replace(' ', 'T')).toLocaleString(panelLocale())}</span>
                  </div>
                ))}
              </CardContent>
            </Card>
          </div>
        </>
      )}
    </PageBody>
  )
}
