import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { RefreshCw, ShieldCheck } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type Submission = { id: number; seller_slug: string; slug: string; name: string; version: string; description: string; author: string; type: string; license_required: boolean; price_cents: number; currency: string; zip_file: string; zip_sha256: string; zip_size: number; status: string; review_note: string; submitted_at: string; reviewed_at: string }
type Resp = { ok: true; submissions: Submission[]; counts: { pending: number; approved: number; rejected: number }; seller_catalog_count: number }

const badge = (s: string): { label: string; cls: string } => s === 'approved' ? { label: pt('onaylilar'), cls: 'bg-emerald-500/15 text-emerald-600' } : s === 'rejected' ? { label: pt('mod_rejected_label'), cls: 'bg-red-500/15 text-red-600' } : { label: pt('mod_in_review'), cls: 'bg-amber-500/15 text-amber-700' }
const money = (c: number, cur: string): string => `${(c / 100).toLocaleString(panelLocale(), { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${cur}`

function SubmissionCard({ sub, onApprove, onReject, onDelete, busy }: {
  sub: Submission
  onApprove: (id: number, ov: { type: string; price_cents: number; currency: string; license_required: boolean }) => void
  onReject: (id: number, note: string) => void
  onDelete: (id: number) => void
  busy: boolean
}) {
  const [type, setType] = useState(sub.type === 'free' ? 'free' : 'paid')
  const [price, setPrice] = useState(String(sub.price_cents))
  const [currency, setCurrency] = useState(sub.currency || 'TRY')
  const [license, setLicense] = useState(sub.license_required)
  const [note, setNote] = useState('')
  const b = badge(sub.status)
  return (
    <div className="rounded-lg border border-border p-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-semibold">{sub.name}</span>
        <span className="text-xs text-muted-foreground">v{sub.version} · {sub.slug} · {sub.seller_slug}{sub.author ? ` (${sub.author})` : ''}</span>
        <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${b.cls}`}>{b.label}</span>
        <span className="text-xs text-muted-foreground">{sub.type === 'paid' ? money(sub.price_cents, sub.currency) : pt('mod_free')}{sub.license_required ? pt('mod_licensed_suffix') : ''}</span>
        <a className="text-xs text-primary underline" href={`/admin/api/store_submissions.php?download=${sub.id}`} target="_blank" rel="noreferrer">Paketi indir ({(sub.zip_size / 1024).toFixed(0)} KB)</a>
      </div>
      {sub.description ? <p className="mt-1 text-sm text-muted-foreground">{sub.description}</p> : null}
      {sub.review_note ? <p className="mt-1 text-xs text-red-600">Not: {sub.review_note}</p> : null}
      <p className="mt-1 text-[11px] text-muted-foreground">{pt('mod_submitted', { tarih: sub.submitted_at })}{sub.reviewed_at ? pt('mod_reviewed', { tarih: sub.reviewed_at }) : ''}</p>

      {sub.status === 'pending' ? (
        <div className="mt-3 space-y-2 border-t border-border pt-3">
          <div className="grid gap-2 md:grid-cols-4">
            <label className="text-xs text-muted-foreground">{pt('tur')}
              <select value={type} onChange={(e) => setType(e.target.value)} className="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1.5 text-sm">
                <option value="paid">{pt('mod_paid')}</option>
                <option value="free">{pt('mod_free')}</option>
              </select>
            </label>
            <label className="text-xs text-muted-foreground">{pt('mod_price_cents')}
              <Input type="number" min={0} value={price} disabled={type === 'free'} placeholder={pt('mod_price_placeholder')} onChange={(e) => setPrice(e.target.value)} className="mt-1 h-9" />
            </label>
            <label className="text-xs text-muted-foreground">{pt('mod_currency')}
              <select value={currency} onChange={(e) => setCurrency(e.target.value)} className="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1.5 text-sm">
                <option value="TRY">TRY</option>
                <option value="USD">USD</option>
                <option value="EUR">EUR</option>
              </select>
            </label>
            <label className="flex items-end gap-2 pb-1 text-xs text-muted-foreground">
              <input type="checkbox" checked={type === 'free' ? false : license} disabled={type === 'free'} onChange={(e) => setLicense(e.target.checked)} /> {pt('mod_license_required')}
            </label>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" onClick={() => onApprove(sub.id, { type, price_cents: type === 'free' ? 0 : Number(price) || 0, currency, license_required: type === 'free' ? false : license })} disabled={busy}>{pt('mod_approve_publish')}</Button>
            <Input placeholder="Red nedeni (zorunlu)" value={note} onChange={(e) => setNote(e.target.value)} className="h-8 max-w-xs" />
            <Button size="sm" variant="outline" onClick={() => onReject(sub.id, note)} disabled={busy || note.trim().length < 2}>{pt('mod_reject')}</Button>
          </div>
        </div>
      ) : sub.status === 'approved' ? (
        <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-border pt-3">
          <Input placeholder={pt('mod_unpublish_reason')} value={note} onChange={(e) => setNote(e.target.value)} className="h-8 max-w-xs" />
          <Button size="sm" variant="outline" onClick={() => onReject(sub.id, note.trim() || pt('mod_unpublished'))} disabled={busy}>{pt('mod_unpublish')}</Button>
        </div>
      ) : (
        <div className="mt-3 flex justify-end border-t border-border pt-3">
          <AlertDialog>
            <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={busy}>{pt('mod_delete_sub')}</Button></AlertDialogTrigger>
            <AlertDialogContent>
              <AlertDialogHeader><AlertDialogTitle>{pt('mod_delete_sub_q')}</AlertDialogTitle><AlertDialogDescription>{pt('mod_delete_sub_desc', { ad: sub.name })}</AlertDialogDescription></AlertDialogHeader>
              <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => onDelete(sub.id)}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        </div>
      )}
    </div>
  )
}

export default function ModerationPage() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['store-submissions'], queryFn: () => api.get<Resp>('store_submissions.php') })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['store-submissions'] })
  const approve = useMutation({
    mutationFn: (vars: { id: number; ov: { type: string; price_cents: number; currency: string; license_required: boolean } }) => api.post<{ ok: true }>('store_submissions.php', { action: 'approve', id: vars.id, ...vars.ov }),
    onSuccess: () => { toast.success(pt('mod_toast_approved')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const reject = useMutation({
    mutationFn: (vars: { id: number; note: string }) => api.post<{ ok: true }>('store_submissions.php', { action: 'reject', id: vars.id, note: vars.note }),
    onSuccess: () => { toast.success(pt('mod_toast_rejected')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const del = useMutation({
    mutationFn: (id: number) => api.post<{ ok: true }>('store_submissions.php', { action: 'delete', id }),
    onSuccess: () => { toast.success(pt('mod_toast_deleted')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })
  const sync = useMutation({
    mutationFn: () => api.post<{ ok: true }>('store_submissions.php', { action: 'sync' }),
    onSuccess: () => { toast.success(pt('mod_toast_synced')); invalidate() },
    onError: (e: Error) => toast.error(e.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data) return null
  const busy = approve.isPending || reject.isPending || del.isPending
  return (
    <PageBody>
      <PageHeader
        title={pt('urun_moderasyonu')}
        action={
          <div className="flex flex-wrap items-center gap-3">
            <a className="text-sm font-medium text-primary hover:underline" href="/admin/seller.php" target="_blank" rel="noreferrer">{pt('mod_seller_portal')}</a>
            <Button size="sm" variant="outline" onClick={() => sync.mutate()} disabled={sync.isPending}><RefreshCw className="mr-1 h-4 w-4" /> {sync.isPending ? pt('mod_syncing') : pt('mod_sync_catalog')}</Button>
          </div>
        }
      />
      <p className="text-sm text-muted-foreground">{pt('mod_intro')}</p>

      <div className="grid gap-4 md:grid-cols-4">
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('mod_in_review')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.counts.pending}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('onaylilar')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.counts.approved}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('mod_rejected_card')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.counts.rejected}</p></CardContent></Card>
        <Card className="shadow-none gap-1 py-4"><CardHeader className="pb-0"><CardTitle className="text-sm text-muted-foreground">{pt('mod_local_catalog')}</CardTitle></CardHeader><CardContent className="pt-0"><p className="text-2xl font-bold">{data.seller_catalog_count}</p></CardContent></Card>
      </div>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><ShieldCheck className="h-4 w-4" /> {pt('mod_submissions', { sayi: data.submissions.length })}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {data.submissions.length === 0 ? <p className="text-sm text-muted-foreground">{pt('mod_no_subs_a')}<code>/admin/seller.php</code>{pt('mod_no_subs_b')}</p> : (
            data.submissions.map((sub) => (
              <SubmissionCard
                key={sub.id}
                sub={sub}
                busy={busy}
                onApprove={(id, ov) => approve.mutate({ id, ov })}
                onReject={(id, note) => reject.mutate({ id, note })}
                onDelete={(id) => del.mutate(id)}
              />
            ))
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
