import { Clock } from 'lucide-react'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import type { FleetSchedule, FleetSite } from './fleet-types'
import { ACTION_LABELS, FREQUENCIES, WEEKDAYS, lastStatusBadge, scheduleStatus } from './fleet-types'

export type FleetScheduleForm = { name: string; action: string; site_ids: number[]; frequency: string; run_at: string; time_of_day: string; weekday: string; interval_minutes: string }

type FleetSchedulePanelProps = {
  sites: FleetSite[]
  schedules: FleetSchedule[]
  schedForm: FleetScheduleForm
  setSchedForm: (updater: (prev: FleetScheduleForm) => FleetScheduleForm) => void
  canSaveSched: boolean
  scheduleCreate: { isPending: boolean; mutate: () => void }
  scheduleRun: { isPending: boolean; variables?: number; mutate: (id: number) => void }
  scheduleToggle: { mutate: (id: number) => void }
  scheduleDelete: { mutate: (id: number) => void }
  busy: boolean
}

export function FleetSchedulePanel({ sites, schedules, schedForm, setSchedForm, canSaveSched, scheduleCreate, scheduleRun, scheduleToggle, scheduleDelete, busy }: FleetSchedulePanelProps) {
  return (
          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Clock className="h-4 w-4" /> Zamanlanmış işlemler ({schedules.length})</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <div className="space-y-3 rounded-lg border border-border p-3">
                <p className="text-sm font-medium">Yeni plan</p>
                <div className="grid gap-2 md:grid-cols-2 xl:grid-cols-4">
                  <label className="text-xs text-muted-foreground">Plan adı
                    <Input className="mt-1 h-9" placeholder="örn. Gece yeniden yayınlama" value={schedForm.name} onChange={(e) => setSchedForm((f) => ({ ...f, name: e.target.value }))} />
                  </label>
                  <label className="text-xs text-muted-foreground">Aksiyon
                    <select value={schedForm.action} onChange={(e) => setSchedForm((f) => ({ ...f, action: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                      <option value="rebuild">Yeniden yayınla</option>
                      <option value="cache_purge">Cloudflare önbelleğini temizle</option>
                    </select>
                  </label>
                  <label className="text-xs text-muted-foreground">Sıklık
                    <select value={schedForm.frequency} onChange={(e) => setSchedForm((f) => ({ ...f, frequency: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                      {FREQUENCIES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                    </select>
                  </label>
                  {schedForm.frequency === 'once' ? (
                    <label className="text-xs text-muted-foreground">Tarih / saat
                      <Input type="datetime-local" className="mt-1 h-9" value={schedForm.run_at} onChange={(e) => setSchedForm((f) => ({ ...f, run_at: e.target.value }))} />
                    </label>
                  ) : schedForm.frequency === 'interval' ? (
                    <label className="text-xs text-muted-foreground">Aralık (dakika, 15-10080)
                      <Input type="number" min={15} max={10080} className="mt-1 h-9" value={schedForm.interval_minutes} onChange={(e) => setSchedForm((f) => ({ ...f, interval_minutes: e.target.value }))} />
                    </label>
                  ) : (
                    <label className="text-xs text-muted-foreground">Saat (HH:MM)
                      <Input type="time" className="mt-1 h-9" value={schedForm.time_of_day} onChange={(e) => setSchedForm((f) => ({ ...f, time_of_day: e.target.value }))} />
                    </label>
                  )}
                  {schedForm.frequency === 'weekly' ? (
                    <label className="text-xs text-muted-foreground">Haftanın günü
                      <select value={schedForm.weekday} onChange={(e) => setSchedForm((f) => ({ ...f, weekday: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                        {Object.entries(WEEKDAYS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                      </select>
                    </label>
                  ) : null}
                </div>
                <div>
                  <p className="mb-1 text-xs text-muted-foreground">Siteler ({schedForm.site_ids.length} seçili)</p>
                  <div className="flex flex-wrap gap-x-4 gap-y-1">
                    {sites.map((site) => (
                      <label key={site.id} className="flex items-center gap-1.5 text-xs">
                        <input type="checkbox" checked={schedForm.site_ids.includes(site.id)} onChange={() => setSchedForm((f) => ({ ...f, site_ids: f.site_ids.includes(site.id) ? f.site_ids.filter((x) => x !== site.id) : [...f.site_ids, site.id] }))} />
                        {site.name}
                      </label>
                    ))}
                  </div>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="text-xs text-muted-foreground">Planlar dakikada bir otomatik kontrol edilir; vadesi gelenler çalıştırılır. Beklemeden tetiklemek için üstteki "Vadesi gelenleri çalıştır" düğmesini kullanabilirsiniz.</p>
                  <Button size="sm" onClick={() => scheduleCreate.mutate()} disabled={scheduleCreate.isPending || !canSaveSched}>{scheduleCreate.isPending ? 'Kaydediliyor…' : 'Planı kaydet'}</Button>
                </div>
              </div>
              {schedules.length === 0 ? <p className="text-sm text-muted-foreground">Henüz zamanlanmış plan yok.</p> : schedules.map((plan) => {
                const st = scheduleStatus(plan.status)
                const ls = plan.last_status ? lastStatusBadge(plan.last_status) : null
                const freqText = plan.frequency === 'once' ? `Tek seferlik · ${plan.next_run_at || plan.run_at}` : plan.frequency === 'interval' ? `Her ${plan.interval_minutes} dakika` : plan.frequency === 'daily' ? `Her gün ${plan.time_of_day}` : `Haftalık (${WEEKDAYS[plan.weekday ?? 1] ?? '?'}) ${plan.time_of_day}`
                const failedResults = (plan.last_results ?? []).filter((r) => r.status !== 'success').slice(0, 3)
                return (
                  <div key={plan.id} className="rounded-lg border border-border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-semibold">{plan.name}</span>
                      <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${st.cls}`}>{st.label}</span>
                      <span className="text-xs text-muted-foreground">{ACTION_LABELS[plan.action] ?? plan.action} · {freqText} · {plan.site_ids.length} site</span>
                      <div className="ml-auto flex gap-2">
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={`${plan.name} planını şimdi çalıştır`}>{scheduleRun.isPending && scheduleRun.variables === plan.id ? 'Çalıştırılıyor…' : 'Şimdi çalıştır'}</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>Plan şimdi çalıştırılsın mı?</AlertDialogTitle><AlertDialogDescription>{plan.name} planı vadesini beklemeden {plan.site_ids.length} sitede çalıştırılacak. Sonuçlar plan kaydına işlenir.</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>Vazgeç</AlertDialogCancel><AlertDialogAction onClick={() => scheduleRun.mutate(plan.id)} disabled={scheduleRun.isPending}>{scheduleRun.isPending ? 'Çalıştırılıyor…' : 'Çalıştır'}</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                        {plan.status !== 'done' ? <Button size="sm" variant="outline" onClick={() => scheduleToggle.mutate(plan.id)} disabled={busy} aria-label={`${plan.name} planını ${plan.status === 'active' ? 'duraklat' : 'etkinleştir'}`}>{plan.status === 'active' ? 'Duraklat' : 'Etkinleştir'}</Button> : null}
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={`${plan.name} planını sil`}>Sil</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>Plan silinsin mi?</AlertDialogTitle><AlertDialogDescription>{plan.name} planı silinecek; çalışma geçmişi de kaybolur.</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>Vazgeç</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => scheduleDelete.mutate(plan.id)}>Sil</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">Sonraki çalışma: {plan.next_run_at || '—'}{plan.last_run_at ? ` · Son çalışma: ${plan.last_run_at}` : ' · Henüz çalışmadı'} · Toplam {plan.run_count} çalışma</p>
                    {ls ? (
                      <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        <span className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${ls.cls}`}>Son sonuç: {ls.label}</span>
                        {plan.last_summary ? <span className="text-muted-foreground">{plan.last_summary.success}/{plan.last_summary.total} başarılı{plan.last_summary.skipped ? ` · ${plan.last_summary.skipped} atlandı` : ''}{plan.last_summary.failed ? ` · ${plan.last_summary.failed} başarısız` : ''}</span> : null}
                        {failedResults.map((r, i) => <span key={`${r.site_id}-${i}`} className="rounded bg-red-500/10 px-1.5 py-0.5 text-red-700 dark:text-red-300">{r.site_name}: {r.message}</span>)}
                      </div>
                    ) : null}
                  </div>
                )
              })}
            </CardContent>
          </Card>
  )
}
