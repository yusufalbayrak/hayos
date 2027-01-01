import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { toast } from 'sonner'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { formatWhen } from '@/lib/format-date'
import type { Revision } from './page-editor-utils'

export function RevisionsDialog({ open, setOpen, pageId, revisions, loading }: { open: boolean; setOpen: (open: boolean) => void; pageId: number; revisions?: Revision[]; loading: boolean }) {
  const client = useQueryClient()
  const restore = useMutation({
    mutationFn: (revisionId: number) => api.post('revisions.php?scope=page&action=restore', { revision_id: revisionId, id: pageId }),
    onSuccess: () => { toast.success(pt('rev_restored')); setOpen(false); void client.invalidateQueries({ queryKey: ['page', pageId] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  return <Dialog open={open} onOpenChange={setOpen}><DialogContent><DialogHeader><DialogTitle>{pt('rev_title')}</DialogTitle></DialogHeader><div className="max-h-72 space-y-2 overflow-auto">{loading ? pt('yukleniyor') : revisions?.map((revision) => <div key={revision.id} className="flex items-center justify-between gap-3 rounded-md border border-border p-3 text-sm"><div className="min-w-0"><p className="truncate font-medium">{revision.title}</p><p className="text-muted-foreground">{formatWhen(revision.created_at)}</p></div><Button variant="outline" size="sm" disabled={restore.isPending} onClick={() => restore.mutate(revision.id)}>{pt('rev_restore')}</Button></div>) ?? pt('rev_empty')}</div></DialogContent></Dialog>
}
