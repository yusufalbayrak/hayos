import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createColumnHelper, flexRender, getCoreRowModel, useReactTable } from '@tanstack/react-table'
import { Archive, Check, ChevronLeft, ChevronRight, ExternalLink, MoreHorizontal, Plus, Search } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Pagination } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { toast } from 'sonner'
import { ErrorState, EmptyState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { pt } from '@/lib/i18n'

type PageStatus = 'draft' | 'scheduled' | 'published' | 'archived'
type PagePurpose = 'normal' | 'home' | 'posts' | 'checkout' | 'privacy' | 'terms' | 'distance'
type PageRow = { id: number; slug: string; title: string; status: PageStatus; template: string | null; purpose?: string | null; seo_score: number; parent_id: number | null; path: string; updated_at: string }
type PageListResponse = { pages: PageRow[]; pagination: Pagination }
const PURPOSE_LABEL: Record<string, string> = { normal: pt('standart'), home: pt('anasayfa'), posts: pt('yazilar'), checkout: pt('odeme'), privacy: pt('gizlilik'), terms: pt('sartlar'), distance: pt('mesafeli') }
const column = createColumnHelper<PageRow>()

export default function PagesPage() {
  const [query, setQuery] = useState('')
  const [searchInput, setSearchInput] = useState('')
  const [status, setStatus] = useState<PageStatus | 'all'>('all')
  const [purpose, setPurpose] = useState<PagePurpose | 'all'>('all')
  const [sort, setSort] = useState('updated_at')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<number[]>([])
  const [bulkError, setBulkError] = useState<string[] | null>(null)
  const queryClient = useQueryClient()
  // Arama girdisi her tuşta sorguyu tetiklemesin: ~300ms debounce ile yansıt.
  useEffect(() => {
    const timer = window.setTimeout(() => { setQuery(searchInput); setPage(1); setSelected([]); setBulkError(null) }, 300)
    return () => window.clearTimeout(timer)
  }, [searchInput])
  const params = new URLSearchParams({ q: query, sort, direction: 'desc', page: String(page), per_page: '25' })
  if (status !== 'all') params.set('status', status)
  if (purpose !== 'all') params.set('purpose', purpose)
  const pages = useQuery({ queryKey: ['pages', query, status, purpose, sort, page], queryFn: () => api.get<PageListResponse>(`pages_list.php?${params.toString()}`) })
  const setStatusMutation = useMutation({ mutationFn: (data: { id: number; status: PageStatus }) => api.post('pages_status.php', data), onSuccess: () => { setSelected([]); void queryClient.invalidateQueries({ queryKey: ['pages'] }) }, onError: (error: Error) => toast.error(error.message) })
  const remove = useMutation({ mutationFn: (id: number) => api.post('pages_delete.php', { id }), onSuccess: () => { toast.success('Sayfa silindi.'); setSelected([]); void queryClient.invalidateQueries({ queryKey: ['pages'] }) }, onError: (error: Error) => toast.error(error.message) })
  const rows = pages.data?.pages ?? []
  const selectedSet = useMemo(() => new Set(selected), [selected])
  // "Tümünü seç" yalnızca GÖRÜNEN satırlar hakkında konuşur; `selected` birikmiş
  // seçimdir. Uzunluk karsilastirmasi filtre degisince kazara tutabiliyordu.
  const rowIdsOnPage = useMemo(() => rows.map((row) => row.id), [rows])
  const allSelected = rowIdsOnPage.length > 0 && rowIdsOnPage.every((id) => selectedSet.has(id))
  const someSelected = !allSelected && rowIdsOnPage.some((id) => selectedSet.has(id))
  const columns = useMemo(() => [
    column.display({ id: 'select', header: () => <Checkbox aria-label={pt("sayfadaki_tum_sayfalari_sec")} checked={allSelected ? true : someSelected ? 'indeterminate' : false} onCheckedChange={(checked) => setSelected(checked === true ? rowIdsOnPage : [])} />, cell: (info) => <Checkbox aria-label={pt('fl_select_site_aria', { ad: info.row.original.title || pt('sayfayi') })} checked={selectedSet.has(info.row.original.id)} onCheckedChange={(checked) => setSelected((current) => checked ? [...new Set([...current, info.row.original.id])] : current.filter((id) => id !== info.row.original.id))} /> }),
    column.accessor('title', { header: pt('baslik'), cell: (info) => <Link className="font-medium hover:underline" to={`/pages/${info.row.original.id}`}>{info.getValue() || pt('basliksiz_sayfa')}<span className="mt-1 block text-xs font-normal text-muted-foreground">/{info.row.original.path || info.row.original.slug}{info.row.original.template === 'document' ? ` · ${pt('tam_belge')}` : ''}{info.row.original.purpose && info.row.original.purpose !== 'normal' ? ` · ${PURPOSE_LABEL[info.row.original.purpose] ?? info.row.original.purpose}` : ''}</span></Link> }),
    column.accessor('status', { header: pt('durum'), cell: (info) => <StatusBadge value={info.getValue()} /> }),
    column.accessor('seo_score', { header: 'SEO', cell: (info) => <span className="tabular-nums">{typeof info.getValue() === 'number' ? info.getValue() : '·'}</span> }),
    column.accessor('updated_at', { header: pt('guncelleme'), cell: (info) => <span className="text-muted-foreground tabular-nums">{info.getValue()}</span> }),
    column.display({ id: 'actions', header: '', cell: (info) => <DropdownMenu><DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={pt('dosya_islemleri_ad', { ad: info.row.original.title || pt('te_kind_page') })}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end"><DropdownMenuItem asChild><Link to={`/pages/${info.row.original.id}`}>{pt('duzenle')}</Link></DropdownMenuItem>{info.row.original.status === 'published' ? <DropdownMenuItem asChild><a href={`/${info.row.original.path || info.row.original.slug}`} target="_blank" rel="noreferrer"><ExternalLink className="size-4" />{pt('goruntule')}</a></DropdownMenuItem> : null}{info.row.original.status !== 'published' ? <DropdownMenuItem onSelect={() => setStatusMutation.mutate({ id: info.row.original.id, status: 'published' })}><Check className="size-4" />{pt('yayinla')}</DropdownMenuItem> : <DropdownMenuItem onSelect={() => setStatusMutation.mutate({ id: info.row.original.id, status: 'draft' })}>{pt('taslaga_al')}</DropdownMenuItem>}{info.row.original.status !== 'archived' ? <DropdownMenuItem onSelect={() => setStatusMutation.mutate({ id: info.row.original.id, status: 'archived' })}><Archive className="size-4" />{pt('arsivle')}</DropdownMenuItem> : null}<AlertDialog><AlertDialogTrigger asChild><DropdownMenuItem onSelect={(event) => event.preventDefault()} className="text-destructive">{pt('sil')}</DropdownMenuItem></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('sayfa_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alinamaz_ayni_adli_statik')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => remove.mutate(info.row.original.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></DropdownMenuContent></DropdownMenu> }),
  ], [remove, rows, selected.length, selectedSet, setStatusMutation])
  const table = useReactTable({ data: rows, columns, getCoreRowModel: getCoreRowModel() })
  function changeFilter(update: () => void): void { update(); setPage(1); setSelected([]); setBulkError(null) }
  async function bulkUpdate(target: PageStatus, label: string): Promise<void> {
    const ids = [...selected]
    const titles = new Map(rows.map((row) => [row.id, row.title || pt('basliksiz_sayfa')] as const))
    const settled = await Promise.allSettled(ids.map((id) => api.post('pages_status.php', { id, status: target })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelected([])
    void queryClient.invalidateQueries({ queryKey: ['pages'] })
    if (failed.length === 0) { setBulkError(null); toast.success(ids.length > 1 ? `${ids.length} sayfa ${label}.` : `Sayfa ${label}.`) }
    else setBulkError(failed.map((id) => titles.get(id) ?? `#${id}`))
  }
  async function bulkDelete(): Promise<void> {
    const ids = [...selected]
    const titles = new Map(rows.map((row) => [row.id, row.title || pt('basliksiz_sayfa')] as const))
    const settled = await Promise.allSettled(ids.map((id) => api.post('pages_delete.php', { id })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelected([])
    void queryClient.invalidateQueries({ queryKey: ['pages'] })
    if (failed.length === 0) { setBulkError(null); toast.success(ids.length > 1 ? pt('sayfa_silindi_sayi', { sayi: ids.length }) : pt('sayfa_silindi')) }
    else setBulkError(failed.map((id) => titles.get(id) ?? `#${id}`))
  }
  if (pages.isLoading) return <PageBody><LoadingState /></PageBody>
  if (pages.error) return <PageBody><ErrorState error={pages.error} retry={() => void pages.refetch()} /></PageBody>
  const pagination = pages.data?.pagination
  return <PageBody className="flex min-h-0 flex-1 flex-col">
    <PageHeader className="shrink-0" title={pt('sayfalar')} action={<Button asChild><Link to="/pages/new"><Plus aria-hidden="true" />{pt('yeni_sayfa')}</Link></Button>} />
    <div className="flex shrink-0 flex-col gap-3 rounded-lg border border-border bg-card p-3 lg:flex-row">
      <label className="relative min-w-0 flex-1">
        <span className="sr-only">{pt('sayfalarda_ara')}</span>
        <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" />
        <Input value={searchInput} onChange={(event) => setSearchInput(event.target.value)} className="pl-9" placeholder={pt("baslik_veya_slug_ara")} />
      </label>
      <Select value={status} onValueChange={(value) => changeFilter(() => setStatus(value as PageStatus | 'all'))}>
        <SelectTrigger className="w-full lg:w-44"><SelectValue placeholder={pt("durum")} /></SelectTrigger>
        <SelectContent>
          <SelectItem value="all">{pt('tum_durumlar')}</SelectItem>
          <SelectItem value="draft">{pt('taslak')}</SelectItem>
          <SelectItem value="scheduled">{pt('planlandi')}</SelectItem>
          <SelectItem value="published">{pt('yayinda')}</SelectItem>
          <SelectItem value="archived">{pt('arsiv')}</SelectItem>
        </SelectContent>
      </Select>
      <Select value={sort} onValueChange={(value) => changeFilter(() => setSort(value))}>
        <SelectTrigger className="w-full lg:w-44"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value="updated_at">{pt('son_guncelleme')}</SelectItem>
          <SelectItem value="title">{pt('baslik')}</SelectItem>
          <SelectItem value="slug">Slug</SelectItem>
          <SelectItem value="sort_order">{pt('sira')}</SelectItem>
        </SelectContent>
      </Select>
      <Select value={purpose} onValueChange={(value) => changeFilter(() => setPurpose(value as PagePurpose | 'all'))}>
        <SelectTrigger className="w-full lg:w-44"><SelectValue placeholder={pt("amac")} /></SelectTrigger>
        <SelectContent>
          <SelectItem value="all">{pt('tum_amaclar')}</SelectItem>
          <SelectItem value="normal">{pt('standart')}</SelectItem>
          <SelectItem value="home">{pt('anasayfa')}</SelectItem>
          <SelectItem value="posts">{pt('yazilar')}</SelectItem>
          <SelectItem value="checkout">{pt('odeme')}</SelectItem>
          <SelectItem value="privacy">{pt('gizlilik')}</SelectItem>
          <SelectItem value="terms">{pt('sartlar')}</SelectItem>
          <SelectItem value="distance">{pt('mesafeli')}</SelectItem>
        </SelectContent>
      </Select>
    </div>
    {selected.length > 0 ? <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 p-3"><span className="text-sm font-medium">{pt('pages_selected', { sayi: selected.length })}</span><Button variant="outline" size="sm" onClick={() => void bulkUpdate('published', pt('yayinlandi'))} disabled={setStatusMutation.isPending}><Check aria-hidden="true" />{pt('yayinla')}</Button><Button variant="outline" size="sm" onClick={() => void bulkUpdate('draft', pt('taslaga_alindi'))} disabled={setStatusMutation.isPending}>{pt('taslaga_al')}</Button><Button variant="outline" size="sm" onClick={() => void bulkUpdate('archived', pt('arsivlendi'))} disabled={setStatusMutation.isPending}><Archive aria-hidden="true" />{pt('arsivle')}</Button><AlertDialog><AlertDialogTrigger asChild><Button variant="destructive" size="sm" disabled={remove.isPending}>{pt('secilenleri_sil')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('secilen_sayfalar_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alinamaz_ayni_adli_statik_2')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => void bulkDelete()}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog><Button variant="ghost" size="sm" onClick={() => setSelected([])}>{pt('secimi_kaldir')}</Button></div> : null}
    {bulkError && bulkError.length > 0 ? <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/5 p-3"><div className="flex items-center justify-between gap-3"><p className="text-sm font-medium text-destructive">{pt('pages_bulk_failed', { sayi: bulkError.length })}</p><Button variant="ghost" size="sm" onClick={() => setBulkError(null)}>{pt('kapat')}</Button></div><ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-muted-foreground">{bulkError.map((title, index) => <li key={`${title}-${index}`}>{title}</li>)}</ul></div> : null}
    {rows.length === 0 ? <EmptyState title={pt("sayfa_bulunamadi_2")} detail={pt("arama_veya_filtreyi_degistirin_yeni_bir_2")} action={<Button asChild><Link to="/pages/new">{pt('yeni_sayfa')}</Link></Button>} /> : <>
      <p className="shrink-0 text-xs text-muted-foreground sm:hidden">{pt('tabloyu_yatay_kaydir')}</p>
      <div role="region" aria-label={pt('sayfalar')} tabIndex={0} className="min-h-0 flex-1 overflow-auto rounded-lg border border-border bg-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/50">
      <Table>
        <TableHeader className="sticky top-0 z-10 bg-card">{table.getHeaderGroups().map((headerGroup) => <TableRow key={headerGroup.id}>{headerGroup.headers.map((header) => <TableHead key={header.id}>{header.isPlaceholder ? null : flexRender(header.column.columnDef.header, header.getContext())}</TableHead>)}</TableRow>)}</TableHeader>
        <TableBody>{table.getRowModel().rows.map((row) => <TableRow key={row.id}>{row.getVisibleCells().map((cell) => <TableCell key={cell.id}>{flexRender(cell.column.columnDef.cell, cell.getContext())}</TableCell>)}</TableRow>)}</TableBody>
      </Table>
      </div>
    </>}
    <div className="flex shrink-0 flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
      <span>{pt('pg_showing', { toplam: pagination?.total ?? 0, gorunen: rows.length })}</span>
      {pagination ? <div className="flex items-center gap-2">
        <Button variant="outline" size="icon" aria-label={pt("onceki_sayfa")} disabled={pagination.page <= 1} onClick={() => setPage((current) => current - 1)}><ChevronLeft className="size-4" /></Button>
        <span>{pagination.page} / {pagination.pages}</span>
        <Button variant="outline" size="icon" aria-label={pt("sonraki_sayfa")} disabled={pagination.page >= pagination.pages} onClick={() => setPage((current) => current + 1)}><ChevronRight className="size-4" /></Button>
      </div> : null}
    </div>
  </PageBody>
}
