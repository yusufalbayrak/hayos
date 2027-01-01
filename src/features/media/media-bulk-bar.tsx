import { Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { pt } from '@/lib/i18n'
import type { MediaRow } from '@/lib/api/types'

type MediaBulkBarProps = {
  selectedIds: number[]
  setSelectedIds: (ids: number[]) => void
  rows: MediaRow[]
  bulkDelete: () => Promise<void>
}

export function MediaBulkBar({ selectedIds, setSelectedIds, rows, bulkDelete }: MediaBulkBarProps) {
  if (selectedIds.length === 0) return null
  return (
              <div className="mt-5 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 p-3">
                <span className="text-sm font-medium">{pt('mb_selected', { sayi: selectedIds.length })}</span>
                <Button variant="outline" size="sm" onClick={() => setSelectedIds(rows.map((item) => item.id))}>{pt('mb_select_all', { sayi: rows.length })}</Button>
                <AlertDialog>
                  <AlertDialogTrigger asChild><Button variant="destructive" size="sm"><Trash2 className="size-4" />{pt('secilenleri_sil')}</Button></AlertDialogTrigger>
                  <AlertDialogContent>
                    <AlertDialogHeader><AlertDialogTitle>{pt('secilen_medya_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bir_yazida_kullanilan_dosyalar_silinmez')}</AlertDialogDescription></AlertDialogHeader>
                    <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => void bulkDelete()}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                  </AlertDialogContent>
                </AlertDialog>
                <Button variant="ghost" size="sm" onClick={() => setSelectedIds([])}>{pt('secimi_kaldir')}</Button>
              </div>
  )
}
