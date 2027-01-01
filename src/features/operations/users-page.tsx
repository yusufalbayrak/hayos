import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Search } from 'lucide-react'
import { api, ApiError } from '@/lib/api/client'
import type { ManagedUser, UserRole } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { pt } from '@/lib/i18n'

const ROLES: UserRole[] = ['admin', 'editor', 'author']
const ROLE_LABEL: Record<UserRole, string> = { admin: pt('yonetici'), editor: pt('editor'), author: pt('yazar') }

function friendlyError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.code === 'self_lock') return pt('kendi_hesabinizin_rolunu_dusurmez_ya_da')
    if (error.code === 'weak') return pt('parola_en_az_12_karakter_olmali')
    if (error.code === 'forbidden') return pt('bu_islem_yonetici_yetkisi_gerektirir')
    if (error.code === 'username') return pt('gecersiz_kullanici_adi')
    if (error.code === 'email') return pt('gecersiz_e_posta_adresi')
    if (error.code === 'email_taken') return pt('bu_e_posta_baska_kullanicida_kayitli')
  }
  return error instanceof Error ? error.message : pt('islem_tamamlanamadi')
}

export default function UsersPage() {
  const [search, setSearch] = useState(''); const [editing, setEditing] = useState<ManagedUser | null | 'new'>(null); const client = useQueryClient()
  const users = useQuery({ queryKey: ['users'], queryFn: () => api.get<{ users: ManagedUser[] }>('users_list.php').then((r) => r.users) })
  const rows = useMemo(() => (users.data ?? []).filter((user) => user.username.toLocaleLowerCase('tr').includes(search.toLocaleLowerCase('tr'))), [users.data, search])
  if (users.isLoading) return <PageBody><LoadingState /></PageBody>
  if (users.error) {
    const denied = users.error instanceof ApiError && users.error.code === 'forbidden'
    return <PageBody><PageHeader title={pt("kullanicilar")} />{denied ? <EmptyState title={pt("yetkiniz_yok")} detail={pt("kullanici_yonetimi_yalniz_yoneticilere_a")} /> : <ErrorState error={users.error} retry={() => void users.refetch()} />}</PageBody>
  }
  return <PageBody className="flex min-h-0 flex-1 flex-col"><PageHeader className="shrink-0" title={pt("kullanicilar")} action={<Button onClick={() => setEditing('new')}><Plus aria-hidden="true" />{pt('kullanici_davet_et')}</Button>} /><label className="relative block max-w-md shrink-0"><span className="sr-only">{pt('kullanicilarda_ara')}</span><Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" /><Input value={search} onChange={(event) => setSearch(event.target.value)} className="pl-9" placeholder={pt("kullanici_adi_ara")} /></label>{rows.length ? <div className="min-h-0 flex-1 overflow-y-auto rounded-lg border border-border bg-card"><Table><TableHeader className="sticky top-0 z-10 bg-card"><TableRow><TableHead>{pt('kullanici')}</TableHead><TableHead>{pt('rol')}</TableHead><TableHead>{pt('durum')}</TableHead><TableHead>{pt('kayit')}</TableHead></TableRow></TableHeader><TableBody>{rows.map((user) => <TableRow key={user.id}><TableCell><button type="button" className="text-left hover:underline" onClick={() => setEditing(user)}><span className="block font-medium">{user.username}</span>{user.email ? <span className="block text-xs text-muted-foreground">{user.email}</span> : null}</button></TableCell><TableCell>{ROLE_LABEL[user.role] ?? user.role}</TableCell><TableCell><StatusBadge value={user.status === 'active' ? 'Aktif' : 'Pasif'} /></TableCell><TableCell className="text-muted-foreground">{user.created_at ?? '·'}</TableCell></TableRow>)}</TableBody></Table></div> : <EmptyState title={pt("kullanici_yok")} detail={search ? pt('aramaya_uyan_kullanici_bulunamadi') : pt('henuz_kullanici_kaydi_yok')} />}{editing ? <UserDialog item={editing} onClose={() => setEditing(null)} onSaved={() => void client.invalidateQueries({ queryKey: ['users'] })} /> : null}</PageBody>
}

function UserDialog({ item, onClose, onSaved }: { item: ManagedUser | 'new'; onClose: () => void; onSaved: () => void }) {
  const isNew = item === 'new'
  const [username, setUsername] = useState(isNew ? '' : item.username)
  const [email, setEmail] = useState(isNew ? '' : ((item as ManagedUser).email ?? ''))
  const [password, setPassword] = useState('')
  const [role, setRole] = useState<UserRole>(isNew ? 'author' : item.role)
  const [status, setStatus] = useState<'active' | 'disabled'>(isNew ? 'active' : item.status)
  useEffect(() => { setUsername(isNew ? '' : (item as ManagedUser).username); setEmail(isNew ? '' : ((item as ManagedUser).email ?? '')); setPassword(''); setRole(isNew ? 'author' : (item as ManagedUser).role); setStatus(isNew ? 'active' : (item as ManagedUser).status) }, [item, isNew])
  const passwordOk = isNew ? password.length >= 12 : password === '' || password.length >= 12
  const emailOk = email.trim() === '' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())
  const save = useMutation({
    mutationFn: () => api.post('users_save.php', { username, email: email.trim() === '' ? undefined : email.trim(), password: password === '' ? undefined : password, role, status }),
    onSuccess: () => { toast.success(isNew ? pt('kullanici_davet_edildi') : pt('kullanici_guncellendi')); onClose(); onSaved() },
    onError: (error: Error) => toast.error(friendlyError(error)),
  })
  return <Dialog open onOpenChange={(open) => { if (!open) onClose() }}><DialogContent><DialogHeader><DialogTitle>{isNew ? pt('kullanici_davet_et') : pt('kullaniciyi_duzenle')}</DialogTitle></DialogHeader><div className="space-y-4"><div className="space-y-2"><Label htmlFor="user-name">{pt('kullanici_adi')}</Label><Input id="user-name" value={username} disabled={!isNew} onChange={(event) => setUsername(event.target.value)} autoComplete="username" /></div><div className="space-y-2"><Label htmlFor="user-email">{pt('e_posta_istege_bagli')}</Label><Input id="user-email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} autoComplete="email" />{!emailOk ? <p role="alert" className="text-sm text-destructive">{pt('gecerli_bir_e_posta_yazin_veya_bos_birak')}</p> : null}</div><div className="space-y-2"><Label htmlFor="user-password">{isNew ? pt('parola') : pt('yeni_parola_bos_birakilirsa_degismez')}</Label><Input id="user-password" type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" aria-describedby="user-password-help" />{!passwordOk ? <p role="alert" className="text-sm text-destructive">{pt('parola_en_az_12_karakter_olmali')}</p> : null}<p id="user-password-help" className="text-xs text-muted-foreground">En az 12 karakter</p></div><div className="space-y-2"><Label>{pt('rol')}</Label><Select value={role} onValueChange={(value) => setRole(value as UserRole)}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent>{ROLES.map((value) => <SelectItem key={value} value={value}>{ROLE_LABEL[value]}</SelectItem>)}</SelectContent></Select></div><div className="space-y-2"><Label>{pt('durum')}</Label><Select value={status} onValueChange={(value) => setStatus(value as 'active' | 'disabled')}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent><SelectItem value="active">Aktif</SelectItem><SelectItem value="disabled">Pasif</SelectItem></SelectContent></Select></div></div><DialogFooter><Button variant="outline" onClick={onClose}>{pt('vazgec')}</Button><Button onClick={() => { const g = validateFirst([{ bad: username.trim() === '', message: pt('kullanici_adi') + ' ' + pt('zorunlu').toLocaleLowerCase('tr'), id: 'user-name' }, { bad: !passwordOk, message: pt('parola_en_az_12_karakter_olmali'), id: 'user-password' }, { bad: !emailOk, message: pt('gecerli_bir_e_posta_yazin_veya_bos_birak'), id: 'user-email' }]); if (!g.ok) { toast.error(g.message); return } save.mutate() }} disabled={save.isPending}>{pt('kaydet')}</Button></DialogFooter></DialogContent></Dialog>
}
