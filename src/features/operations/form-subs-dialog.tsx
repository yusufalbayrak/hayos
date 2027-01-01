import { useMemo } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { EmptyState, LoadingState } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'
import type { FormRow, Submission } from './form-utils'

export function SubsDialog({ form, onClose }: { form: FormRow; onClose: () => void }) {
  const client = useQueryClient()
  const subs = useQuery({ queryKey: ['subs', form.id], queryFn: () => api.get<{ submissions: Submission[] }>(`forms.php?action=submissions&form_id=${form.id}`).then((r) => r.submissions) })
  const mark = useMutation({
    mutationFn: ({ id, action }: { id: number; action: 'read' | 'delete_sub' }) => api.post('forms.php', { action, id }),
    onSuccess: () => void client.invalidateQueries({ queryKey: ['subs', form.id] }),
    onError: (error: Error) => toast.error(error.message),
  })
  const keys = useMemo(() => { const set = new Set<string>(); (subs.data ?? []).forEach((s) => Object.keys(s.data).forEach((k) => set.add(k))); return [...set] }, [subs.data])
  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-5xl">
        <DialogHeader><DialogTitle>{pt('fs_title', { ad: form.name })}</DialogTitle></DialogHeader>
        {subs.isLoading ? <LoadingState /> : (subs.data ?? []).length ? (
          <div className="overflow-x-auto rounded-md border border-border">
            <Table>
              <TableHeader><TableRow><TableHead className="w-32">{pt('tarih')}</TableHead>{keys.map((k) => <TableHead key={k}>{k}</TableHead>)}<TableHead><span className="sr-only">{pt('islemler')}</span></TableHead></TableRow></TableHeader>
              <TableBody>
                {(subs.data ?? []).map((s) => (
                  <TableRow key={s.id} className={s.is_read ? '' : 'bg-primary/5'}>
                    <TableCell className="whitespace-nowrap text-xs text-muted-foreground">{formatWhen(s.created_at)}</TableCell>
                    {keys.map((k) => { const val = s.data[k]; return <TableCell key={k} className="max-w-48 truncate text-sm">{Array.isArray(val) ? val.join(', ') : (val ?? '·')}</TableCell> })}
                    <TableCell className="text-right"><div className="flex gap-1 justify-end">{s.is_read ? null : <Button variant="ghost" size="sm" onClick={() => mark.mutate({ id: s.id, action: 'read' })}>{pt('okundu')}</Button>}<Button variant="ghost" size="icon" aria-label={pt("gonderimi_sil")} onClick={() => mark.mutate({ id: s.id, action: 'delete_sub' })}><Trash2 className="size-4 text-destructive" /></Button></div></TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        ) : <EmptyState title={pt("gonderim_yok")} detail={pt("bu_forma_henuz_yanit_gelmedi")} />}
      </DialogContent>
    </Dialog>
  )
}
