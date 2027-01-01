import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, RefreshCw, Trash2, Upload, XCircle } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type SeoRow = [string, string, number]

type GateItem = { code: string; message: string }
type GatePage = { file: string; url: string; ok: boolean; error_count: number; warning_count: number; errors: GateItem[]; warnings: GateItem[] }
type GateReport = {
  version: number
  generated_at: string
  domain: string
  ok: boolean
  summary: { pages: number; errors: number; warnings: number; failing_pages: number }
  pages: GatePage[]
}
type PerfPage = {
  file: string
  url: string
  metrics: { css_files: number; css_kb: number; js_kb: number; fonts: number; images: number }
  warnings: { code: string; message: string }[]
}
type PerfReport = {
  ok: boolean
  budgets: { css_files: number; css_gzip_kb: number; js_gzip_kb: number; fonts: number }
  summary: { pages: number; warnings: number; breaching_pages: number }
  pages: PerfPage[]
}

type VerificationFile = { name: string; size: number; modified: number; engine: string }

// GSC/Bing doğrulama dosyaları: yükleme + silme (yayın otomatik yenilenir).
function VerificationCard() {
  const client = useQueryClient()
  const list = useQuery({ queryKey: ['verification'], queryFn: () => api.get<{ ok: true; files: VerificationFile[] }>('verification.php') })
  const upload = useMutation({
    mutationFn: (file: File) => {
      const data = new FormData()
      data.append('file', file)
      return api.upload<{ ok: true; saved: string }>('verification.php', data)
    },
    onSuccess: (res) => {
      toast.success(pt('dogrulama_dosyasi_yuklendi', { ad: res.saved }))
      void client.invalidateQueries({ queryKey: ['verification'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const remove = useMutation({
    mutationFn: (name: string) => api.delete<{ ok: true }>('verification.php', { name }),
    onSuccess: () => {
      toast.success(pt('dogrulama_dosyasi_silindi'))
      void client.invalidateQueries({ queryKey: ['verification'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const files = list.data?.files ?? []
  return (
    <Card className="shadow-none">
      <CardHeader>
        <CardTitle className="text-base">{pt('dogrulama_dosyalari')}</CardTitle>
        <p className="text-sm text-muted-foreground">{pt('dogrulama_dosyalari_aciklama')}</p>
      </CardHeader>
      <CardContent className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-input bg-background px-3 py-1.5 text-sm font-medium">
            <Upload aria-hidden="true" className="size-4" />
            {upload.isPending ? pt('yukleniyor') : pt('dosya_sec')}
            <input
              type="file"
              accept=".html,.xml,text/html,application/xml"
              className="sr-only"
              onChange={(event) => {
                const file = event.target.files?.[0]
                if (file) upload.mutate(file)
                event.currentTarget.value = ''
              }}
            />
          </label>
          <span className="text-xs text-muted-foreground">{pt('dogrulama_dosya_ornerkleri')}</span>
        </div>
        {files.length > 0 ? (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{pt('dosya')}</TableHead>
                <TableHead>{pt('boyut')}</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {files.map((file) => (
                <TableRow key={file.name}>
                  <TableCell>
                    <span className="font-medium">{file.name}</span>{' '}
                    <span className="text-xs text-muted-foreground">({file.engine})</span>
                  </TableCell>
                  <TableCell>{file.size} B</TableCell>
                  <TableCell className="text-right">
                    <Button
                      variant="ghost"
                      size="icon"
                      aria-label={`${file.name} ${pt('sil')}`}
                      disabled={remove.isPending}
                      onClick={() => remove.mutate(file.name)}
                    >
                      <Trash2 className="size-4 text-destructive" />
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        ) : (
          <p className="text-sm text-muted-foreground">{pt('dogrulama_dosyasi_yok')}</p>
        )}
      </CardContent>
    </Card>
  )
}

export default function SeoPage() {
  const scan = useQuery({ queryKey: ['seo'], queryFn: () => api.get<{ rows: SeoRow[]; scanned: number; at: string; site_not_published?: number }>('seo_scan.php') })
  const gate = useQuery({ queryKey: ['seo-gate'], queryFn: () => api.get<{ ok: true; report: GateReport | null; perf?: PerfReport | null }>('seo_gate.php') })

  const refreshAll = () => { void scan.refetch(); void gate.refetch() }

  if (scan.isLoading) return <PageBody><LoadingState label={pt("seo_sagligi_taraniyor")} /></PageBody>
  if (scan.error) return <PageBody><ErrorState error={scan.error} retry={() => void scan.refetch()} /></PageBody>

  if (scan.data?.site_not_published) {
    return (
      <PageBody>
        <PageHeader title={pt("seo_sagligi")} />
        <div className="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border p-8 text-center">
          <p className="text-muted-foreground">{pt('site_henuz_yayinlanmamis')}</p>
        </div>
      </PageBody>
    )
  }

  const report = gate.data?.report ?? null
  // Kırmızı sayfalar üstte: önce hatası olanlar, sonra uyarısı çok olanlar.
  const gatePages = report
    ? [...report.pages].sort((a, b) => {
        if (a.ok !== b.ok) return a.ok ? 1 : -1
        if (a.error_count !== b.error_count) return b.error_count - a.error_count
        return b.warning_count - a.warning_count
      })
    : []
  const perf = gate.data?.perf ?? null
  const perfPages = perf
    ? [...perf.pages].filter((p) => p.warnings.length > 0).sort((a, b) => b.warnings.length - a.warnings.length)
    : []

  return (
    <PageBody>
      <PageHeader title={pt("seo_sagligi")} action={<Button variant="outline" onClick={refreshAll} disabled={scan.isFetching || gate.isFetching}><RefreshCw className={scan.isFetching || gate.isFetching ? 'animate-spin' : undefined} />{pt('yeniden_tara')}</Button>} />
      <VerificationCard />
      <Card className="shadow-none">
        <CardContent className="p-0">
          <Table>
            <TableHeader><TableRow><TableHead>{pt('kontrol')}</TableHead><TableHead>{pt('sonuc')}</TableHead><TableHead>{pt('durum')}</TableHead></TableRow></TableHeader>
            <TableBody>{scan.data?.rows.map(([title, detail, ok]) => (
              <TableRow key={title}>
                <TableCell className="font-medium">{title}</TableCell>
                <TableCell className="whitespace-normal break-words text-muted-foreground">{detail}</TableCell>
                <TableCell>{ok ? <span className="flex items-center gap-2 text-emerald-700 dark:text-emerald-400"><CheckCircle2 className="size-4" />{pt('gecti')}</span> : <span className="flex items-center gap-2 text-destructive"><XCircle className="size-4" />{pt('duzeltme_gerekli')}</span>}</TableCell>
              </TableRow>
            ))}</TableBody>
          </Table>
        </CardContent>
      </Card>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('seo_kapisi_raporu')}</CardTitle>
          <p className="text-sm text-muted-foreground">
            {report
              ? pt('seo_kapisi_ozet', { sayfa: report.summary.pages, hata: report.summary.errors, uyari: report.summary.warnings })
              : pt('seo_kapisi_rapor_yok')}
          </p>
        </CardHeader>
        {report ? (
          <CardContent className="p-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('seo_kapisi_sayfa')}</TableHead>
                  <TableHead>{pt('durum')}</TableHead>
                  <TableHead>{pt('seo_kapisi_hatalar')}</TableHead>
                  <TableHead>{pt('seo_kapisi_uyarilar')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {gatePages.map((page) => (
                  <TableRow key={page.file}>
                    <TableCell className="align-top">
                      <div className="font-medium">{page.file}</div>
                      <div className="text-xs break-all text-muted-foreground">{page.url}</div>
                    </TableCell>
                    <TableCell className="align-top">
                      {page.ok
                        ? <span className="flex items-center gap-2 text-emerald-700 dark:text-emerald-400"><CheckCircle2 className="size-4" />{pt('seo_kapisi_temiz')}</span>
                        : <span className="flex items-center gap-2 text-destructive"><XCircle className="size-4" />{pt('duzeltme_gerekli')}</span>}
                    </TableCell>
                    <TableCell className="align-top whitespace-normal">
                      {page.errors.length === 0 ? <span className="text-muted-foreground">-</span> : (
                        <ul className="space-y-1 text-sm text-destructive">
                          {page.errors.map((e, i) => <li key={i}>{e.message}</li>)}
                        </ul>
                      )}
                    </TableCell>
                    <TableCell className="align-top whitespace-normal">
                      {page.warnings.length === 0 ? <span className="text-muted-foreground">-</span> : (
                        <ul className="space-y-1 text-sm text-muted-foreground">
                          {page.warnings.slice(0, 6).map((w, i) => <li key={i}>{w.message}</li>)}
                          {page.warnings.length > 6 ? <li>+{page.warnings.length - 6}</li> : null}
                        </ul>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        ) : null}
      </Card>

      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">{pt('perf_basligi')}</CardTitle>
          <p className="text-sm text-muted-foreground">
            {perf
              ? (perf.summary.warnings === 0
                  ? pt('perf_butce_icinde')
                  : pt('perf_ozet', { sayfa: perf.summary.pages, uyari: perf.summary.warnings }))
              : pt('seo_kapisi_rapor_yok')}
          </p>
        </CardHeader>
        {perf && perfPages.length > 0 ? (
          <CardContent className="p-0">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{pt('seo_kapisi_sayfa')}</TableHead>
                  <TableHead>{pt('perf_css_dosya')}</TableHead>
                  <TableHead>{pt('perf_css_kb')}</TableHead>
                  <TableHead>{pt('perf_js_kb')}</TableHead>
                  <TableHead>{pt('perf_font')}</TableHead>
                  <TableHead>{pt('perf_gorsel')}</TableHead>
                  <TableHead>{pt('perf_uyarilar')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {perfPages.map((page) => (
                  <TableRow key={page.file}>
                    <TableCell className="align-top">
                      <div className="font-medium">{page.file}</div>
                    </TableCell>
                    <TableCell className="align-top">{page.metrics.css_files}</TableCell>
                    <TableCell className="align-top">{page.metrics.css_kb}</TableCell>
                    <TableCell className="align-top">{page.metrics.js_kb}</TableCell>
                    <TableCell className="align-top">{page.metrics.fonts}</TableCell>
                    <TableCell className="align-top">{page.metrics.images}</TableCell>
                    <TableCell className="align-top whitespace-normal">
                      <ul className="space-y-1 text-sm text-muted-foreground">
                        {page.warnings.map((w, i) => <li key={i}>{w.message}</li>)}
                      </ul>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        ) : null}
      </Card>

    </PageBody>
  )
}
