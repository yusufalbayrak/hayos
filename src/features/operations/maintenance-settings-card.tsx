import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Wrench } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { toast } from 'sonner'
import { pt } from '@/lib/i18n'

type MaintState = { enabled: boolean; message: string }
export function MaintenanceSettingsCard() {
  const [enabled, setEnabled] = useState(false)
  const [message, setMessage] = useState('')
  const client = useQueryClient()
  const status = useQuery({
    queryKey: ['system-health'],
    queryFn: () => api.get<{ health: { maintenance?: MaintState } }>('sys_health.php').then((r) => r.health.maintenance),
  })
  useEffect(() => {
    if (status.data !== undefined) {
      setEnabled(status.data.enabled)
      setMessage(status.data.message)
    }
  }, [status.data])
  const save = useMutation({
    mutationFn: () => api.post('maintenance.php', { enabled, ...(message.trim() === '' ? {} : { message: message.trim() }) }),
    onSuccess: () => { toast.success(enabled ? pt('bakim_modu_acildi') : pt('bakim_modu_kapatildi')); void client.invalidateQueries({ queryKey: ['system-health'] }) },
    onError: (error: Error) => toast.error(error.message),
  })
  return (
    <Card className="shadow-none mt-[13px]">
      <CardHeader><CardTitle className="flex items-center gap-2"><Wrench aria-hidden="true" className="size-4" />{pt('bakim_modu')}</CardTitle></CardHeader>
      <CardContent className="grid gap-4 lg:grid-cols-2">
        <div className="space-y-3">
          <div className="flex items-center justify-between gap-4"><span className="text-sm text-muted-foreground">{enabled ? pt('acik') : pt('kapali')}</span><Switch checked={enabled} onCheckedChange={setEnabled} aria-label={pt('bakim_modu')} /></div>
          <div className="space-y-2"><Label htmlFor="maint-msg">{pt('bakim_notu')}</Label><Input id="maint-msg" value={message} onChange={(event) => setMessage(event.target.value)} maxLength={500} placeholder={pt('bakim_notu_placeholder')} autoComplete="off" disabled={!enabled} /></div>
          <Button onClick={() => save.mutate()} disabled={save.isPending}>{pt('kaydet')}</Button>
        </div>
        <p className="text-sm text-muted-foreground">{pt('bakim_modu_aciklamasi')}</p>
      </CardContent>
    </Card>
  )
}
