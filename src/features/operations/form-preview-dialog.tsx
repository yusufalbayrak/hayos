import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { pt } from '@/lib/i18n'
import type { FormRow } from './form-utils'
import { PreviewField } from './preview-field'

export function PreviewDialog({ form, onClose }: { form: FormRow; onClose: () => void }) {
  const fields = Array.isArray(form.fields) ? form.fields : []
  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{pt('form_onizleme')}: {form.name}</DialogTitle>
          <DialogDescription>
            {pt('form_onizleme_notu')} <code className="rounded bg-muted px-1 font-mono text-xs">[form={form.slug}]</code>
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          {fields.filter((f) => f.type !== 'file').map((field) => <PreviewField key={field.key} field={field} />)}
          {fields.some((f) => f.type === 'file') ? <p className="text-xs text-muted-foreground">{pt('dosya_alanlari_yayinda_gosterilmez')}</p> : null}
          <Button disabled>{pt('gonder')}</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
