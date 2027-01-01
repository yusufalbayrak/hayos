import { ChevronDown, ChevronUp, Copy, GripVertical, Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { pt } from '@/lib/i18n'
import { FIELD_TYPES, slugifyLabel, type FormField } from './form-utils'
import { OptionsEditor } from './options-editor'

export function FieldEditor({ field, index, total, active, setActive, onChange, onMove, onDuplicate, onRemove }: {
  field: FormField; index: number; total: number; active: boolean
  setActive: (v: boolean) => void
  onChange: (patch: Partial<FormField>) => void
  onMove: (index: number, dir: -1 | 1) => void
  onDuplicate: (index: number) => void
  onRemove: (index: number) => void
}) {
  const hasOptions = field.type === 'select' || field.type === 'radio'
  const typeLabel = FIELD_TYPES.find((t) => t.value === field.type)?.label ?? field.type
  const hasLength = field.type === 'text' || field.type === 'textarea' || field.type === 'number'
  const isBoolean = field.type === 'checkbox'
  return (
    <div className={`rounded-xl border transition-colors ${active ? 'border-border bg-card' : 'border-border/50 bg-card/30 hover:border-border'}`}>
      <div role="button" tabIndex={0} aria-expanded={active} aria-label={pt('alan_etiket_sayi', { sayi: index + 1, etiket: field.label || pt('adsiz_alan') })} onClick={() => setActive(!active)} onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); setActive(!active) } }} className={`flex cursor-pointer items-center gap-3 bg-muted/10 px-4 py-3 ${active ? 'rounded-t-xl border-b border-border/50' : 'rounded-xl'}`}>
        <GripVertical className="size-4 shrink-0 cursor-grab text-muted-foreground" />
        <span className="w-6 shrink-0 text-center font-mono text-xs text-muted-foreground">{index + 1}</span>
        {active ? (
          <Input className="h-9 min-w-0 flex-1 font-medium" value={field.label} onChange={(e) => { const label = e.target.value; onChange({ label, key: slugifyLabel(label).replace(/-/g, '_').slice(0, 32) || `alan${index + 1}` }) }} placeholder={pt("alan_adi_orn_ad_soyad")} onClick={(e) => e.stopPropagation()} />
        ) : (
          <span className="min-w-0 flex-1 truncate text-sm"><span className="font-medium">{field.label || pt('adsiz_alan')}</span><span className="text-muted-foreground"> · {typeLabel} · {field.key}{field.required ? ' · Zorunlu' : ''}</span></span>
        )}
        <div className="flex shrink-0 items-center gap-1">
          <Button variant="ghost" size="icon" className="size-7" disabled={index === 0} onClick={(e) => { e.stopPropagation(); onMove(index, -1) }} aria-label={pt("yukari_tasi")}><ChevronUp className="size-3.5" /></Button>
          <Button variant="ghost" size="icon" className="size-7" disabled={index === total - 1} onClick={(e) => { e.stopPropagation(); onMove(index, 1) }} aria-label={pt("asagi_tasi")}><ChevronDown className="size-3.5" /></Button>
          <Button variant="ghost" size="icon" className="size-7" onClick={(e) => { e.stopPropagation(); onDuplicate(index) }} aria-label={pt("kopyala")}><Copy className="size-3.5" /></Button>
          <Button variant="ghost" size="icon" className="size-7 text-destructive hover:text-destructive" onClick={(e) => { e.stopPropagation(); onRemove(index) }} aria-label={pt("sil")}><Trash2 className="size-3.5" /></Button>
        </div>
      </div>
      {active ? <div className="p-4 space-y-3">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <div className="min-w-0 space-y-1.5">
                <Label className="text-xs text-muted-foreground">{pt('alan_tipi')}</Label>
                <Select value={field.type} onValueChange={(v) => onChange({ type: v as FormField['type'] })}>
                  <SelectTrigger><SelectValue /></SelectTrigger>
                  <SelectContent>{FIELD_TYPES.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}</SelectContent>
                </Select>
              </div>
              <div className="min-w-0 space-y-1.5">
                <Label className="text-xs text-muted-foreground">{pt('anahtar_key')}</Label>
                <Input className="font-mono text-sm" value={field.key} onChange={(e) => onChange({ key: e.target.value.replace(/[^a-z0-9_]/g, '').slice(0, 32) })} placeholder="ornek_alan" />
              </div>
              {!isBoolean ? (
                <div className="min-w-0 space-y-1.5">
                  <Label className="text-xs text-muted-foreground">Placeholder</Label>
                  <Input value={field.placeholder ?? ''} onChange={(e) => onChange({ placeholder: e.target.value.slice(0, 120) })} placeholder={pt("gorunen_ipucu")} />
                </div>
              ) : null}
              <div className="min-w-0 space-y-1.5">
                <Label className="text-xs text-muted-foreground">{pt('yardim_metni')}</Label>
                <Input value={field.helpText ?? ''} onChange={(e) => onChange({ helpText: e.target.value.slice(0, 200) })} placeholder={pt("aciklama")} />
              </div>
            </div>
        {hasLength ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div className="min-w-0 space-y-1.5">
              <Label className="text-xs text-muted-foreground">{field.type === 'number' ? pt('min_deger') : 'Min. karakter'}</Label>
              <Input type="number" value={field.min ?? ''} onChange={(e) => onChange({ min: e.target.value ? Number(e.target.value) : undefined })} placeholder="3" />
            </div>
            <div className="min-w-0 space-y-1.5">
              <Label className="text-xs text-muted-foreground">{field.type === 'number' ? pt('maks_deger') : 'Maks. karakter'}</Label>
              <Input type="number" value={field.max ?? ''} onChange={(e) => onChange({ max: e.target.value ? Number(e.target.value) : undefined })} placeholder="100" />
            </div>
            <div className="flex items-end pb-2 sm:col-span-2 lg:col-span-2">
              <label className="flex cursor-pointer items-center gap-2 text-sm select-none" onClick={(e) => e.stopPropagation()}>
                <Checkbox checked={field.required} onCheckedChange={(v) => onChange({ required: !!v })} />
                <span>{pt('zorunlu')}</span>
              </label>
            </div>
          </div>
        ) : (
          <div className="flex items-center">
            <label className="flex items-center gap-2 text-sm cursor-pointer select-none" onClick={(e) => e.stopPropagation()}>
              <Checkbox checked={field.required} onCheckedChange={(v) => onChange({ required: !!v })} />
              <span>{pt('zorunlu')}</span>
            </label>
          </div>
        )}
        {hasOptions ? <OptionsEditor options={field.options ?? []} onChange={(opts) => onChange({ options: opts })} /> : null}
      </div> : null}
    </div>
  )
}
