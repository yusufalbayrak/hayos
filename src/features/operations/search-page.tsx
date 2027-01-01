import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Search, FileText, File, ExternalLink } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Input } from '@/components/ui/input'
import { ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { Badge } from '@/components/ui/badge'
import { pt } from '@/lib/i18n'

type SearchResult = { id: number; title: string; slug: string; type: 'post' | 'page'; published_at: string | null }

export default function SearchPage() {
  const [query, setQuery] = useState('')
  const search = useQuery({
    queryKey: ['search', query],
    queryFn: () => api.get<{ results: SearchResult[] }>(`search.php?q=${encodeURIComponent(query)}`).then((r) => r.results),
    enabled: query.length > 1,
    staleTime: 30_000,
  })

  const postCount = search.data?.filter((r) => r.type === 'post').length ?? 0
  const pageCount = search.data?.filter((r) => r.type === 'page').length ?? 0

  return (
    <PageBody>
      <PageHeader title={pt('ara')} />
      <div className="space-y-[13px]">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input placeholder={pt("yazi_veya_sayfada_ara")} value={query} onChange={(e) => setQuery(e.target.value)} className="pl-9" autoFocus />
        </div>
        {query.length <= 1 ? (
          <p className="py-8 text-center text-sm text-muted-foreground">{pt('aramak_icin_en_az_2_karakter_girin')}</p>
        ) : search.isLoading ? (
          <LoadingState label={pt("araniyor")} />
        ) : search.error ? (
          <ErrorState error={search.error} retry={() => void search.refetch()} />
        ) : search.data?.length === 0 ? (
          <p className="py-8 text-center text-sm text-muted-foreground">{pt('sp_no_results', { q: query })}</p>
        ) : (
          <div className="space-y-[13px]">
            <div className="flex gap-2">
              <Badge variant="secondary">{pt('sp_results', { sayi: search.data?.length ?? 0 })}</Badge>
              {postCount > 0 && <Badge variant="outline">{pt('sp_posts', { sayi: postCount })}</Badge>}
              {pageCount > 0 && <Badge variant="outline">{pageCount} sayfa</Badge>}
            </div>
            <div className="rounded-md border border-border">
              <div className="divide-y divide-border">
                {search.data?.map((item) => (
                  <Link key={`${item.type}-${item.id}`} to={item.type === 'post' ? `/posts/${item.id}` : `/pages/${item.id}`} className="flex items-start gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50">
                    <span className={`mt-0.5 ${item.type === 'post' ? 'text-blue-500' : 'text-green-500'}`}>
                      {item.type === 'post' ? <FileText className="size-4" /> : <File className="size-4" />}
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-medium">{item.title}</p>
                      <p className="truncate text-xs text-muted-foreground">/{item.slug}</p>
                    </div>
                    <span className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
                      {item.type === 'post' ? pt('yazi') : 'Sayfa'}
                      <ExternalLink className="size-3" />
                    </span>
                  </Link>
                ))}
              </div>
            </div>
          </div>
        )}
      </div>
    </PageBody>
  )
}
