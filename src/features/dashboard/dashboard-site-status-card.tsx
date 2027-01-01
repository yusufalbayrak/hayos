import { ArrowUpRight, CalendarClock, CheckCircle2, FilePenLine } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { api } from '@/lib/api/client'
import type { PostRow, Stats } from '@/lib/api/types'
import { pt } from '@/lib/i18n'

const statusRows = [
  { key: 'published', label: pt('yayinda'), icon: CheckCircle2, tone: 'text-primary' },
  { key: 'drafts', label: pt('taslak'), icon: FilePenLine, tone: 'text-amber-600 dark:text-amber-400' },
  { key: 'scheduled', label: pt('planlandi'), icon: CalendarClock, tone: 'text-sky-600 dark:text-sky-400' },
] as const

export function SiteStatusCard({ stats }: { stats: Stats }) {
  const low = useQuery({
    queryKey: ['posts', 'dashboard', 'low-seo'],
    queryFn: () => api.get<{ posts: PostRow[] }>('posts_list.php?sort=seo_score&direction=asc&per_page=10&max_seo=69').then((response) => response.posts),
  })
  const lowSeo = (low.data ?? []).slice(0, 3)
  return (
    <Card className="h-full">
      <CardHeader>
        <CardTitle>{pt('site_durumu')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-1">
        {statusRows.map((row) => {
          const Icon = row.icon
          const ratio = stats.posts > 0 ? Math.round((stats[row.key] / stats.posts) * 100) : 0
          return (
            <div key={row.key} className="flex items-center gap-3 rounded-md px-2 py-2 hover:bg-muted/70">
              <Icon className={`size-4 ${row.tone}`} aria-hidden="true" />
              <span className="flex-1 text-sm font-medium">{row.label}</span>
              <span className="text-sm font-semibold tabular-nums">{stats[row.key]}</span>
              <span className="w-9 text-right text-xs tabular-nums text-muted-foreground">%{ratio}</span>
            </div>
          )
        })}
        {stats.archived > 0 ? (
          <div className="mt-2 flex items-center justify-between border-t border-border px-2 pt-4 text-sm text-muted-foreground">
            <span>{pt('arsivlenen')}</span>
            <span className="font-medium tabular-nums text-foreground">{stats.archived}</span>
          </div>
        ) : null}
      </CardContent>
      <div className="mx-(--card-spacing) border-t border-border" />
      <div className="flex flex-1 flex-col px-(--card-spacing)">
        <div className="flex items-center justify-between gap-3">
          <p className="text-sm font-medium">{pt('seo_dikkat_listesi')}</p>
          {low.data ? <span className="text-xs tabular-nums text-muted-foreground">{pt('kayit_adet', { sayi: lowSeo.length })}</span> : null}
        </div>
        <div className="mt-2 flex-1">
          {low.isLoading ? (
            <div className="space-y-2">
              {[0, 1, 2].map((index) => <div key={index} className="h-9 animate-pulse rounded-md bg-muted" />)}
            </div>
          ) : low.error ? (
            <div className="flex items-center justify-between gap-3 rounded-md border border-border px-3 py-2 text-sm text-muted-foreground">
              <span>{pt('seo_listesi_alinamadi')}</span>
              <Button variant="ghost" size="sm" onClick={() => void low.refetch()}>{pt('tekrar_dene')}</Button>
            </div>
          ) : lowSeo.length ? (
            <div className="space-y-1">
              {lowSeo.map((post) => (
                <Link key={post.id} to={`/posts/${post.id}`} className="group flex items-center justify-between gap-3 rounded-md px-2 py-2 transition-colors hover:bg-muted/70">
                  <span className="min-w-0 truncate text-sm font-medium group-hover:text-primary">{post.title || pt('basliksiz_yazi')}</span>
                  <span className="shrink-0 text-sm font-semibold tabular-nums">{post.seo_score}</span>
                </Link>
              ))}
            </div>
          ) : (
            <div className="flex items-start gap-3 rounded-md border border-primary/20 bg-primary/8 p-4">
              <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />
              <div>
                <p className="text-sm font-medium">{pt('seo_sagligi_iyi_durumda')}</p>
                <p className="mt-1 text-xs leading-5 text-foreground/75">{pt('puani_70_in_altinda_icerik_bulunmuyor')}</p>
              </div>
            </div>
          )}
        </div>
        <Button variant="ghost" size="sm" className="mt-1 w-full justify-between" asChild>
          <Link to="/seo">{pt('seo_sagligini_ac')}<ArrowUpRight aria-hidden="true" /></Link>
        </Button>
      </div>
    </Card>
  )
}
