import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, KeyRound, Plus, Send, Trash2, Webhook } from 'lucide-react'
import { api, ApiError } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type ApiKeyRow = { id: number; name: string; prefix: string; scope: string; last_used_at: string | null; created_at: string; username: string }
type HookRow = { id: number; event: string; url: string; active: number; created_at: string }

export default function ApiPage() {
  return <PageBody><PageHeader title={pt("api_ve_webhook")} /><KeysCard /><HooksCard /></PageBody>
}

function KeysCard() {
  const client = useQueryClient()
  const [name, setName] = useState('')
  const [fresh, setFresh] = useState<{ key: string; prefix: string } | null>(null)
  const keys = useQuery({ queryKey: ['api-keys'], queryFn: () => api.get<{ keys: ApiKeyRow[] }>('api_keys.php').then((r) => r.keys) })
  const create = useMutation({
    mutationFn: () => api.post<{ key: string; prefix: string }>('api_keys.php', { action: 'create', name }),
    onSuccess: (data) => { setFresh(data); setName(''); void client.invalidateQueries({ queryKey: ['api-keys'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.post('api_keys.php', { action: 'delete', id }),
    onSuccess: () => { toast.success('Anahtar silindi.'); void client.invalidateQueries({ queryKey: ['api-keys'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  if (keys.isLoading) return <Card className="shadow-none"><CardContent className="p-5"><LoadingState /></CardContent></Card>
  if (keys.error) {
    if (keys.error instanceof ApiError && keys.error.code === 'forbidden') return null
    return <ErrorState error={keys.error} retry={() => void keys.refetch()} />
  }
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><KeyRound aria-hidden="true" className="size-4" />{pt('api_anahtarlari')}</CardTitle><CardDescription>{pt('salt_okunur_v1_erisimi')}<span className="font-mono text-xs">GET /api/v1/posts, /api/v1/pages</span>{pt('anahtar_bir_kez_gosterilir')}</CardDescription></CardHeader><CardContent className="space-y-3"><div className="flex max-w-md gap-2"><Input value={name} onChange={(event) => setName(event.target.value)} placeholder={pt("orn_mobil_uygulama")} aria-label={pt("anahtar_adi")} /><Button onClick={() => { const g = validateFirst([{ bad: name.trim() === '', message: pt('anahtar_adi') + ' ' + pt('zorunlu').toLocaleLowerCase('tr'), id: 'key-name' }]); if (!g.ok) { toast.error(g.message); return } create.mutate() }} disabled={create.isPending}><Plus aria-hidden="true" />{pt('olustur')}</Button></div>{fresh ? <div className="rounded-md border border-border bg-muted p-3"><p className="text-xs text-muted-foreground">{pt('bu_anahtari_simdi_kopyalayin_bir_daha_go')}</p><div className="mt-1 flex items-center gap-2"><code className="break-all font-mono text-xs">{fresh.key}</code><Button type="button" variant="ghost" size="sm" onClick={() => { void navigator.clipboard.writeText(fresh.key); toast.success(pt('kopyalandi')) }}><Copy aria-hidden="true" />{pt('kopyala')}</Button></div></div> : null}{(keys.data ?? []).length ? <div className="overflow-hidden rounded-lg border border-border"><Table><TableHeader><TableRow><TableHead>{pt('ad')}</TableHead><TableHead>{pt('onek')}</TableHead><TableHead>{pt('son_kullanim')}</TableHead><TableHead><span className="sr-only">{pt('islemler')}</span></TableHead></TableRow></TableHeader><TableBody>{(keys.data ?? []).map((k) => <TableRow key={k.id}><TableCell className="font-medium">{k.name}</TableCell><TableCell className="font-mono text-xs text-muted-foreground">{k.prefix}…</TableCell><TableCell className="text-muted-foreground">{k.last_used_at ?? pt('hic')}</TableCell><TableCell><Button variant="ghost" size="icon" aria-label={pt('anahtar_sil_ad', { ad: k.name })} onClick={() => remove.mutate(k.id)}><Trash2 className="size-4 text-destructive" /></Button></TableCell></TableRow>)}</TableBody></Table></div> : <EmptyState title={pt("anahtar_yok")} detail={pt("dis_uygulamalar_icin_ilk_anahtari_olustu")} />}</CardContent></Card>
}

function HooksCard() {
  const client = useQueryClient()
  const [editing, setEditing] = useState<HookRow | null | 'new'>(null)
  const hooks = useQuery({ queryKey: ['webhooks'], queryFn: () => api.get<{ webhooks: HookRow[]; events: string[] }>('webhooks.php') })
  const test = useMutation({
    mutationFn: (id: number) => api.post<{ delivered: number }>('webhooks.php', { action: 'test', id }),
    onSuccess: (data) => toast.success(data.delivered > 0 ? 'Teslim edildi.' : pt('ulasilamadi_loga_bakin')),
    onError: (error: Error) => toast.error(error.message),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.post('webhooks.php', { action: 'delete', id }),
    onSuccess: () => { toast.success('Webhook silindi.'); void client.invalidateQueries({ queryKey: ['webhooks'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  if (hooks.isLoading) return <Card className="shadow-none"><CardContent className="p-5"><LoadingState /></CardContent></Card>
  if (hooks.error) {
    if (hooks.error instanceof ApiError && hooks.error.code === 'forbidden') return null
    return <ErrorState error={hooks.error} retry={() => void hooks.refetch()} />
  }
  return <Card className="shadow-none"><CardHeader><CardTitle className="flex items-center gap-2"><Webhook aria-hidden="true" className="size-4" />{pt('webhooklar')}</CardTitle><CardDescription>{pt('yayin_ve_iletisim_olaylarinda_https_ucla')}</CardDescription></CardHeader><CardContent className="space-y-3"><div><Button onClick={() => setEditing('new')}><Plus aria-hidden="true" />{pt('webhook_ekle')}</Button></div>{(hooks.data?.webhooks ?? []).length ? <div className="overflow-hidden rounded-lg border border-border"><Table><TableHeader><TableRow><TableHead>{pt('olay')}</TableHead><TableHead>{pt('adres')}</TableHead><TableHead>{pt('durum')}</TableHead><TableHead><span className="sr-only">{pt('islemler')}</span></TableHead></TableRow></TableHeader><TableBody>{(hooks.data?.webhooks ?? []).map((h) => <TableRow key={h.id}><TableCell className="font-mono text-xs">{h.event}</TableCell><TableCell className="max-w-xs truncate text-sm text-muted-foreground">{h.url}</TableCell><TableCell>{h.active ? pt('acik_2') : pt('kapali_2')}</TableCell><TableCell><div className="flex gap-1"><Button variant="ghost" size="icon" aria-label={pt("test_gonder")} onClick={() => test.mutate(h.id)}><Send className="size-4" /></Button><Button variant="ghost" size="icon" aria-label={pt("webhook_sil")} onClick={() => remove.mutate(h.id)}><Trash2 className="size-4 text-destructive" /></Button></div></TableCell></TableRow>)}</TableBody></Table></div> : <EmptyState title={pt("webhook_yok")} detail={pt("ilk_olayi_baglayin")} />}</CardContent>{editing ? <HookDialog item={editing} events={hooks.data?.events ?? []} onClose={() => setEditing(null)} onSaved={() => void client.invalidateQueries({ queryKey: ['webhooks'] })} /> : null}</Card>
}

function HookDialog({ item, events, onClose, onSaved }: { item: HookRow | 'new'; events: string[]; onClose: () => void; onSaved: () => void }) {
  const isNew = item === 'new'
  const [event, setEvent] = useState(isNew ? (events[0] ?? 'post.published') : (item as HookRow).event)
  const [url, setUrl] = useState(isNew ? '' : (item as HookRow).url)
  const [active, setActive] = useState(isNew ? true : (item as HookRow).active === 1)
  const [secret, setSecret] = useState<string | null>(null)
  const save = useMutation({
    mutationFn: () => api.post<{ id?: number; secret?: string }>('webhooks.php', { action: 'save', id: isNew ? undefined : (item as HookRow).id, event, url, active }),
    onSuccess: (data) => { if (data.secret) setSecret(data.secret); else { toast.success('Kaydedildi.'); onClose(); onSaved() } },
    onError: (error: Error) => toast.error(error.message),
  })
  return <Dialog open onOpenChange={(open) => { if (!open) onClose() }}><DialogContent><DialogHeader><DialogTitle>{isNew ? pt('webhook_ekle') : pt('webhook_duzenle')}</DialogTitle></DialogHeader><div className="space-y-4">{secret ? <div className="rounded-md border border-border bg-muted p-3"><p className="text-xs text-muted-foreground">{pt('imza_gizlisi_bir_kez_gosterilir')}</p><div className="mt-1 flex items-center gap-2"><code className="break-all font-mono text-xs">{secret}</code><Button type="button" variant="ghost" size="sm" onClick={() => { void navigator.clipboard.writeText(secret); toast.success(pt('kopyalandi')) }}><Copy aria-hidden="true" />{pt('kopyala')}</Button></div><Button className="mt-2" onClick={() => { onClose(); onSaved() }}>{pt('tamam')}</Button></div> : <><div className="space-y-2"><Label>{pt('olay')}</Label><Select value={event} onValueChange={setEvent}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent>{events.map((e) => <SelectItem key={e} value={e}>{e}</SelectItem>)}</SelectContent></Select></div><div className="space-y-2"><Label htmlFor="hook-url">{pt('https_adresi')}</Label><Input id="hook-url" value={url} onChange={(event) => setUrl(event.target.value)} placeholder="https://…" autoComplete="off" /></div><div className="space-y-2"><Label>{pt('durum')}</Label><Select value={active ? '1' : '0'} onValueChange={(v) => setActive(v === '1')}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent><SelectItem value="1">{pt('acik')}</SelectItem><SelectItem value="0">{pt('kapali')}</SelectItem></SelectContent></Select></div></>}</div>{secret ? null : <DialogFooter><Button variant="outline" onClick={onClose}>{pt('vazgec')}</Button><Button onClick={() => { const g = validateFirst([{ bad: !url.startsWith('https://'), message: pt('gecerli_bir_https_adresi_girin'), id: 'hook-url' }]); if (!g.ok) { toast.error(g.message); return } save.mutate() }} disabled={save.isPending}>{pt('kaydet')}</Button></DialogFooter>}</DialogContent></Dialog>
}
