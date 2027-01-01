import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { Eye, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { pt } from '@/lib/i18n'
import { FieldEditor } from './field-editor'
import { defaultField, slugifyLabel, type FormField, type FormRow } from './form-utils'
import { PreviewField } from './preview-field'

export function BuilderDialog({ item, onClose, onSaved }: { item: FormRow | 'new'; onClose: () => void; onSaved: () => void }) {
  const isNew = item === 'new'
  const [name, setName] = useState(isNew ? '' : item.name)
  const [slug, setSlug] = useState(isNew ? '' : item.slug)
  const [slugTouched, setSlugTouched] = useState(!isNew)
  const [fields, setFields] = useState<FormField[]>(() => {
    if (!isNew && Array.isArray(item.fields) && item.fields.length) return item.fields
    return [defaultField(0)]
  })
  const [preview, setPreview] = useState(false)
  const [activeIndex, setActiveIndex] = useState<number | null>(0)
  const save = useMutation({
    mutationFn: () => api.post('forms.php', { action: 'save', id: isNew ? undefined : (item as FormRow).id, name, slug, fields }),
    onSuccess: () => { toast.success(isNew ? pt('form_olusturuldu') : pt('form_guncellendi')); onClose(); onSaved() },
    onError: (error: Error) => toast.error(error.message),
  })
  const setField = (index: number, patch: Partial<FormField>) => setFields((list) => list.map((f, i) => (i === index ? { ...f, ...patch } : f)))
  const valid = name.trim() !== '' && /^[a-z0-9-]{1,80}$/.test(slug) && fields.length > 0 && fields.length <= 20

  function move(index: number, dir: -1 | 1) {
    const target = index + dir
    if (target < 0 || target >= fields.length) return
    const next = [...fields]; [next[index], next[target]] = [next[target], next[index]]
    setFields(next); setActiveIndex(target)
  }
  function duplicate(index: number) {
    if (fields.length >= 20) return
    const dup = { ...fields[index], key: `${fields[index].key}_copy` }
    const next = [...fields]; next.splice(index + 1, 0, dup); setFields(next); setActiveIndex(index + 1)
  }

  function appendField() {
    if (fields.length >= 20) return
    setFields((list) => [...list, defaultField(list.length)]); setActiveIndex(fields.length)
  }

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent className="flex h-[600px] max-h-[calc(100svh-2rem)] flex-col p-0 sm:max-w-[900px]">
        <DialogHeader className="px-6 pt-6 pb-2">
          <DialogTitle>{isNew ? pt('form_olustur') : pt('formu_duzenle')}</DialogTitle>
          <DialogDescription>{fields.length} alan · taşı butonlarıyla sıralayın.</DialogDescription>
        </DialogHeader>
        <div className="flex-1 overflow-y-auto px-6 pb-2">
          <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="form-name">{pt('form_adi')}</Label>
                <Input id="form-name" value={name} onChange={(event) => { setName(event.target.value); if (!slugTouched) setSlug(slugifyLabel(event.target.value)) }} placeholder={pt("orn_iletisim_formu")} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="form-slug">{pt('adres_slug')}</Label>
                <Input id="form-slug" value={slug} onChange={(event) => { setSlug(event.target.value.toLocaleLowerCase('tr').replace(/[^a-z0-9-]/g, '')); setSlugTouched(true) }} className="font-mono text-xs" placeholder="iletisim-formu" />
              </div>
            </div>
            <div className="space-y-3">
              <div className="flex items-center justify-between"><Label className="mb-0">Alanlar ({fields.length}/20)</Label>{fields.length > 1 ? <span className="text-xs text-muted-foreground">{pt('duzenlemek_icin_basliga_tiklayin')}</span> : null}</div>
              <div className="space-y-2">{fields.map((f, i) => <FieldEditor key={`${f.key}-${i}`} field={f} index={i} total={fields.length} active={activeIndex === i} setActive={(a) => setActiveIndex(a ? i : null)} onChange={(patch) => setField(i, patch)} onMove={move} onDuplicate={duplicate} onRemove={(idx) => setFields(fields.filter((_, i) => i !== idx))} />)}</div>
              <button type="button" disabled={fields.length >= 20} onClick={appendField} className="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground transition-colors hover:border-primary hover:text-foreground disabled:cursor-not-allowed disabled:opacity-50"><Plus aria-hidden="true" className="size-4" />{pt('alan_ekle')}</button>
              {preview ? (
                <div className="rounded-xl border border-border bg-muted/10 p-6">
                  <div className="mx-auto max-w-lg space-y-4">
                    <h4 className="text-sm font-medium">{pt('onizleme')}</h4>
                    {fields.length === 0 ? <p className="text-sm text-muted-foreground">{pt('henuz_alan_yok')}</p> : (
                      <div className="space-y-4">{fields.map((f) => <PreviewField key={`preview-${f.key}`} field={f} />)}</div>
                    )}
                  </div>
                </div>
              ) : null}
            </div>
          </div>
        </div>
        <DialogFooter className="mx-0 mb-0 border-t border-border bg-muted/20 px-6 py-4">
          <Button variant="ghost" onClick={() => setPreview(!preview)} type="button"><Eye className="size-4" aria-hidden="true" />{preview ? pt('onizlemeyi_gizle') : pt('onizle')}</Button>
          <div className="flex-1" />
          <Button variant="outline" onClick={onClose}>{pt('vazgec')}</Button>
          <Button onClick={() => save.mutate()} disabled={!valid || save.isPending}>{save.isPending ? 'Kaydediliyor...' : pt('kaydet')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
