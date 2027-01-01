import { Play } from 'lucide-react'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { BatchResult, FleetSite } from './fleet-types'
import { ACTION_LABELS, resultBadge } from './fleet-types'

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
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Play className="h-4 w-4" /> Toplu işlem <span className="rounded bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground">{validSelected.length} site seçili</span></CardTitle></CardHeader>
            <CardContent className="space-y-3">
              <div className="flex flex-wrap items-end gap-2">
                <label className="text-xs text-muted-foreground" htmlFor="fleet-batch-action">Aksiyon
                  <select id="fleet-batch-action" value={batchAction} onChange={(e) => setBatchAction(e.target.value)} className="mt-1 block h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground">
                    <option value="rebuild">Yeniden yayınla</option>
                    <option value="cache_purge">Cloudflare önbelleğini temizle</option>
                  </select>
                </label>
                <AlertDialog>
                  <AlertDialogTrigger asChild>
                    <Button size="sm" disabled={batch.isPending || validSelected.length === 0}>{batch.isPending ? 'Çalıştırılıyor…' : 'Seçili sitelerde çalıştır'}</Button>
                  </AlertDialogTrigger>
                  <AlertDialogContent>
                    <AlertDialogHeader>
                      <AlertDialogTitle>Toplu işlem çalıştırılsın mı?</AlertDialogTitle>
                      <AlertDialogDescription>{validSelected.length} sitede "{ACTION_LABELS[batchAction]}" çalıştırılacak. {batchAction === 'rebuild' ? 'Her site mevcut içerik ve temayla yeniden yayınlanır; SEO/performans kapıları devredeyse yayın reddedilebilir.' : 'Cloudflare entegrasyonu tanımlı olmayan siteler atlanır.'} İşlemler sırayla yürütülür ve sonuçlar aşağıda listelenir.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                      <AlertDialogCancel>Vazgeç</AlertDialogCancel>
                      <AlertDialogAction onClick={() => batch.mutate({ action: batchAction, ids: validSelected })} disabled={batch.isPending}>{batch.isPending ? 'Çalıştırılıyor…' : 'Çalıştır'}</AlertDialogAction>
                    </AlertDialogFooter>
                  </AlertDialogContent>
                </AlertDialog>
                <Button size="sm" variant="outline" onClick={() => setSelected(sites.map((s) => s.id))} disabled={batch.isPending}>Tümünü seç</Button>
                <Button size="sm" variant="outline" onClick={() => { setSelected([]); setLastResults(null) }} disabled={(validSelected.length === 0 && !lastResults) || batch.isPending}>Seçimi temizle</Button>
              </div>
              <p className="text-xs text-muted-foreground">Seçili sitelerde işlem sırayla çalışır ve her sitenin sonucu tek tek raporlanır. Yeniden yayınlama başarısız olursa sitedeki mevcut yayın korunur.</p>
              {lastResults && lastResults.length > 0 ? (
                <div className="space-y-2 border-t border-border pt-3">
                  <p className="text-xs font-medium text-muted-foreground">Son toplu işlem sonucu</p>
                  {lastResults.map((r) => {
                    const rb = resultBadge(r.status)
                    return (
                      <div key={`${r.site_id}-${r.action}`} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2 text-xs">
                        <span className="font-medium">{r.site_name}</span>
                        <span className="text-muted-foreground">{ACTION_LABELS[r.action] ?? r.action}</span>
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
