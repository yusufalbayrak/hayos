// Paylasilmis tarih yardimcisi: ham "YYYY-MM-DD HH:MM:SS" degerini
// kisa Turkce tarih-saate cevirir; cozulemeyeni aynen geri doner.
//
// Ofset `+03:00` (TR) DB'nin yazdigi yerel saati dogru yorumlar. Burada
// `Z` (UTC) kullanan ikinci bir kopya vardi (theme-editor-page.tsx) ve ayni
// DB satiri iki ekranda 3 saat farkli gosteriliyordu; kopya kaldirildi.
import { getPanelLang } from './i18n'

/** Panel diline gore Intl locale: TR iken tr-TR, EN iken en-GB. */
export function panelLocale(): string {
  return getPanelLang() === 'en' ? 'en-GB' : 'tr-TR'
}

export function formatWhen(value: string): string {
  const date = new Date(value.endsWith('Z') || value.includes('T') ? value : value.replace(' ', 'T') + '+03:00')
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat(panelLocale(), { dateStyle: 'short', timeStyle: 'short' }).format(date)
}
