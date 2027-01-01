import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { FleetSite } from './fleet-types'
import { badge } from './fleet-types'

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
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Bağlı site</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{sites.length}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Çevrimiçi</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-emerald-700 dark:text-emerald-400">{online}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Çevrimdışı</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-red-700 dark:text-red-400">{offline}</p></CardContent></Card>
            <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Bekleyen</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold text-amber-700 dark:text-amber-400">{pending}</p></CardContent></Card>
          </div>

          <Card className="shadow-none">
            <CardHeader><CardTitle className="text-base">Siteler ({sites.length})</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              {sites.map((site) => {
                const b = badge(site.status)
                const m = site.meta
                return (
                  <div key={site.id} className="rounded-lg border border-border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <input type="checkbox" checked={validSelected.includes(site.id)} onChange={() => setSelected((sel) => sel.includes(site.id) ? sel.filter((x) => x !== site.id) : [...sel, site.id])} aria-label={`${site.name} seç`} className="h-4 w-4 rounded border-input" />
                      <span className="font-semibold">{site.name}</span>
                      <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${b.cls}`}>{b.label}</span>
                      <a href={site.url} target="_blank" rel="noreferrer" className="text-xs text-primary underline">{site.url}</a>
                      {site.panel_url ? <a href={site.panel_url} target="_blank" rel="noreferrer" className="text-xs text-primary underline">Paneli aç</a> : null}
                      <span className="text-xs text-muted-foreground">anahtar {site.key_tail || '—'}</span>
                      <div className="ml-auto flex gap-2">
                        <Button size="sm" variant="outline" onClick={() => ping.mutate(site.id)} disabled={busy} aria-label={`${site.name} sitesini kontrol et`}>{ping.isPending && ping.variables === site.id ? 'Yoklanıyor…' : 'Kontrol et'}</Button>
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={`${site.name} sitesini sil`}>Sil</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>Site Fleet listesinden çıkarılsın mı?</AlertDialogTitle><AlertDialogDescription>{site.name} kaydı ve şifreli anahtarı silinecek; uzaktaki sitede değişiklik yapılmaz.</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>Vazgeç</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => remove.mutate(site.id)}>Sil</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{site.last_seen_at ? `Son görülme: ${site.last_seen_at}` : 'Henüz yoklanmadı'}{site.last_error ? ` · Hata: ${site.last_error}` : ''}</p>
                    {site.status === 'online' ? (
                      <div className="mt-2 flex flex-wrap gap-2 text-xs">
                        <span className="rounded bg-muted px-2 py-0.5">Sürüm v{m.version || '?'}</span>
                        {m.site_name ? <span className="rounded bg-muted px-2 py-0.5">{m.site_name}</span> : null}
                        {m.theme ? <span className="rounded bg-muted px-2 py-0.5">Tema: {m.theme}</span> : null}
                        {m.release ? <span className="rounded bg-muted px-2 py-0.5">Yayın: {m.release}</span> : null}
                        <span className="rounded bg-muted px-2 py-0.5">Eklenti: {m.plugins_enabled ?? 0}</span>
                        <span className="rounded bg-muted px-2 py-0.5">SEO: {m.seo_score === null || m.seo_score === undefined ? '—' : m.seo_score}</span>
                        <span className="rounded bg-muted px-2 py-0.5">GEO: {m.geo_score === null || m.geo_score === undefined ? '—' : m.geo_score}</span>
                        <span className="rounded bg-muted px-2 py-0.5">Ödenen sipariş: {m.orders_paid ?? 0}</span>
                        {m.pending_submissions ? <span className="rounded bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300">Bekleyen başvuru: {m.pending_submissions}</span> : null}
                        {m.pending_payouts ? <span className="rounded bg-amber-500/15 px-2 py-0.5 text-amber-700 dark:text-amber-300">Bekleyen hakediş: {m.pending_payouts}</span> : null}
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
