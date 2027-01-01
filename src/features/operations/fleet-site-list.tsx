import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { FleetSite } from './fleet-types'
import { badge } from './fleet-types'
import { pt } from '@/lib/i18n'

type FleetSiteListProps = {
  sites: FleetSite[]
  online: number
  offline: number
  pending: number
  setSelected: (updater: (prev: number[]) => number[]) => void
  validSelected: number[]
  ping: { isPending: boolean; variables?: number; mutate: (id: number) => void }
  remove: { mutate: (id: number) => void }
  busy: boolean
}

export function FleetSiteList({ sites, online, offline, pending, setSelected, validSelected, ping, remove, busy }: FleetSiteListProps) {
  return (
    <>
          <div className="grid gap-3 md:grid-cols-4">
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('fl_connected_sites')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{sites.length}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('fl_online')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-emerald-700 dark:text-emerald-400">{online}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('fl_offline')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-red-700 dark:text-red-400">{offline}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('fl_pending_card')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-amber-700 dark:text-amber-400">{pending}</p></CardContent></Card>
          </div>

          <Card className="shadow-none">
            <CardHeader><CardTitle className="text-base">{pt('fl_sites_title', { sayi: sites.length })}</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              {sites.map((site) => {
                const b = badge(site.status)
                const m = site.meta
                return (
                  <div key={site.id} className="rounded-lg border border-border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <input type="checkbox" checked={validSelected.includes(site.id)} onChange={() => setSelected((sel) => sel.includes(site.id) ? sel.filter((x) => x !== site.id) : [...sel, site.id])} aria-label={pt('fl_select_site_aria', { ad: site.name })} className="h-4 w-4 rounded border-input" />
                      <span className="font-semibold">{site.name}</span>
                      <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${b.cls}`}>{b.label}</span>
                      <a href={site.url} target="_blank" rel="noreferrer" className="text-xs text-primary underline">{site.url}</a>
                      {site.panel_url ? <a href={site.panel_url} target="_blank" rel="noreferrer" className="text-xs text-primary underline">{pt('fl_open_panel')}</a> : null}
                      <span className="text-xs text-muted-foreground">{pt('fl_key_tail', { deger: site.key_tail || '—' })}</span>
                      <div className="ml-auto flex gap-2">
                        <Button size="sm" variant="outline" onClick={() => ping.mutate(site.id)} disabled={busy} aria-label={pt('fl_check_site_aria', { ad: site.name })}>{ping.isPending && ping.variables === site.id ? pt('fl_pinging') : pt('sys_check')}</Button>
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={pt('fl_delete_site_aria', { ad: site.name })}>{pt('sil')}</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>{pt('fl_remove_q')}</AlertDialogTitle><AlertDialogDescription>{pt('fl_remove_desc', { ad: site.name })}</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => remove.mutate(site.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{site.last_seen_at ? pt('fl_last_seen', { tarih: site.last_seen_at }) : pt('fl_not_pinged')}{site.last_error ? pt('fl_error_suffix', { hata: site.last_error }) : ''}</p>
                    {site.status === 'online' ? (
                      <div className="mt-2 flex flex-wrap gap-2 text-xs">
                        <span className="rounded bg-muted px-2 py-0.5">{pt('fl_version_chip', { surum: m.version || '?' })}</span>
                        {m.site_name ? <span className="rounded bg-muted px-2 py-0.5">{m.site_name}</span> : null}
                        {m.theme ? <span className="rounded bg-muted px-2 py-0.5">{pt('fl_theme_chip', { deger: m.theme })}</span> : null}
                        {m.release ? <span className="rounded bg-muted px-2 py-0.5">{pt('fl_release_chip', { surum: m.release })}</span> : null}
                        <span className="rounded bg-muted px-2 py-0.5">{pt('fl_plugins_chip', { sayi: m.plugins_enabled ?? 0 })}</span>
                        <span className="rounded bg-muted px-2 py-0.5">SEO: {m.seo_score === null || m.seo_score === undefined ? '—' : m.seo_score}</span>
                        <span className="rounded bg-muted px-2 py-0.5">GEO: {m.geo_score === null || m.geo_score === undefined ? '—' : m.geo_score}</span>
                        <span className="rounded bg-muted px-2 py-0.5">{pt('fl_orders_paid_chip', { sayi: m.orders_paid ?? 0 })}</span>
                        {m.pending_submissions ? <span className="rounded bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300">{pt('fl_pending_subs_chip', { sayi: m.pending_submissions })}</span> : null}
                        {m.pending_payouts ? <span className="rounded bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300">{pt('fl_pending_payouts_chip', { sayi: m.pending_payouts })}</span> : null}
                      </div>
                    ) : null}
                  </div>
                )
              })}
            </CardContent>
          </Card>
    </>
  )
}
