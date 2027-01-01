import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { ChevronDown, Pencil } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem } from '@/components/ui/command'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import MediaPicker from '@/components/shared/media-picker'
import { pt } from '@/lib/i18n'
import type { Register, Settings } from './settings-schema'

export function Field({ label, id, error, children }: { label: string; id: string; error?: string; children: React.ReactNode }) {
  return <div className="space-y-2"><Label htmlFor={id}>{label}</Label>{children}{error ? <p role="alert" className="text-sm text-destructive">{error}</p> : null}</div>
}
export function FormInput({ label, id, error, register, type = 'text', placeholder }: { label: string; id: string; error?: string; register: Register; type?: string; placeholder?: string }) {
  return <Field label={label} id={id} error={error}><Input id={id} type={type} placeholder={placeholder} {...register} aria-invalid={Boolean(error)} /></Field>
}
export function SocialLink({ label, id, error, register, placeholder }: { label: string; id: string; error?: string; register: Register; placeholder?: string }) {
  return <Field label={label} id={id} error={error}><Input id={id} type="url" placeholder={placeholder ?? 'https://…'} {...register} aria-invalid={Boolean(error)} /></Field>
}
export function FormSelect({ label, form, name, options, mapValue, mapChange }: { label: string; form: ReturnType<typeof useForm<Settings>>; name: keyof Settings; options: Array<{ value: string; label: string }>; mapValue?: (value: string) => string; mapChange?: (value: string) => string }) {
  const register = form.register(name)
  return <div className="space-y-2"><Label>{label}</Label><select
    aria-label={label}
    className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
    {...register}
    onChange={(event) => {
      const value = mapChange ? mapChange(event.target.value) : event.target.value
      form.setValue(name, value as never, { shouldDirty: true, shouldValidate: true })
    }}
  >{options.map((option) => <option key={option.value} value={mapValue ? mapValue(option.value) : option.value}>{option.label}</option>)}</select></div>
}
export function TimezoneField({ form, timezones }: { form: ReturnType<typeof useForm<Settings>>; timezones: string[] }) {
  return <div className="space-y-2"><Label>{pt('saat_dilimi')}</Label><Select value={form.watch('timezone') || 'Europe/Istanbul'} onValueChange={(value) => form.setValue('timezone', value, { shouldDirty: true, shouldValidate: true })}><SelectTrigger aria-label={pt('saat_dilimi')} className="h-9 w-full"><SelectValue /></SelectTrigger><SelectContent className="max-h-[600px]! w-[200px]">{timezones.map((zone) => <SelectItem key={zone} value={zone}>{zone}</SelectItem>)}</SelectContent></Select></div>
}
export function FeatureField({ label, description, checked, onChange }: { label: string; description?: string; checked: boolean; onChange: (value: boolean) => void }) {
  return <div className="flex items-center justify-between gap-4 rounded-lg border border-border p-3"><div><Label>{label}</Label>{description ? <p className="text-xs text-muted-foreground">{description}</p> : null}</div><Switch checked={checked} onCheckedChange={onChange} aria-label={label} /></div>
}
export function AssetField({ label, id, value, onChange }: { label: string; id: string; value: string; onChange: (value: string) => void }) {
  return <Field label={label} id={id}><MediaPicker inputId={id} value={value} onChange={onChange} /></Field>
}

export function StaticPageField({ label, purpose, form, allPages, assignedPages, emptyLabel }: { label: string; purpose: string; form: ReturnType<typeof useForm<Settings>>; allPages: Array<{ id: number; title: string; slug: string }>; assignedPages: Record<string, { id: number; title: string; slug: string; status: string } | null>; emptyLabel?: string }) {
  const fieldKey = `static_page_${purpose}` as keyof Settings
  const currentId = form.watch(fieldKey) as string
  const assignedPage = assignedPages[purpose]
  const [open, setOpen] = useState(false)
  const [search, setSearch] = useState('')

  const options = allPages.filter((p) => p.id === Number(currentId) || !Object.entries(assignedPages).some(([k, v]) => k !== purpose && v && v.id === p.id))
  const filtered = search
    ? options.filter((p) => (p.title || p.slug).toLocaleLowerCase('tr').includes(search.toLocaleLowerCase('tr')))
    : options
  // Secili sayfa dogrudan duzenlenebilmeli (ozellikle anasayfa): Sayfalar
  // listesinde aramaya gerek birakmaz. Yeni sekmede acilir; boylece
  // kaydedilmemis ayar degisiklikleri kaybolmaz.
  const editId = Number(currentId) > 0 && options.some((p) => p.id === Number(currentId)) ? Number(currentId) : 0

  return (
    <div className="space-y-1">
    <div className="flex flex-wrap items-center gap-3 rounded-lg border border-border p-3 sm:flex-nowrap">
      <Label className="w-full text-sm font-medium sm:w-32 sm:shrink-0 sm:truncate">{label}</Label>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <Button variant="outline" role="combobox" aria-label={label} aria-expanded={open} className="flex-1 justify-between font-normal min-w-0">
            <span className="truncate">{currentId ? (options.find((p) => p.id === Number(currentId))?.title || pt('sayfa_bulunamadi_2')) : (emptyLabel ?? pt('sayfa_secin'))}</span>
            <ChevronDown className="ml-2 size-4 shrink-0 opacity-50" />
          </Button>
        </PopoverTrigger>
        <PopoverContent className="w-[290px] p-0" align="start">
          <Command shouldFilter={false}>
            <CommandInput placeholder="Sayfa ara..." value={search} onValueChange={setSearch} />
            <CommandEmpty>{pt('sayfa_bulunamadi')}</CommandEmpty>
            <CommandGroup className="max-h-[400px] overflow-y-auto">
              <CommandItem value="" onSelect={() => { form.setValue(fieldKey, '', { shouldDirty: true }); setOpen(false) }}>
                {emptyLabel ?? pt('atanmadi')}
              </CommandItem>
              {filtered.map((p) => (
                <CommandItem key={p.id} value={String(p.id)} onSelect={() => { form.setValue(fieldKey, String(p.id), { shouldDirty: true }); setOpen(false) }}>
                  {p.title || p.slug}
                </CommandItem>
              ))}
            </CommandGroup>
          </Command>
        </PopoverContent>
      </Popover>
      {editId > 0 ? (
        <Button variant="outline" size="sm" asChild className="shrink-0" title={pt('duzenle')}>
          <a href={`#/pages/${editId}`} target="_blank" rel="noreferrer">
            <Pencil aria-hidden="true" />{pt('duzenle')}
          </a>
        </Button>
      ) : null}
      {assignedPage && !((form.formState.dirtyFields as Record<string, boolean>)[fieldKey]) ? (
        assignedPage.status !== 'published' ? <span className="text-xs text-amber-600 shrink-0">{assignedPage.status === 'draft' ? pt('taslak') : assignedPage.status}</span> : null
      ) : currentId && !((form.formState.dirtyFields as Record<string, boolean>)[fieldKey]) ? (
        <span className="text-xs text-destructive shrink-0">{pt('bulunamadi')}</span>
      ) : currentId ? (
        <span className="text-xs text-muted-foreground shrink-0">{pt('kaydedilmedi')}</span>
      ) : null}
    </div>
    {typeof form.formState.errors[fieldKey]?.message === 'string' ? <p role="alert" className="text-xs text-destructive">{form.formState.errors[fieldKey]?.message as string}</p> : null}
    </div>
  )
}
