import { Copy, ExternalLink, MoreHorizontal } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { EmptyState } from '@/components/shared/page'
import { copyText } from '@/lib/clipboard'
import { toast } from 'sonner'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'
import type { MediaRow } from '@/lib/api/types'
import { MediaThumb } from './media-thumb'
import { ALL, formatKb, kindLabel, kindOf, type TypeFilter, type UsageFilter, type ViewMode } from './media-utils'

type MediaLibraryProps = {
  rows: MediaRow[]
  view: ViewMode
  selectMode: boolean
  selectedIds: number[]
  setSelectedIds: (ids: number[]) => void
  selectedSet: Set<number>
  folder: string
  q: string
  typeFilter: TypeFilter
  usageFilter: UsageFilter
  tagFilter: string
  dateFilter: string
  pickItem: (item: MediaRow) => void
  toggleSelected: (id: number, checked: boolean) => void
  setSelected: (item: MediaRow | null) => void
  srcFor: (item: Pick<MediaRow, 'id' | 'filename'>) => string
  removeMedia: { mutate: (id: number) => void }
}

export function MediaLibrary({
  rows, view, selectMode, selectedIds, setSelectedIds, selectedSet, folder, q,
  typeFilter, usageFilter, tagFilter, dateFilter, pickItem, toggleSelected, setSelected, srcFor, removeMedia,
}: MediaLibraryProps) {
  return (
    <>
            {rows.length === 0 ? <div className="mt-5"><EmptyState title={pt("medya_bulunamadi")} detail={folder !== ALL || q || typeFilter !== 'all' || usageFilter !== 'all' || tagFilter !== ALL || dateFilter !== 'all' ? pt('filtreleri_degistirin_veya_yeni_dosya_yu') : pt('dosyalarinizi_surukleyip_birakarak_veya')} /></div>
              : view === 'grid' ? (
                <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                  {rows.map((item) => (
                    <div key={item.id} role="button" tabIndex={0} onClick={() => pickItem(item)} onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); pickItem(item) } }} className={`group relative cursor-pointer overflow-hidden rounded-lg border bg-card text-left outline-none transition-colors focus-visible:ring-2 focus-visible:ring-ring ${selectedSet.has(item.id) ? 'border-primary ring-2 ring-primary' : 'border-border hover:border-primary'}`}>
                      {selectMode ? <span className="absolute left-2 top-2 z-10 rounded bg-background/85 p-0.5" onClick={(event) => event.stopPropagation()}><Checkbox aria-label={pt('dosya_sec_ad', { ad: item.orig_name || item.filename })} checked={selectedSet.has(item.id)} onCheckedChange={(checked) => toggleSelected(item.id, checked === true)} /></span> : null}
                      <div className="flex aspect-square items-center justify-center overflow-hidden bg-muted">
                        <MediaThumb item={item} src={srcFor(item)} />
                      </div>
                      <div className="p-2"><p className="truncate text-xs font-medium">{item.orig_name || item.filename}</p><p className="truncate text-xs text-muted-foreground">{formatKb(item.size_kb)}{item.width > 0 ? ` · ${item.width}×${item.height}` : ` · ${kindLabel(kindOf(item.mime))}`}</p></div>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="mt-5 overflow-x-auto rounded-lg border border-border bg-card">
                  <Table>
                    <TableHeader className="sticky top-0 z-10 bg-card"><TableRow>
                      <TableHead className="w-10"><Checkbox aria-label={pt("sayfadaki_tum_medyayi_sec")} checked={rows.length > 0 && selectedIds.length === rows.length} onCheckedChange={(checked) => setSelectedIds(checked === true ? rows.map((item) => item.id) : [])} /></TableHead>
                      <TableHead>{pt('dosya')}</TableHead><TableHead>{pt('tur')}</TableHead><TableHead>{pt('boyut')}</TableHead><TableHead>{pt('olculer')}</TableHead><TableHead>{pt('tarih')}</TableHead><TableHead>{pt('kullanim')}</TableHead><TableHead className="w-10" />
                    </TableRow></TableHeader>
                    <TableBody>
                      {rows.map((item) => (
                        <TableRow key={item.id} className="cursor-pointer" onClick={() => setSelected(item)}>
                          <TableCell onClick={(event) => event.stopPropagation()}><Checkbox aria-label={pt('dosya_sec_ad', { ad: item.orig_name || item.filename })} checked={selectedSet.has(item.id)} onCheckedChange={(checked) => toggleSelected(item.id, checked === true)} /></TableCell>
                          <TableCell>
                            <span className="flex items-center gap-3">
                              <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded bg-muted"><MediaThumb item={item} src={srcFor(item)} /></span>
                              <span className="min-w-0"><span className="block truncate font-medium">{item.orig_name || item.filename}</span><span className="block truncate font-mono text-xs text-muted-foreground">{item.filename}</span></span>
                            </span>
                          </TableCell>
                          <TableCell className="text-muted-foreground">{kindLabel(kindOf(item.mime))}</TableCell>
                          <TableCell className="tabular-nums text-muted-foreground">{formatKb(item.size_kb)}</TableCell>
                          <TableCell className="tabular-nums text-muted-foreground">{item.width > 0 ? `${item.width}×${item.height}` : '·'}</TableCell>
                          <TableCell className="text-muted-foreground">{formatWhen(item.created_at)}</TableCell>
                          <TableCell className="tabular-nums text-muted-foreground">{item.used_count}</TableCell>
                          <TableCell onClick={(event) => event.stopPropagation()}>
                            <DropdownMenu><DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={pt('dosya_islemleri_ad', { ad: item.orig_name || item.filename })}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end">
                              <DropdownMenuItem onSelect={() => setSelected(item)}>{pt('detaylar')}</DropdownMenuItem>
                              <DropdownMenuItem asChild><a href={srcFor(item)} target="_blank" rel="noreferrer"><ExternalLink className="size-4" />{pt('yeni_sekmede_ac')}</a></DropdownMenuItem>
                              <DropdownMenuItem onSelect={() => { void copyText(`${window.location.origin}/uploads/${item.filename}`).then((ok) => ok ? toast.success(pt('baglanti_kopyalandi')) : toast.error(pt('kopyalanamadi'))) }}><Copy className="size-4" />{pt('baglantiyi_kopyala')}</DropdownMenuItem>
                              <AlertDialog><AlertDialogTrigger asChild><DropdownMenuItem onSelect={(event) => event.preventDefault()} className="text-destructive">{pt('sil')}</DropdownMenuItem></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('medya_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('dosya_ve_iliskili_medya_kaydi_silinecek')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => removeMedia.mutate(item.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog>
                            </DropdownMenuContent></DropdownMenu>
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}

    </>
  )
}
