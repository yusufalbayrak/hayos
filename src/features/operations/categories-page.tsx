import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { createColumnHelper, flexRender, getCoreRowModel, useReactTable } from '@tanstack/react-table'
import { MoreHorizontal, Plus, Search } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Category } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { ErrorState, EmptyState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

const column = createColumnHelper<Category>()

export default function CategoriesPage() {
  const [createOpen, setCreateOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [sort, setSort] = useState('name')
  const [selected, setSelected] = useState<number[]>([])
  const queryClient = useQueryClient()

  const categories = useQuery({
    queryKey: ['categories'],
    queryFn: () => api.get<{ ok: true; categories: Category[] }>('categories_list.php').then((r) => r.categories),
  })

  const create = useMutation({
    mutationFn: (data: { name: string }) => api.post<Category>('categories.php', data),
    onSuccess: () => { toast.success(pt('kategori_olusturuldu')); setCreateOpen(false); void queryClient.invalidateQueries({ queryKey: ['categories'] }) },
    onError: (error: Error) => toast.error(error.message),
  })

  const remove = useMutation({
    mutationFn: (id: number) => api.delete<{ ok: true }>('categories.php', { id }),
    onSuccess: () => { toast.success('Kategori silindi.'); setSelected([]); void queryClient.invalidateQueries({ queryKey: ['categories'] }) },
    onError: (error: Error) => toast.error(error.message),
  })

  const rows = useMemo(() => {
    const all = categories.data ?? []
    const q = query.toLocaleLowerCase('tr')
    const filtered = q ? all.filter((c) => c.name.toLocaleLowerCase('tr').includes(q) || c.slug.toLocaleLowerCase('tr').includes(q)) : all
    return [...filtered].sort((a, b) => {
      if (sort === 'post_count') return b.post_count - a.post_count
      if (sort === 'slug') return a.slug.localeCompare(b.slug, 'tr')
      return a.name.localeCompare(b.name, 'tr')
    })
  }, [categories.data, query, sort])

  const selectedSet = useMemo(() => new Set(selected), [selected])
  // "Tümünü seç" yalnızca GÖRÜNEN satırlar hakkında konuşur; `selected` birikmiş
  // seçimdir. Uzunluk karsilastirmasi filtre degisince kazara tutabiliyordu.
  const rowIdsOnPage = useMemo(() => rows.map((row) => row.id), [rows])
  const allSelected = rowIdsOnPage.length > 0 && rowIdsOnPage.every((id) => selectedSet.has(id))
  const someSelected = !allSelected && rowIdsOnPage.some((id) => selectedSet.has(id))
  async function bulkDelete(): Promise<void> {
    const ids = [...selected]
    const names = new Map(rows.map((row) => [row.id, row.name] as const))
    const settled = await Promise.allSettled(ids.map((id) => api.delete('categories.php', { id })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelected([])
    void queryClient.invalidateQueries({ queryKey: ['categories'] })
    if (failed.length === 0) toast.success(ids.length > 1 ? pt('kategori_silindi_sayi', { sayi: ids.length }) : 'Kategori silindi.')
    else toast.error(pt('silinemeyen_kategoriler_liste', { liste: failed.map((id) => names.get(id) ?? `#${id}`).join(', ') }))
  }
  const columns = useMemo(() => [
    column.display({ id: 'select', header: () => <Checkbox aria-label={pt("sayfadaki_tum_kategorileri_sec")} checked={allSelected ? true : someSelected ? 'indeterminate' : false} onCheckedChange={(checked) => setSelected(checked === true ? rowIdsOnPage : [])} />, cell: (info) => <Checkbox aria-label={pt('kategori_sec_ad', { ad: info.row.original.name })} checked={selectedSet.has(info.row.original.id)} onCheckedChange={(checked) => setSelected((current) => checked ? [...new Set([...current, info.row.original.id])] : current.filter((id) => id !== info.row.original.id))} /> }),
    column.accessor('name', { header: pt('ad'), cell: (info) => <Link className="font-medium hover:underline" to={`/categories/${info.row.original.id}`}>{info.getValue()}</Link> }),
    column.accessor('slug', { header: 'Slug', cell: (info) => <span className="font-mono text-xs text-muted-foreground">{info.getValue()}</span> }),
    column.accessor('post_count', { header: pt('yazi'), cell: (info) => <span className="tabular-nums">{info.getValue()}</span> }),
    column.display({ id: 'actions', header: '', cell: (info) => <DropdownMenu><DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={pt('kategori_islemleri_ad', { ad: info.row.original.name })}><MoreHorizontal className="size-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end"><DropdownMenuItem asChild><Link to={`/categories/${info.row.original.id}`}>{pt('duzenle')}</Link></DropdownMenuItem><AlertDialog><AlertDialogTrigger asChild><DropdownMenuItem onSelect={(event) => event.preventDefault()} className="text-destructive">{pt('sil')}</DropdownMenuItem></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('kategori_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('kategori_sil_aciklama', { ad: info.row.original.name })}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => remove.mutate(info.row.original.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></DropdownMenuContent></DropdownMenu> }),
  ], [remove, rows, selected.length, selectedSet])
  const table = useReactTable({ data: rows, columns, getCoreRowModel: getCoreRowModel() })

  if (categories.isLoading) return <PageBody><LoadingState /></PageBody>
  if (categories.error) return <PageBody><ErrorState error={categories.error} retry={() => void categories.refetch()} /></PageBody>

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title="Kategoriler" action={<Button onClick={() => setCreateOpen(true)}><Plus aria-hidden="true" />{pt('yeni_kategori_2')}</Button>} />
      <div className="flex shrink-0 flex-col gap-3 rounded-lg border border-border bg-card p-3 lg:flex-row">
        <label className="relative min-w-0 flex-1">
          <span className="sr-only">{pt('kategorilerde_ara')}</span>
          <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" />
          <Input value={query} onChange={(event) => setQuery(event.target.value)} className="pl-9" placeholder={pt("ad_veya_slug_ara")} />
        </label>
        <Select value={sort} onValueChange={setSort}>
          <SelectTrigger className="w-full lg:w-44"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="name">{pt('ad')}</SelectItem>
            <SelectItem value="post_count">{pt('yazi_sayisi')}</SelectItem>
            <SelectItem value="slug">Slug</SelectItem>
          </SelectContent>
        </Select>
      </div>
      {selected.length > 0 ? <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 p-3"><span className="text-sm font-medium">{pt('cats_selected', { sayi: selected.length })}</span><AlertDialog><AlertDialogTrigger asChild><Button variant="destructive" size="sm" disabled={remove.isPending}>{pt('secilenleri_sil')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('secilen_kategoriler_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alinamaz_bu_kategorilerdek')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => void bulkDelete()}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog><Button variant="ghost" size="sm" onClick={() => setSelected([])}>{pt('secimi_kaldir')}</Button></div> : null}
      {rows.length === 0 ? <EmptyState title={pt("kategori_bulunamadi")} detail={pt("arama_veya_filtreyi_degistirin_yeni_bir")} action={<Button onClick={() => setCreateOpen(true)}>{pt('yeni_kategori_2')}</Button>} /> : <div className="min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-card">
        <Table>
          <TableHeader className="sticky top-0 z-10 bg-card">{table.getHeaderGroups().map((headerGroup) => <TableRow key={headerGroup.id}>{headerGroup.headers.map((header) => <TableHead key={header.id}>{header.isPlaceholder ? null : flexRender(header.column.columnDef.header, header.getContext())}</TableHead>)}</TableRow>)}</TableHeader>
          <TableBody>{table.getRowModel().rows.map((row) => <TableRow key={row.id}>{row.getVisibleCells().map((cell) => <TableCell key={cell.id}>{flexRender(cell.column.columnDef.cell, cell.getContext())}</TableCell>)}</TableRow>)}</TableBody>
        </Table>
      </div>}
      <div className="text-sm text-muted-foreground">{pt('cat_showing', { sayi: rows.length })}</div>

      <CreateDialog open={createOpen} setOpen={setCreateOpen} onSubmit={(data) => create.mutate(data)} loading={create.isPending} />
    </PageBody>
  )
}

function CreateDialog({ open, setOpen, onSubmit, loading }: { open: boolean; setOpen: (v: boolean) => void; onSubmit: (data: { name: string }) => void; loading: boolean }) {
  const [name, setName] = useState('')

  return (
    <Dialog open={open} onOpenChange={(v) => { if (!v) setName(''); setOpen(v) }}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{pt('yeni_kategori_2')}</DialogTitle>
          <DialogDescription>{pt('yazilarinizi_gruplandirmak_icin_bir_kate')}</DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          <div className="space-y-2">
            <Label htmlFor="cat-name">{pt('ad')}</Label>
            <Input id="cat-name" value={name} onChange={(e) => setName(e.target.value)} placeholder={pt("orn_reklam")} />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => setOpen(false)}>{pt('vazgec')}</Button>
          <Button onClick={() => onSubmit({ name })} disabled={!name.trim() || loading}>{loading ? pt('olusturuluyor') : pt('olustur')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
