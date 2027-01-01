import { Copy, Network } from 'lucide-react'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

type FleetConnectCardProps = {
  config: { site_key: string; endpoint: string; domain: string }
  copy: (value: string, label: string) => Promise<void>
  rotate: { isPending: boolean; mutate: () => void }
}

export function FleetConnectCard({ config, copy, rotate }: FleetConnectCardProps) {
  return (
      <details className="rounded-xl border border-border px-4 py-3">
        <summary className="flex cursor-pointer items-center gap-2 text-sm font-medium"><Network className="h-4 w-4" /> Bu siteyi başka bir panele bağla</summary>
        <div className="mt-3 space-y-3">
          <div className="grid gap-2">
            <label htmlFor="fleet-endpoint" className="text-sm font-medium">Bağlantı adresi</label>
            <div className="flex flex-wrap gap-2">
              <Input id="fleet-endpoint" readOnly value={config.endpoint || 'Alan adı ayarlanınca oluşur'} className="max-w-xl font-mono text-xs" />
              {config.endpoint ? <Button size="sm" variant="outline" onClick={() => void copy(config.endpoint, 'Bağlantı adresi')} aria-label="Bağlantı adresini kopyala"><Copy className="mr-1 h-4 w-4" /> Kopyala</Button> : null}
            </div>
          </div>
          <div className="grid gap-2">
            <label htmlFor="fleet-key" className="text-sm font-medium">Fleet anahtarı {config.site_key ? null : <span className="ml-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] text-amber-700 dark:text-amber-300">Henüz üretilmedi</span>}</label>
            <div className="flex flex-wrap gap-2">
              <Input id="fleet-key" readOnly value={config.site_key} placeholder="Anahtar üretmek için sağdaki düğmeyi kullanın" className="max-w-xl font-mono text-xs" />
              {config.site_key ? <Button size="sm" variant="outline" onClick={() => void copy(config.site_key, 'Fleet anahtarı')} aria-label="Fleet anahtarını kopyala"><Copy className="mr-1 h-4 w-4" /> Kopyala</Button> : null}
              <AlertDialog>
                <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={rotate.isPending}>{config.site_key ? 'Anahtarı yenile' : 'Anahtar üret'}</Button></AlertDialogTrigger>
                <AlertDialogContent>
                  <AlertDialogHeader>
                    <AlertDialogTitle>{config.site_key ? 'Fleet anahtarı yenilensin mi?' : 'Fleet anahtarı üretilsin mi?'}</AlertDialogTitle>
                    <AlertDialogDescription>{config.site_key ? 'Eski anahtarı kullanan paneller artık bu siteyi yoklayamaz; karşı panelde yeni anahtarı girmeniz gerekir.' : 'Bu siteyi başka bir HayOS paneline eklemek için üretilen anahtarı karşı panele girin.'}</AlertDialogDescription>
                  </AlertDialogHeader>
                  <AlertDialogFooter><AlertDialogCancel>Vazgeç</AlertDialogCancel><AlertDialogAction onClick={() => rotate.mutate()}>{config.site_key ? 'Yenile' : 'Üret'}</AlertDialogAction></AlertDialogFooter>
                </AlertDialogContent>
              </AlertDialog>
            </div>
            <p className="text-xs text-muted-foreground">Başka bir panelin Fleet ekranında bu adresi ve anahtarı girin. Anahtar yalnız burada görünür; karşı panelde şifreli saklanır.</p>
          </div>
        </div>
      </details>
  )
}
