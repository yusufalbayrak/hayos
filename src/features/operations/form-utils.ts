import { pt } from '@/lib/i18n'

export type FormField = {
  key: string
  label: string
  type: 'text' | 'email' | 'phone' | 'number' | 'date' | 'url' | 'textarea' | 'select' | 'radio' | 'checkbox' | 'file'
  required: boolean
  placeholder?: string
  helpText?: string
  min?: number
  max?: number
  options?: string[]
}

export type FormRow = { id: number; name: string; slug: string; created_at: string; subs: number; fields?: FormField[] }
export type Submission = { id: number; data: Record<string, string | string[]>; is_read: number; created_at: string }

export const FIELD_TYPES: { value: FormField['type']; label: string }[] = [
  { value: 'text', label: 'Metin' },
  { value: 'email', label: 'E-posta' },
  { value: 'phone', label: 'Telefon' },
  { value: 'number', label: pt('sayi') },
  { value: 'date', label: pt('tarih') },
  { value: 'url', label: pt('baglanti') },
  { value: 'textarea', label: pt('cok_satirli_metin') },
  { value: 'select', label: pt('acilir_liste') },
  { value: 'radio', label: pt('tek_secim_radio') },
  { value: 'checkbox', label: pt('fld_checkbox') },
  { value: 'file', label: pt('dosya_yukleme') },
]

export function slugifyLabel(label: string): string {
  return label.toLocaleLowerCase('tr').replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ş/g, 's').replace(/ı/g, 'i').replace(/ö/g, 'o').replace(/ç/g, 'c').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80)
}

export function defaultField(index: number): FormField {
  return { key: `alan${index + 1}`, label: '', type: 'text', required: false }
}
