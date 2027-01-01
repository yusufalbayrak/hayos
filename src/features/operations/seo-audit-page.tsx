import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileSearch, Play, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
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
      toast.success(vars.action === 'redirect' ? 'Yönlendirme eklendi, site yeniden yayınlandı' : 'Kayıp URL yoksayıldı')
      void q.refetch()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const briefDraft = useMutation({
    mutationFn: (b: UnifiedBrief) =>
      api.post<{ ok: true; id: number; slug?: string }>('seo_audit.php', { action: 'brief_draft', source: b.source ?? 'seo', path: b.path, key: b.key ?? '' }),
    onSuccess: (res) => {
      toast.success('Taslak sayfa oluşturuldu, düzenleyiciye gidiliyor')
      void client.invalidateQueries({ queryKey: ['pages'] })
      navigate(`/pages/${res.id}`)
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const allowIndex = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; changed?: number }>('seo_audit.php', { action: 'allow_index', path }),
    onSuccess: () => {
      toast.success('Sayfa indekslenebilir yapıldı, site yeniden yayınlandı. Denetimi yenileyince puana yansır.')
      void q.refetch()
    },
    onError: (error: Error) => toast.error(error.message),
  })
  const run = useMutation({
    mutationFn: () => api.post<{ ok: true; report: Report }>('seo_audit.php', {}),
    onSuccess: (res) => {
      toast.success(`SEO denetimi tamamlandı: puan ${res.report.summary.score} (${res.report.summary.grade})`)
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
        title="SEO Denetimi"
        action={report ? (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => void q.refetch()}><RefreshCw className="mr-1 h-4 w-4" /> Yenile</Button>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}>
              <Play className="mr-1 h-4 w-4" /> {run.isPending ? 'Taranıyor…' : 'Denetimi yeniden çalıştır'}
            </Button>
          </div>
        ) : undefined}
      />
      <p className="text-sm text-muted-foreground">Yayındaki sayfaların başlık, açıklama, H1, kelime sayısı, görsel alt metinleri, canonical ve iç bağlantıları taranır; eksikler ve iç link önerileri listelenir. Eşikler SEO kapısıyla aynıdır.</p>

      {!report ? (
        <Card className="shadow-none">
          <CardContent className="flex flex-col items-start gap-3 py-6">
            <p className="text-sm text-muted-foreground">Henüz rapor yok. Siteyi yayınladıktan sonra denetimi çalıştırın.</p>
            <Button size="sm" onClick={() => run.mutate()} disabled={run.isPending}><FileSearch className="mr-1 h-4 w-4" /> Denetimi çalıştır</Button>
          </CardContent>
        </Card>
      ) : (
        <>
          <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">Site SEO puanı</CardTitle></CardHeader>
              <CardContent>
                <div className="flex items-baseline gap-2">
                  <span className={`text-4xl font-bold ${scoreClass(report.summary.score)}`}>{report.summary.score}</span>
                  <span className={`rounded px-2 py-0.5 text-xs font-medium ${gradeBadge(report.summary.grade)}`}>{report.summary.grade}</span>
                  <span className="text-xs text-muted-foreground">/ 100</span>
                </div>
                <p className="mt-1 text-xs text-muted-foreground">Son tarama: {new Date(report.generated_at).toLocaleString('tr-TR')}</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">Sayfalar</CardTitle></CardHeader>
              <CardContent>
                <div className="text-2xl font-semibold">{report.summary.pages}</div>
                <p className="text-xs text-muted-foreground">{report.summary.words_total.toLocaleString('tr-TR')} kelime · {report.summary.missing_meta} sayfada eksik meta</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">Yetim / ince içerik</CardTitle></CardHeader>
              <CardContent>
                <div className="text-2xl font-semibold">{report.summary.orphans} <span className="text-base font-normal text-muted-foreground">yetim</span> · {report.summary.thin_pages} <span className="text-base font-normal text-muted-foreground">ince</span></div>
                <p className="text-xs text-muted-foreground">{report.summary.broken_internal_links} kırık iç bağlantı · {report.summary.suggestions} iç link önerisi</p>
              </CardContent>
            </Card>
            <Card className="shadow-none">
              <CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">Sorun dağılımı</CardTitle></CardHeader>
              <CardContent>
                <div className="flex flex-wrap gap-1">
                  {Object.entries(report.summary.issues).filter(([code]) => code !== 'noindex').map(([code, count]) => (
                    <span key={code} className="rounded bg-muted px-1.5 py-0.5 text-[11px] text-foreground/75">{labels[code] ?? code}: {count}</span>
                  ))}
                  {Object.keys(report.summary.issues).filter((c) => c !== 'noindex').length === 0 ? <span className="text-xs text-emerald-700 dark:text-emerald-400">Sorun yok</span> : null}
                </div>
              </CardContent>
            </Card>
          </div>

          {report.suggestions.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">İç link önerileri ({report.suggestions.length})</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                {report.suggestions.map((s, i) => (
                  <div key={`${s.from}-${s.to}-${i}`} className="rounded-md border border-border p-2.5 text-sm">
                    <p><span className="font-medium">{s.from_title || s.from}</span> <span className="text-muted-foreground">→</span> <span className="font-medium">{s.to_title || s.to}</span> <span className="ml-1 text-xs text-muted-foreground">({s.score} ortak kelime)</span></p>
                    <p className="text-xs text-muted-foreground">{s.reason} · <code>{s.from}</code> → <code>{s.to}</code></p>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          {allBriefs.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">İçerik brifleri ({allBriefs.length})</CardTitle></CardHeader>
              <CardContent className="space-y-2">
                <p className="text-xs text-muted-foreground">İnce ya da düşük puanlı sayfalar ve GEO'da düşen sorular için tek listede yazım taslağı: hedef kelimeler, önerilen başlıklar, SSS soruları, iç link fikirleri ve eksikler. Metni sayfa düzenleyicisinden yazın; SSS şeması otomatik basılır.</p>
                {allBriefs.map((b) => (
                  <details key={b.key ?? b.path} className="rounded-md border border-border p-2.5 text-sm">
                    <summary className="cursor-pointer">
                      {b.source === 'geo' ? (
                        <>
                          <span className="mr-1.5 rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] text-amber-700 dark:text-amber-300">GEO sorusu</span>
                          <span className="font-medium">{b.question ?? b.title}</span>
                        </>
                      ) : (
                        <span className="font-medium"><code>{b.path}</code></span>
                      )}
                      {b.title ? <span className="ml-2 text-muted-foreground">{b.title}</span> : null}
                      <span className="ml-2 text-xs text-muted-foreground">{b.source === 'geo' ? `hedef ~${b.target_words} kelime` : `${b.words} → ${b.target_words} kelime`}</span>
                    </summary>
                    <div className="mt-2 space-y-2 text-xs">
                      <div>
                        <Button size="sm" variant="outline" onClick={() => briefDraft.mutate(b)} disabled={briefDraft.isPending}>Taslak sayfa aç</Button>
                        <span className="ml-2 text-muted-foreground">Sayfa düzenleyicide taslak (yayınlanmamış) sayfa açar.</span>
                      </div>
                      {b.keywords.length > 0 ? (
                        <p className="flex flex-wrap items-center gap-1"><span className="text-muted-foreground">Hedef kelimeler:</span>{b.keywords.map((k) => <span key={k} className="rounded bg-muted px-1.5 py-0.5">{k}</span>)}</p>
                      ) : null}
                      {b.headings.length > 0 ? (
                        <div><p className="text-muted-foreground">Önerilen başlıklar:</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.headings.map((h) => <li key={h}>{h}</li>)}</ul></div>
                      ) : null}
                      {b.faq.length > 0 ? (
                        <div><p className="text-muted-foreground">SSS soruları:</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.faq.map((q) => <li key={q}>{q}</li>)}</ul></div>
                      ) : null}
                      {b.link_ideas.length > 0 ? (
                        <div><p className="text-muted-foreground">İç link fikirleri:</p><ul className="mt-0.5 space-y-0.5">{b.link_ideas.map((l) => <li key={l.path}><code>{l.path}</code> <span className="text-muted-foreground">({l.reason})</span></li>)}</ul></div>
                      ) : null}
                      {b.notes.length > 0 ? (
                        <div><p className="text-muted-foreground">Eksikler:</p><ul className="mt-0.5 list-inside list-disc space-y-0.5">{b.notes.map((n) => <li key={n}>{n}</li>)}</ul></div>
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
                <p className="text-xs text-muted-foreground">Arama motorlarına kapalı sayfalar. İçerik olarak güçlü bulduğunuz sayfayı indekslenebilir yapabilirsiniz; yardımcı sayfalar ve ince arşivler politika gereği açılmaz.</p>
                {noindexPages.map((p) => (
                  <div key={p.file} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2">
                    <code className="min-w-0 flex-1 truncate text-xs">{p.path}</code>
                    <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">{p.title}</span>
                    <Button size="sm" variant="outline" onClick={() => allowIndex.mutate(p.path)} disabled={allowIndex.isPending}>İndekslenebilir yap</Button>
                  </div>
                ))}
              </CardContent>
            </Card>
          ) : null}

          <Card className="shadow-none">
            <CardHeader className="flex-row items-center justify-between gap-2">
              <CardTitle className="text-base">Sayfa bazlı sonuçlar (en düşük puandan)</CardTitle>
              <select
                className="h-8 rounded-md border border-border bg-background px-2 text-xs"
                value={issueFilter}
                onChange={(e) => setIssueFilter(e.target.value === 'hreflang' ? 'hreflang' : 'all')}
                aria-label="Sorun filtresi"
              >
                <option value="all">Tümü</option>
                <option value="hreflang">Yalnız hreflang sorunları</option>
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
                    <p className="mt-1 text-xs text-muted-foreground">{p.words} kelime · gelen {p.inbound} · giden {p.outbound} · derinlik {p.depth === null ? 'erişilemez' : p.depth}{p.h1 !== 1 ? ` · H1: ${p.h1}` : ''}</p>
                    {p.issues.length > 0 ? (
                      <p className="mt-1.5 flex flex-wrap gap-1">
                        {p.issues.map((code) => (
                          <span key={code} className={`rounded px-1.5 py-0.5 text-[11px] ${code === 'noindex' ? 'bg-muted text-foreground/75' : 'bg-amber-500/10 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300'}`}>{labels[code] ?? code}</span>
                        ))}
                      </p>
                    ) : null}
                  </div>
                ))}
                {pagesView.length > 12 ? (
                  <div className="flex justify-center pt-1">
                    <Button size="sm" variant="outline" onClick={() => setShowAllPages((v) => !v)}>{showAllPages ? 'İlk 12 sayfayı göster' : `Tüm sayfaları göster (${pagesView.length})`}</Button>
                  </div>
                ) : null}
                {pagesView.length === 0 ? <p className="py-2 text-xs text-muted-foreground">Bu filtrede sayfa yok.</p> : null}
              </div>
            </CardContent>
          </Card>

          {report.broken_internal.length > 0 ? (
            <Card className="shadow-none">
              <CardHeader><CardTitle className="text-base">Kırık iç bağlantılar ({report.broken_internal.length})</CardTitle></CardHeader>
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
            Kayıp URL&apos;ler (404)
            {q.data?.missing_counts && q.data.missing_counts.open > 0 ? ` · ${q.data.missing_counts.open} açık` : ''}
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-2 text-sm">
          <p className="text-xs text-muted-foreground">Ziyaretçilerin bulamadığı adresler 404 sayfasından bildirilir. Yönlendirme eklediğinizde kural kaydedilir ve site yeniden yayınlanır.</p>
          {(q.data?.missing ?? []).length === 0 ? (
            <p className="py-2 text-xs text-muted-foreground">Henüz kayıp URL bildirimi yok.</p>
          ) : (
            (q.data?.missing ?? []).map((m) => (
              <div key={m.id} className={`flex flex-wrap items-center gap-2 rounded-md border border-border p-2 ${m.status !== 'open' ? 'opacity-60' : ''}`}>
                <code className="min-w-0 flex-1 truncate text-xs">{m.path}</code>
                <span className="text-xs text-muted-foreground">{m.hits} istek · {m.last_seen}</span>
                {m.status === 'open' ? (
                  <>
                    <input
                      className="h-8 w-44 rounded-md border border-border bg-background px-2 text-xs"
                      placeholder="/hedef-adres"
                      value={targets[m.id] ?? ''}
                      onChange={(e) => setTargets({ ...targets, [m.id]: e.target.value })}
                    />
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        const to = (targets[m.id] ?? '').trim()
                        if (!to) {
                          toast.error('Hedef adres girin')
                          return
                        }
                        missingAction.mutate({ action: 'redirect', id: m.id, to })
                      }}
                      disabled={missingAction.isPending}
                    >
                      Yönlendir
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => missingAction.mutate({ action: 'ignore', id: m.id })} disabled={missingAction.isPending}>
                      Yoksay
                    </Button>
                  </>
                ) : (
                  <span className="text-xs text-muted-foreground">{m.status === 'ignored' ? 'yoksayıldı' : 'yönlendirildi'}</span>
                )}
              </div>
            ))
          )}
        </CardContent>
      </Card>
    </PageBody>
  )
}
