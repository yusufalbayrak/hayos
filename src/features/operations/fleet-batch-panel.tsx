import { Play } from 'lucide-react'
import { pt } from '@/lib/i18n'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { BatchResult, FleetSite } from './fleet-types'
import { actionLabel, resultBadge } from './fleet-types'

type FleetBatchPanelProps = {
  sites: FleetSite[]
  validSelected: number[]
  selected: number[]
  setSelected: (ids: number[]) => void
  batchAction: string
  setBatchAction: (value: string) => void
  lastResults: BatchResult[] | null
  setLastResults: (results: BatchResult[] | null) => void
  batch: { isPending: boolean; mutate: (vars: { action: string; ids: number[] }) => void }
}

export function FleetBatchPanel({ sites, validSelected, setSelected, batchAction, setBatchAction, lastResults, setLastResults, batch }: FleetBatchPanelProps) {
  return (
          <Card className="shadow-none">
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Play className="h-4 w-4" /> {pt('fl_batch_title')} <span className="rounded bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground">{pt('fl_selected_sites', { sayi: validSelected.length })}</span></CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <div className="flex flex-wrap items-end gap-2">
                <label className="text-xs text-muted-foreground" htmlFor="fleet-batch-action">Aksiyon
                  <select id="fleet-batch-action" value={batchAction} onChange={(e) => setBatchAction(e.target.value)} className="mt-1 block h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground">
                    <option value="rebuild">{pt('fl_republish')}</option>
                    <option value="cache_purge">{pt('fl_clear_cf')}</option>
                  </select>
                </label>
                <AlertDialog>
                  <AlertDialogTrigger asChild>
                    <Button size="sm" disabled={batch.isPending || validSelected.length === 0}>{batch.isPending ? pt('fl_running') : pt('fl_run_selected')}</Button>
                  </AlertDialogTrigger>
                  <AlertDialogContent>
                    <AlertDialogHeader>
                      <AlertDialogTitle>{pt('fl_batch_q')}</AlertDialogTitle>
                      <AlertDialogDescription>{pt('fl_batch_desc_a', { sayi: validSelected.length, islem: actionLabel(batchAction) })}{batchAction === 'rebuild' ? pt('fl_batch_rebuild_desc') : pt('fl_batch_purge_desc')}{pt('fl_batch_desc_b')}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                      <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                      <AlertDialogAction onClick={() => batch.mutate({ action: batchAction, ids: validSelected })} disabled={batch.isPending}>{batch.isPending ? pt('fl_running') : pt('fl_run')}</AlertDialogAction>
                    </AlertDialogFooter>
                  </AlertDialogContent>
                </AlertDialog>
                <Button size="sm" variant="outline" onClick={() => setSelected(sites.map((s) => s.id))} disabled={batch.isPending}>{pt('fl_select_all')}</Button>
                <Button size="sm" variant="outline" onClick={() => { setSelected([]); setLastResults(null) }} disabled={(validSelected.length === 0 && !lastResults) || batch.isPending}>{pt('fl_clear_selection')}</Button>
              </div>
              <p className="text-xs text-muted-foreground">{pt('fl_batch_tip')}</p>
              {lastResults && lastResults.length > 0 ? (
                <div className="space-y-2 border-t border-border pt-3">
                  <p className="text-xs font-medium text-muted-foreground">{pt('fl_last_batch_result')}</p>
                  {lastResults.map((r) => {
                    const rb = resultBadge(r.status)
                    return (
                      <div key={`${r.site_id}-${r.action}`} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2 text-xs">
                        <span className="font-medium">{r.site_name}</span>
                        <span className="text-muted-foreground">{actionLabel(r.action)}</span>
                        <span className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${rb.cls}`}>{rb.label}</span>
                        {r.release ? <span className="rounded bg-muted px-1.5 py-0.5">{r.release}</span> : null}
                        <span className="text-muted-foreground">{r.message}</span>
                      </div>
                    )
                  })}
                </div>
              ) : null}
            </CardContent>
          </Card>
  )
}
