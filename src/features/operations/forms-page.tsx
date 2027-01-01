import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Eye, FormInput, Plus, Trash2 } from 'lucide-react'
import { api, ApiError } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { toast } from 'sonner'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { BuilderDialog } from './form-builder-dialog'
import { PreviewDialog } from './form-preview-dialog'
import { SubsDialog } from './form-subs-dialog'
import type { FormRow } from './form-utils'

export default function FormsPage() {
  const [editing, setEditing] = useState<FormRow | null | 'new'>(null)
  const [viewing, setViewing] = useState<FormRow | null>(null)
  const [previewing, setPreviewing] = useState<FormRow | null>(null)
  const client = useQueryClient()
  const forms = useQuery({ queryKey: ['forms'], queryFn: () => api.get<{ forms: FormRow[] }>('forms.php').then((r) => r.forms) })
  const remove = useMutation({
    mutationFn: (id: number) => api.post('forms.php', { action: 'delete', id }),
    onSuccess: () => { toast.success('Form silindi.'); void client.invalidateQueries({ queryKey: ['forms'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  if (forms.isLoading) return <PageBody><LoadingState /></PageBody>
  if (forms.error) {
    if (forms.error instanceof ApiError && forms.error.code === 'forbidden') return <PageBody><PageHeader title="Formlar" /><EmptyState title={pt("yetkiniz_yok")} detail={pt("formlar_editor_yetkisi_gerektirir")} /></PageBody>
    return <PageBody><ErrorState error={forms.error} retry={() => void forms.refetch()} /></PageBody>
  }
  const rows = forms.data ?? []
  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title="Formlar" action={<Button onClick={() => setEditing('new')}><Plus aria-hidden="true" />{pt('form_olustur')}</Button>} />
      {rows.length ? (
        <div className="min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-card">
          <Table>
            <TableHeader className="sticky top-0 z-10 bg-card"><TableRow><TableHead>{pt('form')}</TableHead><TableHead>{pt('kisa_kod')}</TableHead><TableHead>{pt('alan')}</TableHead><TableHead>{pt('gonderim')}</TableHead><TableHead><span className="sr-only">{pt('islemler')}</span></TableHead></TableRow></TableHeader>
            <TableBody>
              {rows.map((f) => (
                <TableRow key={f.id}>
                  <TableCell><button type="button" className="text-left hover:underline" onClick={() => setEditing(f)}><span className="block font-medium">{f.name}</span></button></TableCell>
                  <TableCell>
                    <div className="flex items-center gap-1.5">
                      <code className="text-xs text-muted-foreground">[form={f.slug}]</code>
                      <Button variant="ghost" size="icon" className="size-6" aria-label={pt('kopyala')} onClick={() => { void navigator.clipboard.writeText(`[form=${f.slug}]`); toast.success(pt('kopyalandi')) }}><Copy className="size-3.5" /></Button>
                    </div>
                    <span className="block font-mono text-[11px] text-muted-foreground/70">/api/forms?slug={f.slug}</span>
                  </TableCell>
                  <TableCell>{Array.isArray(f.fields) ? f.fields.length : 0}</TableCell>
                  <TableCell>{f.subs}</TableCell>
                  <TableCell className="text-right">
                    <div className="flex gap-1 justify-end">
                      <Button variant="ghost" size="icon" aria-label={pt("formu_onizle")} onClick={() => setPreviewing(f)}><FormInput className="size-4" /></Button>
                      <Button variant="ghost" size="icon" aria-label={pt("gonderimleri_gor")} onClick={() => setViewing(f)}><Eye className="size-4" /></Button>
                      <AlertDialog>
                        <AlertDialogTrigger asChild>
                          <Button variant="ghost" size="icon" aria-label={`${f.name} formunu sil`}><Trash2 className="size-4 text-destructive" /></Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                          <AlertDialogHeader>
                            <AlertDialogTitle>Bu form silinsin mi?</AlertDialogTitle>
                            <AlertDialogDescription>"{f.name}" kalıcı olarak silinecek, gönderimler de kaybolacak.</AlertDialogDescription>
                          </AlertDialogHeader>
                          <AlertDialogFooter>
                            <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                            <AlertDialogAction className="bg-destructive text-destructive-foreground" disabled={remove.isPending} onClick={() => remove.mutate(f.id)}>{pt('sil')}</AlertDialogAction>
                          </AlertDialogFooter>
                        </AlertDialogContent>
                      </AlertDialog>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      ) : (
        <EmptyState title={pt("form_yok")} detail={pt("ilk_formunuzu_olusturun")} action={<Button onClick={() => setEditing('new')}><Plus aria-hidden="true" />{pt('form_olustur')}</Button>} />
      )}
      {editing ? <BuilderDialog item={editing} onClose={() => setEditing(null)} onSaved={() => void client.invalidateQueries({ queryKey: ['forms'] })} /> : null}
      {viewing ? <SubsDialog form={viewing} onClose={() => setViewing(null)} /> : null}
      {previewing ? <PreviewDialog form={previewing} onClose={() => setPreviewing(null)} /> : null}
    </PageBody>
  )
}
