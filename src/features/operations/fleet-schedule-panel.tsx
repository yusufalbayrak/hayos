import { Clock } from 'lucide-react'
import { pt } from '@/lib/i18n'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import type { FleetSchedule, FleetSite } from './fleet-types'
import { actionLabel, frequencies, lastStatusBadge, scheduleStatus, weekdayName, weekdayOptions } from './fleet-types'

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
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Clock className="h-4 w-4" /> {pt('fl_schedules_title', { sayi: schedules.length })}</CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <div className="space-y-3 rounded-lg border border-border p-3">
                <p className="text-sm font-medium">{pt('fl_yeni_plan')}</p>
                <div className="grid gap-2 md:grid-cols-2 xl:grid-cols-4">
                  <label className="text-xs text-muted-foreground">{pt('fl_plan_name')}
                    <Input className="mt-1 h-9" placeholder={pt('fl_plan_name_ph')} value={schedForm.name} onChange={(e) => setSchedForm((f) => ({ ...f, name: e.target.value }))} />
                  </label>
                  <label className="text-xs text-muted-foreground">Aksiyon
                    <select value={schedForm.action} onChange={(e) => setSchedForm((f) => ({ ...f, action: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                      <option value="rebuild">{pt('fl_republish')}</option>
                      <option value="cache_purge">{pt('fl_clear_cf')}</option>
                    </select>
                  </label>
                  <label className="text-xs text-muted-foreground">{pt('fl_frequency')}
                    <select value={schedForm.frequency} onChange={(e) => setSchedForm((f) => ({ ...f, frequency: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                      {frequencies().map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                    </select>
                  </label>
                  {schedForm.frequency === 'once' ? (
                    <label className="text-xs text-muted-foreground">Tarih / saat
                      <Input type="datetime-local" className="mt-1 h-9" value={schedForm.run_at} onChange={(e) => setSchedForm((f) => ({ ...f, run_at: e.target.value }))} />
                    </label>
                  ) : schedForm.frequency === 'interval' ? (
                    <label className="text-xs text-muted-foreground">{pt('fl_interval')}
                      <Input type="number" min={15} max={10080} className="mt-1 h-9" value={schedForm.interval_minutes} onChange={(e) => setSchedForm((f) => ({ ...f, interval_minutes: e.target.value }))} />
                    </label>
                  ) : (
                    <label className="text-xs text-muted-foreground">Saat (HH:MM)
                      <Input type="time" className="mt-1 h-9" value={schedForm.time_of_day} onChange={(e) => setSchedForm((f) => ({ ...f, time_of_day: e.target.value }))} />
                    </label>
                  )}
                  {schedForm.frequency === 'weekly' ? (
                    <label className="text-xs text-muted-foreground">{pt('fl_weekday')}
                      <select value={schedForm.weekday} onChange={(e) => setSchedForm((f) => ({ ...f, weekday: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-2 text-sm">
                        {weekdayOptions().map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                      </select>
                    </label>
                  ) : null}
                </div>
                <div>
                  <p className="mb-1 text-xs text-muted-foreground">{pt('fl_sites_selected', { sayi: schedForm.site_ids.length })}</p>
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
                  <p className="text-xs text-muted-foreground">{pt('fl_sched_tip')}</p>
                  <Button size="sm" onClick={() => scheduleCreate.mutate()} disabled={scheduleCreate.isPending || !canSaveSched}>{scheduleCreate.isPending ? pt('store_saving') : pt('fl_save_plan')}</Button>
                </div>
              </div>
              {schedules.length === 0 ? <p className="text-sm text-muted-foreground">{pt('fl_no_schedules')}</p> : schedules.map((plan) => {
                const st = scheduleStatus(plan.status)
                const ls = plan.last_status ? lastStatusBadge(plan.last_status) : null
                const freqText = plan.frequency === 'once' ? pt('fl_freq_once', { tarih: plan.next_run_at || plan.run_at }) : plan.frequency === 'interval' ? pt('fl_freq_interval', { sayi: plan.interval_minutes ?? 0 }) : plan.frequency === 'daily' ? pt('fl_freq_daily', { saat: plan.time_of_day }) : pt('fl_freq_weekly', { gun: weekdayName(plan.weekday ?? 1), saat: plan.time_of_day ?? '' })
                const failedResults = (plan.last_results ?? []).filter((r) => r.status !== 'success').slice(0, 3)
                return (
                  <div key={plan.id} className="rounded-lg border border-border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-semibold">{plan.name}</span>
                      <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${st.cls}`}>{st.label}</span>
                      <span className="text-xs text-muted-foreground">{actionLabel(plan.action)} · {freqText} · {pt('fl_site_count', { sayi: plan.site_ids.length })}</span>
                      <div className="ml-auto flex gap-2">
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={pt('fl_run_plan_aria', { ad: plan.name })}>{scheduleRun.isPending && scheduleRun.variables === plan.id ? pt('fl_running') : pt('fl_run_now')}</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>{pt('fl_run_now_q')}</AlertDialogTitle><AlertDialogDescription>{pt('fl_run_now_desc', { ad: plan.name, sayi: plan.site_ids.length })}</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => scheduleRun.mutate(plan.id)} disabled={scheduleRun.isPending}>{scheduleRun.isPending ? pt('fl_running') : pt('fl_run')}</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                        {plan.status !== 'done' ? <Button size="sm" variant="outline" onClick={() => scheduleToggle.mutate(plan.id)} disabled={busy} aria-label={pt('fl_toggle_plan_aria', { ad: plan.name, islem: plan.status === 'active' ? pt('fl_pause_word') : pt('fl_activate_word') })}>{plan.status === 'active' ? pt('fl_pause') : pt('sel_activate')}</Button> : null}
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy} aria-label={pt('fl_delete_plan_aria', { ad: plan.name })}>{pt('sil')}</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>{pt('fl_delete_plan_q')}</AlertDialogTitle><AlertDialogDescription>{pt('fl_delete_plan_desc', { ad: plan.name })}</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => scheduleDelete.mutate(plan.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{pt('fl_next_run', { tarih: plan.next_run_at || '-' })}{plan.last_run_at ? pt('fl_last_run', { tarih: plan.last_run_at }) : pt('fl_never_ran')}{pt('fl_total_runs', { sayi: plan.run_count })}</p>
                    {ls ? (
                      <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        <span className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${ls.cls}`}>{pt('fl_last_outcome', { etiket: ls.label })}</span>
                        {plan.last_summary ? <span className="text-muted-foreground">{pt('fl_summary_counts', { basari: plan.last_summary.success, toplam: plan.last_summary.total })}{plan.last_summary.skipped ? pt('fl_summary_skipped', { sayi: plan.last_summary.skipped }) : ''}{plan.last_summary.failed ? pt('fl_summary_failed', { sayi: plan.last_summary.failed }) : ''}</span> : null}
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
