import { useEffect, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Copy, ExternalLink, FileUp, ImageIcon } from 'lucide-react'
import { api } from '@/lib/api/client'
import { copyText } from '@/lib/clipboard'
import type { ThemeAsset } from '@/lib/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { toast } from 'sonner'
import { pt } from '@/lib/i18n'

export function ThemeAssetDialog({ item, onClose }: { item: ThemeAsset | null; onClose: () => void }) {
  const [broken, setBroken] = useState(false)
  useEffect(() => { setBroken(false) }, [item?.path])
  const client = useQueryClient()
  const importAsset = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; id: number; filename: string }>('media_import.php', { path }),
    onSuccess: () => { toast.success(pt('gorsel_kutuphaneye_aktarildi_artik_duzen')); void client.invalidateQueries({ queryKey: ['media'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  const importable = item ? /\.(png|jpe?g|webp|gif)$/i.test(item.path) : false
  function openChange(open: boolean): void { if (!open) onClose() }
  async function copyPath(): Promise<void> {
    if (!item) return
    const ok = await copyText(item.path)
    if (ok) toast.success(pt('yol_kopyalandi') + item.path)
    else toast.error(pt('kopyalanamadi_yolu_elle_secip_kopyalayin'))
  }
  return (
    <Dialog open={Boolean(item)} onOpenChange={openChange}>
      <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg">
        <DialogHeader><DialogTitle>{pt('tema_gorseli')}</DialogTitle></DialogHeader>
        {item ? (
          <div className="space-y-4">
            {broken ? <div className="flex min-h-48 flex-col items-center justify-center gap-2 rounded-md bg-muted p-6 text-center"><ImageIcon className="size-8 text-muted-foreground" aria-hidden="true" /><p className="text-sm text-muted-foreground">{pt('gorsel_sunucuda_bulunamadi_sayfayi_yenil')}</p></div>
              : <img className="max-h-72 w-full rounded-md bg-muted object-contain" src={item.url} alt={item.path} onError={() => setBroken(true)} />}
            <div className="space-y-2"><Label>{pt('dosya_yolu_salt_okunur_sablonlarda_bu_yo')}</Label><p className="break-all rounded-md border border-border bg-muted/50 p-2 font-mono text-xs">{item.path}</p>{typeof item.size_kb === 'number' ? <p className="text-xs text-muted-foreground">{item.size_kb} KB</p> : null}{item && !importable ? <p className="text-xs text-muted-foreground">{pt('ico_bicimi_kutuphaneye_aktarilamaz_site')}</p> : null}</div>
          </div>
        ) : null}
        <DialogFooter className="flex-nowrap gap-2 sm:justify-between">
          {item ? <Button variant="outline" size="sm" className="shrink-0" asChild><a href={item.url} target="_blank" rel="noreferrer"><ExternalLink aria-hidden="true" />{pt('yeni_sekmede_ac')}</a></Button> : null}
          <Button variant="outline" size="sm" className="shrink-0" disabled={!item || !importable || importAsset.isPending} onClick={() => { if (item) importAsset.mutate(item.path) }} title={importable ? pt('kutuphaneye_kopyala_kopya_duzenlenebilir') : pt('yalnizca_png_jpg_webp_gif_aktarilabilir')}><FileUp aria-hidden="true" />{importAsset.isPending ? pt('aktariliyor') : pt('kutuphaneye_aktar')}</Button>
          <Button size="sm" className="shrink-0" onClick={() => void copyPath()}><Copy aria-hidden="true" />{pt('yolu_kopyala')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
