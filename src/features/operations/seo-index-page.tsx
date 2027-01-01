import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Globe2, RefreshCw, Search } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type Totals = { clicks?: number; impressions?: number; ctr?: number; position?: number }
type QueryRow = { query?: string; key?: string; clicks?: number; impressions?: number; ctr?: number; position?: number }
type GscData = { configured: boolean; ok: boolean; error?: string; property?: string; days?: number; totals?: Totals; in_index?: number | null; submitted?: number | null; top_queries?: QueryRow[]; generated_at?: string }
type BingData = { configured: boolean; ok: boolean; error?: string; site_url?: string; days?: number; in_index?: number; crawled_pages?: number; crawl_errors?: number; totals?: Totals; quota?: { daily?: number; monthly?: number }; top_queries?: QueryRow[]; generated_at?: string }
type YandexData = { configured: boolean; ok: boolean; error?: string; host_id?: string; days?: number; in_search?: number | null; indexing?: Record<string, number>; generated_at?: string }
type Ga4Data = { configured: boolean; ok: boolean; error?: string; property_id?: string; days?: number; totals?: { active_users?: number; sessions?: number; page_views?: number }; top_pages?: { path?: string; page_views?: number }[]; top_channels?: { channel?: string; sessions?: number }[]; generated_at?: string }
type Report = { generated_at: string; domain: string; providers: { google_search_console?: GscData; google_analytics?: Ga4Data; bing?: BingData; yandex?: YandexData } }
type Schedule = { enabled: boolean; interval_hours: number; last_run: number | null; next_run: number | null }
type Resp = { ok: true; report: Report | null; configured: { gsc: boolean; ga4?: boolean; bing: boolean; yandex: boolean }; domain: string; schedule?: Schedule }

function NotConnected({ provider }: { provider: string }) {
  return (
    <div className="space-y-2">
      <p className="text-sm text-muted-foreground">Bu motor için entegrasyon kaydı yok. Kimlik bilgilerini ekleyince indeks ve trafik verisi burada görünür.</p>
      <Link to="/integrations" className="text-sm font-medium text-primary hover:underline" aria-label={`${provider} entegrasyonuna git`}>Entegrasyonlara git →</Link>
    </div>
  )
}
function fmt(n: number | undefined | null): string {
  return (n ?? 0).toLocaleString('tr-TR')
}
function TotalsLine({ totals }: { totals?: Totals }) {
  return (
    <p className="text-xs text-muted-foreground">
      {fmt(totals?.clicks)} tıklama · {fmt(totals?.impressions)} gösterim · CTR {((totals?.ctr ?? 0) * 100).toFixed(2)}% · ort. pozisyon {(totals?.position ?? 0).toFixed(1)}
    </p>
  )
}
function Queries({ rows }: { rows?: QueryRow[] }) {
  if (!rows || rows.length === 0) return null
  return (
    <div className="space-y-1">
      <p className="text-xs font-medium text-muted-foreground">Öne çıkan sorgular</p>
      {rows.slice(0, 5).map((r, i) => (
        <p key={`${r.query ?? r.key ?? i}`} className="flex justify-between gap-2 text-xs">
          <span className="truncate">{r.query ?? r.key}</span>
          <span className="shrink-0 text-muted-foreground">{fmt(r.clicks)} tık · {fmt(r.impressions)} gör</span>
        </p>
      ))}
    </div>
  )
}

export default function SeoIndexPage() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['seo-index'], queryFn: () => api.get<Resp>('seo_index.php') })
  const refresh = useMutation({
    mutationFn: () => api.post<{ ok: true; report: Report; configured: Resp['configured']; schedule?: Schedule }>('seo_index.php', {}),
    onSuccess: (res) => {
      const total = Object.values(res.report.providers).length
      const okCount = Object.values(res.report.providers).filter((p) => p?.ok).length
      toast.success(`İndeks verisi tazelendi (${okCount}/${total} motor başarılı).`)
      client.setQueryData(['seo-index'], { ok: true, report: res.report, configured: res.configured, domain: res.report.domain, schedule: res.schedule })
    },
    onError: (error: Error) => toast.error(error.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data) return null
  const report = data.report
  const gsc = report?.providers.google_search_console
  const ga4 = report?.providers.google_analytics
  const bing = report?.providers.bing
  const yandex = report?.providers.yandex
  const anyConfigured = data.configured.gsc || !!data.configured.ga4 || data.configured.bing || data.configured.yandex
  const schedule = data.schedule

  return (
    <PageBody>
      <PageHeader
        title="İndeks Takibi"
        action={
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> Yenile</Button>
            <Button size="sm" onClick={() => refresh.mutate()} disabled={refresh.isPending || !anyConfigured}><Search className="mr-1 h-4 w-4" /> {refresh.isPending ? 'Çekiliyor…' : 'Verileri tazele'}</Button>
          </div>
        }
      />
      <p className="text-sm text-muted-foreground">Google Search Console, Google Analytics 4, Bing Webmaster ve Yandex Webmaster verileri bağlı hesaplardan çekilir; son rapordan okunur. {data.domain ? <>Alan adı: <span className="font-medium text-foreground">{data.domain}</span></> : null}</p>
      {report ? <p className="text-xs text-muted-foreground">Son tazeleme: {new Date(report.generated_at).toLocaleString('tr-TR')}</p> : null}
      {schedule ? (
        <p className="text-xs text-muted-foreground">
          Otomatik tazeleme: {schedule.enabled ? `günlük açık (${schedule.interval_hours} saat)` : 'kapalı'}
          {schedule.last_run ? ` · son otomatik çalışma: ${new Date(schedule.last_run * 1000).toLocaleString('tr-TR')}` : ''}
          {schedule.enabled && schedule.next_run ? ` · sıradaki: ${new Date(schedule.next_run * 1000).toLocaleString('tr-TR')}` : ''}
        </p>
      ) : null}

      {!anyConfigured ? (
        <Card className="shadow-none">
          <CardContent className="flex flex-col items-start gap-3 py-6">
            <p className="text-sm text-muted-foreground">Henüz arama motoru entegrasyonu yok. Google Search Console, Bing Webmaster ve Yandex Webmaster verilerini burada görmek için bağlantı bilgilerini ekleyin.</p>
            <Button asChild size="sm" variant="outline"><Link to="/integrations">Entegrasyonlara git →</Link></Button>
          </CardContent>
        </Card>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-4">
          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Globe2 className="h-4 w-4" /> Google Search Console</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {!data.configured.gsc ? <NotConnected provider="Google Search Console" /> : !gsc ? (
                <p className="text-sm text-muted-foreground">Henüz veri çekilmedi. "Verileri tazele" düğmesine basın.</p>
              ) : !gsc.ok ? (
                <p className="text-sm text-red-600">{gsc.error || 'GSC verisi alınamadı.'}</p>
              ) : (
                <>
                  <p className="text-3xl font-bold">{gsc.in_index !== null && gsc.in_index !== undefined ? fmt(gsc.in_index) : fmt(gsc.submitted)} <span className="text-sm font-normal text-muted-foreground">{gsc.in_index !== null && gsc.in_index !== undefined ? 'indekste' : 'sitemap sayfası'}</span></p>
                  {gsc.submitted !== null && gsc.submitted !== undefined ? <p className="text-xs text-muted-foreground">Sitemap: gönderilen {fmt(gsc.submitted)} · indekslenen {fmt(gsc.in_index)}</p> : null}
                  <p className="text-xs text-muted-foreground">Son {gsc.days ?? 28} gün · {gsc.property}</p>
                  <TotalsLine totals={gsc.totals} />
                  <Queries rows={gsc.top_queries} />
                </>
              )}
            </CardContent>
          </Card>

          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Globe2 className="h-4 w-4" /> Google Analytics 4</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {!data.configured.ga4 ? <NotConnected provider="Google Analytics 4" /> : !ga4 ? (
                <p className="text-sm text-muted-foreground">Henüz veri çekilmedi. "Verileri tazele" düğmesine basın.</p>
              ) : !ga4.ok ? (
                <p className="text-sm text-red-600">{ga4.error || 'GA4 verisi alınamadı.'}</p>
              ) : (
                <>
                  <p className="text-3xl font-bold">{fmt(ga4.totals?.active_users)} <span className="text-sm font-normal text-muted-foreground">aktif kullanıcı</span></p>
                  <p className="text-xs text-muted-foreground">{fmt(ga4.totals?.sessions)} oturum · {fmt(ga4.totals?.page_views)} sayfa görüntüleme</p>
                  <p className="text-xs text-muted-foreground">Son {ga4.days ?? 28} gün · Property {ga4.property_id}</p>
                  {ga4.top_channels && ga4.top_channels.length > 0 ? (
                    <div className="space-y-1">
                      <p className="text-xs font-medium text-muted-foreground">Kanallar</p>
                      {ga4.top_channels.slice(0, 4).map((c) => (
                        <p key={c.channel} className="flex justify-between gap-2 text-xs">
                          <span className="truncate">{c.channel}</span>
                          <span className="shrink-0 text-muted-foreground">{fmt(c.sessions)} oturum</span>
                        </p>
                      ))}
                    </div>
                  ) : null}
                </>
              )}
            </CardContent>
          </Card>

          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Globe2 className="h-4 w-4" /> Bing Webmaster</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {!data.configured.bing ? <NotConnected provider="Bing Webmaster" /> : !bing ? (
                <p className="text-sm text-muted-foreground">Henüz veri çekilmedi.</p>
              ) : !bing.ok ? (
                <p className="text-sm text-red-600">{bing.error || 'Bing verisi alınamadı.'}</p>
              ) : (
                <>
                  <p className="text-3xl font-bold">{fmt(bing.in_index)} <span className="text-sm font-normal text-muted-foreground">indekste</span></p>
                  <p className="text-xs text-muted-foreground">Taranan {fmt(bing.crawled_pages)} sayfa · {fmt(bing.crawl_errors)} tarama hatası</p>
                  {(bing.quota?.daily || bing.quota?.monthly) ? <p className="text-xs text-muted-foreground">Gönderim kotası: günlük {fmt(bing.quota?.daily)} · aylık {fmt(bing.quota?.monthly)}</p> : null}
                  <TotalsLine totals={bing.totals} />
                  <Queries rows={bing.top_queries} />
                </>
              )}
            </CardContent>
          </Card>

          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Globe2 className="h-4 w-4" /> Yandex Webmaster</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              {!data.configured.yandex ? <NotConnected provider="Yandex Webmaster" /> : !yandex ? (
                <p className="text-sm text-muted-foreground">Henüz veri çekilmedi.</p>
              ) : !yandex.ok ? (
                <p className="text-sm text-red-600">{yandex.error || 'Yandex verisi alınamadı.'}</p>
              ) : (
                <>
                  <p className="text-3xl font-bold">{yandex.in_search !== null && yandex.in_search !== undefined ? fmt(yandex.in_search) : '—'} <span className="text-sm font-normal text-muted-foreground">aramada</span></p>
                  {yandex.indexing && Object.keys(yandex.indexing).length > 0 ? (
                    <p className="flex flex-wrap gap-1 text-xs">
                      {Object.entries(yandex.indexing).map(([code, val]) => (
                        <span key={code} className="rounded bg-muted px-1.5 py-0.5 text-muted-foreground">{code}: {fmt(val)}</span>
                      ))}
                    </p>
                  ) : null}
                  <p className="text-xs text-muted-foreground">Son {yandex.days ?? 30} gün · <code>{yandex.host_id}</code></p>
                </>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </PageBody>
  )
}
