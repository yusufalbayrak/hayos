import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BrainCircuit, FilePlus2, Play, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type GeoPageRow = {
  path: string
  file: string
  title: string
  score: number
  words: number
  structured_types: string[]
  faq: boolean
  citations: number
  issues: string[]
}
type Recommendation = { code: string; label: string; count: number; weight: number }
type FaqDraft = { path: string; subject: string; questions: string[] }
type ContentBrief = {
  key: string
  path: string
  title: string
  subject: string
  score: number
  words: number
  target_words: number
  deficit: number
  issues: string[]
  home?: boolean
  checklist: string[]
  headings: string[]
  faq: string[]
}
type GeoReport = {
  generated_at: string
  summary: {
    pages: number
    score: number
    grade: string
    avg_page: number
    llms: { exists: boolean; bytes: number }
    ai_policy: { explicit: boolean; bots: string[] }
    issues: Record<string, number>
    site_issues: string[]
    recommendations: Recommendation[]
    content_briefs?: number
    content_pages?: number
    listing_pages?: number
  }
  issue_labels: Record<string, string>
  pages: GeoPageRow[]
  faq_drafts?: FaqDraft[]
  content_briefs?: ContentBrief[]
}
type HomePageInfo = { id: number; title: string; slug?: string; status?: string }
type Resp = { ok: true; report: GeoReport | null; labels: Record<string, string>; home_page?: HomePageInfo | null }

const scoreClass = (s: number): string =>
  s >= 90 ? 'text-emerald-600' : s >= 75 ? 'text-blue-600' : s >= 60 ? 'text-amber-600' : 'text-red-600'
const gradeBadge = (g: string): string =>
  g === 'A' ? 'bg-emerald-500/15 text-emerald-600' : g === 'B' ? 'bg-blue-500/15 text-blue-600' : g === 'C' ? 'bg-amber-500/15 text-amber-600' : 'bg-red-500/15 text-red-600'

export default function GeoEnginePage() {
  const client = useQueryClient()
  const q = useQuery({ queryKey: ['geo-engine'], queryFn: () => api.get<Resp>('geo_engine.php') })
  const run = useMutation({
    mutationFn: () => api.post<{ ok: true; report: GeoReport }>('geo_engine.php', {}),
    onSuccess: (res) => {
      toast.success(`GEO denetimi tamamlandı: puan ${res.report.summary.score} (${res.report.summary.grade})`)
      client.setQueryData(['geo-engine'], (prev: Resp | undefined) => ({ ...(prev ?? { ok: true, labels: res.report.issue_labels }), report: res.report, labels: res.report.issue_labels }))
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const [draftPath, setDraftPath] = useState<string | null>(null)
  const draft = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; id: number; slug: string }>('geo_engine.php', { action: 'brief_draft', path }),
    onMutate: (path) => setDraftPath(path),
    onSuccess: (res) => toast.success(`Sayfa taslağı oluşturuldu: ${res.slug} (yayınlanmadı, Sayfalar'da düzenleyin)`),
    onError: (error: Error) => toast.error(error.message),
    onSettled: () => setDraftPath(null),
  })
  const draftAll = useMutation({
    mutationFn: () => api.post<{ ok: true; created: { id: number; slug: string; path: string }[]; skipped: string[] }>('geo_engine.php', { action: 'brief_drafts_bulk' }),
    onSuccess: (res) => toast.success(`Taslaklar oluşturuldu: ${res.created.length} yeni, ${res.skipped.length} zaten vardı (yayınlanmadı)`),
    onError: (error: Error) => toast.error(error.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const report = q.data?.report ?? null
  const labels = report?.issue_labels ?? q.data?.labels ?? {}
  const homePage = q.data?.home_page ?? null

  return (
    <PageBody>
      <PageHeader
        title="GEO Motoru"
        action={report ? (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> Yenile</Button>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><Play className="mr-1 h-4 w-4" /> {run.isPending ? 'Taranıyor…' : 'GEO denetimini yenile'}</Button>
          </div>
        ) : undefined}
      />
      <p className="text-sm text-muted-foreground">Sayfaları AI arama motorlarında (ChatGPT, Perplexity, Gemini, AI Overviews) alıntılanabilirlik açısından değerlendirir: cevap önce paragrafı, SSS/FAQ yapısı, yapısal veri, sayısal kanıt, liste/tablo, dış kaynak, güncelleme tarihi ve okunabilirlik. llms.txt ve AI bot kurallarının durumunu da gösterir.</p>

      {!report ? (
        <Card className="shadow-none"><CardContent className="flex flex-col items-start gap-3 py-6">
          <p className="text-sm text-muted-foreground">Henüz GEO raporu yok. Siteyi yayınladıktan sonra denetimi çalıştırın.</p>
          <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><BrainCircuit className="mr-1 h-4 w-4" /> GEO denetimini çalıştır</Button>
        </CardContent></Card>
      ) : (
        <>
          {typeof report.summary.content_pages === 'number' ? (
            <p className="text-xs text-muted-foreground">İçerik sayfası: {report.summary.content_pages} · arşiv/listeleme: {report.summary.listing_pages ?? 0}</p>
          ) : null}
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">GEO puanı</CardTitle></CardHeader>
              <CardContent>
                <div className="flex items-baseline gap-2">
                  <span className={`text-4xl font-bold ${scoreClass(report.summary.score)}`}>{report.summary.score}</span>
                  <span className={`rounded px-2 py-0.5 text-xs font-medium ${gradeBadge(report.summary.grade)}`}>{report.summary.grade}</span>
                  <span className="text-xs text-muted-foreground">/ 100</span>
                </div>
                <p className="mt-1 text-xs text-muted-foreground">Sayfa ortalaması {report.summary.avg_page} · {report.summary.pages} sayfa · {new Date(report.generated_at).toLocaleString('tr-TR')}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">llms.txt</CardTitle></CardHeader>
              <CardContent>
                <p className={`text-lg font-semibold ${report.summary.llms.exists ? 'text-emerald-600' : 'text-amber-600'}`}>{report.summary.llms.exists ? 'Yayında' : 'Yok'}</p>
                <p className="text-xs text-muted-foreground">{report.summary.llms.exists ? `${report.summary.llms.bytes.toLocaleString('tr-TR')} bayt` : 'Siteyi yeniden yayınlayın; otomatik oluşur.'}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">AI bot politikası</CardTitle></CardHeader>
              <CardContent>
                <p className={`text-lg font-semibold ${report.summary.ai_policy.explicit ? 'text-emerald-600' : 'text-amber-600'}`}>{report.summary.ai_policy.explicit ? 'Açık' : 'Tanımsız'}</p>
                <p className="text-xs text-muted-foreground">{report.summary.ai_policy.bots.length > 0 ? report.summary.ai_policy.bots.join(', ') : 'robots.txt içinde AI bot kuralı yok'}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">En sık sorunlar</CardTitle></CardHeader>
              <CardContent>
                <div className="flex flex-wrap gap-1">
                  {report.summary.recommendations.slice(0, 4).map((r) => (
                    <span key={r.code} className="rounded bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground">{r.label}: {r.count}</span>
                  ))}
                  {report.summary.recommendations.length === 0 ? <span className="text-xs text-emerald-600">Sorun yok</span> : null}
                </div>
              </CardContent>
            </Card>
          </div>

          {report.summary.recommendations.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">Öneriler (etki sırasına göre)</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                {report.summary.recommendations.map((r, i) => (
                  <div key={r.code} className="flex items-start justify-between gap-3 rounded-md border border-border p-2.5 text-sm">
                    <p><span className="font-medium">{i + 1}. {r.label}</span><span className="ml-2 text-xs text-muted-foreground">{r.count} sayfada</span></p>
                    <span className="shrink-0 text-xs text-muted-foreground">ağırlık {r.weight}</span>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {(report.content_briefs ?? []).length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">GEO içerik brifleri ({(report.content_briefs ?? []).length})</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p className="text-xs text-muted-foreground">Düşük GEO puanlı sayfalar için yapılacaklar, önerilen başlıklar ve SSS soruları. "Taslak oluştur" yayınlanmayan bir sayfa taslağı açar; içeriği Sayfalar'da tamamlayıp yayınlayın.</p>
                <div className="flex justify-end">
                  <Button size="sm" variant="outline" onClick={() => draftAll.mutate()} disabled={draftAll.isPending}>
                    <FilePlus2 className="mr-1 h-3.5 w-3.5" /> {draftAll.isPending ? 'Oluşturuluyor…' : 'Tüm briflerden taslak oluştur'}
                  </Button>
                </div>
                {(report.content_briefs ?? []).map((b) => (
                  <details key={b.key} className="rounded-md border border-border p-2.5">
                    <summary className="cursor-pointer text-xs">
                      <code>{b.path}</code>
                      <span className="ml-2 text-muted-foreground">{b.title}</span>
                      <span className="ml-2 font-medium">{b.score} puan</span>
                      <span className="ml-2 text-muted-foreground">{b.words}/{b.target_words} kelime</span>
                    </summary>
                    <div className="mt-2 space-y-2">
                      <ul className="list-inside list-disc space-y-0.5 text-xs">
                        {b.checklist.map((c) => <li key={c}>{c}</li>)}
                      </ul>
                      <p className="text-xs text-muted-foreground"><span className="font-medium text-foreground">Önerilen başlıklar:</span> {b.headings.join(' · ')}</p>
                      <p className="text-xs text-muted-foreground"><span className="font-medium text-foreground">SSS soruları:</span> {b.faq.join(' · ')}</p>
                      {b.home || b.path === '/' ? (
                        homePage ? (
                          <Button size="sm" variant="outline" asChild>
                            <Link to={`/pages/${homePage.id}`}>Anasayfa SSS’sini düzenle</Link>
                          </Button>
                        ) : <span className="text-xs text-muted-foreground">Anasayfa sayfası tanımlı değil (static_page_home).</span>
                      ) : (
                        <Button size="sm" variant="outline" onClick={() => draft.mutate(b.path)} disabled={draft.isPending}>
                          <FilePlus2 className="mr-1 h-3.5 w-3.5" /> {draftPath === b.path ? 'Oluşturuluyor…' : 'Taslak oluştur'}
                        </Button>
                      )}
                    </div>
                  </details>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {(report.faq_drafts ?? []).length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">SSS taslakları ({(report.faq_drafts ?? []).length})</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p className="text-xs text-muted-foreground">FAQ yapısı olmayan sayfalar için soru önerileri. Cevapları 40-60 kelimeyle, ilk cümlesi net yanıt olacak şekilde sayfa düzenleyicideki SSS alanına yazın; FAQPage şeması otomatik basılır.</p>
                {(report.faq_drafts ?? []).map((d) => (
                  <details key={d.path} className="rounded-md border border-border p-2.5">
                    <summary className="cursor-pointer text-xs"><code>{d.path}</code><span className="ml-1 text-muted-foreground">{d.subject}</span></summary>
                    <ul className="mt-1.5 list-inside list-disc space-y-0.5 text-xs">
                      {d.questions.map((q) => <li key={q}>{q}</li>)}
                    </ul>
                  </details>
                ))}
              </CardContent>
            </Card>
          ) : null}

          <Card className="shadow-none">
            <CardHeader><CardTitle className="text-base">Sayfa bazlı GEO sonuçları</CardTitle></CardHeader>
            <CardContent>
              <div className="space-y-2">
                {report.pages.map((p) => (
                  <div key={p.file} className="rounded-md border border-border p-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                      <p className="min-w-0 text-sm font-medium"><code>{p.path}</code>{p.title ? <span className="ml-2 font-normal text-muted-foreground">{p.title}</span> : null}</p>
                      <span className={`text-sm font-bold ${scoreClass(p.score)}`}>{p.score}</span>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{p.words} kelime · {p.faq ? 'FAQ var' : 'FAQ yok'} · {p.citations} dış kaynak{p.structured_types.length > 0 ? ` · ${p.structured_types.join(', ')}` : ''}</p>
                    {p.issues.length > 0 ? (
                      <p className="mt-1.5 flex flex-wrap gap-1">
                        {p.issues.map((code) => (
                          <span key={code} className="rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] text-amber-700">{labels[code] ?? code}</span>
                        ))}
                      </p>
                    ) : null}
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        </>
      )}
    </PageBody>
  )
}
