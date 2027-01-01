import { Copy, Network } from 'lucide-react'
import { pt } from '@/lib/i18n'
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
        <summary className="flex cursor-pointer items-center gap-2 text-sm font-medium"><Network className="h-4 w-4" /> {pt('fl_connect_title')}</summary>
        <div className="mt-3 space-y-3">
          <div className="grid gap-2">
            <label htmlFor="fleet-endpoint" className="text-sm font-medium">{pt('fl_endpoint')}</label>
            <div className="flex flex-wrap gap-2">
              <Input id="fleet-endpoint" readOnly value={config.endpoint || pt('fl_endpoint_empty')} className="max-w-xl font-mono text-xs" />
              {config.endpoint ? <Button size="sm" variant="outline" onClick={() => void copy(config.endpoint, pt('fl_endpoint'))} aria-label={pt('fl_copy_endpoint_aria')}><Copy className="mr-1 h-4 w-4" /> {pt('fl_copy')}</Button> : null}
            </div>
          </div>
          <div className="grid gap-2">
            <label htmlFor="fleet-key" className="text-sm font-medium">{pt('fl_key')} {config.site_key ? null : <span className="ml-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[11px] text-amber-700 dark:text-amber-300">{pt('fl_key_not_generated')}</span>}</label>
            <div className="flex flex-wrap gap-2">
              <Input id="fleet-key" readOnly value={config.site_key} placeholder={pt('fl_key_ph')} className="max-w-xl font-mono text-xs" />
              {config.site_key ? <Button size="sm" variant="outline" onClick={() => void copy(config.site_key, pt('fl_key'))} aria-label={pt('fl_copy_key_aria')}><Copy className="mr-1 h-4 w-4" /> {pt('fl_copy')}</Button> : null}
              <AlertDialog>
                <AlertDialogTrigger asChild><Button size="sm" variant="outline" disabled={rotate.isPending}>{config.site_key ? pt('fl_rotate_key') : pt('fl_generate_key')}</Button></AlertDialogTrigger>
                <AlertDialogContent>
                  <AlertDialogHeader>
                    <AlertDialogTitle>{config.site_key ? pt('fl_rotate_q') : pt('fl_generate_q')}</AlertDialogTitle>
                    <AlertDialogDescription>{config.site_key ? pt('fl_rotate_desc') : pt('fl_generate_desc')}</AlertDialogDescription>
                  </AlertDialogHeader>
                  <AlertDialogFooter><AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel><AlertDialogAction onClick={() => rotate.mutate()}>{config.site_key ? pt('yenile') : pt('fl_generate')}</AlertDialogAction></AlertDialogFooter>
                </AlertDialogContent>
              </AlertDialog>
            </div>
            <p className="text-xs text-muted-foreground">{pt('fl_connect_tip')}</p>
          </div>
        </div>
      </details>
  )
}
