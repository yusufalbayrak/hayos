import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { ErrorState, LoadingState } from '@/components/shared/page'
import { StatusBadge } from '@/components/shared/status-badge'
import { api } from '@/lib/api/client'
import { formatWhen } from '@/lib/format-date'
import type { PostRow } from '@/lib/api/types'
import { pt } from '@/lib/i18n'

export function RecentSection() {
  const posts = useQuery({
    queryKey: ['posts', 'dashboard', 'recent'],
    queryFn: () => api.get<{ posts: PostRow[] }>('posts_list.php?sort=updated_at&direction=desc&per_page=10').then((response) => response.posts),
  })
  if (posts.isLoading) return <Card className="xl:col-span-8"><CardContent><LoadingState /></CardContent></Card>
  if (posts.error) return <Card className="xl:col-span-8"><CardContent><ErrorState error={posts.error} retry={() => void posts.refetch()} /></CardContent></Card>
  const recent = (posts.data ?? []).slice(0, 4)
  return (
    <Card className="gap-0 overflow-hidden xl:col-span-8">
      <CardHeader className="flex-row items-center justify-between gap-4 border-b border-border">
        <div>
          <CardTitle>{pt('son_guncellenen_yazilar')}</CardTitle>
          <CardDescription>{pt('icerik_ekibinin_en_son_calistigi_kayitla')}</CardDescription>
        </div>
        <Button variant="outline" size="sm" asChild>
          <Link to="/posts">{pt('tum_yazilar')}<ArrowUpRight aria-hidden="true" /></Link>
        </Button>
      </CardHeader>
      <CardContent className="p-0">
        {recent.length ? (
          <div className="divide-y divide-border">
            {recent.map((post) => (
              <Link
                key={post.id}
                to={`/posts/${post.id}`}
                className="group grid gap-2 px-5 py-3 transition-colors hover:bg-muted/55 sm:grid-cols-[minmax(0,1fr)_9rem_7rem] sm:items-center sm:gap-4"
              >
                <span className="min-w-0">
                  <span className="block truncate text-sm font-semibold group-hover:text-primary">{post.title || pt('basliksiz_yazi')}</span>
                  <span className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                    <span className="truncate">{post.category || pt('kategorisiz')}</span>
                    <span aria-hidden="true">·</span>
                    <span className="shrink-0">SEO {post.seo_score}</span>
                  </span>
                </span>
                <span className="text-xs tabular-nums text-muted-foreground">{formatWhen(post.updated_at)}</span>
                <span className="sm:text-right"><StatusBadge value={post.status} /></span>
              </Link>
            ))}
          </div>
        ) : (
          <p className="p-6 text-sm text-muted-foreground">{pt('henuz_yazi_yok')}</p>
        )}
      </CardContent>
    </Card>
  )
}
