import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { pt } from '@/lib/i18n'
import type { FormField } from './form-utils'

export function PreviewField({ field }: { field: FormField }) {
  const label = <Label className="text-sm">{field.label || pt('adsiz_alan')}{field.required ? <span className="text-destructive ml-0.5">*</span> : null}{field.helpText ? <span className="block text-xs text-muted-foreground font-normal mt-0.5">{field.helpText}</span> : null}</Label>
  if (field.type === 'select') return <div className="space-y-1">{label}<Select><SelectTrigger><SelectValue placeholder={field.placeholder ?? pt('secin')} /></SelectTrigger><SelectContent>{(field.options ?? []).filter((o) => o.trim()).map((o) => <SelectItem key={o} value={o}>{o}</SelectItem>)}</SelectContent></Select></div>
  if (field.type === 'radio') return <div className="space-y-1"><div className="text-sm">{field.label || pt('adsiz_alan')}{field.required ? <span className="text-destructive ml-0.5">*</span> : null}{field.helpText ? <span className="block text-xs text-muted-foreground font-normal mt-0.5">{field.helpText}</span> : null}</div><div className="flex flex-wrap gap-3 pl-1 pt-1">{(field.options ?? []).filter((o) => o.trim()).map((o) => <label key={o} className="flex items-center gap-1.5 text-sm"><Checkbox className="size-4 rounded-full" /><span>{o}</span></label>)}</div></div>
  if (field.type === 'checkbox') return <label className="flex items-start gap-2 text-sm"><Checkbox className="mt-0.5" /><span>{field.label || pt('adsiz_onay_kutusu')}{field.required ? <span className="text-destructive ml-0.5">*</span> : null}{field.helpText ? <span className="block text-xs text-muted-foreground font-normal mt-0.5">{field.helpText}</span> : null}</span></label>
  if (field.type === 'textarea') return <div className="space-y-1">{label}<Textarea placeholder={field.placeholder} rows={3} readOnly className="resize-none" /></div>
  if (field.type === 'file') return <div className="space-y-1">{label}<Input type="file" disabled /></div>
  const inputType = field.type === 'email' ? 'email' : field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : field.type === 'url' ? 'url' : field.type === 'phone' ? 'tel' : 'text'
  return <div className="space-y-1">{label}<Input type={inputType} placeholder={field.placeholder} readOnly /></div>
}
