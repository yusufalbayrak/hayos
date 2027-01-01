import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ChevronRight, ExternalLink, GripVertical, Plus, Save, Trash2 } from 'lucide-react'
import { api } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { toast } from 'sonner'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

type MenuItem = { id?: number; label: string; url: string; target: string; icon?: string | null; sort_order: number; children?: MenuItem[] }
type Menu = { id: number; slug: string; location: string; label: string; columns: number; items: MenuItem[] }

function ensureChildren(items: MenuItem[]): MenuItem[] {
  return items.map((i) => ({ ...i, children: i.children ? ensureChildren(i.children) : undefined }))
}

const MENU_COLUMNS = [4, 3, 1] as const

export default function MenusPage() {
  const client = useQueryClient()
  const [activeMenu, setActiveMenu] = useState<number | null>(null)
  const [menuLabel, setMenuLabel] = useState('')
  const [menuColumns, setMenuColumns] = useState<number>(4)
  const [items, setItems] = useState<MenuItem[]>([])
  const [collapsed, setCollapsed] = useState<Set<string>>(new Set())
  const dragItem = useRef<{ path: number[] } | null>(null)
  const dragOverItem = useRef<{ path: number[]; position: 'before' | 'after' | 'child' } | null>(null)

  const menus = useQuery({ queryKey: ['menus'], queryFn: () => api.get<{ menus: Menu[] }>('menus.php?action=list').then((r) => r.menus) })
  const pages = useQuery({ queryKey: ['pages'], queryFn: () => api.get<{ ok: true; pages: Array<{ id: number; slug: string; title: string }> }>('pages_list.php').then((r) => r.pages) })
  const save = useMutation({
    mutationFn: () => api.post('menus.php?action=save', { menu_id: activeMenu, label: menuLabel, columns: menuColumns, items }),
    onSuccess: () => { toast.success(pt('menu_kaydedildi')); void client.invalidateQueries({ queryKey: ['menus'] }) },
    onError: (e: Error) => toast.error(e.message),
  })

  const activeMenuRow = menus.data?.find((m) => m.id === activeMenu)

  useEffect(() => {
    if (menus.data && menus.data.length > 0 && activeMenu === null) {
      setActiveMenu(menus.data[0].id)
    }
  }, [menus.data, activeMenu])

  useEffect(() => {
    if (activeMenuRow) {
      setItems(ensureChildren(activeMenuRow.items))
      setMenuLabel(activeMenuRow.label)
      setMenuColumns(typeof activeMenuRow.columns === 'number' ? activeMenuRow.columns : 4)
    }
  }, [activeMenu, menus.data])

  const updateItem = (path: number[], updates: Partial<MenuItem>) => {
    setItems((prev) => {
      const next = structuredClone(prev)
      let current = next
      for (let i = 0; i < path.length - 1; i++) {
        current = current[path[i]].children!
      }
      current[path[path.length - 1]] = { ...current[path[path.length - 1]], ...updates }
      return next
    })
  }

  const removeItem = (path: number[]) => {
    setItems((prev) => {
      const next = structuredClone(prev)
      if (path.length === 1) {
        next.splice(path[0], 1)
      } else {
        let current = next
        for (let i = 0; i < path.length - 2; i++) {
          current = current[path[i]].children!
        }
        current[path[path.length - 2]].children!.splice(path[path.length - 1], 1)
      }
      return next
    })
  }

  const moveItem = (path: number[], delta: number) => {
    setItems((prev) => {
      const next = structuredClone(prev)
      const parent = path.length === 1 ? next : (() => {
        let current = next
        for (let i = 0; i < path.length - 1; i++) current = current[path[i]].children!
        return current
      })()
      const idx = path[path.length - 1]
      const target = idx + delta
      if (target < 0 || target >= parent.length) return prev
      const [moved] = parent.splice(idx, 1)
      parent.splice(target, 0, moved)
      return next
    })
  }

  const addItem = (path: number[] = []) => {
    const newItem: MenuItem = { label: pt('menu_new_item'), url: '/', target: '_self', sort_order: 999 }
    setItems((prev) => {
      const next = structuredClone(prev)
      if (path.length === 0) {
        next.push(newItem)
      } else {
        let current = next
        for (let i = 0; i < path.length - 1; i++) {
          current = current[path[i]].children!
        }
        const parent = current[path[path.length - 1]]
        if (!parent.children) parent.children = []
        parent.children.push(newItem)
      }
      return next
    })
  }

  const handleDragStart = (path: number[]) => {
    dragItem.current = { path }
  }

  const handleDragOver = (e: React.DragEvent, path: number[], position: 'before' | 'after' | 'child') => {
    e.preventDefault()
    dragOverItem.current = { path, position }
  }

  const handleDrop = () => {
    if (!dragItem.current || !dragOverItem.current) { dragItem.current = null; dragOverItem.current = null; return }
    const from = dragItem.current.path
    const to = dragOverItem.current.path
    const position = dragOverItem.current.position

    setItems((prev) => {
      const next = structuredClone(prev)
      let current = next
      for (let i = 0; i < from.length - 1; i++) current = current[from[i]].children!
      const [moved] = current.splice(from[from.length - 1], 1)
      // Yarim kalan bir surukleme (gecersiz hedef, oge bulunamadi) sonraki
      // birakmayi bozuyordu: ref'ler bu yolda temizlenmiyordu.
      if (!moved) { dragItem.current = null; dragOverItem.current = null; return prev }

      if (position === 'child') {
        let target = next
        for (let i = 0; i < to.length - 1; i++) target = target[to[i]].children!
        const parent = target[to[to.length - 1]]
        if (!parent.children) parent.children = []
        parent.children.push({ ...moved, children: moved.children })
      } else {
        const sameParent = from.length === to.length && from.slice(0, -1).every((v, i) => v === to[i])
        let target = next
        for (let i = 0; i < to.length - 1; i++) target = target[to[i]].children!
        const idx = to[to.length - 1]
        let insertIdx = position === 'before' ? idx : idx + 1
        if (sameParent && from[from.length - 1] < idx) insertIdx-- // kaydirilan eleman once cikarildiginda hedef +1 otelenir
        target.splice(insertIdx, 0, moved)
      }
      return next
    })
    dragItem.current = null
    dragOverItem.current = null
  }

  const toggleCollapse = (id: string) => {
    setCollapsed((prev) => {
      const next = new Set(prev)
      next.has(id) ? next.delete(id) : next.add(id)
      return next
    })
  }

  if (menus.isLoading) return <PageBody><LoadingState label={pt("menuler_yukleniyor")} /></PageBody>
  if (menus.error) return <PageBody><ErrorState error={menus.error} retry={() => void menus.refetch()} /></PageBody>

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <datalist id="hayos-page-urls">
        <option value="/">{pt('anasayfa')}</option>
        {(pages.data ?? []).map((p) => <option key={p.id} value={`/${p.slug}`}>{p.title}</option>)}
      </datalist>
      <PageHeader className="shrink-0" title={pt("menuler")} action={<div className="flex gap-2"><Button onClick={() => save.mutate()} disabled={save.isPending}><Save className="mr-2 size-4" />{save.isPending ? 'Kaydediliyor…' : pt('kaydet')}</Button></div>} />
      <div className="grid min-h-0 flex-1 gap-[13px] lg:grid-cols-[200px_1fr]">
        <div className="space-y-2">
          {menus.data?.map((menu) => (
            <button key={menu.id} className={`w-full rounded-md border px-3 py-2 text-left text-sm transition-colors ${activeMenu === menu.id ? 'border-primary bg-primary/10 font-medium' : 'border-border hover:bg-muted/50'}`} onClick={() => setActiveMenu(menu.id)}>
              {menu.label}
            </button>
          ))}
        </div>
        <div className="flex min-h-0 flex-col space-y-[13px] overflow-y-auto">
          <div className="flex flex-wrap items-center gap-3 rounded-md border border-border bg-card p-3 text-sm">
            <label className="flex items-center gap-2">
              <span className="text-xs text-muted-foreground">{pt('menu_adi')}</span>
              <Input aria-label={pt('menu_adi')} value={menuLabel} onChange={(e) => setMenuLabel(e.target.value)} className="h-8 w-44" />
            </label>
            <label className="flex items-center gap-2">
              <span className="text-xs text-muted-foreground">{pt('footer_kolonlari')}</span>
              <select aria-label={pt('footer_kolonlari')} value={menuColumns} onChange={(e) => setMenuColumns(Number(e.target.value))} className="h-8 rounded-md border border-border bg-background px-2 text-sm">
                {MENU_COLUMNS.map((c) => <option key={c} value={c}>{c === 1 ? pt('tek_parca') : `${c}`}</option>)}
              </select>
              {activeMenuRow && <span className="text-xs text-muted-foreground">({activeMenuRow.location})</span>}
            </label>
          </div>
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-medium">{pt('menu_ogeleri')}</h3>
            <Button variant="outline" size="sm" onClick={() => addItem()}><Plus className="mr-2 size-3.5" />{pt('ekle')}</Button>
          </div>
          {items.length === 0 ? (
            <EmptyState title={pt("menu_ogesi_yok")} detail={pt("yukaridaki_ekle_butonuyla_yeni_oge_ekley")} />
          ) : (
            <div className="space-y-1">
              {items.map((item, idx) => (
                <MenuItemRow
                  // key `item.label` idi: etiket yazilirken odak/imlec kayboluyordu.
                  key={String(idx)}
                  item={item}
                  path={[idx]}
                  collapsed={collapsed}
                  onToggleCollapse={toggleCollapse}
                  onUpdate={updateItem}
                  onRemove={removeItem}
                  onMove={moveItem}
                  onAddChild={addItem}
                  onDragStart={handleDragStart}
                  onDragOver={handleDragOver}
                  onDrop={handleDrop}
                />
              ))}
            </div>
          )}
        </div>
      </div>
    </PageBody>
  )
}

function MenuItemRow({ item, path, collapsed, onToggleCollapse, onUpdate, onRemove, onMove, onAddChild, onDragStart, onDragOver, onDrop }: {
  item: MenuItem
  path: number[]
  collapsed: Set<string>
  onToggleCollapse: (id: string) => void
  onUpdate: (path: number[], updates: Partial<MenuItem>) => void
  onRemove: (path: number[]) => void
  onMove: (path: number[], delta: number) => void
  onAddChild: (path: number[]) => void
  onDragStart: (path: number[]) => void
  onDragOver: (e: React.DragEvent, path: number[], position: 'before' | 'after' | 'child') => void
  onDrop: () => void
}) {
  const id = path.join('-')
  const isCollapsed = collapsed.has(id)
  const hasChildren = item.children && item.children.length > 0

  return (
    <div>
      {/* Konum, imlecin satirin neresinde olduguna bagli:
          ust yari -> 'before', alt yari -> 'after', ortada uzerinde -> 'child'.
          Once her zaman 'before' geciriliyordu; handleDrop'in 'after' ve
          'child' dallari yaziliydi ama HICBIR ZAMAN calismiyordu, yani
          sadece "hedefin ustune ekle" vardi. */}
      <div
        draggable
        onDragStart={() => onDragStart(path)}
        onDragOver={(e) => {
          const box = e.currentTarget.getBoundingClientRect()
          const ratio = (e.clientY - box.top) / box.height
          const position: 'before' | 'after' | 'child' = ratio < 0.28 ? 'before' : ratio > 0.72 ? 'after' : 'child'
          onDragOver(e, path, position)
        }}
        onDrop={onDrop}
        className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-card p-2 text-sm sm:flex-nowrap"
      >
        <button
          type="button"
          className="flex size-9 shrink-0 cursor-grab items-center justify-center rounded text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring/50"
          aria-label={pt('mn_move_aria', { ad: item.label || pt('mn_item_default') })}
          title={pt('mn_move_title')}
          onKeyDown={(event) => {
            if (event.key === 'ArrowUp') { event.preventDefault(); onMove(path, -1) }
            else if (event.key === 'ArrowDown') { event.preventDefault(); onMove(path, 1) }
          }}
        >
          <GripVertical className="size-4" aria-hidden="true" />
        </button>
        {hasChildren ? (
          <button
            type="button"
            onClick={() => onToggleCollapse(id)}
            className="flex size-9 shrink-0 items-center justify-center rounded hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring/50"
            aria-label={pt('mn_children_aria', { ad: item.label || pt('mn_item_default'), islem: isCollapsed ? pt('mn_show') : pt('mn_hide') })}
            aria-expanded={!isCollapsed}
            title={isCollapsed ? pt('mn_show_children') : pt('mn_hide_children')}
          >
            {isCollapsed ? <ChevronRight className="size-4" aria-hidden="true" /> : <ChevronDown className="size-4" aria-hidden="true" />}
          </button>
        ) : <span className="size-9 shrink-0" aria-hidden="true" />}
        <Input
          aria-label={pt('mn_label_aria', { ad: item.label || pt('mn_item_default') })}
          value={item.label}
          onChange={(e) => onUpdate(path, { label: e.target.value })}
          className="h-8 min-w-0 flex-1 basis-full sm:basis-40"
          placeholder={pt("etiket")}
        />
        <Input
          aria-label={pt('mn_url_aria', { ad: item.label || pt('mn_item_default') })}
          value={item.url}
          onChange={(e) => onUpdate(path, { url: e.target.value })}
          className="h-8 min-w-0 flex-[2] basis-full font-mono text-xs sm:basis-56"
          placeholder="/url"
          list="hayos-page-urls"
        />
        <Button variant="ghost" size="icon" className="shrink-0" aria-label={pt('yeni_sekmede_ac')} title={pt('yeni_sekmede_ac')} onClick={() => onUpdate(path, { target: item.target === '_blank' ? '_self' : '_blank' })}><ExternalLink className={item.target === '_blank' ? 'size-4 text-primary' : 'size-4 text-muted-foreground'} aria-hidden="true" /></Button>
        <Button variant="ghost" size="icon" className="shrink-0" aria-label={pt('mn_add_child_aria', { ad: item.label || pt('mn_item_default') })} title={pt('mn_add_child')} onClick={() => onAddChild(path)}><Plus className="size-4" aria-hidden="true" /></Button>
        <Button variant="ghost" size="icon" className="shrink-0 text-destructive" aria-label={pt('mn_remove_aria', { ad: item.label || pt('mn_item_default') })} title={pt('mn_remove')} onClick={() => onRemove(path)}><Trash2 className="size-4" aria-hidden="true" /></Button>
      </div>
      {hasChildren && !isCollapsed && (
        <div className="ml-6 mt-1 space-y-1 border-l-2 border-border pl-2">
          {item.children!.map((child, idx) => (
            <MenuItemRow
              // Once key `child.label` idi: kullanici etiketi yazarken her tus
              // vurusunda key degisiyor ve React bu satiri UNMOUNT edip yeniden
              // mount ediyordu -> odak ve imlec kayboluyordu. `path` konumsal ve
              // stabil bir kimliktir; ayni indeks icin degismez.
              key={[...path, idx].join('-')}
              item={child}
              path={[...path, idx]}
              collapsed={collapsed}
              onToggleCollapse={onToggleCollapse}
              onUpdate={onUpdate}
              onRemove={onRemove}
              onMove={onMove}
              onAddChild={onAddChild}
              onDragStart={onDragStart}
              onDragOver={onDragOver}
              onDrop={onDrop}
            />
          ))}
        </div>
      )}
    </div>
  )
}
