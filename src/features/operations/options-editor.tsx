import { Plus, Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { pt } from '@/lib/i18n'

export function OptionsEditor({ options, onChange }: { options: string[]; onChange: (opts: string[]) => void }) {
  return (
    <div className="space-y-2" onClick={(e) => e.stopPropagation()}>
      <Label>{pt('secenekler')}<span className="text-muted-foreground">(min 2 · max 20)</span></Label>
      {options.map((opt, i) => (
        <div key={i} className="flex gap-2">
          <Input className="text-sm" value={opt} onChange={(e) => { const next = [...options]; next[i] = e.target.value; onChange(next) }} placeholder={pt('secenek_sayi', { sayi: i + 1 })} />
          <Button variant="ghost" size="icon" className="size-8 text-destructive shrink-0" disabled={options.length <= 2} onClick={() => onChange(options.filter((_, idx) => idx !== i))}><Trash2 className="size-3" /></Button>
        </div>
      ))}
      <Button variant="outline" size="sm" disabled={options.length >= 20} onClick={() => onChange([...options, ''])}><Plus className="size-3" />{pt('secenek_ekle')}</Button>
    </div>
  )
}
