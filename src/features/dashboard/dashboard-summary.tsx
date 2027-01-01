import { Link } from 'react-router-dom'
import type { Stats } from '@/lib/api/types'
import { pt } from '@/lib/i18n'

type StripCell = {
  key: 'posts' | 'published' | 'drafts' | 'avgSeo' | 'media' | 'subs'
  label: string
  to?: string
  suffix?: string
}

// 6 ayrı kart yerine tek şerit: tıklanabilen hücreler ilgili sayfaya götürür.
// Görüntülenme (trafik) panel kapsamı dışında bırakıldı; yayın akışına ait sayılar durur.
const stripCells = (): readonly StripCell[] => [
  { key: 'posts', label: pt('toplam_yazi'), to: '/posts' },
  { key: 'published', label: pt('yayinda') },
  { key: 'drafts', label: pt('taslak') },
  { key: 'avgSeo', label: pt('ortalama_seo'), to: '/seo', suffix: '/100' },
  { key: 'media', label: pt('medya'), to: '/media' },
  { key: 'subs', label: pt('aboneler'), to: '/subscribers' },
]

export function SummaryStrip({ stats }: { stats: Stats }) {
  return (
    <section aria-label={pt("ozet")} className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-3 xl:grid-cols-6">
      {stripCells().map((cell) => {
        const body = (
          <>
            <p className="text-xs font-medium text-muted-foreground">{cell.label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums tracking-tight">
              {stats[cell.key]}
              {cell.suffix ? <span className="ml-0.5 text-xs font-medium text-muted-foreground">{cell.suffix}</span> : null}
            </p>
          </>
        )
        return cell.to ? (
          <Link key={cell.key} to={cell.to} className="bg-card px-4 py-3 transition-colors hover:bg-muted/60">
            {body}
          </Link>
        ) : (
          <div key={cell.key} className="bg-card px-4 py-3">{body}</div>
        )
      })}
    </section>
  )
}

export function SummaryStripSkeleton() {
  return (
    <div aria-label={pt("ozet_yukleniyor")} className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-3 xl:grid-cols-6">
      {stripCells().map((cell) => (
        <div key={cell.key} className="space-y-2 bg-card px-4 py-3">
          <div className="h-3 w-16 animate-pulse rounded bg-muted" />
          <div className="h-6 w-10 animate-pulse rounded bg-muted" />
        </div>
      ))}
    </div>
  )
}
