import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowUpDown, Check, CheckCircle2, ChevronDown, Download, Eye, LoaderCircle, Pencil, RotateCcw, Search, SlidersHorizontal, Trash2, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@/lib/api/client'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardFooter, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { toast } from 'sonner'
import { pt } from '@/lib/i18n'

type GalleryTheme = {
  slug: string
  folder: string
  name: string
  version: string
  author: string
  description: string
  engine: string
  supports: string[]
  blocks: number
  tags: string[]
  categories: string[]
  appearance?: string
  accent: string
  tokens: Record<string, string>
  preview_url: string
  installed: boolean
  installed_version?: string | null
  active: boolean
}

export type InstalledTheme = {
  id: number
  slug: string
  name: string
  version: string
  author?: string
  description: string
  is_active: boolean
  is_previous: boolean
  scripts_enabled: boolean
  php_enabled: boolean
  php_warning: string | null
  installed_at: string
  engine?: string
  supports?: string[]
  blocks?: number
  tags?: string[]
  preview_url?: string
}

type CardTheme = {
  key: string
  slug: string
  name: string
  version: string
  author: string
  description: string
  engine: string
  supports: string[]
  blocks: number
  tags: string[]
  categories: string[]
  appearance: string
  preview_url?: string
  installed: boolean
  active: boolean
  installedTheme?: InstalledTheme
  galleryTheme?: GalleryTheme
}

function normalizeText(value: string): string {
  const map: Record<string, string> = { 'ç': 'c', 'ğ': 'g', 'ı': 'i', 'ö': 'o', 'ş': 's', 'ü': 'u', 'â': 'a', 'î': 'i', 'û': 'u' }
  return value.toLocaleLowerCase('tr-TR').replace(/[çğıöşüâîû]/g, (ch) => map[ch] ?? ch)
}

function ThemePreviewFrame({ src, title }: { src: string; title: string }) {
  const wrapRef = useRef<HTMLDivElement>(null)
  const iframeRef = useRef<HTMLIFrameElement>(null)
  const [wrapWidth, setWrapWidth] = useState(0)
  useEffect(() => {
    const el = wrapRef.current
    if (!el) return
    setWrapWidth(el.clientWidth)
    const ro = new ResizeObserver(() => setWrapWidth(el.clientWidth))
    ro.observe(el)
    return () => ro.disconnect()
  }, [])
  const baseWidth = 1280
  const scale = wrapWidth > 0 ? wrapWidth / baseWidth : 0.28
  const frameHeight = Math.round(192 / scale)
  useEffect(() => {
    const el = iframeRef.current
    if (!el) return
    el.style.width = `${baseWidth}px`
    el.style.height = `${frameHeight}px`
    el.style.transform = `scale(${scale})`
    el.style.transformOrigin = 'top left'
  }, [frameHeight, scale])
  return (
    <div ref={wrapRef} className="relative h-48 w-full overflow-hidden rounded-md border border-border bg-background">
      <iframe ref={iframeRef} title={title} src={src} sandbox="allow-same-origin" loading="lazy" className="absolute left-0 top-0 border-0 bg-background" />
    </div>
  )
}

export function ThemesGallery({
  installedThemes = [],
  onPreview,
  onActivate,
  onDelete,
  activatePendingId,
  deletePendingId,
}: {
  installedThemes?: InstalledTheme[]
  onPreview?: (theme: InstalledTheme) => void
  onActivate?: (theme: InstalledTheme) => void
  onDelete?: (id: number) => void
  activatePendingId?: number | null
  deletePendingId?: number | null
}) {
  const client = useQueryClient()
  const [galleryPreview, setGalleryPreview] = useState<GalleryTheme | null>(null)
  const [searchQuery, setSearchQuery] = useState('')
  const [selectedCategories, setSelectedCategories] = useState<string[]>([])
  const [appearanceFilter, setAppearanceFilter] = useState<'all' | 'light' | 'dark' | 'mixed'>('all')
  const [sortBy, setSortBy] = useState<'featured' | 'az' | 'za'>('featured')
  const [openMenu, setOpenMenu] = useState<'categories' | 'appearance' | 'sort' | null>(null)
  const filterBarRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!openMenu) return
    const onKeyDown = (event: KeyboardEvent) => { if (event.key === 'Escape') setOpenMenu(null) }
    const onPointerDown = (event: PointerEvent) => {
      if (filterBarRef.current && !filterBarRef.current.contains(event.target as Node)) setOpenMenu(null)
    }
    document.addEventListener('keydown', onKeyDown)
    document.addEventListener('pointerdown', onPointerDown)
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      document.removeEventListener('pointerdown', onPointerDown)
    }
  }, [openMenu])
  const gallery = useQuery({
    queryKey: ['themes-gallery'],
    queryFn: () => api.get<{ ok: true; themes: GalleryTheme[] }>('themes_gallery.php'),
  })
  const install = useMutation({
    mutationFn: (theme: GalleryTheme) => api.post<{ ok: true; already_installed?: boolean }>('themes_gallery_install.php', { slug: theme.folder }),
    onSuccess: (result) => {
      toast.success(result.already_installed ? pt('tema_zaten_kurulu') : pt('tema_kuruldu'))
      void client.invalidateQueries({ queryKey: ['themes'] })
      void client.invalidateQueries({ queryKey: ['themes-gallery'] })
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const official = gallery.data?.themes ?? []
  const officialSlugs = new Set(official.map((theme) => theme.slug))
  const extraInstalled = installedThemes
    .filter((theme) => !officialSlugs.has(theme.slug))
    .sort((a, b) => Number(b.is_active) - Number(a.is_active))

  const cards: CardTheme[] = [
    ...extraInstalled.map((theme) => ({
      key: `installed-${theme.slug}-${theme.version}`,
      slug: theme.slug,
      name: theme.name,
      version: theme.version,
      author: theme.author ?? 'HayOS',
      description: theme.description,
      engine: theme.engine ?? 'mustache',
      supports: theme.supports ?? ['home'],
      blocks: theme.blocks ?? 0,
      tags: theme.tags ?? [],
      categories: [],
      appearance: 'light',
      preview_url: theme.preview_url,
      installed: true,
      active: theme.is_active,
      installedTheme: theme,
    })),
    ...official.map((theme) => ({
      key: `official-${theme.slug}`,
      slug: theme.slug,
      name: theme.name,
      version: theme.version,
      author: theme.author,
      description: theme.description,
      engine: theme.engine,
      supports: theme.supports,
      blocks: theme.blocks,
      tags: theme.tags,
      categories: theme.categories ?? [],
      appearance: theme.appearance ?? 'light',
      preview_url: theme.preview_url,
      installed: theme.installed,
      active: theme.active,
      galleryTheme: theme,
      installedTheme: installedThemes.find((item) => item.slug === theme.slug),
    })),
  ]

  if (cards.length === 0) return null

  const categories = Array.from(new Set(official.flatMap((theme) => theme.categories ?? []))).sort((a, b) => a.localeCompare(b, 'tr'))
  const categoryCounts = new Map(categories.map((category) => [category, cards.filter((theme) => theme.categories.includes(category)).length]))
  const normalizedQuery = normalizeText(searchQuery.trim())
  const hasFilter = normalizedQuery.length > 0 || selectedCategories.length > 0 || appearanceFilter !== 'all'
  const hasChanges = hasFilter || sortBy !== 'featured'
  const filteredCards = cards.filter((theme) => {
    const matchesQuery = !normalizedQuery || [theme.name, theme.description, theme.author, ...theme.categories, ...theme.tags]
      .some((value) => normalizeText(value ?? '').includes(normalizedQuery))
    const matchesCategories = selectedCategories.length === 0 || theme.categories.some((category) => selectedCategories.includes(category))
    const matchesAppearance = appearanceFilter === 'all' || theme.appearance === appearanceFilter
    return matchesQuery && matchesCategories && matchesAppearance
  })
  const visibleCards = sortBy === 'az'
    ? [...filteredCards].sort((a, b) => a.name.localeCompare(b.name, 'tr'))
    : sortBy === 'za'
      ? [...filteredCards].sort((a, b) => b.name.localeCompare(a.name, 'tr'))
      : filteredCards
  const toggleCategory = (category: string) => {
    setSelectedCategories((current) => current.includes(category) ? current.filter((item) => item !== category) : [...current, category])
  }
  const clearFilters = () => {
    setSearchQuery('')
    setSelectedCategories([])
    setAppearanceFilter('all')
    setSortBy('featured')
  }

  return (
    <section aria-label={pt('resmi_tema_galerisi')} className="space-y-3">
      <div ref={filterBarRef} className="relative z-30 w-full rounded-xl border border-border bg-card p-2.5">
        <div className="flex flex-col gap-2 lg:flex-row lg:items-center">
          <div className="relative min-w-0 flex-1">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <Input value={searchQuery} onChange={(event) => setSearchQuery(event.target.value)} placeholder={pt('tema_ara')} aria-label={pt('tema_ara')} className="h-9 w-full pl-8 pr-8 text-sm" />
            {searchQuery ? (
              <button type="button" className="absolute right-2 top-1/2 inline-flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground" aria-label={pt('aramayi_temizle')} onClick={() => setSearchQuery('')}>
                <X className="size-3.5" aria-hidden="true" />
              </button>
            ) : null}
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <div className="relative">
              <Button
                type="button"
                variant="outline"
                size="sm"
                className={`h-9 gap-2 rounded-full px-3 text-sm font-medium ${selectedCategories.length > 0 ? 'border-primary/50 bg-primary/10' : ''}`}
                aria-haspopup="menu"
                aria-expanded={openMenu === 'categories'}
                aria-label={pt('kategoriler')}
                onClick={() => setOpenMenu(openMenu === 'categories' ? null : 'categories')}
              >
                <SlidersHorizontal className="size-4 text-muted-foreground" aria-hidden="true" />
                <span>{selectedCategories.length === 0 ? pt('kategoriler') : selectedCategories.length === 1 ? selectedCategories[0] : `${pt('kategoriler')} · ${selectedCategories.length}`}</span>
                <ChevronDown className={`size-4 text-muted-foreground transition-transform ${openMenu === 'categories' ? 'rotate-180' : ''}`} aria-hidden="true" />
              </Button>
              {openMenu === 'categories' ? (
                <div role="menu" aria-label={pt('kategoriler')} className="absolute left-0 top-full z-50 mt-2 w-72 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-border bg-popover p-2 shadow-2xl">
                  <div className="flex items-center justify-between gap-2 px-1.5 pb-2 pt-1">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{pt('kategoriler')}</p>
                    {selectedCategories.length > 0 ? <button type="button" className="text-xs font-medium text-muted-foreground underline-offset-2 hover:text-foreground hover:underline" onClick={() => setSelectedCategories([])}>{pt('tum_kategoriler')}</button> : null}
                  </div>
                  <div className="max-h-72 space-y-0.5 overflow-y-auto pr-0.5">
                    {categories.map((category) => {
                      const active = selectedCategories.includes(category)
                      return (
                        <button
                          key={category}
                          type="button"
                          role="menuitemcheckbox"
                          aria-checked={active}
                          className={`flex h-8 w-full items-center justify-between gap-2 rounded-md px-2 text-left text-sm transition-colors ${active ? 'bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                          onClick={() => { toggleCategory(category); setOpenMenu(null) }}
                        >
                          <span className="flex min-w-0 items-center gap-2">
                            <span className={`flex size-4 shrink-0 items-center justify-center rounded-[4px] border ${active ? 'border-primary bg-primary text-primary-foreground' : 'border-input bg-background'}`}>
                              {active ? <Check className="size-3" aria-hidden="true" /> : null}
                            </span>
                            <span className="truncate">{category}</span>
                          </span>
                          <span className="shrink-0 text-xs tabular-nums text-muted-foreground">{categoryCounts.get(category) ?? 0}</span>
                        </button>
                      )
                    })}
                  </div>
                </div>
              ) : null}
            </div>
            <div className="relative">
              <Button
                type="button"
                variant="outline"
                size="sm"
                className={`h-9 gap-2 rounded-full px-3 text-sm font-medium ${appearanceFilter !== 'all' ? 'border-primary/50 bg-primary/10' : ''}`}
                aria-haspopup="menu"
                aria-expanded={openMenu === 'appearance'}
                aria-label={pt('gorunum')}
                onClick={() => setOpenMenu(openMenu === 'appearance' ? null : 'appearance')}
              >
                <Eye className="size-4 text-muted-foreground" aria-hidden="true" />
                <span>{appearanceFilter === 'all' ? pt('gorunum') : appearanceFilter === 'light' ? pt('tema_acik') : appearanceFilter === 'dark' ? pt('tema_koyu') : pt('tema_koyu_acik')}</span>
                <ChevronDown className={`size-4 text-muted-foreground transition-transform ${openMenu === 'appearance' ? 'rotate-180' : ''}`} aria-hidden="true" />
              </Button>
              {openMenu === 'appearance' ? (
                <div role="menu" aria-label={pt('gorunum')} className="absolute left-0 top-full z-50 mt-2 w-48 overflow-hidden rounded-xl border border-border bg-popover p-1.5 shadow-2xl">
                  {([['all', 'tema_tumu'], ['light', 'tema_acik'], ['dark', 'tema_koyu'], ['mixed', 'tema_koyu_acik']] as const).map(([value, key]) => {
                    const active = appearanceFilter === value
                    return (
                      <button
                        key={value}
                        type="button"
                        role="menuitemradio"
                        aria-checked={active}
                        className={`flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm transition-colors ${active ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                        onClick={() => { setAppearanceFilter(value); setOpenMenu(null) }}
                      >
                        <span className="flex size-4 shrink-0 items-center justify-center">{active ? <Check className="size-3.5" aria-hidden="true" /> : null}</span>
                        <span>{pt(key)}</span>
                      </button>
                    )
                  })}
                </div>
              ) : null}
            </div>
            <div className="relative">
              <Button
                type="button"
                variant="outline"
                size="sm"
                className={`h-9 gap-2 rounded-full px-3 text-sm font-medium ${sortBy !== 'featured' ? 'border-primary/50 bg-primary/10' : ''}`}
                aria-haspopup="menu"
                aria-expanded={openMenu === 'sort'}
                aria-label={pt('tema_siralama')}
                onClick={() => setOpenMenu(openMenu === 'sort' ? null : 'sort')}
              >
                <ArrowUpDown className="size-4 text-muted-foreground" aria-hidden="true" />
                <span>{sortBy === 'az' ? pt('siralama_az') : sortBy === 'za' ? pt('siralama_za') : pt('siralama_onerilen')}</span>
                <ChevronDown className={`size-4 text-muted-foreground transition-transform ${openMenu === 'sort' ? 'rotate-180' : ''}`} aria-hidden="true" />
              </Button>
              {openMenu === 'sort' ? (
                <div role="menu" aria-label={pt('tema_siralama')} className="absolute right-0 top-full z-50 mt-2 w-52 overflow-hidden rounded-xl border border-border bg-popover p-1.5 shadow-2xl">
                  <p className="px-2.5 pb-1.5 pt-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{pt('tema_siralama')}</p>
                  {([['featured', 'siralama_onerilen'], ['az', 'siralama_az'], ['za', 'siralama_za']] as const).map(([value, key]) => {
                    const active = sortBy === value
                    return (
                      <button
                        key={value}
                        type="button"
                        role="menuitemradio"
                        aria-checked={active}
                        className={`flex h-9 w-full items-center gap-2 rounded-lg px-2.5 text-left text-sm transition-colors ${active ? 'bg-muted text-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                        onClick={() => { setSortBy(value); setOpenMenu(null) }}
                      >
                        <span className="flex size-4 shrink-0 items-center justify-center">{active ? <Check className="size-3.5" aria-hidden="true" /> : null}</span>
                        <span>{pt(key)}</span>
                      </button>
                    )
                  })}
                </div>
              ) : null}
            </div>
            {hasChanges ? (
              <Button type="button" variant="ghost" size="sm" className="h-9 gap-1.5 rounded-full px-2.5 text-xs" aria-label={pt('filtreleri_temizle')} onClick={() => { clearFilters(); setOpenMenu(null) }}>
                <RotateCcw className="size-3.5" aria-hidden="true" />
                <span className="hidden sm:inline">{pt('filtreleri_temizle')}</span>
              </Button>
            ) : null}
          </div>
        </div>
      </div>
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {visibleCards.map((theme) => {
          const installedRef = theme.installedTheme
          const chips = theme.categories.length > 0 ? theme.categories : theme.tags
          return (
            <Card key={theme.key} className="min-w-0 gap-0 overflow-hidden py-0 shadow-none">
              <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-3">
                <div className="flex min-w-0 items-center gap-2">
                  <CardTitle className="truncate text-base">{theme.name}</CardTitle>
                  <span className="shrink-0 text-xs text-muted-foreground">v{theme.version}</span>
                </div>
                {theme.active ? (
                  <span className="flex shrink-0 items-center gap-1 text-xs font-medium text-foreground"><CheckCircle2 className="size-3.5" aria-hidden="true" />{pt('yayinda')}</span>
                ) : theme.installed ? (
                  <span className="shrink-0 text-xs font-medium text-muted-foreground">{pt('kurulu')}</span>
                ) : null}
              </div>
              <div className="relative border-b border-border bg-muted/20 p-2">
                {theme.preview_url ? (
                  <ThemePreviewFrame title={pt('tg_preview_title', { ad: theme.name })} src={theme.preview_url} />
                ) : (
                  <div className="flex h-48 w-full items-center justify-center rounded-md border border-border bg-background text-xs text-muted-foreground">{pt('onizleme_hazirlaniyor')}</div>
                )}
                {theme.preview_url ? (
                  <Button
                    type="button"
                    variant="secondary"
                    size="xs"
                    className="absolute right-4 top-4 shadow-sm"
                    onClick={() => {
                      if (theme.installed && installedRef && onPreview) onPreview(installedRef)
                      else if (theme.galleryTheme) setGalleryPreview(theme.galleryTheme)
                    }}
                  >
                    <Eye aria-hidden="true" />{pt('onizle')}
                  </Button>
                ) : null}
              </div>
              <CardContent className="space-y-3 px-5 pb-5 pt-5">
                <p className="text-sm text-muted-foreground">{theme.description}</p>
                {chips.length > 0 ? (
                  <div className="flex flex-wrap gap-1.5">
                    {chips.map((tag) => <span key={tag} className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">{tag}</span>)}
                  </div>
                ) : null}
              </CardContent>
              <CardFooter className="mt-auto flex items-center justify-between gap-2">
                <p className="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                  {theme.engine} · {pt('tg_template_count', { sayi: theme.supports.length })} · {theme.blocks > 0 ? pt('tg_block_count', { sayi: theme.blocks }) : pt('tg_no_blocks')}
                </p>
                <div className="flex shrink-0 items-center gap-1.5">
                  {!theme.installed ? (
                    <Button size="sm" onClick={() => theme.galleryTheme && install.mutate(theme.galleryTheme)} disabled={install.isPending}>
                      {install.isPending ? <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> : <Download className="size-4" aria-hidden="true" />}
                      {install.isPending ? pt('kuruluyor') : pt('kur')}
                    </Button>
                  ) : (
                    <>
                      {!theme.active ? (
                        <>
                          <Button size="sm" onClick={() => installedRef && onActivate?.(installedRef)} disabled={activatePendingId === installedRef?.id}>
                            {activatePendingId === installedRef?.id ? <LoaderCircle className="size-4 animate-spin" aria-hidden="true" /> : null}
                            {activatePendingId === installedRef?.id ? pt('yayinlaniyor') : pt('etkinlestir')}
                          </Button>
                          {installedRef && onDelete ? (
                            <AlertDialog>
                              <AlertDialogTrigger asChild>
                                <Button variant="ghost" size="icon" className="size-8" aria-label={pt('tg_delete_aria', { ad: theme.name })} disabled={deletePendingId === installedRef.id}>
                                  <Trash2 className="size-4 text-destructive" />
                                </Button>
                              </AlertDialogTrigger>
                              <AlertDialogContent>
                                <AlertDialogHeader>
                                  <AlertDialogTitle>{pt('tema_silinsin_mi')}</AlertDialogTitle>
                                  <AlertDialogDescription>{pt('yayindaki_tema_silinemez_bu_surum_depoda')}</AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                  <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
                                  <AlertDialogAction className="bg-destructive text-destructive-foreground hover:bg-destructive/90" onClick={() => onDelete(installedRef.id)}>{pt('sil')}</AlertDialogAction>
                                </AlertDialogFooter>
                              </AlertDialogContent>
                            </AlertDialog>
                          ) : null}
                        </>
                      ) : (
                        <Button variant="outline" size="sm" asChild>
                          <Link to="/themes/edit"><Pencil aria-hidden="true" />{pt('duzenle')}</Link>
                        </Button>
                      )}
                    </>
                  )}
                </div>
              </CardFooter>
            </Card>
          )
        })}
        {visibleCards.length === 0 ? (
          <div className="col-span-full flex flex-col items-center gap-3 rounded-lg border border-dashed border-border py-10 text-center">
            <p className="text-sm text-muted-foreground">{pt('tema_bulunamadi')}</p>
            <Button type="button" variant="outline" size="sm" onClick={clearFilters}>{pt('filtreleri_temizle')}</Button>
          </div>
        ) : null}
      </div>
      <Dialog open={Boolean(galleryPreview)} onOpenChange={(open) => { if (!open) setGalleryPreview(null) }}>
        <DialogContent className="h-[750px] w-[1000px] max-h-[calc(100dvh_-_2rem)] max-w-[calc(100%_-_2rem)] overflow-hidden flex flex-col sm:max-w-[calc(100%_-_2rem)]">
          <DialogHeader className="shrink-0"><DialogTitle>{pt('tg_gallery_preview_title', { ad: galleryPreview?.name ?? '' })}</DialogTitle></DialogHeader>
          {galleryPreview ? (
            <iframe title={pt('tg_preview_title', { ad: galleryPreview.name })} src={galleryPreview.preview_url} sandbox="allow-same-origin" className="min-h-0 w-full flex-1 rounded-lg border border-border bg-background" />
          ) : null}
        </DialogContent>
      </Dialog>
    </section>
  )
}
