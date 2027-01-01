import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Store, Users } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type Seller = { id: number; slug: string; name: string; email: string; status: string; commission_rate: number; payout_note: string; created_at: string }
type Order = { id: number; order_no: string; plugin_slug: string; plugin_name: string; seller_slug: string; buyer_email: string; amount_cents: number; currency: string; provider: string; status: string; license_issued: boolean; license_tail: string; created_at: string }
type Product = { slug: string; name: string; price_cents: number; currency: string; seller_slug: string }
type Summary = { orders_total: number; orders_paid: number; orders_pending: number; revenue_cents: number; commission_cents: number; earnings_cents: number }
type SellersResp = { ok: true; sellers: Seller[] }
type OrdersResp = { ok: true; summary: Summary; orders: Order[]; providers: Record<string, string>; products: Product[]; signing_key_set: boolean }

const money = (cents: number, cur = 'TRY'): string => `${(cents / 100).toLocaleString(panelLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${cur}`
const statusBadge = (s: string): string => s === 'paid' ? 'bg-emerald-500/15 text-emerald-600' : s === 'pending' ? 'bg-amber-500/15 text-amber-700' : s === 'failed' ? 'bg-red-500/15 text-red-600' : 'bg-muted text-muted-foreground'

export default function SellersPage() {
  const client = useQueryClient()
  const sellersQ = useQuery({ queryKey: ['sellers'], queryFn: () => api.get<SellersResp>('sellers.php') })
  const ordersQ = useQuery({ queryKey: ['store-orders'], queryFn: () => api.get<OrdersResp>('store_orders.php') })
  const [form, setForm] = useState({ name: '', email: '', password: '', slug: '', commission_rate: '20' })
  const [checkout, setCheckout] = useState({ slug: '', buyer_email: '', buyer_name: '', provider: 'manual' })
  const [lastCheckout, setLastCheckout] = useState<{ message: string; redirect_url: string; status: string } | null>(null)

  const invalidate = () => {
    void client.invalidateQueries({ queryKey: ['sellers'] })
    void client.invalidateQueries({ queryKey: ['store-orders'] })
  }
  const createSeller = useMutation({
    mutationFn: () => api.post<{ ok: true }>('sellers.php', { action: 'create', ...form }),
    onSuccess: () => { toast.success(pt('sel_created_toast')); setForm({ name: '', email: '', password: '', slug: '', commission_rate: '20' }); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const updateSeller = useMutation({
    mutationFn: (s: Seller) => api.post<{ ok: true }>('sellers.php', { action: 'update', id: s.id, status: s.status === 'active' ? 'suspended' : 'active' }),
    onSuccess: () => { toast.success(pt('sel_status_updated')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const deleteSeller = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('sellers.php', { action: 'delete', id }),
    onSuccess: () => { toast.success(pt('sel_deleted')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const createOrder = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true; order: Order & { redirect_url?: string; message?: string } }>('store_orders.php', { action: 'checkout', ...checkout, slug }),
    onSuccess: (res) => {
      setLastCheckout({ message: res.order.message ?? '', redirect_url: res.order.redirect_url ?? '', status: res.order.status })
      if (res.order.status === 'paid') toast.success(pt('sel_order_created_paid'))
      else toast.success(pt('sel_order_created_status', { durum: res.order.status }))
      invalidate()
    },
    onError: (e: Error) => toast.error(e.message),
  })
  const markPaid = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('store_orders.php', { action: 'mark_paid', id }),
    onSuccess: () => { toast.success(pt('sel_payment_approved')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })

  if (sellersQ.isLoading || ordersQ.isLoading) return <LoadingState />
  if (sellersQ.isError) return <ErrorState error={sellersQ.error as Error} retry={() => void sellersQ.refetch()} />
  if (ordersQ.isError) return <ErrorState error={ordersQ.error as Error} retry={() => void ordersQ.refetch()} />
  const sellers = sellersQ.data?.sellers ?? []
  const od = ordersQ.data
  if (!od) return null
  const s = od.summary
  const productOptions = od.products.length > 0 ? od.products : []
  const chosenSlug = checkout.slug !== '' ? checkout.slug : (productOptions[0]?.slug ?? '')

  return (
    <PageBody>
      <PageHeader
        title={pt('sel_title')}
        action={<a className="text-sm font-medium text-primary hover:underline" href="/admin/seller.php" target="_blank" rel="noreferrer">{pt('mod_seller_portal')}</a>}
      />
      <p className="text-sm text-muted-foreground">{pt('sel_intro')}</p>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('sel_paid_orders')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{s.orders_paid}</p><p className="text-xs text-muted-foreground">{pt('sel_pending_total', { bekleyen: s.orders_pending, toplam: s.orders_total })}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('sel_total_sales')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{money(s.revenue_cents)}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('sel_commission_total')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{money(s.commission_cents)}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('sel_earnings')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{money(s.earnings_cents)}</p></CardContent></Card>
      </div>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Users className="h-4 w-4" /> {pt('sel_list', { sayi: sellers.length })}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="grid gap-3 rounded-lg border border-border p-3 md:grid-cols-2 xl:grid-cols-3">
            <label className="text-xs text-muted-foreground" htmlFor="seller-name">{pt('sel_name_label')}
              <Input id="seller-name" className="mt-1" placeholder={pt('sel_name_ph')} value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="seller-email">E-posta
              <Input id="seller-email" className="mt-1" placeholder="satici@ornek.com" type="email" value={form.email} onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="seller-password">{pt('sel_password_label')}
              <Input id="seller-password" className="mt-1" placeholder="••••••••" type="password" autoComplete="new-password" value={form.password} onChange={(e) => setForm((f) => ({ ...f, password: e.target.value }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="seller-slug">{pt('sel_slug_opt')}
              <Input id="seller-slug" className="mt-1" placeholder="demo-yazilim" value={form.slug} onChange={(e) => setForm((f) => ({ ...f, slug: e.target.value.toLowerCase() }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="seller-commission">{pt('sel_commission')}
              <Input id="seller-commission" className="mt-1" type="number" min={0} max={100} value={form.commission_rate} onChange={(e) => setForm((f) => ({ ...f, commission_rate: e.target.value }))} />
            </label>
            <div className="flex items-end">
              <Button size="sm" className="w-full sm:w-auto" onClick={() => createSeller.mutate()} disabled={createSeller.isPending || form.name.trim() === '' || form.email.trim() === '' || form.password.length < 8}>{createSeller.isPending ? pt('geo_creating') : pt('sel_create')}</Button>
            </div>
          </div>
          {sellers.length === 0 ? <p className="text-sm text-muted-foreground">{pt('sel_no_sellers')}</p> : (
            <div className="space-y-2">
              {sellers.map((sl) => (
                <div key={sl.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-2.5">
                  <div className="min-w-0">
                    <p className="text-sm font-medium">{sl.name} <span className="text-xs font-normal text-muted-foreground">· {sl.slug} · {sl.email}</span></p>
                    <p className="text-xs text-muted-foreground">{pt('sel_commission_line', { oran: sl.commission_rate })}{sl.payout_note ? ` · ${sl.payout_note}` : ''}</p>
                  </div>
                  <div className="flex items-center gap-2">
                    <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${sl.status === 'active' ? 'bg-emerald-500/15 text-emerald-600' : 'bg-amber-500/15 text-amber-700'}`}>{sl.status === 'active' ? pt('sel_active') : pt('sel_suspended')}</span>
                    <Button size="sm" variant="outline" onClick={() => updateSeller.mutate(sl)} disabled={updateSeller.isPending}>{sl.status === 'active' ? pt('sel_suspend') : pt('sel_activate')}</Button>
                    <AlertDialog>
                      <AlertDialogTrigger asChild><Button size="sm" variant="outline">{pt('sil')}</Button></AlertDialogTrigger>
                      <AlertDialogContent>
                        <AlertDialogHeader><AlertDialogTitle>{pt('sel_delete_q')}</AlertDialogTitle><AlertDialogDescription>{pt('sel_delete_desc', { ad: sl.name })}</AlertDialogDescription></AlertDialogHeader>
                        <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => deleteSeller.mutate(sl.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                      </AlertDialogContent>
                    </AlertDialog>
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Store className="h-4 w-4" /> {pt('sel_orders', { sayi: od.orders.length })}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {!od.signing_key_set ? <p className="rounded bg-amber-500/10 px-2 py-1.5 text-xs text-amber-700">{pt('sel_signing_missing')}</p> : null}
          <div className="grid gap-3 rounded-lg border border-border p-3 md:grid-cols-2 xl:grid-cols-5">
            <label className="text-xs text-muted-foreground" htmlFor="order-product">{pt('paket')}
              <select id="order-product" value={chosenSlug} onChange={(e) => setCheckout((c) => ({ ...c, slug: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
                {productOptions.length === 0 ? <option value="">{pt('sel_no_paid_pkg')}</option> : productOptions.map((p) => <option key={p.slug} value={p.slug}>{p.name} · {money(p.price_cents, p.currency)}</option>)}
              </select>
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="order-email">{pt('sel_buyer_email')}
              <Input id="order-email" className="mt-1" placeholder="alici@ornek.com" type="email" value={checkout.buyer_email} onChange={(e) => setCheckout((c) => ({ ...c, buyer_email: e.target.value }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="order-name">{pt('sel_buyer_name')}
              <Input id="order-name" className="mt-1" placeholder="Ad Soyad" value={checkout.buyer_name} onChange={(e) => setCheckout((c) => ({ ...c, buyer_name: e.target.value }))} />
            </label>
            <label className="text-xs text-muted-foreground" htmlFor="order-provider">{pt('sel_payment_method')}
              <select id="order-provider" value={checkout.provider} onChange={(e) => setCheckout((c) => ({ ...c, provider: e.target.value }))} className="mt-1 block h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
                {Object.entries(od.providers).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </label>
            <div className="flex items-end">
              <Button size="sm" className="w-full sm:w-auto" onClick={() => createOrder.mutate(chosenSlug)} disabled={createOrder.isPending || chosenSlug === '' || checkout.buyer_email.trim() === ''}>{createOrder.isPending ? pt('geo_creating') : pt('sel_create_order')}</Button>
            </div>
          </div>
          {lastCheckout ? (
            <p className="text-xs text-muted-foreground">{pt('sel_last_order')} <span className="font-medium text-foreground">{lastCheckout.status}</span> · {lastCheckout.message} {lastCheckout.redirect_url ? <a href={lastCheckout.redirect_url} target="_blank" rel="noreferrer" className="text-primary underline">{pt('sel_payment_page')}</a> : null}</p>
          ) : null}
          {od.orders.length === 0 ? <p className="text-sm text-muted-foreground">{pt('sel_no_orders')}</p> : (
            <div className="space-y-2">
              {od.orders.map((o) => (
                <div key={o.id} className="rounded-md border border-border p-2.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <code className="text-xs">{o.order_no}</code>
                    <span className="text-sm font-medium">{o.plugin_name}</span>
                    <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${statusBadge(o.status)}`}>{o.status}</span>
                    <span className="text-xs text-muted-foreground">{o.buyer_email} · {money(o.amount_cents, o.currency)} · {o.provider}{o.seller_slug ? ` · ${o.seller_slug}` : ''}</span>
                    {o.license_issued ? <span className="rounded bg-blue-500/15 px-1.5 py-0.5 text-[11px] text-blue-600">Lisans {o.license_tail}</span> : null}
                    <div className="ml-auto flex items-center gap-2">
                      <span className="text-xs text-muted-foreground">{o.created_at}</span>
                      {o.status === 'pending' ? <Button size="sm" variant="outline" onClick={() => markPaid.mutate(o.id)} disabled={markPaid.isPending}>{pt('sel_approve_payment')}</Button> : null}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
