import type { MediaRow } from '@/lib/api/types'
import { KindIcon } from './media-kind-icon'
import { kindOf } from './media-utils'
import { pt } from '@/lib/i18n'

export function MediaPreview({ item, src }: { item: MediaRow; src: string }) {
  const kind = kindOf(item.mime)
  if (kind === 'image') return <img className="block max-h-64 w-full rounded-md bg-muted object-contain" src={src} alt={item.alt || item.orig_name || item.filename} draggable={false} />
  if (kind === 'video') return <video className="max-h-64 w-full rounded-md bg-black" src={src} controls preload="metadata" />
  if (kind === 'audio') return <audio className="w-full" src={src} controls preload="metadata" />
  if (kind === 'pdf') return <object className="h-64 w-full rounded-md border border-border bg-muted" data={src} type="application/pdf"><a className="text-sm text-primary underline" href={src} target="_blank" rel="noreferrer">{pt('pdf_i_yeni_sekmede_ac')}</a></object>
  return <div className="flex h-40 flex-col items-center justify-center gap-2 rounded-md bg-muted text-muted-foreground"><KindIcon kind={kind} className="size-8" /><a className="text-sm text-primary underline" href={src} target="_blank" rel="noreferrer">{pt('dosyayi_ac')}</a></div>
}
