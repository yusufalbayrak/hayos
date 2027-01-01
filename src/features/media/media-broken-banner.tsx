import { Button } from '@/components/ui/button'
import { pt } from '@/lib/i18n'
import type { MediaRow } from '@/lib/api/types'

type MediaBrokenBannerProps = {
  brokenList: string[]
  allMedia: MediaRow[]
  restoreBroken: { isPending: boolean; mutate: (path: string) => void }
  removeMedia: { mutate: (id: number) => void }
}

export function MediaBrokenBanner({ brokenList, allMedia, restoreBroken, removeMedia }: MediaBrokenBannerProps) {
  if (brokenList.length === 0) return null
  return (
              <div className="mt-5 rounded-lg border border-amber-500/40 bg-amber-500/10 p-3" role="alert">
                <p className="text-sm font-medium">Dosyası bulunamayan {brokenList.length} kayıt var.</p>
                <ul className="mt-2 space-y-1.5">
                  {brokenList.map((name) => {
                    const row = allMedia.find((m) => m.filename === name)
                    return (
                      <li key={name} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className="font-mono text-xs">{name}</span>
                        <span className="flex flex-wrap gap-2">
                          {row?.theme_path ? <Button variant="outline" size="sm" disabled={restoreBroken.isPending} onClick={() => restoreBroken.mutate(row.theme_path ?? '')}>{pt('temadan_geri_yukle')}</Button> : null}
                          {row ? <Button variant="ghost" size="sm" onClick={() => removeMedia.mutate(row.id)}>{pt('kaydi_sil')}</Button> : null}
                        </span>
                      </li>
                    )
                  })}
                </ul>
              </div>
  )
}
