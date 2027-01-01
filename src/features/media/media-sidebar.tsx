import { FolderPlus, MoreHorizontal, Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { pt } from '@/lib/i18n'
import type { MediaFolder, MediaRow, MediaTag } from '@/lib/api/types'
import { SidebarFolder, SidebarTag } from './media-sidebar-items'
import { ALL, NONE } from './media-utils'

type MediaSidebarProps = {
  folder: string
  setFolder: (value: string) => void
  allMedia: MediaRow[]
  unsorted: number
  folders: MediaFolder[]
  creating: boolean
  setCreating: (value: boolean) => void
  newName: string
  setNewName: (value: string) => void
  createFolder: { mutate: (name: string) => void; isPending: boolean }
  removeFolder: { mutate: (name: string) => void }
  tagList: MediaTag[]
  tagFilter: string
  setTagFilter: (value: string) => void
  setTagToRename: (value: string | null) => void
  setRenameValue: (value: string) => void
  setTagToDelete: (value: string | null) => void
}

export function MediaSidebar({
  folder, setFolder, allMedia, unsorted, folders, creating, setCreating, newName, setNewName,
  createFolder, removeFolder, tagList, tagFilter, setTagFilter, setTagToRename, setRenameValue, setTagToDelete,
}: MediaSidebarProps) {
  return (
          <aside className="hidden min-h-0 w-52 shrink-0 overflow-y-auto md:block">
            <div className="flex items-center justify-between px-1">
              <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{pt('klasorler')}</p>
              <Button variant="ghost" size="icon" className="size-7 min-h-[44px] min-w-[44px] md:min-h-0 md:min-w-0" aria-label={pt("klasor_ekle")} onClick={() => setCreating(true)}><FolderPlus className="size-4" /></Button>
            </div>
            <nav className="mt-2 space-y-1">
              <SidebarFolder active={folder === ALL} label={pt('tumu_sayi', { sayi: allMedia.length })} onClick={() => setFolder(ALL)} />
              <SidebarFolder active={folder === NONE} label={pt('klasorsuz_unsorted', { unsorted })} onClick={() => setFolder(NONE)} />
              {folders.map((item) => (
                <div key={item.name} className="group relative">
                  <SidebarFolder active={folder === item.name} label={pt('klasor_sayi', { ad: item.name, sayi: item.total })} onClick={() => setFolder(item.name)} />
                  <AlertDialog>
                    <AlertDialogTrigger asChild>
                      <button type="button" className="absolute right-1 top-1/2 hidden size-6 min-h-[44px] min-w-[44px] -translate-y-1/2 items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-destructive group-hover:flex md:min-h-0 md:min-w-0" aria-label={pt('klasor_sil_ad', { ad: item.name })}><Trash2 className="size-3.5" /></button>
                    </AlertDialogTrigger>
                    <AlertDialogContent>
                      <AlertDialogHeader><AlertDialogTitle>{pt('klasor_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('klasor_sil_aciklama', { ad: item.name, sayi: item.total, hedef: pt('klasorsuz') })}</AlertDialogDescription></AlertDialogHeader>
                      <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => removeFolder.mutate(item.name)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                    </AlertDialogContent>
                  </AlertDialog>
                </div>
              ))}
              {creating ? (
                <div className="flex gap-1 pt-1">
                  <Input value={newName} onChange={(e) => setNewName(e.target.value)} placeholder={pt("klasor_adi")} aria-label={pt("yeni_klasor_adi")} className="h-8 text-sm" onKeyDown={(e) => { if (e.key === 'Enter' && newName.trim()) createFolder.mutate(newName.trim()); if (e.key === 'Escape') { setCreating(false); setNewName('') } }} />
                  <Button size="sm" className="shrink-0 px-2" onClick={() => { const g = validateFirst([{ bad: newName.trim() === '', message: pt('ad_alani_gerekli'), id: 'folder-name' }]); if (!g.ok) { toast.error(g.message); return } createFolder.mutate(newName.trim()) }} disabled={createFolder.isPending} aria-label={pt("olustur")}>{pt('ekle')}</Button>
                </div>
              ) : null}
            </nav>
            {tagList.length > 0 ? (
              <div className="mt-6">
                <div className="flex items-center justify-between px-1">
                  <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{pt('etiketler')}</p>
                  {tagFilter !== ALL ? <button type="button" className="text-xs text-muted-foreground hover:text-foreground" onClick={() => setTagFilter(ALL)}>{pt('temizle_2')}</button> : null}
                </div>
                <nav className="mt-2 space-y-1">
                  {tagList.map((item) => (
                    <div key={item.name} className="group relative">
                      <SidebarTag active={tagFilter === item.name} label={pt('klasor_sayi', { ad: item.name, sayi: item.total })} onClick={() => setTagFilter(tagFilter === item.name ? ALL : item.name)} />
                      <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                          <button type="button" className="absolute right-1 top-1/2 hidden size-6 min-h-[44px] min-w-[44px] -translate-y-1/2 items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground group-hover:flex md:min-h-0 md:min-w-0" aria-label={pt('etiket_islemleri_ad', { ad: item.name })}><MoreHorizontal className="size-3.5" /></button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                          <DropdownMenuItem onSelect={() => { setTagToRename(item.name); setRenameValue(item.name) }}>{pt('yeniden_adlandir')}</DropdownMenuItem>
                          <DropdownMenuItem onSelect={() => setTagToDelete(item.name)} className="text-destructive">{pt('etiketi_sil_2')}</DropdownMenuItem>
                        </DropdownMenuContent>
                      </DropdownMenu>
                    </div>
                  ))}
                </nav>
              </div>
            ) : null}
          </aside>
  )
}
