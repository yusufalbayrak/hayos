import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, RefreshCw, ShoppingBag, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type CatalogItem = { slug: string; name: string; version: string; description: string; author: string; type: string; license_required: boolean; price: string; zip_url: string; sha256: string; size: number; homepage: string }
type Catalog = { fetched_at: string; url: string; items: CatalogItem[] }
type License = { plugin_slug: string; status: string; plan: string; expires_at: string; domain: string; error: string; key_tail: string; last_validated_at: string }
type StoreData = {
  ok: true
  catalog: Catalog | null
  installed: Record<string, { version: string; enabled: boolean; status: string }>
  licenses: License[]
  config: { catalog_url: string; public_key: string; signing_key_set?: boolean }
  domain: string
}

const licenseBadge = (status: string): { label: string; cls: string } => {
  if (status === 'active') return { label: pt('sel_active'), cls: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' }
  if (status === 'expired') return { label: pt('store_status_expired'), cls: 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }
  if (status === 'invalid') return { label: pt('store_status_invalid'), cls: 'bg-red-500/15 text-red-700 dark:text-red-300' }
  return { label: pt('store_status_unlicensed'), cls: 'bg-muted text-muted-foreground' }
}

export default function StorePage() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['store'], queryFn: () => api.get<StoreData>('store.php') })
  const [configForm, setConfigForm] = useState<{ catalog_url: string; public_key: string } | null>(null)
  const [signingKey, setSigningKey] = useState('')
  const [licenseSlug, setLicenseSlug] = useState('')
  const [licenseKey, setLicenseKey] = useState('')
  useEffect(() => {
    if (q.data?.config && configForm === null) setConfigForm(q.data.config)
  }, [q.data, configForm])

  const invalidate = () => void client.invalidateQueries({ queryKey: ['store'] })
  const saveConfig = useMutation({
    mutationFn: () => api.post<{ ok: true; config: { signing_key_set?: boolean } }>('store.php', { action: 'config', ...(configForm ?? {}), ...(signingKey.trim() !== '' ? { signing_key: signingKey.trim() } : {}) }),
    onSuccess: (res) => {
      toast.success(res.config?.signing_key_set ? pt('store_toast_saved_signing') : pt('store_toast_saved'))
      setSigningKey('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const refreshCatalog = useMutation({
    mutationFn: () => api.post<{ ok: true; catalog: Catalog }>('store.php', { action: 'catalog_refresh' }),
    onSuccess: (res) => { toast.success(pt('store_toast_catalog', { sayi: res.catalog.items.length })); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const saveLicense = useMutation({
    mutationFn: () => api.post<{ ok: true; license: License }>('store.php', { action: 'license_save', slug: licenseSlug.trim(), license_key: licenseKey.trim() }),
    onSuccess: (res) => {
      const b = licenseBadge(res.license.status)
      if (res.license.status === 'active') toast.success(pt('store_toast_license_active'))
      else toast.error(`${b.label}${res.license.error ? ': ' + res.license.error : ''}`)
      setLicenseKey('')
      invalidate()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const revalidate = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true; license: License }>('store.php', { action: 'license_revalidate', slug }),
    onSuccess: (res) => { toast.success(pt('store_toast_license_status', { durum: licenseBadge(res.license.status).label })); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const deleteLicense = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true }>('store.php', { action: 'license_delete', slug }),
    onSuccess: () => { toast.success(pt('store_toast_license_deleted')); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const install = useMutation({
    mutationFn: (slug: string) => api.post<{ ok: true; plugin: { slug: string; name: string }; item: { version: string } }>('store.php', { action: 'install', slug }),
    onSuccess: (res) => { toast.success(pt('store_toast_installed', { ad: res.plugin?.name ?? '', surum: res.item?.version ?? '' })); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const data = q.data
  if (!data || !configForm) return null
  const activeSlugs: Record<string, boolean> = {}
  for (const l of data.licenses) activeSlugs[l.plugin_slug] = l.status === 'active'

  return (
    <PageBody>
      <PageHeader
        title={pt('magaza')}
        action={
          <Button variant="outline" size="sm" onClick={() => refreshCatalog.mutate()} disabled={refreshCatalog.isPending || configForm.catalog_url.trim() === ''}>
            <RefreshCw className="mr-1 h-4 w-4" /> {refreshCatalog.isPending ? pt('store_refreshing') : pt('store_refresh_catalog')}
          </Button>
        }
      />
      <p className="text-sm text-muted-foreground">{pt('store_intro')}</p>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="text-base">{pt('store_settings')}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="grid gap-2">
            <label htmlFor="store-url" className="text-sm font-medium">{pt('store_catalog_url')}</label>
            <Input id="store-url" value={configForm.catalog_url} placeholder="https://store.example.com/catalog.json" onChange={(e) => setConfigForm((f) => f ? { ...f, catalog_url: e.target.value } : f)} />
          </div>
          <div className="grid gap-2">
            <label htmlFor="store-key" className="text-sm font-medium">{pt('store_public_key')}</label>
            <textarea id="store-key" rows={2} value={configForm.public_key} placeholder="base64..." onChange={(e) => setConfigForm((f) => f ? { ...f, public_key: e.target.value } : f)} className="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs" />
            <p className="text-xs text-muted-foreground">{pt('store_keygen')} <code>php scripts/store-license-sign.php --gen</code>{pt('store_keygen_note')}</p>
          </div>
          <div className="grid gap-2">
            <label htmlFor="store-signing-key" className="flex items-center gap-2 text-sm font-medium">
              {pt('store_signing_key_title')}
              <span className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${data.config.signing_key_set ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300'}`}>{data.config.signing_key_set ? pt('store_defined') : pt('store_not_defined')}</span>
            </label>
            <Input id="store-signing-key" type="password" autoComplete="off" value={signingKey} placeholder={data.config.signing_key_set ? pt('store_signing_ph_set') : pt('store_signing_ph_empty')} onChange={(e) => setSigningKey(e.target.value)} />
            <p className="text-xs text-muted-foreground">{pt('store_signing_a')} <code>--gen</code>{pt('store_signing_b')}<code>secret_key</code>{pt('store_signing_c')}</p>
          </div>
          <Button size="sm" variant="outline" onClick={() => saveConfig.mutate()} disabled={saveConfig.isPending}>{saveConfig.isPending ? pt('store_saving') : pt('store_save_settings')}</Button>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><ShoppingBag className="h-4 w-4" /> {pt('store_catalog_title')} {data.catalog ? `(${data.catalog.items.length})` : ''}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {!data.catalog ? (
            <p className="text-sm text-muted-foreground">{pt('store_catalog_empty')}</p>
          ) : data.catalog.items.length === 0 ? (
            <p className="text-sm text-muted-foreground">{pt('store_catalog_no_pkg')}</p>
          ) : (
            <>
              <p className="text-xs text-muted-foreground">{pt('store_last_refresh', { tarih: new Date(data.catalog.fetched_at).toLocaleString(panelLocale()) })} · {data.catalog.url}</p>
              <div className="grid gap-3 xl:grid-cols-2">
                {data.catalog.items.map((it) => {
                  const inst = data.installed[it.slug]
                  const needsLic = it.license_required || it.type === 'paid'
                  const hasLic = Boolean(activeSlugs[it.slug])
                  return (
                    <div key={it.slug} className="rounded-lg border border-border p-3">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold">{it.name}</span>
                        <span className="text-xs text-muted-foreground">v{it.version} · {it.slug}{it.author ? ` · ${it.author}` : ''}</span>
                        <span className={`rounded px-1.5 py-0.5 text-[11px] ${it.type === 'paid' ? 'bg-violet-500/15 text-violet-700 dark:text-violet-300' : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'}`}>{it.price}</span>
                        {needsLic ? <span className="rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] text-amber-700">{pt('mod_license_required')}</span> : null}
                        {inst ? <span className="rounded bg-blue-500/15 px-1.5 py-0.5 text-[11px] text-blue-700 dark:text-blue-300">{pt('store_installed_version', { surum: inst.version })}</span> : null}
                      </div>
                      {it.description ? <p className="mt-1 text-sm text-muted-foreground">{it.description}</p> : null}
                      <div className="mt-2 flex flex-wrap items-center gap-2">
                        {inst ? (
                          <Button size="sm" variant="outline" disabled>{pt('store_installed_btn')}</Button>
                        ) : needsLic && !hasLic ? (
                          <Button size="sm" variant="outline" disabled title={pt('store_license_needed_title')}>{pt('mod_license_required')}</Button>
                        ) : (
                          <AlertDialog>
                            <AlertDialogTrigger asChild>
                              <Button size="sm" disabled={install.isPending}>{pt('store_install')}</Button>
                            </AlertDialogTrigger>
                            <AlertDialogContent>
                              <AlertDialogHeader>
                                <AlertDialogTitle>{pt('store_install_q')}</AlertDialogTitle>
                                <AlertDialogDescription>{pt('store_install_desc', { ad: it.name, surum: it.version })}</AlertDialogDescription>
                              </AlertDialogHeader>
                              <AlertDialogFooter>
                                <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                                <AlertDialogAction onClick={() => install.mutate(it.slug)} disabled={install.isPending}>{install.isPending ? pt('store_installing') : pt('store_install')}</AlertDialogAction>
                              </AlertDialogFooter>
                            </AlertDialogContent>
                          </AlertDialog>
                        )}
                        {it.homepage ? <a href={it.homepage} target="_blank" rel="noreferrer" className="text-xs text-muted-foreground underline">{pt('store_homepage')}</a> : null}
                      </div>
                    </div>
                  )
                })}
              </div>
            </>
          )}
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><KeyRound className="h-4 w-4" /> {pt('store_licenses')}</CardTitle></CardHeader>
        <CardContent className="space-y-4">
          <div className="space-y-2 rounded-lg border border-border p-3">
            <p className="text-sm font-medium">{pt('store_license_add')}</p>
            <div className="grid gap-3 md:grid-cols-2">
              <label className="text-xs text-muted-foreground" htmlFor="license-slug">{pt('eklenti')}
                <Input id="license-slug" className="mt-1" value={licenseSlug} placeholder={pt('store_license_slug_ph')} list="store-slugs" onChange={(e) => setLicenseSlug(e.target.value)} />
              </label>
              <datalist id="store-slugs">{(data.catalog?.items ?? []).map((it) => <option key={it.slug} value={it.slug} />)}</datalist>
              <label className="text-xs text-muted-foreground md:col-span-2" htmlFor="license-key">{pt('store_license_key_label')}
                <textarea id="license-key" rows={2} value={licenseKey} placeholder="HAYOS-LIC-v1…" onChange={(e) => setLicenseKey(e.target.value)} className="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs" />
              </label>
            </div>
            <div className="flex justify-end">
              <Button size="sm" onClick={() => saveLicense.mutate()} disabled={saveLicense.isPending || licenseSlug.trim() === '' || licenseKey.trim() === ''}>{saveLicense.isPending ? pt('store_validating') : pt('store_save_license')}</Button>
            </div>
          </div>

          {data.licenses.length === 0 ? (
            <p className="text-sm text-muted-foreground">{pt('store_no_licenses')}</p>
          ) : (
            <div className="space-y-2">
              {data.licenses.map((l) => {
                const b = licenseBadge(l.status)
                return (
                  <div key={l.plugin_slug} className="rounded-md border border-border p-2.5">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="text-sm font-medium">{l.plugin_slug}</span>
                      <span className={`rounded px-2 py-0.5 text-[11px] font-medium ${b.cls}`}>{b.label}</span>
                      {l.plan ? <span className="text-xs text-muted-foreground">plan: {l.plan}</span> : null}
                      {l.expires_at ? <span className="text-xs text-muted-foreground">{pt('store_expires', { tarih: l.expires_at })}</span> : null}
                      {l.domain ? <span className="text-xs text-muted-foreground">alan: {l.domain}</span> : null}
                      {l.key_tail ? <span className="font-mono text-xs text-muted-foreground">{l.key_tail}</span> : null}
                      <div className="ml-auto flex gap-1.5">
                        <Button size="sm" variant="outline" onClick={() => revalidate.mutate(l.plugin_slug)} disabled={revalidate.isPending}>{pt('yenile')}</Button>
                        <AlertDialog>
                          <AlertDialogTrigger asChild>
                            <Button size="sm" variant="outline" aria-label={pt('store_delete_license_aria', { slug: l.plugin_slug })}><Trash2 className="h-4 w-4" /></Button>
                          </AlertDialogTrigger>
                          <AlertDialogContent>
                            <AlertDialogHeader>
                              <AlertDialogTitle>{pt('store_license_delete_q')}</AlertDialogTitle>
                              <AlertDialogDescription>{pt('store_delete_license_desc', { slug: l.plugin_slug })}</AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                              <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                              <AlertDialogAction className="bg-destructive text-destructive-foreground" onClick={() => deleteLicense.mutate(l.plugin_slug)}>{pt('sil')}</AlertDialogAction>
                            </AlertDialogFooter>
                          </AlertDialogContent>
                        </AlertDialog>
                      </div>
                    </div>
                    {l.error ? <p className="mt-1 text-xs text-red-700 dark:text-red-400">{l.error}</p> : null}
                  </div>
                )
              })}
            </div>
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
