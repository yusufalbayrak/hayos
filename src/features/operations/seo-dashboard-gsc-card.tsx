import { RefreshCw, Unlink, Upload } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { pt } from '@/lib/i18n'
import { GscTable } from './gsc-table'
import { pct, type GscStatus } from './seo-dashboard-types'

type GscCardProps = {
  gsc: GscStatus
  uploadKey: { isPending: boolean; mutate: (file: File) => void }
  refresh: { isPending: boolean; mutate: () => void }
  disconnect: { isPending: boolean; mutate: () => void }
}

export function SeoDashboardGscCard({ gsc, uploadKey, refresh, disconnect }: GscCardProps) {
  const report = gsc.last
  return (
      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('gsc_basligi')}</CardTitle>
          <p className="text-sm text-muted-foreground">{pt('gsc_aciklama')}</p>
        </CardHeader>
        <CardContent className="space-y-4">
          {!gsc.connected ? (
            <div className="flex flex-wrap items-center gap-2">
              <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-input bg-background px-3 py-1.5 text-sm font-medium">
                <Upload aria-hidden="true" className="size-4" />
                {uploadKey.isPending ? pt('yukleniyor') : pt('gsc_anahtar_yukle')}
                <input
                  type="file"
                  accept=".json,application/json"
                  className="sr-only"
                  onChange={(event) => {
                    const file = event.target.files?.[0]
                    if (file) uploadKey.mutate(file)
                    event.currentTarget.value = ''
                  }}
                />
              </label>
              <span className="text-xs text-muted-foreground">{pt('gsc_bagli_degil')}</span>
            </div>
          ) : (
            <>
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="space-y-0.5 text-sm">
                  <p className="font-medium">{pt('gsc_baglantili')}: {gsc.email}</p>
                  <p className="text-muted-foreground">{pt('gsc_property')}: {gsc.property}</p>
                </div>
                <div className="flex gap-2">
                  <Button variant="outline" size="sm" onClick={() => refresh.mutate()} disabled={refresh.isPending}>
                    <RefreshCw aria-hidden="true" />{refresh.isPending ? pt('yukleniyor') : pt('gsc_yenile')}
                  </Button>
                  <Button variant="ghost" size="sm" onClick={() => disconnect.mutate()} disabled={disconnect.isPending}>
                    <Unlink aria-hidden="true" />{pt('gsc_baglantiyi_kaldir')}
                  </Button>
                </div>
              </div>
              {report ? (
                <div className="space-y-4">
                  <div className="grid gap-3 sm:grid-cols-4">
                    <div className="rounded-md border p-3"><p className="text-xs text-muted-foreground">{pt('gsc_tiklama')}</p><p className="text-xl font-semibold">{report.totals.clicks}</p></div>
                    <div className="rounded-md border p-3"><p className="text-xs text-muted-foreground">{pt('gsc_gosterim')}</p><p className="text-xl font-semibold">{report.totals.impressions}</p></div>
                    <div className="rounded-md border p-3"><p className="text-xs text-muted-foreground">CTR</p><p className="text-xl font-semibold">{pct(report.totals.ctr)}</p></div>
                    <div className="rounded-md border p-3"><p className="text-xs text-muted-foreground">{pt('gsc_pozisyon')}</p><p className="text-xl font-semibold">{report.totals.position.toFixed(1)}</p></div>
                  </div>
                  <p className="text-xs text-muted-foreground">{report.start} → {report.end} ({report.days} {pt('gun')})</p>
                  <div className="grid gap-4 lg:grid-cols-2">
                    <GscTable title={pt('gsc_en_iyi_sorgular')} rows={report.top_queries} />
                    <GscTable title={pt('gsc_en_iyi_sayfalar')} rows={report.top_pages} />
                  </div>
                </div>
              ) : <p className="text-sm text-muted-foreground">{pt('gsc_veri_yok')}</p>}
            </>
          )}
        </CardContent>
      </Card>
  )
}
