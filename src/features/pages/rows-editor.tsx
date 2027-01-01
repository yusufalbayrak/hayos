// Satir > sutun > oge gorsel duzenleyici (yerli, WPBakery duzeni).
// Veri: {rows:[{id, layout, columns:[[el]]}]} - kayit sekliyle birebir.
import { useState } from 'react'
import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp, Copy, GripVertical, HelpCircle, Image, Info, Megaphone, Minus, MousePointerClick, MoveVertical, Pencil, Plus, Trash2, Type, FileText } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import MediaPicker from '@/components/shared/media-picker'
import { pt } from '@/lib/i18n'

export type RowEl = { id: string; type: string; data: Record<string, unknown> }
export type RowData = { id: string; layout: string; columns: RowEl[][] }
export type RowsData = { rows: RowData[] }

export const LAYOUTS = ['1', '1/2+1/2', '1/3+1/3+1/3', '1/4+1/4+1/4+1/4', '1/3+2/3', '2/3+1/3'] as const
export const EL_TYPES = ['baslik', 'metin', 'gorsel', 'dugme', 'ayrac', 'bosluk', 'sss', 'cta', 'bilgi'] as const

const EL_ICON: Record<string, typeof Type> = { baslik: Type, metin: FileText, gorsel: Image, dugme: MousePointerClick, ayrac: Minus, bosluk: MoveVertical, sss: HelpCircle, cta: Megaphone, bilgi: Info }

export const colCount = (layout: string): number => (LAYOUTS as readonly string[]).includes(layout) ? layout.split('+').length : 1
const uid = (p: string): string => `${p}${Date.now().toString(36)}${Math.floor(Math.random() * 999)}`
const str = (v: unknown): string => typeof v === 'string' ? v : ''

/** DB/veri sekli -> satir modeli (duz liste sarilir). */
export function normalizeToRows(raw: unknown): RowsData {
  let v: unknown = raw
  if (typeof v === 'string') {
    try { v = JSON.parse(v) } catch { return { rows: [] } }
  }
  if (Array.isArray(v)) v = { rows: [{ id: 'r1', layout: '1', columns: [v] }] }
  if (typeof v !== 'object' || v === null) return { rows: [] }
  const rows = Array.isArray((v as { rows?: unknown }).rows) ? (v as { rows: unknown[] }).rows : []
  return {
    rows: rows.slice(0, 20).map((r, ri) => {
      if (typeof r !== 'object' || r === null) return { id: `r${ri + 1}`, layout: '1', columns: [[]] }
      const o = r as { id?: unknown; layout?: unknown; columns?: unknown }
      const layout = typeof o.layout === 'string' && (LAYOUTS as readonly string[]).includes(o.layout) ? o.layout : '1'
      const cols = Array.isArray(o.columns) ? o.columns : []
      const n = colCount(layout)
      const columns = Array.from({ length: n }, (_, ci) => {
        const els = Array.isArray(cols[ci]) ? (cols[ci] as unknown[]) : []
        return els.slice(0, 20).filter((b): b is RowEl =>
          typeof b === 'object' && b !== null && (EL_TYPES as readonly string[]).includes((b as { type: string }).type),
        ).map((b, bi) => ({
          id: typeof b.id === 'string' && b.id !== '' ? b.id : `b${bi + 1}`,
          type: b.type,
          data: typeof b.data === 'object' && b.data !== null ? b.data as Record<string, unknown> : {},
        }))
      })
      return { id: typeof o.id === 'string' && o.id !== '' ? o.id : `r${ri + 1}`, layout, columns }
    }),
  }
}

function elPreview(el: RowEl): string {
  const d = el.data
  switch (el.type) {
    case 'baslik': return str(d.metin)
    case 'metin': return str(d.html).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 80)
    case 'gorsel': return str(d.src).split('/').pop() ?? ''
    case 'dugme': return str(d.metin)
    case 'sss': return Array.isArray(d.ogeler) ? `${(d.ogeler as unknown[]).length} soru` : ''
    case 'cta': return str(d.baslik)
    case 'bilgi': return str(d.baslik)
    case 'bosluk': return `${typeof d.yukseklik === 'number' ? d.yukseklik : 32}px`
    default: return ''
  }
}

function ElFields({ el, onChange }: { el: RowEl; onChange: (data: Record<string, unknown>) => void }) {
  const d = el.data
  const set = (patch: Record<string, unknown>): void => onChange({ ...d, ...patch })
  switch (el.type) {
    case 'baslik':
      return <div className="grid gap-2 sm:grid-cols-[6rem_minmax(0,1fr)]"><div className="space-y-2"><Label>{pt('seviye')}</Label><Select value={String(typeof d.seviye === 'number' ? d.seviye : 2)} onValueChange={(v) => set({ seviye: Number(v) })}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent><SelectItem value="2">H2</SelectItem><SelectItem value="3">H3</SelectItem><SelectItem value="4">H4</SelectItem></SelectContent></Select></div><div className="space-y-2"><Label>{pt('metin')}</Label><Input value={str(d.metin)} maxLength={200} onChange={(e) => set({ metin: e.target.value })} /></div></div>
    case 'metin':
      return <div className="space-y-2"><Label>{pt('icerik_html')}</Label><Textarea rows={4} value={str(d.html)} onChange={(e) => set({ html: e.target.value })} /></div>
    case 'gorsel':
      return <div className="space-y-2"><Label>{pt('gorsel')}</Label><MediaPicker inputId={`row-${el.id}`} value={str(d.src)} onChange={(v) => set({ src: v })} /><div className="space-y-2"><Label>{pt('alt_metin')}</Label><Input value={str(d.alt)} maxLength={200} onChange={(e) => set({ alt: e.target.value })} /></div></div>
    case 'dugme':
      return <div className="grid gap-2 sm:grid-cols-2"><div className="space-y-2"><Label>{pt('dugme_yazisi')}</Label><Input value={str(d.metin)} maxLength={80} onChange={(e) => set({ metin: e.target.value })} /></div><div className="space-y-2"><Label>{pt('dugme_baglantisi')}</Label><Input value={str(d.href)} maxLength={255} onChange={(e) => set({ href: e.target.value })} /></div></div>
    case 'ayrac':
      return <p className="text-xs text-muted-foreground">{pt('blok_ayrac_aciklama')}</p>
    case 'bosluk':
      return <div className="space-y-2"><Label>{pt('yukseklik_piksel')}</Label><Input type="number" min={8} max={200} value={typeof d.yukseklik === 'number' ? d.yukseklik : 32} onChange={(e) => set({ yukseklik: Math.min(200, Math.max(8, Number(e.target.value) || 32)) })} /></div>
    case 'sss':
      return <FaqFields items={Array.isArray(d.ogeler) ? d.ogeler as Array<[string, string]> : []} onChange={(ogeler) => set({ ogeler })} />
    case 'cta':
      return <div className="space-y-2"><div className="space-y-2"><Label>{pt('baslik')}</Label><Input value={str(d.baslik)} maxLength={200} onChange={(e) => set({ baslik: e.target.value })} /></div><div className="space-y-2"><Label>{pt('aciklama')}</Label><Textarea rows={2} value={str(d.aciklama)} maxLength={300} onChange={(e) => set({ aciklama: e.target.value })} /></div><div className="grid gap-2 sm:grid-cols-2"><div className="space-y-2"><Label>{pt('dugme_yazisi')}</Label><Input value={str(d.dugme)} maxLength={80} onChange={(e) => set({ dugme: e.target.value })} /></div><div className="space-y-2"><Label>{pt('dugme_baglantisi')}</Label><Input value={str(d.href)} maxLength={255} onChange={(e) => set({ href: e.target.value })} /></div></div></div>
    case 'bilgi':
      return <div className="space-y-2"><div className="space-y-2"><Label>{pt('baslik')}</Label><Input value={str(d.baslik)} maxLength={200} onChange={(e) => set({ baslik: e.target.value })} /></div><div className="space-y-2"><Label>{pt('metin')}</Label><Textarea rows={3} value={str(d.metin)} maxLength={2000} onChange={(e) => set({ metin: e.target.value })} /></div></div>
    default:
      return null
  }
}

function FaqFields({ items, onChange }: { items: Array<[string, string]>; onChange: (next: Array<[string, string]>) => void }) {
  return <div className="space-y-2">
    {items.map((qa, i) => <div key={i} className="space-y-2 rounded-md border border-border/60 p-2"><div className="space-y-2"><Label>{pt('soru')}</Label><Input value={qa[0] ?? ''} maxLength={200} onChange={(e) => onChange(items.map((x, xi) => xi === i ? [e.target.value, x[1]] as [string, string] : x))} /></div><div className="space-y-2"><Label>{pt('cevap')}</Label><Textarea rows={2} value={qa[1] ?? ''} maxLength={2000} onChange={(e) => onChange(items.map((x, xi) => xi === i ? [x[0], e.target.value] as [string, string] : x))} /></div><Button type="button" variant="ghost" size="sm" onClick={() => onChange(items.filter((_, xi) => xi !== i))}><Trash2 aria-hidden="true" />{pt('sil')}</Button></div>)}
    {items.length < 10 ? <Button type="button" variant="outline" size="sm" onClick={() => onChange([...items, ['', '']])}><Plus aria-hidden="true" />{pt('soru_ekle')}</Button> : null}
  </div>
}

export function RowsEditor({ rows, onChange }: { rows: RowsData; onChange: (next: RowsData) => void }) {
  const [openMenu, setOpenMenu] = useState<string | null>(null)
  const [editing, setEditing] = useState<string | null>(null)
  // Sutun siniri doldugunda kullaniciya gorunur bir sebep. Once sessizce
  // veri kayboluyordu (slice(0, 20)); simdi islem yapilmaz ve durum bildirilir.
  const [limitHit, setLimitHit] = useState<string | null>(null)

  const setRows = (next: RowData[]): void => onChange({ rows: next.slice(0, 20) })
  const addRow = (layout: string): void => {
    const n = colCount(layout)
    setRows([...rows.rows, { id: uid('r'), layout, columns: Array.from({ length: n }, () => []) }])
  }
  const updateEl = (rid: string, ci: number, eid: string, data: Record<string, unknown>): void => {
    setRows(rows.rows.map((r) => r.id !== rid ? r : { ...r, columns: r.columns.map((col, cix) => cix !== ci ? col : col.map((el) => el.id !== eid ? el : { ...el, data })) }))
  }
  const dropEl = (rid: string, ci: number, eid: string): void => {
    setRows(rows.rows.map((r) => r.id !== rid ? r : { ...r, columns: r.columns.map((col, cix) => cix !== ci ? col : col.filter((el) => el.id !== eid)) }))
  }
  // Sutun basina 20 oge siniri. Once `slice(0, 20)` sessizce TASIYORDU:
  // kaynaktan cikarilan oge hedefte kirpilip ATILIYORDU (moveEl) ya da
  // kopyasi hic olusmuyordu (cloneEl). Sinir doluyken islem yapilmaz ve
  // kullaniciya sebep bildirilir; veri kaybi sessiz olmaz.
  const MAX_COL = 20
  const cloneEl = (rid: string, ci: number, eid: string): void => {
    setRows(rows.rows.map((r) => {
      if (r.id !== rid) return r
      const col = r.columns[ci] ?? []
      if (col.length >= MAX_COL) { setLimitHit(rid); return r }
      const i = col.findIndex((el) => el.id === eid)
      if (i < 0) return r
      const copy = { ...col[i], id: uid('b'), data: JSON.parse(JSON.stringify(col[i].data)) as Record<string, unknown> }
      const next = [...col]
      next.splice(i + 1, 0, copy)
      return { ...r, columns: r.columns.map((c, cix) => cix !== ci ? c : next) }
    }))
  }
  const moveEl = (rid: string, ci: number, eid: string, dir: -1 | 1 | 'l' | 'r'): void => {
    setRows(rows.rows.map((r) => {
      if (r.id !== rid) return r
      const cols = r.columns.map((c) => [...c])
      const col = cols[ci] ?? []
      const i = col.findIndex((el) => el.id === eid)
      if (i < 0) return r
      if (dir === 'l' || dir === 'r') {
        const j = ci + (dir === 'l' ? -1 : 1)
        if (j < 0 || j >= cols.length) return r
        // Hedef sutun doluysa tasima YAPILMAZ: eski kod ogeyi kaynaktan cikarip
        // `.slice(0, 20)` ile atiyordu, yani oge sessizce yok oluyordu.
        if ((cols[j] ?? []).length >= MAX_COL) { setLimitHit(rid); return r }
        const [item] = col.splice(i, 1)
        cols[j] = [...(cols[j] ?? []), item]
        return { ...r, columns: cols }
      }
      const j = i + dir
      if (j < 0 || j >= col.length) return r
      const [item] = col.splice(i, 1)
      col.splice(j, 0, item)
      return { ...r, columns: cols }
    }))
  }
  const addEl = (rid: string, ci: number, type: string): void => {
    setRows(rows.rows.map((r) => {
      if (r.id !== rid) return r
      const col = r.columns[ci] ?? []
      if (col.length >= MAX_COL) { setLimitHit(rid); return r }
      return { ...r, columns: r.columns.map((c, cix) => cix !== ci ? c : [...col, { id: uid('b'), type, data: type === 'baslik' ? { seviye: 2 } : type === 'bosluk' ? { yukseklik: 32 } : {} }]) }
    }))
    setOpenMenu(null)
  }
  const moveRow = (rid: string, dir: -1 | 1): void => {
    const i = rows.rows.findIndex((r) => r.id === rid)
    const j = i + dir
    if (i < 0 || j < 0 || j >= rows.rows.length) return
    const next = [...rows.rows]
    const [row] = next.splice(i, 1)
    next.splice(j, 0, row)
    setRows(next)
  }
  const cloneRow = (rid: string): void => {
    const src = rows.rows.find((r) => r.id === rid)
    if (!src) return
    const copy = { ...JSON.parse(JSON.stringify(src)) as RowData, id: uid('r') }
    setRows([...rows.rows, copy])
  }

  return <div className="space-y-3">
    {limitHit !== null ? <p role="status" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">{pt('sutun_siniri_doldu', { sinir: MAX_COL })}</p> : null}
    {rows.rows.map((row, ri) => {
      const n = colCount(row.layout)
      return <div key={row.id} className="rounded-lg border border-border bg-muted/20 p-3">
        <div className="mb-2 flex flex-wrap items-center gap-2">
          <GripVertical aria-hidden="true" className="size-4 text-muted-foreground" />
          <span className="text-sm font-semibold">{pt('blok_satir')} {ri + 1}</span>
          <Select value={row.layout} onValueChange={(layout) => setRows(rows.rows.map((r) => r.id !== row.id ? r : { ...r, layout, columns: Array.from({ length: colCount(layout) }, (_, ci) => r.columns[ci] ?? []) }))}>
            <SelectTrigger className="h-8 w-[180px]"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="1">{pt('blok_duzen_tek')}</SelectItem>
              <SelectItem value="1/2+1/2">1/2 + 1/2</SelectItem>
              <SelectItem value="1/3+1/3+1/3">1/3 + 1/3 + 1/3</SelectItem>
              <SelectItem value="1/4+1/4+1/4+1/4">1/4 x 4</SelectItem>
              <SelectItem value="1/3+2/3">1/3 + 2/3</SelectItem>
              <SelectItem value="2/3+1/3">2/3 + 1/3</SelectItem>
            </SelectContent>
          </Select>
          <span className="min-w-0 flex-1" />
          <Button type="button" variant="ghost" size="icon" aria-label={pt('yukari')} disabled={ri === 0} onClick={() => moveRow(row.id, -1)}><ChevronUp aria-hidden="true" /></Button>
          <Button type="button" variant="ghost" size="icon" aria-label={pt('asagi')} disabled={ri === rows.rows.length - 1} onClick={() => moveRow(row.id, 1)}><ChevronDown aria-hidden="true" /></Button>
          <Button type="button" variant="ghost" size="icon" aria-label={pt('ogeyi_kopyala')} onClick={() => cloneRow(row.id)}><Copy aria-hidden="true" /></Button>
          <Button type="button" variant="ghost" size="icon" aria-label={pt('sil')} onClick={() => setRows(rows.rows.filter((r) => r.id !== row.id))}><Trash2 aria-hidden="true" className="text-destructive" /></Button>
        </div>
        <div className={`grid gap-2 ${n === 1 ? 'grid-cols-1' : n === 2 ? 'sm:grid-cols-2' : n === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2 xl:grid-cols-4'}`}>
          {Array.from({ length: n }, (_, ci) => {
            const col = row.columns[ci] ?? []
            const menuKey = `${row.id}:${ci}`
            return <div key={ci} className="min-w-0 space-y-2 rounded-md border border-dashed border-border bg-card p-2">
              {col.map((el) => {
                const Icon = EL_ICON[el.type] ?? Type
                const preview = elPreview(el)
                const open = editing === el.id
                return <div key={el.id} className="rounded-md border border-border bg-background">
                  <div className="flex items-center gap-1.5 p-2">
                    <Icon aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                    <button type="button" className="min-w-0 flex-1 truncate text-left text-sm font-medium" onClick={() => setEditing(open ? null : el.id)} title={preview}>
                      {pt(`blok_${el.type}`)}{preview !== '' ? <span className="ml-2 font-normal text-muted-foreground">{preview.slice(0, 40)}</span> : null}
                    </button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('duzenle')} onClick={() => setEditing(open ? null : el.id)}><Pencil aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('yukari')} onClick={() => moveEl(row.id, ci, el.id, -1)}><ChevronUp aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('asagi')} onClick={() => moveEl(row.id, ci, el.id, 1)}><ChevronDown aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('sola_tasi')} disabled={ci === 0} onClick={() => moveEl(row.id, ci, el.id, 'l')}><ChevronLeft aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('saga_tasi')} disabled={ci === n - 1} onClick={() => moveEl(row.id, ci, el.id, 'r')}><ChevronRight aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('ogeyi_kopyala')} onClick={() => cloneEl(row.id, ci, el.id)}><Copy aria-hidden="true" /></Button>
                    <Button type="button" variant="ghost" size="icon" aria-label={pt('sil')} onClick={() => dropEl(row.id, ci, el.id)}><Trash2 aria-hidden="true" className="text-destructive" /></Button>
                  </div>
                  {open ? <div className="border-t border-border p-2"><ElFields el={el} onChange={(data) => updateEl(row.id, ci, el.id, data)} /></div> : null}
                </div>
              })}
              <div>
                <Button type="button" variant="outline" size="sm" onClick={() => setOpenMenu(openMenu === menuKey ? null : menuKey)}><Plus aria-hidden="true" />{pt('oge_ekle')}</Button>
                {openMenu === menuKey ? <div className="mt-2 grid grid-cols-2 gap-1" role="menu">
                  {EL_TYPES.map((t) => {
                    const Icon = EL_ICON[t] ?? Type
                    return <button key={t} type="button" role="menuitem" className="flex items-center gap-2 rounded-md border border-border px-2 py-1.5 text-left text-xs hover:border-primary" onClick={() => addEl(row.id, ci, t)}><Icon aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />{pt(`blok_${t}`)}</button>
                  })}
                </div> : null}
              </div>
            </div>
          })}
        </div>
      </div>
    })}
    <div className="flex flex-wrap items-center gap-2">
      <Select value="" onValueChange={(v) => { if (v !== '') addRow(v) }}>
        <SelectTrigger className="w-[220px]"><SelectValue placeholder={`+ ${pt('satir_ekle')}`} /></SelectTrigger>
        <SelectContent>
          <SelectItem value="1">{pt('blok_duzen_tek')}</SelectItem>
          <SelectItem value="1/2+1/2">1/2 + 1/2</SelectItem>
          <SelectItem value="1/3+1/3+1/3">1/3 + 1/3 + 1/3</SelectItem>
          <SelectItem value="1/4+1/4+1/4+1/4">1/4 x 4</SelectItem>
          <SelectItem value="1/3+2/3">1/3 + 2/3</SelectItem>
          <SelectItem value="2/3+1/3">2/3 + 1/3</SelectItem>
        </SelectContent>
      </Select>
    </div>
  </div>
}
