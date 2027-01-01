import { Check, LayoutGrid, List, Search, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { pt } from '@/lib/i18n'
import type { MediaFolder, MediaRow, MediaTag } from '@/lib/api/types'
import { ALL, NONE, monthLabel, type TypeFilter, type UsageFilter, type ViewMode } from './media-utils'

type MediaToolbarProps = {
  view: ViewMode
  setView: (value: ViewMode) => void
  selectMode: boolean
  setSelectMode: (value: boolean | ((prev: boolean) => boolean)) => void
  setSelectedIds: (ids: number[]) => void
  searchOpen: boolean
  setSearchOpen: (value: boolean) => void
  search: string
  setSearch: (value: string) => void
  typeFilter: TypeFilter
  setTypeFilter: (value: TypeFilter) => void
  usageFilter: UsageFilter
  setUsageFilter: (value: UsageFilter) => void
  dateFilter: string
  setDateFilter: (value: string) => void
  folder: string
  setFolder: (value: string) => void
  monthOptions: string[]
  allMedia: MediaRow[]
  unsorted: number
  folders: MediaFolder[]
  tagList: MediaTag[]
  tagFilter: string
  setTagFilter: (value: string) => void
}

export function MediaToolbar({
  view, setView, selectMode, setSelectMode, setSelectedIds, searchOpen, setSearchOpen, search, setSearch,
  typeFilter, setTypeFilter, usageFilter, setUsageFilter, dateFilter, setDateFilter,
  folder, setFolder, monthOptions, allMedia, unsorted, folders, tagList, tagFilter, setTagFilter,
}: MediaToolbarProps) {
  return (
            <div className="scroll-slim sticky top-0 z-10 flex shrink-0 items-center gap-2 overflow-x-auto bg-background pb-2">
              <div className="flex shrink-0 overflow-hidden rounded-md border border-border">
                <button type="button" onClick={() => setView('grid')} aria-label={pt("izgara_gorunumu")} aria-pressed={view === 'grid'} className={`flex size-9 items-center justify-center ${view === 'grid' ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60'}`}><LayoutGrid className="size-4" /></button>
                <button type="button" onClick={() => setView('list')} aria-label={pt("liste_gorunumu")} aria-pressed={view === 'list'} className={`flex size-9 items-center justify-center border-l border-border ${view === 'list' ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted/60'}`}><List className="size-4" /></button>
              </div>
              <Button variant={selectMode ? 'secondary' : 'outline'} size="icon" className="shrink-0" aria-label={selectMode ? pt('secimi_kapat') : pt('toplu_sec')} title={selectMode ? pt('secimi_kapat') : pt('toplu_sec')} aria-pressed={selectMode} onClick={() => { setSelectMode((value) => !value); setSelectedIds([]) }}>{selectMode ? <X className="size-4" /> : <Check className="size-4" />}</Button>
              {searchOpen || search !== '' ? (
                <label className="relative block min-w-40 flex-1"><span className="sr-only">{pt('medyada_ara')}</span><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" /><Input autoFocus={searchOpen && search === ''} value={search} onChange={(event) => setSearch(event.target.value)} onKeyDown={(event) => { if (event.key === 'Escape') { setSearch(''); setSearchOpen(false) } }} className="pl-9 pr-8" placeholder={pt("dosya_baslik_alt_metin_ara")} /><button type="button" aria-label={search !== '' ? pt('aramayi_temizle') : pt('aramayi_kapat')} title={search !== '' ? pt('aramayi_temizle') : pt('aramayi_kapat')} onClick={() => { if (search !== '') setSearch(''); else setSearchOpen(false) }} className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:text-foreground"><X className="size-4" /></button></label>
              ) : (
                <Button variant="outline" size="icon" className="shrink-0" aria-label={pt("medyada_ara")} title={pt("medyada_ara")} aria-expanded={false} onClick={() => setSearchOpen(true)}><Search className="size-4" /></Button>
              )}
              <Select value={typeFilter} onValueChange={(value) => setTypeFilter(value as TypeFilter)}>
                <SelectTrigger className="w-36 shrink-0"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="all">{pt('tum_medya')}</SelectItem><SelectItem value="image">{pt('gorseller')}</SelectItem><SelectItem value="pdf">{pt('belgeler')}</SelectItem><SelectItem value="audio">{pt('ses')}</SelectItem><SelectItem value="video">{pt('video')}</SelectItem></SelectContent>
              </Select>
              <Select value={usageFilter} onValueChange={(value) => setUsageFilter(value as UsageFilter)}>
                <SelectTrigger className="w-40 shrink-0"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="all">{pt('tum_durumlar')}</SelectItem><SelectItem value="used">{pt('kullanilan')}</SelectItem><SelectItem value="unused">{pt('kullanilmayan')}</SelectItem></SelectContent>
              </Select>
              <Select value={dateFilter} onValueChange={setDateFilter}>
                <SelectTrigger className="w-44 shrink-0"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value="all">{pt('tum_tarihler')}</SelectItem>{monthOptions.map((month) => <SelectItem key={month} value={month}>{monthLabel(month)}</SelectItem>)}</SelectContent>
              </Select>
              <Select value={folder} onValueChange={setFolder}>
                <SelectTrigger className="w-44 shrink-0 md:hidden"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>{pt('mt_all', { sayi: allMedia.length })}</SelectItem>
                            <SelectItem value={NONE}>{pt('mt_unsorted', { sayi: unsorted })}</SelectItem>
                  {folders.map((item) => <SelectItem key={item.name} value={item.name}>{item.name} ({item.total})</SelectItem>)}
                </SelectContent>
              </Select>
              {tagList.length > 0 ? (
                <Select value={tagFilter} onValueChange={setTagFilter}>
                  <SelectTrigger className="w-40 shrink-0 md:hidden"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={ALL}>{pt('tum_etiketler')}</SelectItem>
                    {tagList.map((item) => <SelectItem key={item.name} value={item.name}>{item.name} ({item.total})</SelectItem>)}
                  </SelectContent>
                </Select>
              ) : null}
            </div>
  )
}
