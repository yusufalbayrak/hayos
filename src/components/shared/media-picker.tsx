import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ImageIcon, Search, Upload } from 'lucide-react'
import { api, uploadWithProgress } from '@/lib/api/client'
import type { MediaRow, ThemeAsset } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { EmptyState, ErrorState } from '@/components/shared/page'
import { toast } from 'sonner'
import { siteUrl } from '@/lib/site-url'
import { pt } from '@/lib/i18n'

export function mediaUrl(value: string): string {
  const trimmed = value.trim()
  if (trimmed === '') return ''
  if (/^(https?:)?\/\//i.test(trimmed) || /^(data|blob):/i.test(trimmed)) return trimmed
  if (trimmed.startsWith('/admin/')) return trimmed
  return siteUrl(trimmed.startsWith('/') ? trimmed : `/${trimmed}`)
}

function pickList(data: { media: MediaRow[]; theme_assets: ThemeAsset[] }, value: string): { path: string; alt: string; thumb: string; mono?: boolean }[] {
  const q = value.toLocaleLowerCase('tr')
  const media = (data.media ?? []).filter((item) => `${item.orig_name} ${item.alt} ${item.caption}`.toLocaleLowerCase('tr').includes(q))
  const assets = (data.theme_assets ?? []).filter((item) => item.path.toLocaleLowerCase('tr').includes(q))
  return [
    ...media.map((item) => ({ path: 'uploads/' + item.filename, alt: item.alt || item.orig_name || item.filename, thumb: mediaUrl(`/uploads/${item.filename}`) })),
    ...assets.map((item) => ({ path: item.path, alt: item.path, thumb: mediaUrl(item.url), mono: true })),
  ]
}

// Zengin metin editörü ve varlık alanları tarafından ortak kullanılan
// medya seçim dialogu. Seçim/yükleme `onPick(v)` ile dışarı iletilir;
// kapatma kararı ebeveyndedir (editör imlece eklerken dialog kapanmasın).
export function MediaDialog({ open, onOpenChange, value, onPick }: { open: boolean; onOpenChange: (open: boolean) => void; value: string; onPick: (value: string) => void }) {
  const [query, setQuery] = useState('')
  const [uploading, setUploading] = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)
  const client = useQueryClient()
  const media = useQuery({ queryKey: ['media', 'picker'], queryFn: () => api.get<{ media: MediaRow[]; theme_assets: ThemeAsset[] }>('media_list.php'), enabled: open })
  const rows = media.data ? pickList(media.data, query) : []

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="h-[600px] max-h-[calc(100svh-2rem)] overflow-y-auto sm:max-w-[900px]">
        <DialogHeader>
          <DialogTitle>{pt('gorsel_sec')}</DialogTitle>
        </DialogHeader>
        <div className="flex max-w-md items-center gap-2">
          <label className="relative block flex-1">
            <span className="sr-only">{pt('medyada_ara')}</span>
            <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" aria-hidden="true" />
            <Input value={query} onChange={(event) => setQuery(event.target.value)} className="pl-9" placeholder={pt("dosya_veya_alt_metin_ara")} />
          </label>
          <input ref={fileRef} type="file" accept="image/*" className="hidden" aria-hidden="true" tabIndex={-1} onChange={(event) => {
            const file = event.target.files?.[0]
            event.target.value = ''
            if (!file) return
            const data = new FormData()
            data.set('file', file)
            setUploading(true)
            void uploadWithProgress<{ ok: true; filename: string }>('media_upload.php', data, () => {}).then((result) => {
              void client.invalidateQueries({ queryKey: ['media'] })
              onPick('uploads/' + result.filename)
              toast.success(pt('gorsel_yuklendi_ve_secildi'))
            }).catch((error: Error) => {
              toast.error(error.message)
            }).finally(() => setUploading(false))
          }} />
          <Button type="button" variant="outline" size="sm" disabled={uploading} onClick={() => fileRef.current?.click()}>
            <Upload aria-hidden="true" />{uploading ? pt('yukleniyor') : pt('yukle')}
          </Button>
        </div>
        {media.isLoading ? <p className="py-6 text-sm text-muted-foreground">{pt('medya_yukleniyor')}</p> : null}
        {media.error ? <ErrorState error={media.error} retry={() => void media.refetch()} /> : null}
        {!media.isLoading && !media.error && rows.length === 0 ? <EmptyState title={pt("medya_bulunamadi")} detail={pt("yukaridaki_yukle_dugmesiyle_dosya_ekleyi")} /> : null}
        {rows.length ? (
          <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {rows.map((item) => {
              const isPicked = value === item.path
              return (
                <button
                  key={item.path}
                  type="button"
                  onClick={() => onPick(item.path)}
                  className="group overflow-hidden rounded-lg border border-border bg-card text-left outline-none transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-ring"
                  aria-pressed={isPicked}
                >
                  <div className="flex aspect-[4/3] items-center justify-center bg-muted">
                    <img className="size-full object-cover" src={item.thumb} alt={item.alt} loading="lazy" onError={(event) => { event.currentTarget.hidden = true }} />
                    <ImageIcon className="size-8 text-muted-foreground group-has-[img:not([hidden])]:hidden" aria-hidden="true" />
                  </div>
                  <div className="p-2">
                    <p className={`truncate text-xs font-medium ${item.mono ? 'font-mono text-muted-foreground' : ''}`}>{item.alt}</p>
                    {isPicked ? <p className="mt-0.5 text-xs font-semibold text-primary">{pt('secildi')}</p> : null}
                  </div>
                </button>
              )
            })}
          </div>
        ) : null}
      </DialogContent>
    </Dialog>
  )
}

export default function MediaPicker({ value, onChange, inputId = 'asset_url' }: { value: string; onChange: (value: string) => void; inputId?: string }) {
  const [dialogOpen, setDialogOpen] = useState(false)
  const preview = value.trim() !== '' ? mediaUrl(value) : null
  const [previewFailed, setPreviewFailed] = useState(false)
  useEffect(() => { setPreviewFailed(false) }, [preview])
  const previewAlt = value

  return (
    <div className="space-y-3">
      {preview && !previewFailed ? (
        <img
          src={preview}
          alt={previewAlt}
          className="max-h-40 w-full rounded-md border border-border bg-muted object-contain"
          onError={() => setPreviewFailed(true)}
        />
      ) : preview ? (
        <div className="flex h-24 w-full items-center justify-center gap-2 rounded-md border border-dashed border-border bg-muted/40 text-xs text-muted-foreground">
          <ImageIcon className="size-4" aria-hidden="true" />
          {pt('gorsel_yuklenemedi')}
        </div>
      ) : null}
      <div className="flex gap-2">
        <Input
          id={inputId}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          placeholder={pt("uploads_dogrudan_yol_veya_medyadan_secin")}
        />
        <Button type="button" variant="outline" size="icon" className="shrink-0" aria-label={pt("medyadan_sec")} title={pt("medyadan_sec")} onClick={() => setDialogOpen(true)}>
          <ImageIcon aria-hidden="true" />
        </Button>
      </div>
      <MediaDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        value={value}
        onPick={(picked) => { onChange(picked); setDialogOpen(false) }}
      />
    </div>
  )
}