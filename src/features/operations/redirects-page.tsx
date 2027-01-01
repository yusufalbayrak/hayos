import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { ArrowRight, Plus, RotateCcw, Save, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

/**
 * Yönlendirme yöneticisi (301).
 *
 * API `redirects.php` tum listeyi degistirir (POST {redirects:[...]}), kayit
 * kaydi yok. Bu yuzden ekran yerel bir duzen durumu tutar, "Kaydet" tek seferde
 * gonderir. Yanlis kurali sunucu reddeder; sunucunun mesaji (Response::fail
 * artik insan dilinde mesaj dosyor) toast ile gorunur.
 *
 * Yayin sonrasi: ThemePublisher hem public/site/.redirects.json hem
 * .htaccess icin mod_rewrite satirlari uretir (bkz. docs/HOSTING.md).
 */

type Row = { from: string; to: string }
type AutoRow = { from: string; to: string; source: string }

const PATH_RE = /^\/[A-Za-z0-9._~!$&()*+,;=:@%/-]{0,180}$/
const REMOTE_RE = /^https:\/\/[A-Za-z0-9._~!$&()*+,;=:@%/-]+$/i
export const MAX_RULES = 200

/** Tek kuralin istem tarafindaki dogrulamasi; hata mesaji veya null. */
export function ruleError(row: Row): string | null {
  const from = row.from.trim()
  const to = row.to.trim()
  if (from === '' && to === '') return null // bos satir yok sayilir
  if (!PATH_RE.test(from)) return pt('yonlendirme_kaynak_gecersiz')
  if (from === '/') return pt('yonlendirme_kaynak_kok')
  if (!PATH_RE.test(to) && !REMOTE_RE.test(to)) return pt('yonlendirme_hedef_gecersiz')
  if (from === to) return pt('yonlendirme_kendisi')
  return null
}

/** Bos satirlari atar, gorunur hata olan satiri dondurur. */
export function prepareRows(rows: Row[]): { clean: Row[]; errorIndex: number } {
  const clean: Row[] = []
  for (let i = 0; i < rows.length; i++) {
    const from = rows[i].from.trim()
    const to = rows[i].to.trim()
    if (from === '' && to === '') continue
    if (ruleError(rows[i])) return { clean, errorIndex: i }
    clean.push({ from, to })
  }
  return { clean, errorIndex: -1 }
}

export default function RedirectsPage() {
  const qc = useQueryClient()
  const list = useQuery({
    queryKey: ['redirects'],
    queryFn: () => api.get<{ ok: true; redirects: Row[]; auto?: AutoRow[] }>('redirects.php'),
  })
  const [rows, setRows] = useState<Row[]>([])
  const [touched, setTouched] = useState(false)

  // Sunucu verisi gelince duzen durumuna yukle (bir kez; kullanici yazarken
  // query tekrar gelirse ezilmesin diye "touched" kosulu var).
  useEffect(() => {
    if (!list.data || touched) return
    setRows(list.data.redirects.length ? list.data.redirects : [{ from: '', to: '' }])
  }, [list.data, touched])

  const save = useMutation({
    mutationFn: (payload: Row[]) => api.post<{ ok: true; saved_count: number }>('redirects.php', { redirects: payload }),
    onSuccess: (res) => {
      toast.success(pt('yonlendirme_kaydedildi', { adet: res.saved_count }))
      setTouched(false)
      void qc.invalidateQueries({ queryKey: ['redirects'] })
    },
    onError: (err) => toast.error(err instanceof Error ? err.message : pt('islem_tamamlanamadi')),
  })

  const dirty = useMemo(() => {
    const a = list.data?.redirects ?? []
    const b = rows.filter((r) => r.from.trim() !== '' || r.to.trim() !== '')
    if (a.length !== b.length) return true
    return a.some((r, i) => r.from !== b[i]?.from || r.to !== b[i]?.to)
  }, [list.data, rows])

  const submit = () => {
    const { clean, errorIndex } = prepareRows(rows)
    if (errorIndex >= 0) {
      toast.error(ruleError(rows[errorIndex]) ?? pt('yonlendirme_gecersiz'))
      return
    }
    if (clean.length > MAX_RULES) {
      toast.error(pt('yonlendirme_cok_fazla', { adet: MAX_RULES }))
      return
    }
    save.mutate(clean)
  }

  if (list.isLoading) return <PageBody><LoadingState label={pt('yonlendirmeler_yukleniyor')} /></PageBody>
  if (list.error) return <PageBody><ErrorState error={list.error} retry={() => void list.refetch()} /></PageBody>

  return (
    <PageBody>
      <PageHeader
        title={pt('yonlendirmeler')}
        description={pt('yonlendirme_aciklama')}
        action={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => { setTouched(false); setRows(list.data?.redirects.length ? list.data.redirects : [{ from: '', to: '' }]) }} disabled={!dirty || save.isPending}><RotateCcw aria-hidden="true" />{pt('vazgec')}</Button>
            <Button onClick={submit} disabled={save.isPending || !dirty}>{save.isPending ? <span className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true" /> : <Save aria-hidden="true" />}{pt('kaydet')}</Button>
          </div>
        }
      />

      <Card className="shadow-none">
        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{pt('yonlendirme_kaynak')}</TableHead>
                <TableHead className="w-8"><span className="sr-only">{pt('yonlendirme_yon')}</span></TableHead>
                <TableHead>{pt('yonlendirme_hedef')}</TableHead>
                <TableHead className="w-12"><span className="sr-only">{pt('islemler')}</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((row, i) => {
                const err = ruleError(row)
                return (
                  <TableRow key={i}>
                    <TableCell>
                      <Input
                        value={row.from}
                        aria-label={pt('yonlendirme_kaynak')}
                        aria-invalid={err !== null}
                        placeholder="/eski-sayfa/"
                        onChange={(e) => { setTouched(true); setRows(rows.map((r, j) => (j === i ? { ...r, from: e.target.value } : r))) }}
                        className="font-mono text-sm"
                      />
                    </TableCell>
                    <TableCell className="text-muted-foreground"><ArrowRight className="size-4" aria-hidden="true" /></TableCell>
                    <TableCell>
                      <Input
                        value={row.to}
                        aria-label={pt('yonlendirme_hedef')}
                        aria-invalid={err !== null}
                        placeholder="/yeni-sayfa veya https://…"
                        onChange={(e) => { setTouched(true); setRows(rows.map((r, j) => (j === i ? { ...r, to: e.target.value } : r))) }}
                        className="font-mono text-sm"
                      />
                      {err ? <p role="alert" className="mt-1 text-xs text-destructive">{err}</p> : null}
                    </TableCell>
                    <TableCell>
                      <Button
                        variant="ghost"
                        size="icon"
                        aria-label={pt('yonlendirme_sil')}
                        onClick={() => {
                          setTouched(true)
                          const next = rows.filter((_, j) => j !== i)
                          setRows(next.length ? next : [{ from: '', to: '' }])
                        }}
                      >
                        <Trash2 className="size-4 text-destructive" aria-hidden="true" />
                      </Button>
                    </TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
          <div className="flex flex-wrap items-center gap-2 border-t border-border p-3">
            <Button variant="outline" size="sm" onClick={() => { setTouched(true); setRows([...rows, { from: '', to: '' }]) }} disabled={rows.length >= MAX_RULES}><Plus aria-hidden="true" />{pt('yonlendirme_ekle')}</Button>
            <span className="text-xs text-muted-foreground">{pt('yonlendirme_adet', { adet: rows.filter((r) => r.from.trim() !== '' || r.to.trim() !== '').length, sinir: MAX_RULES })}</span>
          </div>
        </CardContent>
      </Card>

      <DuplicatesCard />

      {(list.data?.auto?.length ?? 0) > 0 ? (
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-base">{pt('otomatik_yonlendirmeler')}</CardTitle>
            <p className="text-sm text-muted-foreground">{pt('otomatik_yonlendirme_aciklama')}</p>
          </CardHeader>
          <CardContent className="p-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('yonlendirme_kaynak')}</TableHead>
                  <TableHead className="w-8"><span className="sr-only">{pt('yonlendirme_yon')}</span></TableHead>
                  <TableHead>{pt('yonlendirme_hedef')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {list.data?.auto?.map((row) => (
                  <TableRow key={row.from}>
                    <TableCell className="font-mono text-sm">{row.from}</TableCell>
                    <TableCell className="text-muted-foreground"><ArrowRight className="size-4" aria-hidden="true" /></TableCell>
                    <TableCell className="font-mono text-sm">{row.to}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      ) : null}
    </PageBody>
  )
}

type DupItem = { type: string; id: number; title: string; path: string; updated_at?: string }
type DupGroup = { key: string; title: string; keep_path: string; items: DupItem[] }

/**
 * Kopya sayfalar (ayni baslik + ayni govde hash'i). Bir grup icin kanonik
 * sayfa secilir; digerleri icin 301 yazilir (duplicates.php POST pairs).
 * Yonlendirilen URL sitemap'ten duser, SeoGate onu olcmez.
 * Grup yoksa kart hic gorunmez.
 */
function DuplicatesCard() {
  const qc = useQueryClient()
  const dup = useQuery({ queryKey: ['duplicates'], queryFn: () => api.get<{ ok: true; groups: DupGroup[] }>('duplicates.php') })
  const [keep, setKeep] = useState<Record<string, string>>({})
  const fix = useMutation({
    mutationFn: (pairs: Array<{ from: string; to: string }>) => api.post<{ ok: true; saved_count: number }>('duplicates.php', { pairs }),
    onSuccess: (res) => {
      toast.success(pt('kopya_yonlendirildi', { adet: res.saved_count }))
      void qc.invalidateQueries({ queryKey: ['redirects'] })
      void qc.invalidateQueries({ queryKey: ['duplicates'] })
      void qc.invalidateQueries({ queryKey: ['seo-gate'] })
    },
    onError: (err) => toast.error(err instanceof Error ? err.message : pt('islem_tamamlanamadi')),
  })
  if (dup.isLoading || dup.error) return null
  const groups = dup.data?.groups ?? []
  if (groups.length === 0) return null
  return (
    <Card className="shadow-none">
      <CardHeader>
        <CardTitle className="text-base">{pt('kopya_sayfalar')}</CardTitle>
        <p className="text-sm text-muted-foreground">{pt('kopya_sayfalar_aciklama')}</p>
      </CardHeader>
      <CardContent className="space-y-4">
        {groups.map((group) => {
          const chosen = keep[group.key] ?? group.keep_path
          const others = group.items.filter((it) => it.path !== chosen)
          return (
            <div key={group.key} className="rounded-lg border border-border p-3">
              <p className="text-sm font-medium">{group.title}</p>
              <ul className="mt-2 space-y-1">
                {group.items.map((it) => (
                  <li key={it.path} className="flex items-center gap-2 text-sm">
                    <input
                      type="radio"
                      name={`dup-keep-${group.key}`}
                      checked={chosen === it.path}
                      onChange={() => setKeep({ ...keep, [group.key]: it.path })}
                      aria-label={pt('kopya_kanonik_sec')}
                    />
                    <span className="font-mono">{it.path}</span>
                  </li>
                ))}
              </ul>
              <div className="mt-3">
                <Button
                  size="sm"
                  onClick={() => fix.mutate(others.map((it) => ({ from: it.path, to: chosen })))}
                  disabled={fix.isPending || others.length === 0}
                >
                  {pt('kopya_301_yap')}
                </Button>
              </div>
            </div>
          )
        })}
      </CardContent>
    </Card>
  )
}
