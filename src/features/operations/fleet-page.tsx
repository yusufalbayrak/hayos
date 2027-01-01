import { Clock, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { FleetBatchPanel } from './fleet-batch-panel'
import { FleetConnectCard } from './fleet-connect-card'
import { FleetSchedulePanel } from './fleet-schedule-panel'
import { FleetSiteAddCard } from './fleet-site-add-card'
import { FleetSiteList } from './fleet-site-list'
import { useFleet } from './use-fleet'

export default function FleetPage() {
  const {
    q, form, setForm, selected, setSelected, batchAction, setBatchAction,
    lastResults, setLastResults, schedForm, setSchedForm,
    rotate, add, ping, pingAll, batch, scheduleCreate, scheduleRun, scheduleToggle, scheduleRunDue, scheduleDelete, remove, copy,
  } = useFleet()

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data) return null
  const online = data.sites.filter((s) => s.status === 'online').length
  const pending = data.sites.filter((s) => s.status === 'pending').length
  const offline = data.sites.length - online - pending
  const busy = ping.isPending || pingAll.isPending || remove.isPending || batch.isPending || scheduleRun.isPending || scheduleToggle.isPending || scheduleDelete.isPending || scheduleRunDue.isPending
  const schedules = data.schedules ?? []
  const canSaveSched = schedForm.name.trim() !== ''
    && schedForm.site_ids.length > 0
    && (schedForm.frequency !== 'once' || schedForm.run_at.trim() !== '')
    && (schedForm.frequency !== 'interval' || Number(schedForm.interval_minutes) >= 15)
    && ((schedForm.frequency !== 'daily' && schedForm.frequency !== 'weekly') || schedForm.time_of_day.trim() !== '')
  const validSelected = selected.filter((id) => data.sites.some((s) => s.id === id))

  return (
    <PageBody>
      <PageHeader
        title="Fleet"
        action={data.sites.length > 0 ? (
          <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="outline" onClick={() => scheduleRunDue.mutate()} disabled={scheduleRunDue.isPending || schedules.length === 0} title={schedules.length === 0 ? 'Henüz zamanlanmış plan yok' : undefined}><Clock className="mr-1 h-4 w-4" /> {scheduleRunDue.isPending ? 'Çalıştırılıyor…' : 'Vadesi gelenleri çalıştır'}</Button>
            <Button size="sm" variant="outline" onClick={() => pingAll.mutate()} disabled={pingAll.isPending}><RefreshCw className="mr-1 h-4 w-4" /> {pingAll.isPending ? 'Yoklanıyor…' : 'Tümünü kontrol et'}</Button>
          </div>
        ) : undefined}
      />
      <p className="text-sm text-muted-foreground">Birden çok HayOS sitesini tek panelden izleyin; sürüm, yayın, tema, eklenti, SEO/GEO ve mağaza özetini görün. Site anahtarları şifreli saklanır.</p>

      {data.sites.length === 0 ? (
        <>
          <div className="rounded-lg border border-dashed border-border px-4 py-3 text-sm text-muted-foreground">Henüz site eklenmedi. İlk sitenizi eklediğinizde durum kartları, toplu işlemler ve zamanlanmış planlar burada görünecek.</div>
          <FleetSiteAddCard form={form} setForm={setForm} add={add} />
        </>
      ) : (
        <>
          <FleetSiteList
            sites={data.sites}
            online={online}
            offline={offline}
            pending={pending}
            setSelected={setSelected}
            validSelected={validSelected}
            ping={ping}
            remove={remove}
            busy={busy}
          />
          <FleetBatchPanel
            sites={data.sites}
            validSelected={validSelected}
            selected={selected}
            setSelected={setSelected}
            batchAction={batchAction}
            setBatchAction={setBatchAction}
            lastResults={lastResults}
            setLastResults={setLastResults}
            batch={batch}
          />
          <FleetSchedulePanel
            sites={data.sites}
            schedules={schedules}
            schedForm={schedForm}
            setSchedForm={setSchedForm}
            canSaveSched={canSaveSched}
            scheduleCreate={scheduleCreate}
            scheduleRun={scheduleRun}
            scheduleToggle={scheduleToggle}
            scheduleDelete={scheduleDelete}
            busy={busy}
          />
          <FleetSiteAddCard form={form} setForm={setForm} add={add} />
        </>
      )}

      <FleetConnectCard config={data.config} copy={copy} rotate={rotate} />
    </PageBody>
  )
}
