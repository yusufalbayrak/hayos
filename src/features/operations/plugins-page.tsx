import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Puzzle, RefreshCw, Settings2, Trash2, Upload } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type PluginField = {
  key: string
  type: string
  label: string
  default: string | number | boolean
  options?: string[]
  help?: string
  placeholder?: string
}
type PluginRow = {
  slug: string
  name: string
  version: string
  author: string
  description: string
  enabled: boolean
  status: string
  error_message: string
  manifest: { capabilities?: string[]; settings?: PluginField[] }
  settings: Record<string, string | number | boolean>
  installed_at: string
  updated_at: string
}
type PluginsResponse = { ok: true; plugins: PluginRow[]; capabilities: string[] }

const statusLabel = (p: PluginRow): string => {
  if (p.status === 'error') return 'Hata'
  if (p.status === 'missing') return 'Dosya yok'
  if (p.enabled) return 'Etkin'
  return 'Pasif'
}
const statusClass = (p: PluginRow): string => {
  if (p.status === 'error') return 'bg-red-500/15 text-red-600'
  if (p.status === 'missing') return 'bg-amber-500/15 text-amber-600'
  if (p.enabled) return 'bg-emerald-500/15 text-emerald-600'
  return 'bg-muted text-muted-foreground'
}

export default function PluginsPage() {
  const client = useQueryClient()
  const fileRef = useRef<HTMLInputElement | null>(null)
  const [file, setFile] = useState<File | null>(null)
  const [selected, setSelected] = useState<string>('')
  const [form, setForm] = useState<Record<string, string | number | boolean>>({})

  const list = useQuery({
    queryKey: ['plugins'],
    queryFn: () => api.get<PluginsResponse>('plugins.php'),
  })
  const invalidate = () => void client.invalidateQueries({ queryKey: ['plugins'] })

  const install = useMutation({
    mutationFn: () => {
      if (!file) throw new Error('Önce bir .zip paketi seçin.')
      const data = new FormData()
      data.set('plugin_zip', file)
      return api.upload<{ ok: true; plugin: PluginRow }>('plugins.php', data)
    },
    onSuccess: (res) => {
      toast.success(`Eklenti kuruldu: ${res.plugin?.name ?? ''}`)
      setFile(null)
      if (fileRef.current) fileRef.current.value = ''
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const toggle = useMutation({
    mutationFn: (p: PluginRow) => api.post<{ ok: true }>('plugins.php', { action: 'toggle', slug: p.slug, enabled: !p.enabled }),
    onSuccess: (_r, p) => {
      toast.success(p.enabled ? 'Eklenti kapatıldı.' : 'Eklenti etkinleştirildi.')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const remove = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true }>('plugins.php', { action: 'delete', slug }),
    onSuccess: () => {
      toast.success('Eklenti kaldırıldı.')
      setSelected('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const saveSettings = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true; settings: Record<string, string | number | boolean> }>('plugins.php', { action: 'settings_save', slug, settings: form }),
    onSuccess: () => {
      toast.success('Eklenti ayarları kaydedildi.')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const openSettings = (p: PluginRow) => {
    setSelected(p.slug)
    setForm({ ...p.settings })
  }

  if (list.isLoading) return <LoadingState />
  if (list.isError) return <ErrorState error={list.error as Error} retry={() => void list.refetch()} />
  const data = list.data
  if (!data) return null
  const selectedPlugin = data.plugins.find((p) => p.slug === selected) ?? null

  return (
    <PageBody>
      <PageHeader
        title="Eklentiler"
        action={
          <Button variant="outline" size="sm" onClick={() => void list.refetch()}>
            <RefreshCw className="mr-1 h-4 w-4" /> Yenile
          </Button>
        }
      />
      <p className="text-sm text-muted-foreground">Eklenti kurmak için ZIP paketini yükleyin; paketin içinde <code>plugin.json</code> ve bir giriş dosyası bulunmalıdır. Ayarlar eklentinin tanımından üretilir.</p>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="flex items-center gap-2 text-base"><Upload className="h-4 w-4" /> Eklenti kur</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="flex flex-wrap items-center gap-3">
            <input
              ref={fileRef}
              type="file"
              accept=".zip"
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
              className="text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-background file:px-3 file:py-1.5 file:text-sm"
              aria-label="Eklenti ZIP paketi"
            />
            <Button onClick={() => install.mutate()} disabled={!file || install.isPending}>
              {install.isPending ? 'Yükleniyor…' : 'Yükle ve kur'}
            </Button>
            <span className="text-xs text-muted-foreground">ZIP en fazla 20 MB; içinde <code>plugin.json</code> ve giriş PHP dosyası olmalı.</span>
          </div>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="flex items-center gap-2 text-base"><Puzzle className="h-4 w-4" /> Kurulu eklentiler ({data.plugins.length})</CardTitle>
        </CardHeader>
        <CardContent>
          {data.plugins.length === 0 ? (
            <p className="text-sm text-muted-foreground">
              Henüz eklenti yok. Yukarıdaki alandan bir ZIP paketi yükleyerek başlayın.
            </p>
          ) : (
            <div className="space-y-3">
              {data.plugins.map((p) => (
                <div key={p.slug} className="rounded-lg border border-border p-4">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold">{p.name}</span>
                        <span className="text-xs text-muted-foreground">{p.slug} · v{p.version}{p.author ? ` · ${p.author}` : ''}</span>
                        <span className={`rounded px-2 py-0.5 text-xs font-medium ${statusClass(p)}`}>{statusLabel(p)}</span>
                      </div>
                      {p.description ? <p className="mt-1 text-sm text-muted-foreground">{p.description}</p> : null}
                      {p.error_message ? <p className="mt-1 text-sm text-red-600">{p.error_message}</p> : null}
                      {(p.manifest.capabilities ?? []).length > 0 ? (
                        <p className="mt-2 flex flex-wrap gap-1 text-xs">
                          {(p.manifest.capabilities ?? []).map((c) => (
                            <span key={c} className="rounded bg-muted px-1.5 py-0.5 text-muted-foreground">{c}</span>
                          ))}
                        </p>
                      ) : null}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      <Button
                        size="sm"
                        variant={p.enabled ? 'outline' : 'default'}
                        onClick={() => toggle.mutate(p)}
                        disabled={toggle.isPending || p.status === 'missing' || p.status === 'error'}
                      >
                        {p.enabled ? 'Kapat' : 'Etkinleştir'}
                      </Button>
                      {(p.manifest.settings ?? []).length > 0 ? (
                        <Button size="sm" variant="outline" onClick={() => openSettings(p)}>
                          <Settings2 className="mr-1 h-4 w-4" /> Ayarlar
                        </Button>
                      ) : null}
                      <AlertDialog>
                        <AlertDialogTrigger asChild>
                          <Button size="sm" variant="outline" aria-label={`${p.name} eklentisini kaldır`}>
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                          <AlertDialogHeader>
                            <AlertDialogTitle>Eklenti kaldırılsın mı?</AlertDialogTitle>
                            <AlertDialogDescription>"{p.name}" ve dosyaları silinecek; ayarları da kaybolur.</AlertDialogDescription>
                          </AlertDialogHeader>
                          <AlertDialogFooter>
                            <AlertDialogCancel>Vazgeç</AlertDialogCancel>
                            <AlertDialogAction className="bg-destructive text-destructive-foreground" disabled={remove.isPending} onClick={() => remove.mutate(p.slug)}>Kaldır</AlertDialogAction>
                          </AlertDialogFooter>
                        </AlertDialogContent>
                      </AlertDialog>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>

      {selectedPlugin && (selectedPlugin.manifest.settings ?? []).length > 0 ? (
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{selectedPlugin.name} ayarları</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="grid gap-4 md:grid-cols-2">
              {(selectedPlugin.manifest.settings ?? []).map((f) => (
                <label key={f.key} className={f.type === 'textarea' || f.type === 'toggle' ? 'flex flex-col gap-1.5 md:col-span-2' : 'flex flex-col gap-1.5'}>
                  <span className="text-sm font-medium">{f.label}</span>
                  {f.type === 'toggle' ? (
                    <span className="flex items-center gap-2">
                      <input
                        type="checkbox"
                        checked={Boolean(form[f.key])}
                        onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.checked }))}
                      />
                      <span className="text-sm text-muted-foreground">{Boolean(form[f.key]) ? 'Açık' : 'Kapalı'}</span>
                    </span>
                  ) : f.type === 'textarea' ? (
                    <textarea
                      rows={4}
                      value={String(form[f.key] ?? '')}
                      placeholder={f.placeholder ?? ''}
                      onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.value }))}
                      className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                    />
                  ) : f.type === 'select' ? (
                    <select
                      value={String(form[f.key] ?? '')}
                      onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: e.target.value }))}
                      className="rounded-md border border-input bg-background px-3 py-2 text-sm"
                    >
                      {(f.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
                    </select>
                  ) : (
                    <Input
                      type={f.type === 'number' ? 'number' : f.type === 'email' ? 'email' : f.type === 'url' ? 'url' : 'text'}
                      value={String(form[f.key] ?? '')}
                      placeholder={f.placeholder ?? ''}
                      onChange={(e) => setForm((prev) => ({ ...prev, [f.key]: f.type === 'number' ? Number(e.target.value) : e.target.value }))}
                    />
                  )}
                  {f.help ? <span className="text-xs text-muted-foreground">{f.help}</span> : null}
                </label>
              ))}
            </div>
            <div className="mt-4 flex justify-end">
              <Button onClick={() => saveSettings.mutate(selectedPlugin.slug)} disabled={saveSettings.isPending}>
                {saveSettings.isPending ? 'Kaydediliyor…' : 'Ayarları kaydet'}
              </Button>
            </div>
          </CardContent>
        </Card>
      ) : null}
    </PageBody>
  )
}
