import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Download, Plus, Search, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import type { Pagination, Subscriber } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { pt } from '@/lib/i18n'

type SubListResponse = { subscribers: Subscriber[]; pagination: Pagination }
const STATUSES = ['Aktif', 'Bekliyor', 'Pasif', 'Çıktı', 'Hata'] as const

const STATUS_KEY = (value: string): string => {
  switch (value) {
    case 'Aktif': return 'aktif'
    case 'Bekliyor': return 'bekliyor'
    case 'Pasif': return 'pasif'
    case 'Çıktı': return 'cikti'
    default: return 'hata'
  }
}

export default function SubscribersPage() {
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<number[]>([])
  const [editing, setEditing] = useState<Subscriber | null | 'new'>(null)
  const client = useQueryClient()

  useEffect(() => {
    const timer = window.setTimeout(() => { setSearch(searchInput); setPage(1); setSelected([]) }, 300)
    return () => window.clearTimeout(timer)
  }, [searchInput])

  const params = new URLSearchParams({ page: String(page), per_page: '25' })
  if (status) params.set('status', status)
  if (search) params.set('q', search)

  const subscribers = useQuery({
    queryKey: ['subscribers', search, status, page],
    queryFn: () => api.get<SubListResponse>(`subs_list.php?${params.toString()}`),
  })
  const rows = subscribers.data?.subscribers ?? []
  const pagination = subscribers.data?.pagination
  const selectedSet = useMemo(() => new Set(selected), [selected])
  // "Tümünü seç" yalnızca GÖRÜNEN satırlar hakkında konuşur; `selected` birikmiş
  // seçimdir. Uzunluk karsilastirmasi filtre degisince kazara tutabiliyordu.
  const rowIdsOnPage = useMemo(() => rows.map((row) => row.id), [rows])
  const allSelected = rowIdsOnPage.length > 0 && rowIdsOnPage.every((id) => selectedSet.has(id))
  const someSelected = !allSelected && rowIdsOnPage.some((id) => selectedSet.has(id))

  const remove = useMutation({
    mutationFn: (id: number) => api.post('subs_delete.php', { id }),
    onSuccess: () => { toast.success('Abone silindi.'); setSelected([]); void client.invalidateQueries({ queryKey: ['subscribers'] }) },
    onError: (error: Error) => toast.error(error.message),
  })

  const exportCsv = useMutation({
    mutationFn: () => api.get<{ csv: string }>(`subs_export.php${params.toString() ? `?${params.toString()}` : ''}`),
    onSuccess: (response) => {
      const blob = new Blob([response.csv], { type: 'text/csv;charset=utf-8' })
      const href = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = href
      anchor.download = 'aboneler.csv'
      anchor.click()
      URL.revokeObjectURL(href)
      toast.success(pt('aboneler_disario_aktarildi'))
    },
    onError: (error: Error) => toast.error(error.message),
  })

  async function bulkDelete(): Promise<void> {
    const ids = [...selected]
    const settled = await Promise.allSettled(ids.map((id) => api.post('subs_delete.php', { id })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelected([])
    void client.invalidateQueries({ queryKey: ['subscribers'] })
    if (failed.length === 0) toast.success(ids.length > 1 ? pt('abone_silindi_sayi', { sayi: ids.length }) : 'Abone silindi.')
    else toast.error(pt('silinemeyen_aboneler', { liste: failed.join(', ') }))
  }

  if (subscribers.isLoading) return <PageBody><LoadingState /></PageBody>
  if (subscribers.error) return <PageBody><ErrorState error={subscribers.error} retry={() => void subscribers.refetch()} /></PageBody>

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title="Aboneler" action={<><Button variant="outline" onClick={() => exportCsv.mutate()} disabled={exportCsv.isPending}><Download aria-hidden="true" />{pt('csv_indir')}</Button><Button onClick={() => setEditing('new')}><Plus aria-hidden="true" />{pt('abone_ekle')}</Button></>} />
      <div className="flex shrink-0 flex-col gap-3 rounded-lg border border-border bg-card p-3 lg:flex-row">
        <label className="relative min-w-0 flex-1">
          <span className="sr-only">{pt('abonelerde_ara')}</span>
          <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" />
          <Input value={searchInput} onChange={(event) => setSearchInput(event.target.value)} className="pl-9" placeholder={pt("ad_veya_e_posta_ara")} />
        </label>
        <Select value={status} onValueChange={(value) => { setStatus(value); setPage(1); setSelected([]) }}>
          <SelectTrigger className="w-full lg:w-44"><SelectValue placeholder={pt('tum_durumlar')} /></SelectTrigger>
          <SelectContent>
            <SelectItem value="">{pt('tum_durumlar')}</SelectItem>
            {STATUSES.map((value) => <SelectItem key={value} value={value}>{pt(`durum_${STATUS_KEY(value)}`)}</SelectItem>)}
          </SelectContent>
        </Select>
      </div>
      {selected.length > 0 ? <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 p-3"><span className="text-sm font-medium">{pt('subs_selected', { sayi: selected.length })}</span><AlertDialog><AlertDialogTrigger asChild><Button variant="destructive" size="sm" disabled={remove.isPending}>{pt('secilenleri_sil')}</Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('secilen_aboneler_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('bu_islem_geri_alinamaz')}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => void bulkDelete()}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog><Button variant="ghost" size="sm" onClick={() => setSelected([])}>{pt('secimi_kaldir')}</Button></div> : null}
      {rows.length === 0 ? <EmptyState title={pt("abone_bulunamadi")} detail={pt("abone_bulunamadi_aciklama")} action={<Button onClick={() => setEditing('new')}>{pt('abone_ekle')}</Button>} /> : <div className="min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-card">
        <Table>
          <TableHeader className="sticky top-0 z-10 bg-card">
            <TableRow>
              <TableHead className="w-10"><Checkbox aria-label={pt("sayfadaki_tum_aboneleri_sec")} checked={allSelected ? true : someSelected ? 'indeterminate' : false} onCheckedChange={(checked) => setSelected(checked === true ? rowIdsOnPage : [])} /></TableHead>
              <TableHead>{pt('abone')}</TableHead>
              <TableHead>{pt('durum')}</TableHead>
              <TableHead>{pt('onay')}</TableHead>
              <TableHead>{pt('kayit')}</TableHead>
              <TableHead><span className="sr-only">{pt('islemler')}</span></TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>{rows.map((subscriber) => <TableRow key={subscriber.id}>
            <TableCell><Checkbox aria-label={pt('fl_select_site_aria', { ad: subscriber.name })} checked={selectedSet.has(subscriber.id)} onCheckedChange={(checked) => setSelected((current) => checked ? [...new Set([...current, subscriber.id])] : current.filter((id) => id !== subscriber.id))} /></TableCell>
            <TableCell><button type="button" className="text-left hover:underline" onClick={() => setEditing(subscriber)}><span className="block font-medium">{subscriber.name}</span><span className="block text-sm text-muted-foreground">{subscriber.email}</span></button></TableCell>
            <TableCell><StatusBadge value={subscriber.status} /></TableCell>
            <TableCell className="text-muted-foreground">{subscriber.confirmed_at ?? '·'}</TableCell>
            <TableCell className="text-muted-foreground">{subscriber.created_at ?? '·'}</TableCell>
            <TableCell><AlertDialog><AlertDialogTrigger asChild><Button variant="ghost" size="icon" aria-label={pt('subs_delete_aria', { ad: subscriber.name })}><Trash2 className="size-4 text-destructive" /></Button></AlertDialogTrigger><AlertDialogContent><AlertDialogHeader><AlertDialogTitle>{pt('abone_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('subs_delete_desc', { eposta: subscriber.email })}</AlertDialogDescription></AlertDialogHeader><AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => remove.mutate(subscriber.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter></AlertDialogContent></AlertDialog></TableCell>
          </TableRow>)}</TableBody>
        </Table>
      </div>}
      <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 py-2 text-sm text-muted-foreground">
        <span>{pagination ? `${(pagination.page - 1) * pagination.per_page + 1}-${Math.min(pagination.page * pagination.per_page, pagination.total)} / ${pagination.total}` : '·'}</span>
        <div className="flex items-center gap-2">
          <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}><ChevronLeft className="size-4" />{pt('onceki_sayfa')}</Button>
          <span className="tabular-nums">{pagination ? `${pagination.page} / ${pagination.pages}` : '·'}</span>
          <Button variant="outline" size="sm" disabled={!pagination || page >= pagination.pages} onClick={() => setPage((p) => p + 1)}>{pt('sonraki_sayfa')}<ChevronRight className="size-4" /></Button>
        </div>
      </div>

      <SubscriberDialog item={editing} onClose={() => setEditing(null)} onSaved={() => { void client.invalidateQueries({ queryKey: ['subscribers'] }); setSelected([]) }} />
    </PageBody>
  )
}

// Basit istemci on-kontrolu: sunucuya gitmeden bariz hatali adresi ele.
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
function SubscriberDialog({ item, onClose, onSaved }: { item: Subscriber | null | 'new'; onClose: () => void; onSaved: () => void }) {
  const initial = item && item !== 'new' ? item : { name: '', email: '', status: 'Bekliyor' }
  const [name, setName] = useState(initial.name)
  const [email, setEmail] = useState(initial.email)
  const [statusValue, setStatusValue] = useState(initial.status)
  useEffect(() => { setName(initial.name); setEmail(initial.email); setStatusValue(initial.status) }, [item])
  const emailValid = EMAIL_RE.test(email.trim())
  const save = useMutation({
    mutationFn: () => api.post('subs_save.php', { id: item && item !== 'new' ? item.id : undefined, name, email, status: statusValue }),
    onSuccess: () => { toast.success(pt('abone_kaydedildi')); onClose(); onSaved() },
    onError: (error: Error) => toast.error(error.message),
  })
  return (
    <Dialog open={Boolean(item)} onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent>
        <DialogHeader><DialogTitle>{item === 'new' ? pt('abone_ekle') : pt('aboneyi_duzenle')}</DialogTitle></DialogHeader>
        <div className="space-y-4">
          <div className="space-y-2"><Label htmlFor="sub-name">{pt('ad_soyad')}</Label><Input id="sub-name" value={name} onChange={(event) => setName(event.target.value)} /></div>
          <div className="space-y-2"><Label htmlFor="sub-email">{pt('e_posta')}</Label><Input id="sub-email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} aria-invalid={email.trim() !== '' && !emailValid} />{email.trim() !== '' && !emailValid ? <p role="alert" className="text-sm text-destructive">{pt('gecerli_bir_e_posta_girin')}</p> : null}</div>
          <div className="space-y-2"><Label>{pt('durum')}</Label><Select value={statusValue} onValueChange={setStatusValue}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent>{[...STATUSES].map((value) => <SelectItem key={value} value={value}>{pt(`durum_${STATUS_KEY(value)}`)}</SelectItem>)}</SelectContent></Select></div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>{pt('vazgec')}</Button>
          <Button onClick={() => { const g = validateFirst([{ bad: name.trim() === '', message: pt('ad_alani_gerekli'), id: 'sub-name' }, { bad: !emailValid, message: pt('gecersiz_e_posta_adresi'), id: 'sub-email' }]); if (!g.ok) { toast.error(g.message); return } save.mutate() }} disabled={save.isPending}>{save.isPending ? pt('kaydediliyor') : pt('kaydet')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}