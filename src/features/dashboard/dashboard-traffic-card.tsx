import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { Stats } from '@/lib/api/types'
import { pt } from '@/lib/i18n'

function Metric({ label, value }: { label: string; value: number }) {
  return <div className="rounded-lg border border-border p-3"><p className="text-xs font-medium text-muted-foreground">{label}</p><p className="mt-1 text-lg font-semibold tabular-nums tracking-tight">{value}</p></div>
}

// Analitik ozelligi acikken goruntulenme ozeti: gunluk toplamlar + populer icerik.
export function TrafficCard({ stats }: { stats: Stats }) {
  const daily = stats.daily ?? []
  const today = daily.length ? daily[daily.length - 1].views : 0
  const week = daily.slice(-7).reduce((sum: number, d) => sum + d.views, 0)
  const top = Object.entries(stats.viewsBySlug ?? {}).sort((a, b) => b[1] - a[1]).slice(0, 3)
  return (
    <Card className="h-full">
      <CardHeader><CardTitle>{pt('trafik')}</CardTitle></CardHeader>
      <CardContent className="space-y-4">
        <div className="grid grid-cols-3 gap-2">
          <Metric label={pt('bugun')} value={today} />
          <Metric label={pt('son_7_gun')} value={week} />
          <Metric label={pt('toplam')} value={stats.views} />
        </div>
        <div>
          <p className="text-xs font-medium text-muted-foreground">{pt('populer_icerikler')}</p>
          {top.length ? (
            <div className="mt-2 space-y-1">
              {top.map(([slug, count]) => (
                <div key={slug} className="flex items-center justify-between gap-3 rounded-md px-2 py-1.5 text-sm">
                  <span className="min-w-0 truncate font-mono text-xs">{slug}</span>
                  <span className="shrink-0 tabular-nums text-muted-foreground">{count}</span>
                </div>
              ))}
            </div>
          ) : (
            <p className="mt-2 text-sm text-muted-foreground">{pt('goruntulenme_yok')}</p>
          )}
        </div>
      </CardContent>
    </Card>
  )
}
