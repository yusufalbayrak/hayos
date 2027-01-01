import { ImageIcon } from 'lucide-react'
import { pt } from '@/lib/i18n'
import type { ThemeAsset } from '@/lib/api/types'

type MediaThemeAssetsProps = {
  themeAssets: ThemeAsset[]
  setThemeSelected: (item: ThemeAsset | null) => void
}

export function MediaThemeAssets({ themeAssets, setThemeSelected }: MediaThemeAssetsProps) {
  if (themeAssets.length === 0) return null
  return (
              <section aria-label={pt("tema_gorselleri")} className="mt-8">
                <h2 className="text-sm font-semibold">{pt('tema_gorselleri')}<span className="font-normal text-muted-foreground">{pt('tema_gorsel_aciklama', { sayi: themeAssets.length })}</span></h2>
                <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                  {themeAssets.map((item) => (
                    <button key={item.path} type="button" title={pt('onizleme_acilir_yol', { yol: item.path })} onClick={() => setThemeSelected(item)} className="group overflow-hidden rounded-lg border border-dashed border-border bg-card text-left outline-none transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-ring">
                      <div className="flex aspect-square items-center justify-center bg-muted"><img className="size-full object-cover" src={item.url} alt={item.path} loading="lazy" onError={(event) => { event.currentTarget.hidden = true }} /><ImageIcon className="size-6 text-muted-foreground group-has-[img:not([hidden])]:hidden" aria-hidden="true" /></div>
                      <div className="p-2"><p className="truncate font-mono text-xs text-muted-foreground">{item.path}</p></div>
                    </button>
                  ))}
                </div>
              </section>
  )
}
