import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileSearch, Play, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'

type AuditPage = {
  path: string
  file: string
  title: string
  description: string
  h1: number
  words: number
  inbound: number
  outbound: number
  depth: number | null
  score: number
  issues: string[]
  is_error: boolean
}
type Suggestion = { from: string; from_title: string; to: string; to_title: string; score: number; reason: string }
type BriefLink = { path: string; title: string; score: number; reason: string }
type Brief = {
  path: string
  title: string
  subject: string
  words: number
  target_words: number
  deficit: number
  keywords: string[]
  headings: string[]
  sections: string[]
  faq: string[]
  link_ideas: BriefLink[]
  notes: string[]
}
type Report = {
  generated_at: string
  summary: {
    pages: number
    score: number
    grade: string
    words_total: number
    orphans: number
    thin_pages: number
    missing_meta: number
    broken_internal_links: number
    suggestions: number
    briefs?: number
    issues: Record<string, number>
  }
  issue_labels: Record<string, string>
  pages: AuditPage[]
  suggestions: Suggestion[]
  briefs?: Brief[]
  broken_internal: Array<{ from: string; to: string }>
}
type MissingRow = { id: number; path: string; hits: number; referrer_host: string | null; status: 'open' | 'ignored' | 'redirected'; first_seen: string; last_seen: string }
type MissingCounts = { open: number; ignored: number; redirected: number; total: number }
type UnifiedBrief = Brief & { key?: string; source?: 'seo' | 'geo'; question?: string }
type Resp = { ok: true; report: Report | null; labels: Record<string, string>; missing?: MissingRow[]; missing_counts?: MissingCounts; briefs_all?: UnifiedBrief[] }

const scoreClass = (score: number): string =>
  score >= 90 ? 'text-emerald-700 dark:text-emerald-400' : score >= 75 ? 'text-blue-700 dark:text-blue-400' : score >= 60 ? 'text-amber-700 dark:text-amber-400' : 'text-red-700 dark:text-red-400'
const gradeBadge = (grade: string): string =>
  grade === 'A' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : grade === 'B' ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300' : grade === 'C' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-red-500/15 text-red-700 dark:text-red-300'

function issueLabel(code: string, labels: Record<string, string>): string {
  const key = `al_${code}`
  const t = pt(key)
  return t === key ? (labels[code] ?? code) : t
}

export default function SeoAuditPage() {
  const client = useQueryClient()
  const navigate = useNavigate()
  const [showAllPages, setShowAllPages] = useState(false)
  const [issueFilter, setIssueFilter] = useState<'all' | 'hreflang'>('all')
  const [targets, setTargets] = useState<Record<number, string>>({})
  const q = useQuery({ queryKey: ['seo-audit'], queryFn: () => api.get<Resp>('seo_audit.php') })
  const missingAction = useMutation({
    mutationFn: (payload: { action: 'ignore' | 'redirect'; id: number; to?: string }) => api.post<{ ok: true }>('seo_audit.php', payload),
    onSuccess: (_res, vars) => {
      toast.success(vars.action === 'redirect' ? pt('audit_redirect_added') : pt('audit_missing_ignored'))
      void q.refetch()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const briefDraft = useMutation({
    mutationFn: (b: UnifiedBrief) =>
      api.post<{ ok: true; id: number; slug?: string }>('seo_audit.php', { action: 'brief_draft', source: b.source ?? 'seo', path: b.path, key: b.key ?? '' }),
    onSuccess: (res) => {
      toast.success(pt('audit_draft_created'))
      void client.invalidateQueries({ queryKey: ['pages'] })
      navigate(`/pages/${res.id}`)
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const allowIndex = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; changed?: number }>('seo_audit.php', { action: 'allow_index', path }),
    onSuccess: () => {
      toast.success(pt('audit_index_allowed'))
      void q.refetch()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const run = useMutation({
    mutationFn: () => api.post<{ ok: true; report: Report }>('seo_audit.php', {}),
    onSuccess: (res) => {
      toast.success(pt('audit_done', { skor: res.report.summary.score, harf: res.report.summary.grade }))
      client.setQueryData(['seo-audit'], { ok: true, report: res.report, labels: res.report.issue_labels })
    },
    onError: (error: Error) => toast.error(error.message),
  })

  if (q.isLoading) return <LoadingState />
  if (q.isError) return <ErrorState error={q.error as Error} retry={() => void q.refetch()} />
  const report = q.data?.report ?? null
  const labels = report?.issue_labels ?? q.data?.labels ?? {}
  const noindexPages = report ? report.pages.filter((p) => !p.is_error && p.issues.includes('noindex')) : []
  const allBriefs: UnifiedBrief[] = q.data?.briefs_all ?? report?.briefs ?? []
  const pagesView = report
    ? issueFilter === 'hreflang'
      ? report.pages.filter((p) => p.issues.some((i) => i.startsWith('hreflang_')))
      : report.pages
    : []

  return (
    <PageBody>
      <PageHeader
        title={pt('seo_denetimi')}
        action={report ? (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> {pt('yenile')}</Button>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}>
              <Play className="mr-1 h-4 w-4" /> {run.isPending ? pt('audit_scanning') : pt('audit_rerun')}
            </Button>
          </div>
        ) : undefined}
      />
      <p className="text-sm text-muted-foreground">{pt('audit_intro')}</p>

      {!report ? (
        <Card className="shadow-none">
          <CardContent className="flex flex-col items-start gap-3 py-6">
            <p className="text-sm text-muted-foreground">{pt('audit_no_report')}</p>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><FileSearch className="mr-1 h-4 w-4" /> {pt('audit_run')}</Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('audit_site_score')}</CardTitle></CardHeader>
              <CardContent>
                <div className="flex items-baseline gap-2">
                  <span className={`text-4xl font-bold ${scoreClass(report.summary.score)}`}>{report.summary.score}</span>
                  <span className={`rounded px-2 py-0.5 text-xs font-medium ${gradeBadge(report.summary.grade)}`}>{report.summary.grade}</span>
                  <span className="text-xs text-muted-foreground">/ 100</span>
                </div>
                <p className="mt-1 text-xs text-muted-foreground">{pt('audit_last_scan', { tarih: new Date(report.generated_at).toLocaleString(panelLocale()) })}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('sayfalar')}</CardTitle></CardHeader>
              <CardContent>
                <div className="text-2xl font-semibold">{report.summary.pages}</div>
                <p className="text-xs text-muted-foreground">{pt('audit_words_meta', { kelime: report.summary.words_total.toLocaleString(panelLocale()), eksik: report.summary.missing_meta })}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('audit_orphan_thin')}</CardTitle></CardHeader>
              <CardContent>
                <div className="text-2xl font-semibold">{report.summary.orphans} <span className="text-base font-normal text-muted-foreground">{pt('audit_orphan_word')}</span> · {report.summary.thin_pages} <span className="text-base font-normal text-muted-foreground">{pt('audit_thin_word')}</span></div>
                <p className="text-xs text-muted-foreground">{pt('audit_broken_suggestions', { kirik: report.summary.broken_internal_links, oneri: report.summary.suggestions })}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{pt('audit_issue_dist')}</CardTitle></CardHeader>
              <CardContent>
                <div className="flex flex-wrap gap-1">
                  {Object.entries(report.summary.issues).filter(([code]) => code !== 'noindex').map(([code, count]) => (
                    <span key={code} className="rounded bg-muted px-1.5 py-0.5 text-[11px] text-foreground/75">{issueLabel(code, labels)}: {count}</span>
                  ))}
                  {Object.keys(report.summary.issues).filter((c) => c !== 'noindex').length === 0 ? <span className="text-xs text-emerald-700 dark:text-emerald-400">{pt('geo_no_issue')}</span> : null}
                </div>
              </CardContent>
            </Card>
          </div>

          {report.suggestions.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('audit_internal_suggestions', { sayi: report.suggestions.length })}</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                {report.suggestions.map((s, i) => (
                  <div key={`${s.from}-${s.to}-${i}`} className="rounded-md border border-border p-2.5 text-sm">
                    <p><span className="font-medium">{s.from_title || s.from}</span> <span className="text-muted-foreground">→</span> <span className="font-medium">{s.to_title || s.to}</span> <span className="ml-1 text-xs text-muted-foreground">{pt('audit_common_words', { sayi: s.score })}</span></p>
                    <p className="text-xs text-muted-foreground">{s.reason} · <code>{s.from}</code> → <code>{s.to}</code></p>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {allBriefs.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('audit_content_briefs', { sayi: allBriefs.length })}</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                <p className="text-xs text-muted-foreground">{pt('audit_brief_desc')}</p>
                {allBriefs.map((b) => (
                  <details key={b.key ?? b.path} className="rounded-md border border-border p-2.5 text-sm">
                    <summary className="cursor-pointer">
                      {b.source === 'geo' ? (
                        <>
                          <span className="mr-1.5 rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] text-amber-700 dark:text-amber-300">{pt('audit_geo_question')}</span>
                          <span className="font-medium">{b.question ?? b.title}</span>
                        </>
                      ) : (
                        <span className="font-medium"><code>{b.path}</code></span>
                      )}
                      {b.title ? <span className="ml-2 text-muted-foreground">{b.title}</span> : null}
                      <span className="ml-2 text-xs text-muted-foreground">{b.source === 'geo' ? pt('audit_target_words', { sayi: b.target_words }) : pt('audit_words_arrow', { mevcut: b.words, hedef: b.target_words })}</span>
                    </summary>
                    <div className="mt-2 space-y-2 text-xs">
                      <div>
                        <Button size="sm" variant="outline" onClick={() => briefDraft.mutate(b)} disabled={briefDraft.isPending}>{pt('audit_open_draft')}</Button>
                        <span className="ml-2 text-muted-foreground">{pt('audit_open_draft_hint')}</span>
                      </div>
                      {b.keywords.length > 0 ? (
                        <p className="flex flex-wrap items-center gap-1"><span className="text-muted-foreground">{pt('audit_target_keywords')}</span>{b.keywords.map((k) => <span key={k} className="rounded bg-muted px-1.5 py-0.5">{k}</span>)}</p>
                      ) : null}
                      {b.headings.length > 0 ? (
                        <div><p className="text-muted-foreground">{pt('audit_suggested_titles')}</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.headings.map((h) => <li key={h}>{h}</li>)}</ul></div>
                      ) : null}
                      {b.faq.length > 0 ? (
                        <div><p className="text-muted-foreground">{pt('audit_faq_questions')}</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.faq.map((q) => <li key={q}>{q}</li>)}</ul></div>
                      ) : null}
                      {b.link_ideas.length > 0 ? (
                        <div><p className="text-muted-foreground">{pt('audit_link_ideas')}</p><ul className="mt-0.5 space-y-0.5">{b.link_ideas.map((l) => <li key={l.path}><code>{l.path}</code> <span className="text-muted-foreground">({l.reason})</span></li>)}</ul></div>
                      ) : null}
                      {b.notes.length > 0 ? (
                        <div><p className="text-muted-foreground">{pt('audit_gaps')}</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.notes.map((n) => <li key={n}>{n}</li>)}</ul></div>
                      ) : null}
                    </div>
                  </details>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {noindexPages.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">Noindex sayfalar ({noindexPages.length})</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p className="text-xs text-muted-foreground">{pt('audit_noindex_desc')}</p>
                {noindexPages.map((p) => (
                  <div key={p.file} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2">
                    <code className="min-w-0 flex-1 truncate text-xs">{p.path}</code>
                    <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">{p.title}</span>
                    <Button size="sm" variant="outline" onClick={() => allowIndex.mutate(p.path)} disabled={allowIndex.isPending}>{pt('audit_make_indexable')}</Button>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          <Card className="shadow-none">
            <CardHeader className="flex-row items-center justify-between gap-2">
              <CardTitle className="text-base">{pt('audit_page_results')}</CardTitle>
              <select
                className="h-8 rounded-md border border-border bg-background px-2 text-xs"
                value={issueFilter}
                onChange={(e) => setIssueFilter(e.target.value === 'hreflang' ? 'hreflang' : 'all')}
                aria-label={pt('audit_issue_filter')}
              >
                <option value="all">{pt('audit_all')}</option>
                <option value="hreflang">{pt('audit_only_hreflang')}</option>
              </select>
            </CardHeader>
            <CardContent>
              <div className="space-y-2">
                {(showAllPages ? pagesView : pagesView.slice(0, 12)).map((p) => (
                  <div key={p.file} className="rounded-md border border-border p-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                      <p className="min-w-0 text-sm font-medium"><code>{p.path}</code>{p.title ? <span className="ml-2 font-normal text-muted-foreground">{p.title}</span> : null}</p>
                      <span className={`text-sm font-bold ${scoreClass(p.score)}`}>{p.score}</span>
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">{pt('audit_page_stats', { kelime: p.words, gelen: p.inbound, giden: p.outbound, derinlik: p.depth === null ? pt('audit_unreachable') : p.depth })}{p.h1 !== 1 ? ` · H1: ${p.h1}` : ''}</p>
                    {p.issues.length > 0 ? (
                      <p className="mt-1.5 flex flex-wrap gap-1">
                        {p.issues.map((code) => (
                          <span key={code} className={`rounded px-1.5 py-0.5 text-[11px] ${code === 'noindex' ? 'bg-muted text-foreground/75' : 'bg-amber-500/10 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300'}`}>{issueLabel(code, labels)}</span>
                        ))}
                      </p>
                    ) : null}
                  </div>
                ))}
                {pagesView.length > 12 ? (
                  <div className="flex justify-center pt-1">
                    <Button size="sm" variant="outline" onClick={() => setShowAllPages((v) => !v)}>{showAllPages ? pt('audit_show_first') : pt('audit_show_all', { sayi: pagesView.length })}</Button>
                  </div>
                ) : null}
                {pagesView.length === 0 ? <p className="py-2 text-xs text-muted-foreground">{pt('audit_no_pages_filter')}</p> : null}
              </div>
            </CardContent>
          </Card>

          {report.broken_internal.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">{pt('audit_broken_links', { sayi: report.broken_internal.length })}</CardTitle></CardHeader>
              <CardContent className="space-y-1 text-sm">
                {report.broken_internal.slice(0, 30).map((b, i) => (
                  <p key={i} className="text-xs text-muted-foreground"><code>{b.from}</code> → <code>{b.to}</code></p>
                ))}
              </CardContent>
            </Card>
          ) : null}
        </>
      )}

      {/* Kayıp URL'ler (404): 404 sayfasındaki beacon bildirir; tek tıkla yönlendir/yoksay. */}
      <Card className="shadow-none">
        <CardHeader>
          <CardTitle className="text-base">
            {pt('audit_missing_title')}
            {q.data?.missing_counts && q.data.missing_counts.open > 0 ? ` · ${pt('audit_open_count', { sayi: q.data.missing_counts.open })}` : ''}
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-2 text-sm">
          <p className="text-xs text-muted-foreground">{pt('audit_missing_desc')}</p>
          {(q.data?.missing ?? []).length === 0 ? (
            <p className="py-2 text-xs text-muted-foreground">{pt('audit_no_missing')}</p>
          ) : (
            (q.data?.missing ?? []).map((m) => (
              <div key={m.id} className={`flex flex-wrap items-center gap-2 rounded-md border border-border p-2 ${m.status !== 'open' ? 'opacity-60' : ''}`}>
                <code className="min-w-0 flex-1 truncate text-xs">{m.path}</code>
                <span className="text-xs text-muted-foreground">{pt('audit_requests', { sayi: m.hits })} · {m.last_seen}</span>
                {m.status === 'open' ? (
                  <>
                    <input
                      className="h-8 w-44 rounded-md border border-border bg-background px-2 text-xs"
                      placeholder="/target-path"
                      value={targets[m.id] ?? ''}
                      onChange={(e) => setTargets({ ...targets, [m.id]: e.target.value })}
                    />
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        const to = (targets[m.id] ?? '').trim()
                        if (!to) {
                          toast.error(pt('audit_enter_target'))
                          return
                        }
                        missingAction.mutate({ action: 'redirect', id: m.id, to })
                      }}
                      disabled={missingAction.isPending}
                    >
                      {pt('audit_redirect')}
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => missingAction.mutate({ action: 'ignore', id: m.id })} disabled={missingAction.isPending}>
                      {pt('audit_ignore')}
                    </Button>
                  </>
                ) : (
                  <span className="text-xs text-muted-foreground">{m.status === 'ignored' ? pt('audit_ignored') : pt('audit_redirected')}</span>
                )}
              </div>
            ))
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
