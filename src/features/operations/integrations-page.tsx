import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plug, RefreshCw, ShieldCheck, Trash2, Save } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'

type Field = { key: string; label: string; type: string; required?: boolean; secret?: boolean; options?: string[]; help?: string; placeholder?: string; value: string; set: boolean }
type Provider = {
  provider: string
  name: string
  category: string
  description: string
  docs: string
  fields: Field[]
  configured: boolean
  status: string
  last_error: string
  last_checked_at: string
  updated_at: string
}
type Resp = { ok: true; providers: Provider[] }

const badge = (p: Provider): [string, string] => {
  if (p.status === 'verified') return [pt('int_verified'), 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300']
  if (p.status === 'error') return [pt('hata'), 'bg-red-500/15 text-red-700 dark:text-red-300']
  if (p.configured) return [pt('int_saved_status'), 'bg-blue-500/15 text-blue-700 dark:text-blue-300']
  return [pt('int_not_connected'), 'bg-muted text-foreground/75']
}

export default function IntegrationsPage() {
  const client = useQueryClient()
  const [open, setOpen] = useState<string>('')
  const [form, setForm] = useState<Record<string, string>>({})

  const list = useQuery({ queryKey: ['integrations'], queryFn: () => api.get<Resp>('integrations.php') })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['integrations'] })

  const save = useMutation({
    mutationFn: (provider: string) => api.post<{ ok: true }>('integrations.php', { action: 'save', provider, credentials: form }),
    onSuccess: () => { toast.success(pt('int_saved_toast')); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const test = useMutation({
    mutationFn: (provider: string) => api.post<{ ok: true; test: { ok: boolean; message: string } }>('integrations.php', { action: 'test', provider }),
    onSuccess: (res) => { res.test.ok ? toast.success(res.test.message) : toast.error(res.test.message); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const remove = useMutation({
    mutationFn: (provider: string) => api.post<{ ok: true }>('integrations.php', { action: 'delete', provider }),
    onSuccess: (_r, provider) => { toast.success(pt('int_removed_toast')); if (open === provider) setOpen(''); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })

  if (list.isLoading) return <LoadingState />
  if (list.isError) return <ErrorState error={list.error as Error} retry={() => void list.refetch()} />
  const data = list.data
  if (!data) return null

  const openForm = (p: Provider) => {
    if (open === p.provider) { setOpen(''); return }
    const initial: Record<string, string> = {}
    for (const f of p.fields) initial[f.key] = f.secret ? '' : (f.value ?? '')
    setForm(initial)
    setOpen(p.provider)
  }

  return (
    <PageBody>
      <PageHeader
        title={pt('entegrasyonlar')}
        action={<Button variant="outline" size="sm" onClick={() => void list.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> {pt('yenile')}</Button>}
      />
      <p className="text-sm text-muted-foreground">{pt('int_intro')}</p>

      <div className="grid gap-4 xl:grid-cols-2">
        {data.providers.map((p) => {
          const [label, cls] = badge(p)
          const isOpen = open === p.provider
          return (
            <Card key={p.provider} className="shadow-none">
              <CardHeader>
                <CardTitle className="flex flex-wrap items-center gap-2 text-base">
                  <Plug className="h-4 w-4" />
                  {p.name}
                  <span className="rounded bg-muted px-1.5 py-0.5 text-xs font-normal text-foreground/75">{p.category}</span>
                  <span className={`rounded px-2 py-0.5 text-xs font-medium ${cls}`}>{label}</span>
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-3">
                <p className="text-sm text-muted-foreground">{p.description}</p>
                {p.last_error ? <p className="text-sm text-red-700 dark:text-red-400">{pt('int_last_error', { hata: p.last_error })}</p> : null}
                {p.last_checked_at ? <p className="text-xs text-muted-foreground">{pt('int_last_test', { tarih: p.last_checked_at })}</p> : null}
                <div className="flex flex-wrap gap-2">
                  <Button size="sm" variant="outline" onClick={() => openForm(p)}>{isOpen ? pt('kapat') : p.configured ? pt('duzenle') : pt('int_connect')}</Button>
                  {p.configured ? (
                    <>
                      <Button size="sm" variant="outline" onClick={() => test.mutate(p.provider)} disabled={test.isPending}><ShieldCheck className="mr-1 h-4 w-4" /> {pt('int_test')}</Button>
                      <AlertDialog>
                        <AlertDialogTrigger asChild>
                          <Button size="sm" variant="outline" aria-label={pt('int_remove_aria', { ad: p.name })}><Trash2 className="h-4 w-4" /></Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                          <AlertDialogHeader>
                            <AlertDialogTitle>{pt('int_remove_q')}</AlertDialogTitle>
                            <AlertDialogDescription>{pt('int_remove_desc', { ad: p.name })}</AlertDialogDescription>
                          </AlertDialogHeader>
                          <AlertDialogFooter>
                            <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                            <AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => remove.mutate(p.provider)}>{pt('int_remove')}</AlertDialogAction>
                          </AlertDialogFooter>
                        </AlertDialogContent>
                      </AlertDialog>
                    </>
                  ) : null}
                  {p.docs ? <a href={p.docs} target="_blank" rel="noreferrer" className="inline-flex min-h-9 items-center self-center px-1 text-xs text-muted-foreground underline">{pt('int_docs')}</a> : null}
                </div>
                {isOpen ? (
                  <div className="space-y-2 rounded-lg border border-border p-3">
                    {p.fields.map((f) => (
                      <label key={f.key} className="block space-y-1">
                        <span className="text-sm font-medium">{f.label}{f.required ? ' *' : ''}</span>
                        {f.type === 'textarea' ? (
                          <textarea
                            rows={4}
                            value={form[f.key] ?? ''}
                            placeholder={f.secret && f.set ? pt('int_saved_ph') : (f.placeholder ?? '')}
                            onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.value }))}
                            className="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs"
                          />
                        ) : f.type === 'select' ? (
                          <select
                            value={form[f.key] ?? ''}
                            onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.value }))}
                            className="rounded-md border border-input bg-background px-3 py-2 text-sm"
                          >
                            <option value="">{pt('int_select')}</option>
                            {(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
                          </select>
                        ) : (
                          <Input
                            type={f.type === 'secret' ? 'password' : f.type === 'email' ? 'email' : f.type === 'url' ? 'url' : 'text'}
                            autoComplete="off"
                            value={form[f.key] ?? ''}
                            placeholder={f.secret && f.set ? pt('int_saved_ph') : (f.placeholder ?? '')}
                            onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.value }))}
                          />
                        )}
                        {f.help ? <span className="block text-xs text-muted-foreground">{f.help}</span> : null}
                      </label>
                    ))}
                    <div className="flex justify-end pt-1">
                      <Button size="sm" onClick={() => save.mutate(p.provider)} disabled={save.isPending}><Save className="mr-1 h-4 w-4" />{save.isPending ? pt('store_saving') : pt('kaydet')}</Button>
                    </div>
                  </div>
                ) : null}
              </CardContent>
            </Card>
          )
        })}
      </div>
    </PageBody>
  )
}
