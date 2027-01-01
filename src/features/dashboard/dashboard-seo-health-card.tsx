import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'

type IssueRow = { code: string; label: string; count: number }
type HealthPart = { score: number | null; at?: string; grade?: string }
type Health = {
  overall: number | null
  grade: string | null
  seo: HealthPart & { pages?: number; issues?: IssueRow[] }
  geo: HealthPart & { pages?: number; llms?: boolean | null; ai_policy?: boolean | null; issues?: IssueRow[] }
  perf: HealthPart & { warnings?: number; ok?: boolean | null }
  gate: HealthPart & { errors?: number; warnings?: number; ok?: boolean | null }
  vitals: { overall_rating: string; lcp: { p75: number | null; rating: string | null }; cls: { p75: number | null; rating: string | null }; inp: { p75: number | null; rating: string | null } } | null
}
type Resp = { ok: true; health: Health }

const tone = (score: number | null): string =>
  score === null ? 'text-muted-foreground' : score >= 90 ? 'text-emerald-600 dark:text-emerald-400' : score >= 75 ? 'text-blue-600 dark:text-blue-400' : score >= 60 ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400'

const gradeChip = (grade: string | null | undefined): string =>
  !grade ? 'bg-muted text-muted-foreground' : grade === 'A' ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : grade === 'B' ? 'bg-blue-500/15 text-blue-600 dark:text-blue-400' : grade === 'C' ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-red-500/15 text-red-600 dark:text-red-400'

const ratingText = (rating: string | null | undefined): string =>
  pt(rating === 'good' ? 'rating_iyi' : rating === 'ni' ? 'rating_gelistirilmeli' : rating === 'poor' ? 'rating_kotu' : 'rating_veri_yok')

export function SeoHealthCard() {
  const q = useQuery({ queryKey: ['seo-health'], queryFn: () => api.get<Resp>('seo_health.php') })
  const h = q.data?.health
  const rows = h
    ? [
        { key: 'seo', label: pt('seo_denetimi'), score: h.seo.score, sub: h.seo.score === null ? pt('henuz_tarama_yok') : `${pt('sayfa_adet', { sayi: h.seo.pages ?? 0 })} · ${h.seo.grade ?? ''}`, to: '/seo-denetimi' },
        { key: 'geo', label: pt('geo_denetimi'), score: h.geo.score, sub: h.geo.score === null ? pt('henuz_tarama_yok') : `${pt(h.geo.llms ? 'llms_var' : 'llms_yok')} · ${pt(h.geo.ai_policy ? 'ai_politikasi_acik' : 'ai_politikasi_tanimsiz')}`, to: '/geo-motoru' },
        { key: 'perf', label: pt('hiz_butcesi'), score: h.perf.score, sub: h.perf.score === null ? pt('henuz_rapor_yok') : pt('uyari_adet', { sayi: h.perf.warnings ?? 0 }), to: '/hiz-motoru' },
        { key: 'gate', label: pt('seo_kapisi'), score: h.gate.score, sub: h.gate.score === null ? pt('henuz_rapor_yok') : pt('hata_uyari', { hata: h.gate.errors ?? 0, uyari: h.gate.warnings ?? 0 }), to: '/seo' },
      ]
    : []

  return (
    <Card className="h-full">
      <CardHeader>
        <CardTitle>{pt('seo_geo_sagligi')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-1">
        {q.isLoading ? <p className="px-2 py-3 text-sm text-muted-foreground">{pt('yukleniyor')}</p> : null}
        {!q.isLoading && !h ? <p className="px-2 py-3 text-sm text-muted-foreground">{pt('saglik_ozeti_okunamadi')}</p> : null}
        {h ? (
          <div className="flex items-center gap-3 rounded-md bg-muted/40 px-2 py-2">
            <span className={`text-2xl font-bold tabular-nums ${tone(h.overall)}`}>{h.overall === null ? '—' : h.overall}</span>
            <span className={`rounded px-2 py-0.5 text-xs font-medium ${gradeChip(h.grade)}`}>{h.grade ?? '—'}</span>
            <span className="flex-1 text-xs text-muted-foreground">{pt('birlesik_skor')}</span>
          </div>
        ) : null}
        {rows.map((r) => (
          <Link key={r.key} to={r.to} className="flex items-center gap-3 rounded-md px-2 py-2 text-sm hover:bg-muted/70">
            <span className="flex-1 min-w-0">
              <span className="block font-medium">{r.label}</span>
              <span className="block truncate text-xs text-muted-foreground">{r.sub}</span>
            </span>
            <span className={`text-sm font-semibold tabular-nums ${tone(r.score)}`}>{r.score === null ? '—' : r.score}</span>
          </Link>
        ))}
        {h?.vitals ? (
          <p className="border-t border-border px-2 pt-3 text-xs text-muted-foreground">
            {pt('gercek_kullanici_30gun')}: LCP {h.vitals.lcp.p75 ?? '—'} ms ({ratingText(h.vitals.lcp.rating)}) · CLS {h.vitals.cls.p75 ?? '—'} · INP {h.vitals.inp.p75 ?? '—'} ms
          </p>
        ) : null}
      </CardContent>
    </Card>
  )
}
