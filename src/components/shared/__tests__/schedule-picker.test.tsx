import { render, screen, fireEvent } from "@testing-library/react"
import { describe, test, expect, vi } from "vitest"
import "@testing-library/jest-dom/vitest"
import { SchedulePicker } from "../schedule-picker"
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'

// Bileşen "sonra yayınlanacak" ipucunu yalnızca hedef tarih gelecekteyse
// gösterir. Tarihi "now"dan türetiyoruz: sabit bir tarih, saat geçtiğinde
// testi kırıyordu (zaman bağımlı test tuzağı).
const pad = (n: number): string => String(n).padStart(2, '0')
const daysInMonth = (y: number, m: number): number => new Date(y, m + 1, 0).getDate()

function futureAt(daysAhead: number, hh: number, mm: number): Date {
  const d = new Date()
  d.setDate(d.getDate() + daysAhead)
  d.setHours(hh, mm, 0, 0)
  return d
}

const toValue = (d: Date, hh: number, mm: number): string =>
  `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(hh)}:${pad(mm)}`

// Bileşenle aynı biçimlendirici: "25 Mart 2030 14:30" gibi yerelleştirilmiş
// metin, dile göre değişir.
const summaryOf = (d: Date): string =>
  new Intl.DateTimeFormat(panelLocale(), {
    day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit',
  }).format(d)

const laterHint = (): string => {
  const [before, after] = pt('tarih_sonra_yayinlanacak').split('{tarih}')
  return (before.trim().length > after.trim().length ? before : after).trim()
}

describe("SchedulePicker", () => {
  test(pt("verilen_degeri_gun_ay_yil_saat_dakika_al"), () => {
    const when = futureAt(3, 14, 30)
    render(<SchedulePicker value={toValue(when, 14, 30)} onChange={() => {}} />)
    expect(screen.getByLabelText(pt("gun"))).toHaveValue(String(when.getDate()))
    expect(screen.getByLabelText(pt("yil"))).toHaveValue(String(when.getFullYear()))
    expect(screen.getByLabelText(pt("saat"))).toHaveValue("14")
    expect(screen.getByLabelText(pt("dakika"))).toHaveValue("30")
    expect(screen.getByText(new RegExp(summaryOf(when)))).toBeInTheDocument()
    expect(screen.getByText(new RegExp(summaryOf(when)))).toHaveAttribute(
      'title',
      expect.stringContaining(laterHint()),
    )
  })

  test(pt("gun_degisince_ayni_formatta_geri_yazar"), () => {
    const onChange = vi.fn()
    const when = futureAt(3, 14, 30)
    // Ayin son gunune denk gelirse bir gun geriye git; gun sayisi asilir.
    const isLast = when.getDate() === daysInMonth(when.getFullYear(), when.getMonth())
    const nextDay = isLast ? when.getDate() - 1 : when.getDate() + 1
    render(<SchedulePicker value={toValue(when, 14, 30)} onChange={onChange} />)
    fireEvent.change(screen.getByLabelText(pt("gun")), { target: { value: String(nextDay) } })
    expect(onChange).toHaveBeenCalledWith(
      `${when.getFullYear()}-${pad(when.getMonth() + 1)}-${pad(nextDay)}T14:30`,
    )
  })

  test(pt("gecmis_tarihta_ipucu_gosterilmez"), () => {
    // Bugunden 2 saat once: "sonra yayinlanacak" yazmamali (dogru davranis).
    const past = futureAt(0, 0, 0)
    past.setHours(past.getHours() - 2)
    render(<SchedulePicker value={toValue(past, past.getHours(), past.getMinutes())} onChange={() => {}} />)
    expect(screen.getByText(new RegExp(summaryOf(past)))).toBeInTheDocument()
    expect(screen.getByText(new RegExp(summaryOf(past)))).not.toHaveAttribute(
      'title',
      expect.stringContaining(laterHint()),
    )
  })

  test(pt("deger_yoksa_bugunu_ve_09_00_varsayar_kay"), () => {
    const today = new Date()
    render(<SchedulePicker value="" onChange={() => {}} />)
    expect(screen.getByLabelText(pt("gun"))).toHaveValue(String(today.getDate()))
    expect(screen.getByLabelText(pt("saat"))).toHaveValue("09")
    expect(screen.getByText(new RegExp(pt('bir_alani_degistirince_kaydedilir').replace(/[.*+?^${}()|[\]\\]/g, '\\$&')))).toBeInTheDocument()
  })

  // Regresyon: `draft` bir useState lazy initializer ile kuruluyordu, yani
  // YALNIZCA ilk mount'ta `value`'yu okuyordu. Sayfa yuklendiginde veya bir
  // revizyon geri yuklendiginde `value` degisiyordu ama ekranda eski tarih
  // kaliyordu; Kaydet'e basinca ESKI TARIH yaziliyordu.
  test(pt("disaridan_gelen_yeni_deger_ekrana_yansir"), () => {
    const first = futureAt(3, 14, 30)
    const second = futureAt(9, 8, 15)
    const { rerender } = render(
      <SchedulePicker value={toValue(first, 14, 30)} onChange={() => {}} />,
    )
    expect(screen.getByLabelText(pt("saat"))).toHaveValue("14")

    rerender(<SchedulePicker value={toValue(second, 8, 15)} onChange={() => {}} />)
    expect(screen.getByLabelText(pt("gun"))).toHaveValue(String(second.getDate()))
    expect(screen.getByLabelText(pt("yil"))).toHaveValue(String(second.getFullYear()))
    expect(screen.getByLabelText(pt("saat"))).toHaveValue("08")
    expect(screen.getByLabelText(pt("dakika"))).toHaveValue("15")
    expect(screen.getByText(new RegExp(summaryOf(second)))).toBeInTheDocument()
  })

  test(pt("ayni_deger_tekrar_gelirse_girdi_bozulmaz"), () => {
    const when = futureAt(3, 14, 30)
    const onChange = vi.fn()
    const { rerender } = render(
      <SchedulePicker value={toValue(when, 14, 30)} onChange={onChange} />,
    )
    // Kullanicinin kendi degisikligi ayni degerle geri donerse (kaydetme
    // sonrasi invalidate) alanlar eski degerine donmemeli.
    rerender(<SchedulePicker value={toValue(when, 14, 30)} onChange={onChange} />)
    expect(screen.getByLabelText(pt("saat"))).toHaveValue("14")
  })
})
