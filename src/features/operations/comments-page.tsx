import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Check, ChevronLeft, ChevronRight, CornerDownRight, Reply, ShieldX, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'

type CommentRow = { id: number; post_id: number; parent_id: number | null; admin_reply: number; parent_author: string | null; author_name: string; author_email: string; body: string; status: string; created_at: string; post_slug: string; post_title: string }
type Status = 'bekliyor' | 'onayli' | 'spam'

export default function CommentsPage() {
  const [status, setStatus] = useState<Status>('bekliyor')
  const [page, setPage] = useState(1)
  const [replying, setReplying] = useState<{ id: number; author: string } | null>(null)
  const [replyText, setReplyText] = useState('')
  const client = useQueryClient()

  const comments = useQuery({
    queryKey: ['comments', status, page],
    queryFn: () => api.get<{ comments: CommentRow[]; counts: Record<string, number>; pagination: { page: number; pages: number } }>(`comments.php?status=${status}&page=${page}&per_page=50`),
  })
  const mod = useMutation({
    mutationFn: ({ id, action, body }: { id: number; action: 'approve' | 'spam' | 'delete' | 'reply'; body?: string }) => api.post('comments.php', { id, action, body }),
    onSuccess: (_, v) => {
      if (v.action === 'reply') { toast.success(pt('yorum_yanitlandi')); setReplying(null); setReplyText('') }
      else toast.success(v.action === 'approve' ? pt('yorum_onaylandi') : v.action === 'spam' ? pt('spam_olarak_isaretlendi') : 'Yorum silindi.')
      void client.invalidateQueries({ queryKey: ['comments'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const counts = comments.data?.counts ?? {}
  const pagination = comments.data?.pagination
  if (comments.isLoading) return <PageBody><LoadingState /></PageBody>
  if (comments.error) return <PageBody><ErrorState error={comments.error} retry={() => void comments.refetch()} /></PageBody>
  const rows = comments.data?.comments ?? []

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title="Yorumlar" action={<Select value={status} onValueChange={(v) => { setStatus(v as Status); setPage(1); setReplying(null) }}><SelectTrigger className="w-40"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="bekliyor">{pt('bekleyen')} ({counts.bekliyor ?? 0})</SelectItem><SelectItem value="onayli">{pt('onaylilar')} ({counts.onayli ?? 0})</SelectItem><SelectItem value="spam">{pt('spam')} ({counts.spam ?? 0})</SelectItem></SelectContent></Select>} />
      {rows.length ? <div className="min-h-0 flex-1 space-y-[13px] overflow-y-auto">
        {rows.map((c) => <Card key={c.id} className="shadow-none">
          <CardContent className="space-y-2 p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <p className="font-medium">{c.author_name}{c.admin_reply ? <span className="ml-2 rounded-sm border border-border bg-muted/60 px-1.5 py-0.5 text-xs font-normal text-muted-foreground">{pt('yonetici_yaniti')}</span> : null}{c.parent_author ? <span className="text-sm font-normal text-muted-foreground"> → {c.parent_author} {pt('yaniti')}</span> : null} <span className="text-sm font-normal text-muted-foreground">{c.author_email}</span></p>
              <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"><Link to={`/posts/${c.post_id}`} className="hover:underline">{c.parent_id ? <><CornerDownRight className="mr-1 inline size-3" />{pt('yanit')}</> : null}{c.post_title}</Link> · {formatWhen(c.created_at)}</p>
            </div>
            <p className="whitespace-pre-wrap text-sm">{c.body}</p>
            <div className="flex flex-wrap items-center gap-1">
              {status !== 'onayli' ? <Button variant="ghost" size="sm" onClick={() => mod.mutate({ id: c.id, action: 'approve' })}><Check aria-hidden="true" className="size-4" />{pt('onayla')}</Button> : null}
              {status !== 'spam' ? <Button variant="ghost" size="sm" onClick={() => mod.mutate({ id: c.id, action: 'spam' })}><ShieldX aria-hidden="true" className="size-4" />{pt('spam')}</Button> : null}
              <Button variant="ghost" size="sm" onClick={() => mod.mutate({ id: c.id, action: 'delete' })}><Trash2 aria-hidden="true" className="size-4 text-destructive" />{pt('sil')}</Button>
              <Button variant="ghost" size="sm" onClick={() => { setReplying(replying?.id === c.id ? null : { id: c.id, author: c.author_name }); setReplyText('') }}><Reply aria-hidden="true" className="size-4" />{pt('yanitla')}</Button>
            </div>
            {replying?.id === c.id ? <div className="space-y-2 border-t border-border pt-3">
              <Textarea rows={2} value={replyText} onChange={(event) => setReplyText(event.target.value)} placeholder={pt('yanit_yaz_replying', { ad: replying.author })} maxLength={2000} />
              <div className="flex justify-end gap-2">
                <Button variant="outline" size="sm" onClick={() => setReplying(null)}>{pt('vazgec')}</Button>
                <Button size="sm" onClick={() => { const g = validateFirst([{ bad: replyText.trim() === '', message: pt('yanit_metni_gerekli') }], { focus: false }); if (!g.ok) { toast.error(g.message); return } mod.mutate({ id: c.id, action: 'reply', body: replyText }) }} disabled={mod.isPending}>{mod.isPending ? pt('kaydediliyor') : pt('yorum_yanitla_btn')}</Button>
              </div>
            </div> : null}
          </CardContent>
        </Card>)}
      </div> : <EmptyState title={pt("yorum_yok")} detail={pt("bu_kuyrukta_gosterilecek_yorum_bulunamad")} />}
      <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 py-2 text-sm text-muted-foreground">
        <span>{pagination ? (rows.length ? `${(pagination.page - 1) * 50 + 1}-${(pagination.page - 1) * 50 + rows.length} / ${counts[status] ?? 0}` : `0 / ${counts[status] ?? 0}`) : '·'}</span>
        <div className="flex items-center gap-2">
          <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => { setPage((p) => p - 1); setReplying(null) }}><ChevronLeft className="size-4" />{pt('onceki_sayfa')}</Button>
          <span className="tabular-nums">{pagination ? `${pagination.page} / ${pagination.pages}` : '1 / 1'}</span>
          <Button variant="outline" size="sm" disabled={!pagination || page >= pagination.pages} onClick={() => { setPage((p) => p + 1); setReplying(null) }}>{pt('sonraki_sayfa')}<ChevronRight className="size-4" /></Button>
        </div>
      </div>
    </PageBody>
  )
}