import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ClipboardList, RefreshCw, Wallet } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type Avail = { orders: number; gross_cents: number; commission_cents: number; net_cents: number }
type Payout = { id: number; payout_no: string; seller_slug: string; seller_name: string; currency: string; gross_cents: number; commission_cents: number; amount_cents: number; order_count: number; status: string; payout_ref: string; admin_note: string; requested_at: string; processed_at: string }
type Balance = { seller_slug: string; name: string; email: string; status: string; commission_rate: number; available: Record<string, Avail>; requested: Record<string, number>; paid: Record<string, number> }
type Resp = { ok: true; payouts: Payout[]; balances: Balance[]; stats: { requested: number; paid: number; rejected: number; requested_totals: Record<string, number> } }

const money = (c: number, cur = 'TRY'): string => `${(c / 100).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${cur}`
const fmtMap = (m: Record<string, number>): string => {
  const keys = Object.keys(m).sort()
  return keys.length === 0 ? '—' : keys.map((k) => money(m[k], k)).join(' · ')
}
const badge = (s: string): { label: string; cls: string } => s === 'paid' ? { label: 'Ödendi', cls: 'bg-emerald-500/15 text-emerald-600' } : s === 'rejected' ? { label: 'Reddedildi', cls: 'bg-red-500/15 text-red-600' } : { label: 'Talep edildi', cls: 'bg-amber-500/15 text-amber-700' }

function PayoutCard({ p, onPaid, onReject, busy }: { p: Payout; onPaid: (id: number, ref: string, note: string) => void; onReject: (id: number, note: string) => void; busy: boolean }) {
  const [ref, setRef] = useState('')
  const [note, setNote] = useState('')
  const b = badge(p.status)
  return (
    <div className="rounded-lg border border-border p-3">
      <div className="flex flex-wrap items-center gap-2">
        <code className="text-xs">{p.payout_no}</code>
        <span className="text-sm font-medium">{p.seller_name} <span className="text-xs font-normal text-muted-foreground">· {p.seller_slug}</span></span>
        <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${b.cls}`}>{b.label}</span>
        <span className="ml-auto text-base font-semibold">{money(p.amount_cents, p.currency)}</span>
      </div>
      <p className="mt-1 text-xs text-muted-foreground">Brüt {money(p.gross_cents, p.currency)} · komisyon {money(p.commission_cents, p.currency)} · {p.order_count} sipariş · talep {p.requested_at}{p.processed_at ? ` · işlem ${p.processed_at}` : ''}</p>
      {p.payout_ref || p.admin_note ? <p className="mt-1 text-xs text-muted-foreground">{p.payout_ref ? `Ref: ${p.payout_ref}` : ''}{p.payout_ref && p.admin_note ? ' · ' : ''}{p.admin_note ? `Not: ${p.admin_note}` : ''}</p> : null}
      {p.status === 'requested' ? (
        <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-border pt-3">
          <Input placeholder="Ödeme referansı (opsiyonel)" value={ref} onChange={(e) => setRef(e.target.value)} className="h-8 max-w-[220px]" />
          <Input placeholder="Not (red için zorunlu)" value={note} onChange={(e) => setNote(e.target.value)} className="h-8 max-w-[240px]" />
          <Button size="sm" onClick={() => onPaid(p.id, ref, note)} disabled={busy}>Ödendi işaretle</Button>
          <Button size="sm" variant="outline" onClick={() => onReject(p.id, note)} disabled={busy || note.trim().length < 2}>Reddet</Button>
        </div>
      ) : null}
    </div>
  )
}

export default function PayoutsPage() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['payouts'], queryFn: () => api.get<Resp>('payouts.php') })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['payouts'] })
  const markPaid = useMutation({
    mutationFn: (v: { id: number; ref: string; note: string }) => api.post<{ ok: true }>('payouts.php', { action: 'mark_paid', id: v.id, ref: v.ref, note: v.note }),
    onSuccess: () => { toast.success('Hakediş ödendi olarak işaretlendi.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const reject = useMutation({
    mutationFn: (v: { id: number; note: string }) => api.post<{ ok: true }>('payouts.php', { action: 'reject', id: v.id, note: v.note }),
    onSuccess: () => { toast.success('Hakediş reddedildi; siparişler satıcı bakiyesine döndü.'); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data) return null
  const busy = markPaid.isPending || reject.isPending
  const pendingTotals = Object.entries(data.stats.requested_totals)
  const sumsFor = (status: string): Record<string, number> => {
    const m: Record<string, number> = {}
    for (const p of data.payouts) if (p.status === status) m[p.currency] = (m[p.currency] ?? 0) + p.amount_cents
    return m
  }
  const paidTotals = Object.entries(sumsFor('paid'))
  const rejectedTotals = Object.entries(sumsFor('rejected'))
  return (
    <PageBody>
      <PageHeader title="Satıcı Hakedişleri" action={<Button size="sm" variant="outline" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> Yenile</Button>} />
      <p className="text-sm text-muted-foreground">Satıcılar bakiyelerini satıcı portalından talep eder. Talep ilgili siparişleri kilitler; ödeme onayıyla kapanır, reddedilirse satıcı bakiyesine döner.</p>

      <div className="grid gap-3 md:grid-cols-3">
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Bekleyen talep</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.stats.requested}</p><p className="text-xs text-muted-foreground">{pendingTotals.length ? pendingTotals.map(([c, v]) => money(v, c)).join(' · ') : 'Bekleyen tutar yok'}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Ödenen talep</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.stats.paid}</p><p className="text-xs text-muted-foreground">{paidTotals.length ? paidTotals.map(([c, v]) => money(v, c)).join(' · ') : 'Ödenen tutar yok'}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">Reddedilen talep</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.stats.rejected}</p><p className="text-xs text-muted-foreground">{rejectedTotals.length ? rejectedTotals.map(([c, v]) => money(v, c)).join(' · ') : 'Reddedilen tutar yok'}</p></CardContent></Card>
      </div>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Wallet className="h-4 w-4" /> Satıcı bakiyeleri</CardTitle></CardHeader>
        <CardContent className="space-y-2">
          {data.balances.length === 0 ? <p className="text-sm text-muted-foreground">Henüz satıcı yok.</p> : data.balances.map((b) => {
            const availMap: Record<string, number> = {}
            for (const [cur, a] of Object.entries(b.available)) availMap[cur] = a.net_cents
            const availCount = Object.values(b.available).reduce((n, a) => n + a.orders, 0)
            return (
              <div key={b.seller_slug} className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border border-border p-2.5 text-sm">
                <span className="min-w-[160px] font-medium">{b.name} <span className="text-xs font-normal text-muted-foreground">· {b.seller_slug} · %{b.commission_rate}</span></span>
                <span className="text-xs text-muted-foreground">Kullanılabilir: <span className="font-medium text-foreground">{fmtMap(availMap)}</span>{availCount > 0 ? ` (${availCount} sipariş)` : ''}</span>
                <span className="text-xs text-muted-foreground">Talep halinde: <span className="font-medium text-foreground">{fmtMap(b.requested)}</span></span>
                <span className="text-xs text-muted-foreground">Ödenen: <span className="font-medium text-foreground">{fmtMap(b.paid)}</span></span>
              </div>
            )
          })}
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><ClipboardList className="h-4 w-4" /> Hakediş talepleri ({data.payouts.length})</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {data.payouts.length === 0 ? <p className="text-sm text-muted-foreground">Henüz hakediş talebi yok. Satıcılar taleplerini satıcı portalından oluşturur.</p> : data.payouts.map((p) => (
            <PayoutCard key={p.id} p={p} busy={busy} onPaid={(id, ref, note) => markPaid.mutate({ id, ref, note })} onReject={(id, note) => reject.mutate({ id, note })} />
          ))}
        </CardContent>
      </Card>
    </PageBody>
  )
}
