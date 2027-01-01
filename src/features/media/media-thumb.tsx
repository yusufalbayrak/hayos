import type { MediaRow } from '@/lib/api/types'
import { KindIcon } from './media-kind-icon'
import { kindLabel, kindOf } from './media-utils'

export function MediaThumb({ item, src }: { item: MediaRow; src: string }) {
  const kind = kindOf(item.mime)
  if (kind === 'image') return <img className="size-full object-cover" src={src} alt={item.alt || item.orig_name || item.filename} loading="lazy" onError={(event) => { event.currentTarget.hidden = true }} />
  return (
    <span className="flex size-full flex-col items-center justify-center gap-1 p-1 text-center text-muted-foreground">
      <KindIcon kind={kind} className="size-6" />
      <span className="text-[10px] font-medium uppercase tracking-wide">{kindLabel(kind)}</span>
    </span>
  )
}
