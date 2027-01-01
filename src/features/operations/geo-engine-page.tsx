import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BrainCircuit, FilePlus2, Play, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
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
      toast.success(pt('geo_done', { skor: res.report.summary.score, harf: res.report.summary.grade }))
      client.setQueryData(['geo-engine'], (prev: Resp | undefined) => ({ ...(prev ?? { ok: true, labels: res.report.issue_labels }), report: res.report, labels: res.report.issue_labels }))
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const [draftPath, setDraftPath] = useState<string | null>(null)
  const draft = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; id: number; slug: string }>('geo_engine.php', { action: 'brief_draft', path }),
    onMutate: (path) => setDraftPath(path),
    onSuccess: (res) => toast.success(pt('geo_draft_created', { slug: res.slug })),
    onError: (error: Error) => toast.error(error.message),
    onSettled: () => setDraftPath(null),
  })
  const draftAll = useMutation({
    mutationFn: () => api.post<{ ok: true; created: { id: number; slug: string; path: string }[]; skipped: string[] }>('geo_engine.php', { action: 'brief_drafts_bulk' }),
    onSuccess: (res) => toast.success(pt('geo_drafts_created', { yeni: res.created.length, atlanan: res.skipped.length })),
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
        title={pt('geo_motoru')}
        action={report ? (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> {pt('yenile')}</Button>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><Play className="mr-1 h-4 w-4" /> {run.isPending ? pt('audit_scanning') : pt('geo_refresh')}</Button>
          </div>
        ) : undefined}
      />
      <p className="text-sm text-muted-foreground">{pt('geo_intro')}</p>

      {!report ? (
        <Card className="shadow-none"><CardContent className="flex flex-col items-start gap-3 py-6">
          <p className="text-sm text-muted-foreground">{pt('geo_no_report')}</p>
          <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><BrainCircuit className="mr-1 h-4 w-4" /> {pt('geo_run')}</Button>
        </CardContent></Card>
      ) : (
        <>
          {typeof report.summary.content_pages === 'number' ? (
            <p className="text-xs text-muted-foreground">{pt('geo_content_pages', { icerik: report.summary.content_pages, arsiv: report.summary.listing_pages ?? 0 })}</p>
          ) : null}
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('geo_score_title')}</CardTitle></CardHeader>
              <CardContent>
                <div className="flex items-baseline gap-2">
                  <span className={`text-4xl font-bold ${scoreClass(report.summary.score)}`}>{report.summary.score}</span>
                  <span className={`rounded px-2 py-0.5 text-xs font-medium ${gradeBadge(report.summary.grade)}`}>{report.summary.grade}</span>
                  <span className="text-xs text-muted-foreground">/ 100</span>
                </div>
                <p className="mt-1 text-xs text-muted-foreground">{pt('geo_avg', { ort: report.summary.avg_page, sayi: report.summary.pages })} · {new Date(report.generated_at).toLocaleString(panelLocale())}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">llms.txt</CardTitle></CardHeader>
              <CardContent>
                <p className={`text-lg font-semibold ${report.summary.llms.exists ? 'text-emerald-600' : 'text-amber-600'}`}>{report.summary.llms.exists ? pt('yayinda') : pt('geo_none')}</p>
                <p className="text-xs text-muted-foreground">{report.summary.llms.exists ? pt('geo_bytes', { sayi: report.summary.llms.bytes.toLocaleString(panelLocale()) }) : pt('geo_llms_hint')}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('geo_ai_policy_title')}</CardTitle></CardHeader>
              <CardContent>
                <p className={`text-lg font-semibold ${report.summary.ai_policy.explicit ? 'text-emerald-600' : 'text-amber-600'}`}>{report.summary.ai_policy.explicit ? pt('geo_explicit') : pt('geo_undefined')}</p>
                <p className="text-xs text-muted-foreground">{report.summary.ai_policy.bots.length > 0 ? report.summary.ai_policy.bots.join(', ') : pt('geo_no_bot_rule')}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('geo_top_issues')}</CardTitle></CardHeader>
              <CardContent>
                <div className="flex flex-wrap gap-1">
                  {report.summary.recommendations.slice(0, 4).map((r) => (
                    <span key={r.code} className="rounded bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground">{r.label}: {r.count}</span>
                  ))}
                  {report.summary.recommendations.length === 0 ? <span className="text-xs text-emerald-600">{pt('geo_no_issue')}</span> : null}
                </div>
              </CardContent>
            </Card>
          </div>

          {report.summary.recommendations.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('geo_suggestions')}</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                {report.summary.recommendations.map((r, i) => (
                  <div key={r.code} className="flex items-start justify-between gap-3 rounded-md border border-border p-2.5 text-sm">
                    <p><span className="font-medium">{i + 1}. {r.label}</span><span className="ml-2 text-xs text-muted-foreground">{pt('geo_on_pages', { sayi: r.count })}</span></p>
                    <span className="shrink-0 text-xs text-muted-foreground">{pt('geo_weight', { sayi: r.weight })}</span>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {(report.content_briefs ?? []).length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('geo_briefs', { sayi: (report.content_briefs ?? []).length })}</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p className="text-xs text-muted-foreground">{pt('geo_brief_desc')}</p>
                <div className="flex justify-end">
                  <Button size="sm" variant="outline" onClick={() => draftAll.mutate()} disabled={draftAll.isPending}>
                    <FilePlus2 className="mr-1 h-3.5 w-3.5" /> {draftAll.isPending ? pt('geo_creating') : pt('geo_draft_all')}
                  </Button>
                </div>
                {(report.content_briefs ?? []).map((b) => (
                  <details key={b.key} className="rounded-md border border-border p-2.5">
                    <summary className="cursor-pointer text-xs">
                      <code>{b.path}</code>
                      <span className="ml-2 text-muted-foreground">{b.title}</span>
                      <span className="ml-2 font-medium">{pt('geo_points', { sayi: b.score })}</span>
                      <span className="ml-2 text-muted-foreground">{pt('geo_words_pair', { mevcut: b.words, hedef: b.target_words })}</span>
                    </summary>
                    <div className="mt-2 space-y-2">
                      <ul className="list-inside list-disc space-y-0.5 text-xs">
                        {b.checklist.map((c) => <li key={c}>{c}</li>)}
                      </ul>
                      <p className="text-xs text-muted-foreground"><span className="font-medium text-foreground">{pt('audit_suggested_titles')}</span> {b.headings.join(' · ')}</p>
                      <p className="text-xs text-muted-foreground"><span className="font-medium text-foreground">{pt('audit_faq_questions')}</span> {b.faq.join(' · ')}</p>
                      {b.home || b.path === '/' ? (
                        homePage ? (
                          <Button size="sm" variant="outline" asChild>
                            <Link to={`/pages/${homePage.id}`}>{pt('geo_edit_home_faq')}</Link>
                          </Button>
                        ) : <span className="text-xs text-muted-foreground">{pt('geo_home_missing')}</span>
                      ) : (
                        <Button size="sm" variant="outline" onClick={() => draft.mutate(b.path)} disabled={draft.isPending}>
                          <FilePlus2 className="mr-1 h-3.5 w-3.5" /> {draftPath === b.path ? pt('geo_creating') : pt('geo_create_draft')}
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
              <CardHeader><CardTitle className="text-base">{pt('geo_faq_drafts', { sayi: (report.faq_drafts ?? []).length })}</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p className="text-xs text-muted-foreground">{pt('geo_faq_desc')}</p>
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
            <CardHeader><CardTitle className="text-base">{pt('geo_page_results')}</CardTitle></CardHeader>
            <CardContent>
              <div className="space-y-2">
                {report.pages.map((p) => (
                  <div key={p.file} className="rounded-md border border-border p-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                      <p className="min-w-0 text-sm font-medium"><code>{p.path}</code>{p.title ? <span className="ml-2 font-normal text-muted-foreground">{p.title}</span> : null}</p>
                      <span className={`text-sm font-bold ${scoreClass(p.score)}`}>{p.score}</span>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{pt('geo_stats', { kelime: p.words, faq: p.faq ? pt('geo_faq_yes') : pt('geo_faq_no'), atif: p.citations })}{p.structured_types.length > 0 ? ` · ${p.structured_types.join(', ')}` : ''}</p>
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
