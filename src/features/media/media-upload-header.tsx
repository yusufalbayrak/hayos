import { ChangeEvent } from 'react'
import { CheckCircle2, FileUp, Loader2, X } from 'lucide-react'
import { buttonVariants } from '@/components/ui/button'
import { PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { ALLOWED_MEDIA_TYPES, type UploadItem } from './media-utils'

type MediaUploadHeaderProps = {
  uploads: UploadItem[]
  selectFile: (event: ChangeEvent<HTMLInputElement>) => void
}

export function MediaUploadHeader({ uploads, selectFile }: MediaUploadHeaderProps) {
  return (
    <>
        <PageHeader className="mb-5 shrink-0" title={pt("medya")} action={<label className={buttonVariants() + (uploads.some((item) => item.status === 'uploading') ? ' pointer-events-none opacity-50' : '')} aria-disabled={uploads.some((item) => item.status === 'uploading')}><FileUp aria-hidden="true" />{pt('dosya_yukle')}<input className="sr-only" type="file" accept={ALLOWED_MEDIA_TYPES.join(',')} multiple onChange={selectFile} /></label>} />
        {uploads.length > 0 ? (
          <ul className="mb-4 shrink-0 space-y-2 rounded-lg border border-border bg-card p-3">
            {uploads.map((item) => (
              <li key={item.key} className="text-sm">
                <div className="flex items-center justify-between gap-3">
                  <span className="flex min-w-0 items-center gap-2">
                    {item.status === 'uploading' ? <Loader2 className="size-4 shrink-0 animate-spin text-muted-foreground" aria-hidden="true" /> : item.status === 'done' ? <CheckCircle2 className="size-4 shrink-0 text-green-600" aria-hidden="true" /> : <X className="size-4 shrink-0 text-destructive" aria-hidden="true" />}
                    <span className="truncate">{item.name}</span>
                  </span>
                  <span className="shrink-0 text-xs text-muted-foreground">{item.status === 'error' ? item.error : item.status === 'done' ? pt('yuklendi') : `${item.percent}%`}</span>
                </div>
                {item.status === 'uploading' ? <progress value={item.percent} max={100} aria-label={pt('yukleme_ilerlemesi_ad', { ad: item.name })} className="mt-1 h-1.5 w-full overflow-hidden rounded-full [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-muted [&::-webkit-progress-value]:bg-primary" /> : null}
              </li>
            ))}
          </ul>
        ) : null}
    </>
  )
}
