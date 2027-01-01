import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createColumnHelper, flexRender, getCoreRowModel, useReactTable } from '@tanstack/react-table'
import { Archive, ChevronLeft, ChevronRight, Copy, MoreHorizontal, Plus, RotateCcw, Search, Share2, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Pagination, PostRow, PostStatus } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { toast } from 'sonner'
import { ErrorState, EmptyState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'

type PostListResponse = { posts: PostRow[]; pagination: Pagination }
type TrashItem = { id: number; kind: string; ref_id: number; title: string; deleted_at: string }
const column = createColumnHelper<PostRow>()

export default function PostsPage() {
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [searchInput, setSearchInput] = useState('')
  const [status, setStatus] = useState<PostStatus | 'all'>('all')
  const [sort, setSort] = useState('updated_at')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<number[]>([])
  const [trashOpen, setTrashOpen] = useState(false)
  const [bulkError, setBulkError] = useState<string[] | null>(null)
  const queryClient = useQueryClient()
  // Arama girdisi her tusta sorguyu tetiklemesin: ~300ms debounce ile yansit.
  useEffect(() => {
    const timer = window.setTimeout(() => { setQuery(searchInput); setPage(1); setSelected([]); setBulkError(null) }, 300)
    return () => window.clearTimeout(timer)
  }, [searchInput])
  const params = new URLSearchParams({ q: query, sort, direction: 'desc', page: String(page), per_page: '25' })
  if (status !== 'all') params.set('status', status)
  const posts = useQuery({ queryKey: ['posts', query, status, sort, page], queryFn: () => api.get<PostListResponse>(`posts_list.php?${params.toString()}`) })
  const archive = useMutation({ mutationFn: (id: number) => api.post('posts_archive.php', { id }), onSuccess: () => { toast.success(pt('yazi_arsive_tasindi')); setSelected([]); void queryClient.invalidateQueries({ queryKey: ['posts'] }) }, onError: (error: Error) => toast.error(error.message) })
  const remove = useMutation({ mutationFn: (id: number) => api.post('posts_delete.php', { id }), onSuccess: () => { toast.success(pt('yazi_geri_alma_kutusuna_tasindi')); setSelected([]); void queryClient.invalidateQueries({ queryKey: ['posts'] }); void queryClient.invalidateQueries({ queryKey: ['trash'] }) }, onError: (error: Error) => toast.error(error.message) })
  const duplicate = useMutation({ mutationFn: (id: number) => api.post<{ id: number }>('posts_duplicate.php', { id }), onSuccess: (response) => { toast.success(pt('yazi_kopyalandi')); navigate(`/posts/${response.id}`) }, onError: (error: Error) => toast.error(error.message) })
  const share = useMutation({ mutationFn: (id: number) => api.post<{ url: string }>('posts_share.php', { id }), onSuccess: (response) => { navigator.clipboard.writeText(window.location.origin + response.url); toast.success(pt('paylasim_linki_kopyalandi')) }, onError: (error: Error) => toast.error(error.message) })
  const trash = useQuery({ queryKey: ['trash'], queryFn: () => api.get<{ trash: TrashItem[] }>('trash.php'), enabled: trashOpen })
  const restore = useMutation({ mutationFn: (id: number) => api.post('trash.php', { action: 'restore', id }), onSuccess: () => { toast.success(pt('yazi_geri_alindi')); void queryClient.invalidateQueries({ queryKey: ['trash'] }); void queryClient.invalidateQueries({ queryKey: ['posts'] }) }, onError: (error: Error) => toast.error(error.message) })
  const purge = useMutation({ mutationFn: (id: number) => api.post('trash.php', { action: 'purge', id }), onSuccess: () => { toast.success(pt('yazi_kalici_olarak_silindi')); void queryClient.invalidateQueries({ queryKey: ['trash'] }) }, onError: (error: Error) => toast.error(error.message) })
  const rows = posts.data?.posts ?? []
  const selectedSet = useMemo(() => new Set(selected), [selected])
  // "Tümünü seç" yalnızca GÖRÜNEN satırlar hakkında konuşur. `selected` birikmiş
  // seçimdir: filtre değişince eski seçim kalır ve `selected.length === rows.length`
  // kazara tutarsa "tümü seçili" denir. Satır bazında + indeterminate ile
  // çözülür: kısmi seçimde kutu artık boş görünmez.
  const rowIdsOnPage = useMemo(() => rows.map((post) => post.id), [rows])
  const allSelected = rowIdsOnPage.length > 0 && rowIdsOnPage.every((id) => selectedSet.has(id))
  const someSelected = !allSelected && rowIdsOnPage.some((id) => selectedSet.has(id))
  const columns = useMemo(() => [
    column.display({ id: 'select', header: () => <Checkbox aria-label={pt("sayfadaki_tum_yazilari_sec")} checked={allSelected ? true : someSelected ? 'indeterminate' : false} onCheckedChange={(checked) => setSelected(checked === true ? rowIdsOnPage : [])} />, cell: (info) => <Checkbox aria-label={pt('fl_select_site_aria', { ad: info.row.original.title || pt('yaziyi') })} checked={selectedSet.has(info.row.original.id)} onCheckedChange={(checked) => setSelected((current) => checked ? [...new Set([...current, info.row.original.id])] : current.filter((id) => id !== info.row.original.id))} /> }),
    column.accessor('title', { header: pt('baslik'), cell: (info) => <Link className="font-medium hover:underline" to={`/posts/${info.row.original.id}`}>{info.getValue() || pt('basliksiz_yazi')}<span className="mt-1 block text-xs font-normal text-muted-foreground">/{info.row.original.slug}</span></Link> }),
    column.accessor('status', { header: pt('durum'), cell: (info) => <StatusBadge value={info.getValue()} /> }),
    column.accessor('category', { header: pt('kategori'), cell: (info) => <span className="text-muted-foreground">{info.getValue() || '·'}</span> }),
    column.accessor('seo_score', { header: 'SEO', cell: (info) => <span className="tabular-nums">{info.getValue()}</span> }),
    column.display({ id: 'actions', header: '', cell: (info) => <DropdownMenu><DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={pt('dosya_islemleri_ad', { ad: info.row.original.title || pt('yazi') })}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end"><DropdownMenuItem asChild><Link to={`/posts/${info.row.original.id}`}>{pt('duzenle')}</Link></DropdownMenuItem><DropdownMenuItem onClick={() => duplicate.mutate(info.row.original.id)} disabled={duplicate.isPending}><Copy className="mr-2 size-3.5" />{pt('kopyala')}</DropdownMenuItem><DropdownMenuItem onClick={() => share.mutate(info.row.original.id)} disabled={share.isPending}><Share2 className="mr-2 size-3.5" />{pt('paylas')}</DropdownMenuItem><DropdownMenuItem onSelect={() => archive.mutate(info.row.original.id)}>{pt('arsivle')}</DropdownMenuItem><AlertDialog><AlertDialogTrigger asChild><DropdownMenuItem onSelect={(event) => event.preventDefault()} className="text-destructive">{pt('sil')}</DropdownMenuItem></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('yazi_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alma_kutusuna_tasir_kalici')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => remove.mutate(info.row.original.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></DropdownMenuContent></DropdownMenu> }),
  ], [archive, remove, duplicate, share, rows, selected.length, selectedSet])
  const table = useReactTable({ data: rows, columns, getCoreRowModel: getCoreRowModel() })
  function changeFilter(update: () => void): void { update(); setPage(1); setSelected([]); setBulkError(null) }
  async function archiveSelected(ids: number[]): Promise<void> {
    // Basarisiz id'leri basliga esle ki kalici listede gosterilebilsin.
    const titles = new Map(rows.map((post) => [post.id, post.title || pt('basliksiz_yazi')] as const))
    const settled = await Promise.allSettled(ids.map((id) => api.post('posts_archive.php', { id })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelected([])
    void queryClient.invalidateQueries({ queryKey: ['posts'] })
    if (failed.length === 0) {
      setBulkError(null)
      toast.success(ids.length > 1 ? pt('yazi_arsiv_sayi', { sayi: ids.length }) : pt('yazi_arsive_tasindi'))
    } else {
      setBulkError(failed.map((id) => titles.get(id) ?? `#${id}`))
    }
  }
  if (posts.isLoading) return <PageBody><LoadingState /></PageBody>
  if (posts.error) return <PageBody><ErrorState error={posts.error} retry={() => void posts.refetch()} /></PageBody>
  const pagination = posts.data?.pagination
  return <PageBody className="flex min-h-0 flex-1 flex-col"><PageHeader className="shrink-0" title={pt("yazilar")} action={<div className="flex flex-wrap gap-2"><Button variant="outline" onClick={() => setTrashOpen(true)}><Trash2 aria-hidden="true" />{pt('cop_kutusu')}{trash.data?.trash.length ? ` (${trash.data.trash.length})` : ''}</Button><Button asChild><Link to="/posts/new"><Plus aria-hidden="true" />{pt('yeni_yazi')}</Link></Button></div>} /><Dialog open={trashOpen} onOpenChange={setTrashOpen}><DialogContent><DialogHeader><DialogTitle>{pt('cop_kutusu')}</DialogTitle><DialogDescription>{pt('silinen_icerikler_30_gune_kadar_burada_s')}</DialogDescription></DialogHeader>{trash.isLoading ? <LoadingState /> : trash.error ? <ErrorState error={trash.error} retry={() => void trash.refetch()} /> : trash.data?.trash.length ? <ul className="space-y-2">{trash.data.trash.map((item) => <li key={item.id} className="flex flex-col gap-2 rounded-md border border-border p-3 sm:flex-row sm:items-center sm:justify-between"><div className="min-w-0"><p className="truncate font-medium">{item.title || pt('basliksiz')}</p><p className="text-xs text-muted-foreground">{pt('silinme_tarihi', { tarih: formatWhen(item.deleted_at) })}</p></div><div className="flex shrink-0 gap-2"><Button variant="outline" size="sm" onClick={() => restore.mutate(item.id)} disabled={restore.isPending}><RotateCcw aria-hidden="true" />{pt('geri_al')}</Button><AlertDialog><AlertDialogTrigger asChild><Button className="bg-destructive text-destructive-foreground hover:bg-destructive/90" size="sm" disabled={purge.isPending}><Trash2 aria-hidden="true" />{pt('kalici_sil')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('kalici_olarak_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alinamaz_icerik_geri_alma')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => purge.mutate(item.id)}>{pt('kalici_sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></div></li>)}</ul> : <EmptyState title={pt("cop_kutusu_bos")} detail={pt("silinen_yazilar_burada_listelenir")} />}</DialogContent></Dialog><div className="flex shrink-0 flex-col gap-3 rounded-lg border border-border bg-card p-3 lg:flex-row"><label className="relative min-w-0 flex-1"><span className="sr-only">{pt('yazilarda_ara')}</span><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" /><Input value={searchInput} onChange={(event) => setSearchInput(event.target.value)} className="pl-9" placeholder={pt("baslik_slug_veya_kategori_ara")} /></label><Select value={status} onValueChange={(value) => changeFilter(() => setStatus(value as PostStatus | 'all'))}><SelectTrigger className="w-full lg:w-44"><SelectValue placeholder={pt("durum")} /></SelectTrigger><SelectContent><SelectItem value="all">{pt('tum_durumlar')}</SelectItem><SelectItem value="draft">{pt('taslak')}</SelectItem><SelectItem value="scheduled">{pt('planlandi')}</SelectItem><SelectItem value="published">{pt('yayinda')}</SelectItem><SelectItem value="archived">{pt('arsiv')}</SelectItem></SelectContent></Select><Select value={sort} onValueChange={(value) => changeFilter(() => setSort(value))}><SelectTrigger className="w-full lg:w-44"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="updated_at">{pt('son_guncelleme')}</SelectItem><SelectItem value="title">{pt('baslik')}</SelectItem><SelectItem value="seo_score">{pt('seo_puani')}</SelectItem></SelectContent></Select></div>{selected.length ? <div className="flex flex-wrap items-center gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"><span>{pt('posts_selected', { sayi: selected.length })}</span><Button variant="outline" size="sm" onClick={() => void archiveSelected([...selected])} disabled={archive.isPending}><Archive aria-hidden="true" />{pt('secilenleri_arsivle')}</Button><Button variant="ghost" size="sm" onClick={() => setSelected([])}>{pt('secimi_kaldir')}</Button></div> : null}{bulkError && bulkError.length > 0 ? <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/5 p-3"><div className="flex items-center justify-between gap-3"><p className="text-sm font-medium text-destructive">{pt('posts_bulk_failed', { sayi: bulkError.length })}</p><Button variant="ghost" size="sm" onClick={() => setBulkError(null)}>{pt('kapat')}</Button></div><ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-muted-foreground">{bulkError.map((title, index) => <li key={`${title}-${index}`}>{title}</li>)}</ul></div> : null}{rows.length === 0 ? <EmptyState title={pt("yazi_bulunamadi")} detail={pt("arama_veya_filtreyi_degistirin_yeni_bir_3")} action={<Button asChild><Link to="/posts/new">{pt('yeni_yazi')}</Link></Button>} /> : <><p className="shrink-0 text-xs text-muted-foreground sm:hidden">{pt('tabloyu_yatay_kaydir')}</p><div role="region" aria-label={pt('yazilar')} tabIndex={0} className="min-h-0 flex-1 overflow-auto rounded-lg border border-border bg-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/50"><Table><TableHeader className="sticky top-0 z-10 bg-card">{table.getHeaderGroups().map((headerGroup) => <TableRow key={headerGroup.id}>{headerGroup.headers.map((header) => <TableHead key={header.id}>{header.isPlaceholder ? null : flexRender(header.column.columnDef.header, header.getContext())}</TableHead>)}</TableRow>)}</TableHeader><TableBody>{table.getRowModel().rows.map((row) => <TableRow key={row.id}>{row.getVisibleCells().map((cell) => <TableCell key={cell.id}>{flexRender(cell.column.columnDef.cell, cell.getContext())}</TableCell>)}</TableRow>)}</TableBody></Table></div></>}<div className="flex shrink-0 flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"><span>{pt('list_showing_posts', { toplam: pagination?.total ?? 0, gorunen: rows.length })}</span>{pagination ? <div className="flex items-center gap-2"><Button variant="outline" size="icon" aria-label={pt("onceki_sayfa")} disabled={pagination.page <= 1} onClick={() => setPage((current) => current - 1)}><ChevronLeft className="size-4" /></Button><span>{pagination.page} / {pagination.pages}</span><Button variant="outline" size="icon" aria-label={pt("sonraki_sayfa")} disabled={pagination.page >= pagination.pages} onClick={() => setPage((current) => current + 1)}><ChevronRight className="size-4" /></Button></div> : null}</div></PageBody>
}
