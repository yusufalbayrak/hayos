import { useEffect, useRef, useState } from 'react'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'

// Planla görünümü (WordPress tipi): gün + ay + yıl + saat + dakika.
// Deger formati korunur ("YYYY-MM-DDTHH:MM"), kayit/dogrulama degismez.
const shortMonths = (): string[] => [pt('mon_1'), pt('mon_2'), pt('mon_3'), pt('mon_4'), pt('mon_5'), pt('mon_6'), pt('mon_7'), pt('mon_8'), pt('mon_9'), pt('mon_10'), pt('mon_11'), pt('mon_12')]

const pad = (n: number): string => String(n).padStart(2, '0')
const daysInMonth = (y: number, m: number): number => new Date(y, m + 1, 0).getDate()
const clamp = (n: number, min: number, max: number): number => Math.min(max, Math.max(min, n))

type Sel = { y: number; m: number; d: number; hh: number; mm: number }

function parseValue(value: string): Sel | null {
  const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value.trim())
  if (!m) return null
  const y = Number(m[1])
  const mo = Number(m[2]) - 1
  const d = Number(m[3])
  const hh = Number(m[4])
  const mm = Number(m[5])
  if (mo < 0 || mo > 11 || d < 1 || d > daysInMonth(y, mo) || hh > 23 || mm > 59) return null
  return { y, m: mo, d, hh, mm }
}

function safeSel(s: Sel, refYear: number): Sel {
  const y = clamp(s.y || refYear, refYear - 1, refYear + 10)
  const m = clamp(s.m, 0, 11)
  return { y, m, d: clamp(s.d || 1, 1, daysInMonth(y, m)), hh: clamp(s.hh, 0, 23), mm: clamp(s.mm, 0, 59) }
}

const emit = (s: Sel): string => `${s.y}-${pad(s.m + 1)}-${pad(s.d)}T${pad(s.hh)}:${pad(s.mm)}`

export function SchedulePicker({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const now = new Date()
  const [draft, setDraft] = useState<Sel>(() => parseValue(value) ?? { y: now.getFullYear(), m: now.getMonth(), d: now.getDate(), hh: 9, mm: 0 })
  const saved = parseValue(value) !== null
  const show = safeSel(draft, now.getFullYear())

  // Disaridan gelen `value` degisimine uyum: lazy initializer YALNIZCA ilk
  // mount'ta calisir. Sayfa yuklendiginde veya bir revizyon geri yuklendiginde
  // `scheduledAt` degisir ama `draft` eski kalirdi -> ekranda eski tarih
  // gorunur ve Kaydet'e basinca ESKI TARIH yazilirdi. Ayni deger tekrar
  // gelirse (kullanicinin kendi girdisi) geri yazmayiz; yoksa yazarken
  // imlec/imlec konumu ve odak her tus vurusunda sifirlanir.
  const lastValueRef = useRef(value)
  useEffect(() => {
    if (lastValueRef.current === value) return
    lastValueRef.current = value
    const incoming = parseValue(value)
    if (incoming) setDraft(incoming)
  }, [value])

  const num = (raw: string, fallback: number): number => {
    if (raw.trim() === '') return fallback
    const n = Number(raw)
    return Number.isInteger(n) ? n : fallback
  }
  const update = (patch: Partial<Sel>): void => {
    const next = safeSel({ ...draft, ...patch }, now.getFullYear())
    setDraft(next)
    onChange(emit(next))
  }
  const normalize = (): void => setDraft(safeSel(draft, now.getFullYear()))

  const summary = new Intl.DateTimeFormat(panelLocale(), { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(
    new Date(show.y, show.m, show.d, show.hh, show.mm),
  )
  const remaining = (() => {
    const target = new Date(show.y, show.m, show.d, show.hh, show.mm).getTime()
    const diff = target - Date.now()
    if (!saved || Number.isNaN(target) || diff <= 0) return null
    const days = Math.floor(diff / 86400000)
    const hours = Math.floor((diff % 86400000) / 3600000)
    const mins = Math.floor((diff % 3600000) / 60000)
    const parts: Array<string> = []
    if (days > 0) parts.push(pt('days_gun', { days }))
    if (hours > 0) parts.push(pt('hours_saat', { sayi: hours }))
    if (days === 0 && mins > 0) parts.push(pt('mins_dakika', { sayi: mins }))
    return pt('tarih_sonra_yayinlanacak', { tarih: parts.join(' ') })
  })()

  return (
    <div role="group" aria-label={pt("yayin_tarihi_sec")} className="space-y-2">
      <div className="flex flex-wrap items-end gap-1.5">
        <div className="w-[3rem]">
          <Label htmlFor="sched-day" className="text-xs">{pt('gun')}</Label>
          <Input id="sched-day" inputMode="numeric" value={draft.d} min={1} max={daysInMonth(show.y, show.m)} onChange={(e) => update({ d: num(e.target.value, draft.d) })} onBlur={normalize} className="mt-1 px-2 tabular-nums" />
        </div>
        <div className="w-24">
          <Label className="text-xs">{pt('ay')}</Label>
          <Select value={String(show.m)} onValueChange={(v) => update({ m: Number(v) })}>
            <SelectTrigger className="mt-1 w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              {shortMonths().map((label, i) => <SelectItem key={label} value={String(i)}>{pad(i + 1)}-{label}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <div className="w-16">
          <Label htmlFor="sched-year" className="text-xs">{pt('yil')}</Label>
          <Input id="sched-year" inputMode="numeric" value={draft.y} onChange={(e) => update({ y: num(e.target.value, draft.y) })} onBlur={normalize} className="mt-1 px-2 tabular-nums" />
        </div>
        <span aria-hidden="true" className="pb-2 text-sm text-muted-foreground">@</span>
        <div className="w-[3rem]">
          <Label htmlFor="sched-hh" className="text-xs">{pt('saat')}</Label>
          <Input id="sched-hh" inputMode="numeric" value={pad(show.hh)} min={0} max={23} onChange={(e) => update({ hh: num(e.target.value, draft.hh) })} onBlur={normalize} className="mt-1 px-2 tabular-nums" />
        </div>
        <span aria-hidden="true" className="pb-2 text-sm text-muted-foreground">:</span>
        <div className="w-[3rem]">
          <Label htmlFor="sched-mm" className="text-xs">{pt('dakika')}</Label>
          <Input id="sched-mm" inputMode="numeric" value={pad(show.mm)} min={0} max={59} onChange={(e) => update({ mm: num(e.target.value, draft.mm) })} onBlur={normalize} className="mt-1 px-2 tabular-nums" />
        </div>
      </div>
      <div aria-live="polite">
        <p className="truncate text-xs text-muted-foreground" title={remaining ? `${summary} · ${remaining}` : summary}>
          {summary}
          {remaining ? ` · ${remaining}` : null}
        </p>
        {!saved ? <p className="mt-0.5 text-xs text-muted-foreground">{pt('bir_alani_degistirince_kaydedilir')}</p> : null}
      </div>
    </div>
  )
}
