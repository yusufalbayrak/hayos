import { CheckCircle2, XCircle } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { pt } from '@/lib/i18n'
import type { Dashboard } from './seo-dashboard-types'

export function SeoDashboardCards({ c }: { c: Dashboard['cards'] }) {
  return (
      <div className="grid gap-3 md:grid-cols-3">
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_kapi')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className="flex items-center gap-2 text-2xl font-semibold">
              {c.gate.errors === 0
                ? <CheckCircle2 className="size-6 text-emerald-600" aria-hidden="true" />
                : <XCircle className="size-6 text-destructive" aria-hidden="true" />}
              {c.gate.errors} {pt('panosu_hata')}
            </p>
            <p className="text-sm text-muted-foreground">
              {c.gate.pages} {pt('panosu_sayfa')} · {c.gate.warnings} {pt('panosu_uyari')}
            </p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_performans')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className="text-2xl font-semibold">{c.perf.warnings} {pt('panosu_uyari')}</p>
            <p className="text-sm text-muted-foreground">
              {c.perf.breaching_pages}/{c.perf.pages} {pt('panosu_sayfa')}
            </p>
            {c.css.files > 0 ? (
              <p className="text-xs text-muted-foreground">
                {pt('panosu_css_ozet', { kazanc: Math.round(c.css.saved_bytes / 1024), font: c.css.extracted_fonts })}
              </p>
            ) : null}
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_indexnow')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className={`text-2xl font-semibold ${c.indexnow.status === 'success' || c.indexnow.status === 'ok' ? 'text-emerald-600' : c.indexnow.status === 'error' ? 'text-destructive' : ''}`}>{c.indexnow.status === 'none' ? '-' : c.indexnow.status === 'success' || c.indexnow.status === 'ok' ? pt('fl_success_word') : c.indexnow.status === 'error' ? pt('hata') : c.indexnow.status}</p>
            <p className="text-sm text-muted-foreground">
              {c.indexnow.enabled ? `${c.indexnow.urls} URL · HTTP ${c.indexnow.http}` : pt('panosu_kapali')}
            </p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_robots')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className="text-2xl font-semibold">{c.robots.blocked} / {c.robots.blocked + c.robots.allowed}</p>
            <p className="text-sm text-muted-foreground">
              {c.robots.closed ? pt('panosu_arama_kapali') : pt('panosu_ai_engelli_izinli')}
            </p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_dogrulama')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className="text-2xl font-semibold">{c.verification.count}</p>
            <p className="truncate text-sm text-muted-foreground">
              {c.verification.names.length > 0 ? c.verification.names.join(', ') : pt('dogrulama_dosyasi_yok')}
            </p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_sitemap')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            <p className="text-2xl font-semibold">{c.sitemap.urls}</p>
            <p className="text-sm text-muted-foreground">{pt('panosu_sitemap_url')}</p>
          </CardContent>
        </Card>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('panosu_kart_baglanti')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1">
            {c.links.generated_at ? (
              <>
                <p className="flex items-center gap-2 text-2xl font-semibold">
                  {c.links.broken_links + c.links.broken_assets + c.links.loops === 0
                    ? <CheckCircle2 className="size-6 text-emerald-600" aria-hidden="true" />
                    : <XCircle className="size-6 text-destructive" aria-hidden="true" />}
                  {c.links.broken_links + c.links.broken_assets + c.links.loops} {pt('panosu_hata')}
                </p>
                <p className="text-sm text-muted-foreground">
                  {pt('panosu_baglanti_ozet', { link: c.links.links + c.links.assets, yonlendirme: c.links.redirected + c.links.chains })}
                </p>
              </>
            ) : (
              <p className="text-sm text-muted-foreground">{pt('panosu_baglanti_yok')}</p>
            )}
          </CardContent>
        </Card>
      </div>
  )
}
