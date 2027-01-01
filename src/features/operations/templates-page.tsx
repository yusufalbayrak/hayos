import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileText } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Label } from '@/components/ui/label'
import { toast } from 'sonner'
import { validateFirst } from '@/lib/form-guard'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { Badge } from '@/components/ui/badge'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { pt } from '@/lib/i18n'
import { formatWhen } from '@/lib/format-date'

type Template = { id: number; name: string; body: string; created_at: string }

// Kart içi önizleme için HTML'den güvenli metin çıkarır (ham HTML basılmaz).
function TemplatePreview({ body }: { body: string }) {
  if (!body.trim()) return <p className="text-muted-foreground">{pt('onizleme_yok')}</p>
  const doc = new DOMParser().parseFromString(body, 'text/html')
  doc.querySelectorAll('script, iframe, object, embed, form, input, button, select, textarea, style').forEach((el) => el.remove())
  const heading = doc.querySelector('h1, h2, h3')?.textContent?.trim().replace(/\s+/g, ' ') ?? ''
  let text = (doc.body.textContent ?? '').trim().replace(/\s+/g, ' ')
  if (heading && text.startsWith(heading)) text = text.slice(heading.length).trim()
  return (
    <>
      {heading ? <p className="mb-0.5 truncate text-[0.8125rem] font-semibold">{heading}</p> : null}
      <p className="text-muted-foreground">{text}</p>
    </>
  )
}

export default function TemplatesPage() {
  const [name, setName] = useState('')
  const [body, setBody] = useState('')
  const [editing, setEditing] = useState<Template | null>(null)
  const client = useQueryClient()

  const templates = useQuery({ queryKey: ['templates', 'post'], queryFn: () => api.get<{ templates: Template[] }>('templates.php?type=post').then((r) => r.templates) })
  const save = useMutation({
    mutationFn: () => api.post('templates.php', { id: editing?.id, name, body, type: 'post' }),
    onSuccess: () => { toast.success(pt('sablon_kaydedildi')); setName(''); setBody(''); setEditing(null); void client.invalidateQueries({ queryKey: ['templates'] }) },
    onError: (e: Error) => toast.error(e.message),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.post('templates_delete.php', { id }),
    onSuccess: () => { toast.success(pt('sablon_silindi')); void client.invalidateQueries({ queryKey: ['templates'] }) },
    onError: (e: Error) => toast.error(e.message),
  })

  const startEdit = (t: Template) => { setEditing(t); setName(t.name); setBody(t.body) }
  const cancelEdit = () => { setEditing(null); setName(''); setBody('') }

  if (templates.isLoading) return <PageBody><LoadingState label={pt("sablonlar_yukleniyor")} /></PageBody>
  if (templates.error) return <PageBody><ErrorState error={templates.error} retry={() => void templates.refetch()} /></PageBody>

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <PageHeader className="shrink-0" title={pt("icerik_sablonlari")} action={<Badge variant="secondary">{pt('tg_template_count', { sayi: templates.data?.length ?? 0 })}</Badge>} />
      <div className="grid min-h-0 flex-1 gap-[13px] lg:grid-cols-2">
        <aside className="h-[550px] min-h-0 overflow-y-auto">
          <div className="space-y-3 rounded-md border border-border bg-card p-4">
            <h3 className="text-sm font-medium">{editing ? pt('sablonu_duzenle') : pt('yeni_sablon')}</h3>
            <div className="space-y-2">
              <Label htmlFor="tpl-name">{pt('ad')}</Label>
              <Input id="tpl-name" value={name} onChange={(e) => setName(e.target.value)} placeholder={pt("orn_blog_yazisi")} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="tpl-body">{pt('icerik_html')}</Label>
              <div className="rounded-md border border-input bg-transparent p-[10px] transition-colors focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50">
                <Textarea id="tpl-body" rows={8} value={body} onChange={(e) => setBody(e.target.value)} placeholder="<p>{pt('icerik_2')}</p>" className="h-[300px] w-full resize-none border-0 bg-transparent p-0 shadow-none focus-visible:ring-0 focus-visible:outline-none dark:bg-transparent" />
              </div>
            </div>
            <div className="flex gap-2">
              <Button className="flex-1" disabled={save.isPending} onClick={() => { const g = validateFirst([{ bad: name.trim() === '', message: pt('sablon_adi') + ' ' + pt('zorunlu').toLocaleLowerCase('tr'), id: 'template-name' }]); if (!g.ok) { toast.error(g.message); return } save.mutate() }}>{editing ? pt('guncelle') : pt('kaydet')}</Button>
              {editing && <Button variant="outline" onClick={cancelEdit}>{pt('iptal')}</Button>}
            </div>
          </div>
        </aside>
        <div className="h-[550px] min-h-0 overflow-y-auto">
          {templates.data?.length === 0 ? (
            <EmptyState title={pt("henuz_sablon_yok")} detail={pt("sik_kullandiginiz_yazi_yapilarini_sablon")} />
          ) : (
            <div className="rounded-md border border-border bg-card">
              <div className="divide-y divide-border">
                {templates.data?.map((t) => (
                  <div key={t.id} className="px-4 py-3">
                    <div className="flex items-center justify-between gap-3">
                      <div className="flex min-w-0 items-center gap-3">
                        <FileText className="size-4 shrink-0 text-muted-foreground" />
                        <div className="min-w-0">
                          <p className="truncate text-sm font-medium">{t.name}</p>
                          <p className="text-xs text-muted-foreground">{formatWhen(t.created_at)}</p>
                        </div>
                      </div>
                      <div className="flex shrink-0 gap-1">
                        <Button variant="ghost" size="sm" onClick={() => startEdit(t)}>{pt('duzenle')}</Button>
                        <AlertDialog>
                          <AlertDialogTrigger asChild><Button variant="ghost" size="sm" className="text-destructive hover:text-destructive">{pt('sil')}</Button></AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader><AlertDialogTitle>{pt('sablon_silinsin_mi')}</AlertDialogTitle><AlertDialogDescription>{pt('tpl_delete_desc', { ad: t.name })}</AlertDialogDescription></AlertDialogHeader>
                            <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => remove.mutate(t.id)} disabled={remove.isPending}>{pt('sil')}</AlertDialogAction></AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    <div className="mt-2 rounded border border-border bg-muted/20 text-xs leading-5">
                      <div className="scroll-slim h-[103px] overflow-y-auto border-[12px] border-transparent">
                        <TemplatePreview body={t.body} />
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>
    </PageBody>
  )
}
