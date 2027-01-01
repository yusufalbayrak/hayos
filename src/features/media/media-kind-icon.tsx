import { FileText, Film, Music } from 'lucide-react'
import type { MediaKind } from './media-utils'

export function KindIcon({ kind, className }: { kind: MediaKind; className?: string }) {
  if (kind === 'video') return <Film className={className} aria-hidden="true" />
  if (kind === 'audio') return <Music className={className} aria-hidden="true" />
  return <FileText className={className} aria-hidden="true" />
}
