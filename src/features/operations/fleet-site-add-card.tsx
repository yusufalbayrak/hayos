import { Plus } from 'lucide-react'
import { pt } from '@/lib/i18n'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'

type FleetSiteForm = { name: string; url: string; panel_url: string; key: string }

type FleetSiteAddCardProps = {
  form: FleetSiteForm
  setForm: (updater: (prev: FleetSiteForm) => FleetSiteForm) => void
  add: { isPending: boolean; mutate: () => void }
}

export function FleetSiteAddCard({ form, setForm, add }: FleetSiteAddCardProps) {
  return (
    <Card className="shadow-none">
      <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Plus className="h-4 w-4" /> {pt('fl_add_site')}</CardTitle></CardHeader>
      <CardContent>
        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
          <label className="text-xs text-muted-foreground" htmlFor="fleet-site-name">{pt('fl_site_name')}
            <Input id="fleet-site-name" className="mt-1" placeholder={pt('fl_site_name_ph')} value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} />
          </label>
          <label className="text-xs text-muted-foreground" htmlFor="fleet-site-url">{pt('fl_site_url')}
            <Input id="fleet-site-url" className="mt-1" placeholder="https://ornek.com" value={form.url} onChange={(e) => setForm((f) => ({ ...f, url: e.target.value }))} />
          </label>
          <label className="text-xs text-muted-foreground" htmlFor="fleet-panel-url">{pt('fl_panel_url')}
            <Input id="fleet-panel-url" className="mt-1" placeholder="https://panel.ornek.com" value={form.panel_url} onChange={(e) => setForm((f) => ({ ...f, panel_url: e.target.value }))} />
          </label>
          <label className="text-xs text-muted-foreground" htmlFor="fleet-site-key">{pt('fl_key')}
            <Input id="fleet-site-key" type="password" autoComplete="off" className="mt-1" placeholder={pt('fl_key_ph2')} value={form.key} onChange={(e) => setForm((f) => ({ ...f, key: e.target.value }))} />
          </label>
        </div>
        <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
          <p className="text-xs text-muted-foreground">{pt('fl_add_tip')}</p>
          <Button size="sm" onClick={() => add.mutate()} disabled={add.isPending || form.name.trim() === '' || form.url.trim() === '' || form.key.trim().length < 16}>{add.isPending ? pt('fl_adding') : pt('fl_add_site')}</Button>
        </div>
      </CardContent>
    </Card>
  )
}
