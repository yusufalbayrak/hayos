import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Plus, Save, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

/**
 * Şube yöneticisi (locations).
 *
 * Şubeler JSON-LD'de ayrı LocalBusiness düğümü olur (SchemaService) ve
 * yayında kuruluşa parentOrganization / department ile bağlanır.
 * API tüm listeyi değiştirir: POST {locations:[...]}; kaydet ayrıca siteyi
 * yeniden üretir. Yerel bir kopya + tek Kaydet düzeni izlenir; boş satırlar
 * atılır, sunucu kuralları istemci tarafında birebir uygulanır.
 */

type Row = {
  name: string
  slug: string
  street: string
  locality: string
  region: string
  postal_code: string
  country: string
  lat: string
  lng: string
  phone: string
  email: string
  opening_hours: string
  is_primary: boolean
  active: boolean
  sort_order: string
}

type ApiRow = {
  name?: string
  slug?: string
  street?: string
  locality?: string
  region?: string
  postal_code?: string
  country?: string
  lat?: string
  lng?: string
  phone?: string
  email?: string
  opening_hours?: string
  is_primary?: number
  active?: number
  sort_order?: number
}

const SLUG_RE = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

const emptyRow = (): Row => ({
  name: '', slug: '', street: '', locality: '', region: '', postal_code: '', country: '',
  lat: '', lng: '', phone: '', email: '', opening_hours: '', is_primary: false, active: true, sort_order: '0',
})

const fromApi = (row: ApiRow): Row => ({
  name: row.name ?? '',
  slug: row.slug ?? '',
  street: row.street ?? '',
  locality: row.locality ?? '',
  region: row.region ?? '',
  postal_code: row.postal_code ?? '',
  country: row.country ?? '',
  lat: row.lat ?? '',
  lng: row.lng ?? '',
  phone: row.phone ?? '',
  email: row.email ?? '',
  opening_hours: row.opening_hours ?? '',
  is_primary: Boolean(row.is_primary),
  active: row.active === undefined ? true : Boolean(row.active),
  sort_order: String(row.sort_order ?? 0),
})

/** Sunucu kurallarıyla aynı istemci doğrulaması (locations.php). */
export function locationError(row: Row): string | null {
  if (row.name.trim() === '') return pt('sube_adi_zorunlu')
  const slug = row.slug.trim().toLowerCase()
  if (slug !== '' && !SLUG_RE.test(slug)) return pt('sube_slug_gecersiz')
  const country = row.country.trim().toUpperCase()
  if (country !== '' && !/^[A-Z]{2}$/.test(country)) return pt('ulke_kodu_iki_harf')
  const lat = row.lat.trim()
  if (lat !== '' && !(Number.isFinite(Number(lat)) && Number(lat) >= -90 && Number(lat) <= 90)) return pt('koordinat_gecersiz')
  const lng = row.lng.trim()
  if (lng !== '' && !(Number.isFinite(Number(lng)) && Number(lng) >= -180 && Number(lng) <= 180)) return pt('koordinat_gecersiz')
  if (row.email.trim() !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(row.email.trim())) return pt('gecerli_bir_e_posta_girin')
  return null
}

export default function LocationsPage() {
  const qc = useQueryClient()
  const list = useQuery({
    queryKey: ['locations'],
    queryFn: () => api.get<{ ok: true; locations: ApiRow[] }>('locations.php'),
  })
  const [rows, setRows] = useState<Row[]>([])
  const [touched, setTouched] = useState(false)

  useEffect(() => {
    if (!list.data || touched) return
    setRows(list.data.locations.length ? list.data.locations.map(fromApi) : [])
  }, [list.data, touched])

  const dirty = useMemo(() => {
    const a = (list.data?.locations ?? []).map(fromApi)
    if (a.length !== rows.length) return true
    return a.some((r, i) => JSON.stringify(r) !== JSON.stringify(rows[i]))
  }, [list.data, rows])

  const save = useMutation({
    mutationFn: (payload: Row[]) => api.post<{ ok: true; saved_count: number }>('locations.php', {
      locations: payload.map((r) => ({
        ...r,
        slug: r.slug.trim().toLowerCase(),
        country: r.country.trim().toUpperCase(),
        sort_order: Number(r.sort_order) || 0,
      })),
    }),
    onSuccess: (res) => {
      toast.success(pt('subeler_kaydedildi', { adet: res.saved_count }))
      setTouched(false)
      void qc.invalidateQueries({ queryKey: ['locations'] })
    },
    onError: (err) => toast.error(err instanceof Error ? err.message : pt('islem_tamamlanamadi')),
  })

  const patch = (index: number, field: keyof Row, value: string | boolean) => {
    setTouched(true)
    setRows(rows.map((r, j) => (j === index ? { ...r, [field]: value } : r)))
  }

  const submit = () => {
    for (let i = 0; i < rows.length; i++) {
      const err = locationError(rows[i])
      if (err) {
        toast.error(pt('sube_satir_hata', { sira: i + 1, mesaj: err }))
        return
      }
    }
    const seen = new Set<string>()
    for (const r of rows) {
      const slug = r.slug.trim().toLowerCase() || r.name.trim().toLowerCase()
      if (seen.has(slug)) {
        toast.error(pt('duplicate') + ': ' + slug)
        return
      }
      seen.add(slug)
    }
    save.mutate(rows)
  }

  if (list.isLoading) return <PageBody><LoadingState /></PageBody>
  if (list.error) return <PageBody><ErrorState error={list.error} retry={() => void list.refetch()} /></PageBody>

  return (
    <PageBody>
      <PageHeader
        title={pt('subeler')}
        description={pt('subeler_aciklama')}
        action={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => { setTouched(true); setRows([...rows, emptyRow()]) }} disabled={save.isPending}>
              <Plus aria-hidden="true" />{pt('sube_ekle')}
            </Button>
            <Button onClick={submit} disabled={save.isPending || !dirty}>
              {save.isPending ? <span className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true" /> : <Save aria-hidden="true" />}{pt('kaydet')}
            </Button>
          </div>
        }
      />

      {rows.length === 0 ? (
        <div className="flex min-h-40 flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border p-8 text-center">
          <p className="text-muted-foreground">{pt('sube_yok')}</p>
          <Button variant="outline" onClick={() => { setTouched(true); setRows([emptyRow()]) }}><Plus aria-hidden="true" />{pt('sube_ekle')}</Button>
        </div>
      ) : (
        <div className="grid gap-4">
          {rows.map((row, i) => {
            const err = locationError(row)
            return (
              <Card key={i} className="shadow-none">
                <CardHeader className="flex flex-row items-center justify-between gap-3">
                  <CardTitle className="text-base">{row.name.trim() || pt('sube_adi')}</CardTitle>
                  <Button variant="ghost" size="icon" aria-label={pt('sube_sil')} onClick={() => { setTouched(true); setRows(rows.filter((_, j) => j !== i)) }}><Trash2 aria-hidden="true" className="text-destructive" /></Button>
                </CardHeader>
                <CardContent className="space-y-4">
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2"><Label htmlFor={`loc-name-${i}`}>{pt('sube_adi')}</Label><Input id={`loc-name-${i}`} value={row.name} onChange={(e) => patch(i, 'name', e.target.value)} aria-invalid={Boolean(err)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-slug-${i}`}>{pt('sube_slug')}</Label><Input id={`loc-slug-${i}`} value={row.slug} placeholder="antakya" onChange={(e) => patch(i, 'slug', e.target.value)} /><p className="text-xs text-muted-foreground">{pt('sube_slug_yardim')}</p></div>
                  </div>
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2"><Label htmlFor={`loc-street-${i}`}>{pt('adres_satiri')}</Label><Input id={`loc-street-${i}`} value={row.street} onChange={(e) => patch(i, 'street', e.target.value)} /></div>
                    <div className="grid grid-cols-2 gap-4">
                      <div className="space-y-2"><Label htmlFor={`loc-loc-${i}`}>{pt('adres_ilce')}</Label><Input id={`loc-loc-${i}`} value={row.locality} onChange={(e) => patch(i, 'locality', e.target.value)} /></div>
                      <div className="space-y-2"><Label htmlFor={`loc-reg-${i}`}>{pt('adres_il')}</Label><Input id={`loc-reg-${i}`} value={row.region} onChange={(e) => patch(i, 'region', e.target.value)} /></div>
                    </div>
                  </div>
                  <div className="grid gap-4 sm:grid-cols-4">
                    <div className="space-y-2"><Label htmlFor={`loc-postal-${i}`}>{pt('posta_kodu')}</Label><Input id={`loc-postal-${i}`} value={row.postal_code} onChange={(e) => patch(i, 'postal_code', e.target.value)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-country-${i}`}>{pt('ulke_kodu')}</Label><Input id={`loc-country-${i}`} maxLength={2} placeholder="TR" value={row.country} onChange={(e) => patch(i, 'country', e.target.value)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-lat-${i}`}>{pt('enlem')}</Label><Input id={`loc-lat-${i}`} inputMode="decimal" value={row.lat} onChange={(e) => patch(i, 'lat', e.target.value)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-lng-${i}`}>{pt('boylam')}</Label><Input id={`loc-lng-${i}`} inputMode="decimal" value={row.lng} onChange={(e) => patch(i, 'lng', e.target.value)} /></div>
                  </div>
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2"><Label htmlFor={`loc-phone-${i}`}>{pt('sube_telefon')}</Label><Input id={`loc-phone-${i}`} value={row.phone} onChange={(e) => patch(i, 'phone', e.target.value)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-email-${i}`}>{pt('sube_eposta')}</Label><Input id={`loc-email-${i}`} type="email" value={row.email} onChange={(e) => patch(i, 'email', e.target.value)} /></div>
                  </div>
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2"><Label htmlFor={`loc-hours-${i}`}>{pt('calisma_saatleri')}</Label><Input id={`loc-hours-${i}`} placeholder="Pzt-Cum 08:00-18:00; Cmt 09:00-13:00" value={row.opening_hours} onChange={(e) => patch(i, 'opening_hours', e.target.value)} /></div>
                    <div className="space-y-2"><Label htmlFor={`loc-sort-${i}`}>{pt('sube_siralama')}</Label><Input id={`loc-sort-${i}`} inputMode="numeric" value={row.sort_order} onChange={(e) => patch(i, 'sort_order', e.target.value)} /></div>
                  </div>
                  <div className="flex flex-wrap items-center gap-6">
                    <div className="flex items-center gap-2"><Switch id={`loc-active-${i}`} checked={row.active} onCheckedChange={(value) => patch(i, 'active', value)} aria-label={pt('sube_aktif')} /><Label htmlFor={`loc-active-${i}`}>{pt('sube_aktif')}</Label></div>
                    <div className="flex items-center gap-2"><Switch id={`loc-primary-${i}`} checked={row.is_primary} onCheckedChange={(value) => patch(i, 'is_primary', value)} aria-label={pt('sube_merkez')} /><Label htmlFor={`loc-primary-${i}`}>{pt('sube_merkez')}</Label></div>
                  </div>
                  {err ? <p role="alert" className="text-sm text-destructive">{err}</p> : null}
                </CardContent>
              </Card>
            )
          })}
        </div>
      )}
    </PageBody>
  )
}
