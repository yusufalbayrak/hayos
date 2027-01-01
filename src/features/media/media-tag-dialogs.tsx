import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { pt } from '@/lib/i18n'

type MediaTagDialogsProps = {
  tagToRename: string | null
  setTagToRename: (value: string | null) => void
  renameValue: string
  setRenameValue: (value: string) => void
  renameTag: { isPending: boolean; mutate: (payload: { name: string; to: string }) => void }
  tagToDelete: string | null
  setTagToDelete: (value: string | null) => void
  deleteTag: { mutate: (name: string) => void }
}

export function MediaTagDialogs({
  tagToRename, setTagToRename, renameValue, setRenameValue, renameTag,
  tagToDelete, setTagToDelete, deleteTag,
}: MediaTagDialogsProps) {
  return (
    <>
      <Dialog open={tagToRename !== null} onOpenChange={(open) => { if (!open) setTagToRename(null) }}>
        <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-sm">
          <DialogHeader><DialogTitle>{pt('etiketi_yeniden_adlandir')}</DialogTitle><DialogDescription>{pt('bu_etiketi_tasiyan_tum_medya_kayitlari_g')}</DialogDescription></DialogHeader>
          <div className="space-y-1"><Label htmlFor="tag-rename">{pt('yeni_ad')}</Label><Input id="tag-rename" value={renameValue} onChange={(event) => setRenameValue(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter' && renameValue.trim() && tagToRename) renameTag.mutate({ name: tagToRename, to: renameValue.trim() }) }} /></div>
          <DialogFooter><Button variant="outline" onClick={() => setTagToRename(null)}>{pt('vazgec')}</Button><Button onClick={() => { const g = validateFirst([{ bad: !renameValue.trim(), message: pt('ad_alani_gerekli'), id: 'tag-rename' }]); if (!g.ok) { toast.error(g.message); return } if (tagToRename) renameTag.mutate({ name: tagToRename, to: renameValue.trim() }) }} disabled={renameTag.isPending}>{renameTag.isPending ? 'Kaydediliyor…' : pt('kaydet')}</Button></DialogFooter>
        </DialogContent>
      </Dialog>
      <AlertDialog open={tagToDelete !== null} onOpenChange={(open) => { if (!open) setTagToDelete(null) }}>
        <AlertDialogContent>
          <AlertDialogHeader><AlertDialogTitle>{pt('etiket_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>"{tagToDelete}" etiketi tüm medya kayıtlarından kaldırılacak. Dosyalar silinmez.</AlertDialogDescription></AlertDialogHeader>
          <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => { if (tagToDelete) deleteTag.mutate(tagToDelete) }}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}
