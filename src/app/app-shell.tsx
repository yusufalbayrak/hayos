import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { ChevronDown, ExternalLink, HelpCircle, LayoutDashboard, LogOut, Moon, Search, Sun, type LucideIcon } from 'lucide-react'
import { useTheme } from 'next-themes'
import { useQuery } from '@tanstack/react-query'
import { api, bootstrapCsrf } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command'
import { Sidebar, SidebarContent, SidebarFooter, SidebarGroup, SidebarGroupContent, SidebarGroupLabel, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, SidebarProvider, SidebarTrigger, useSidebar } from '@/components/ui/sidebar'
import { toast } from 'sonner'
import { moduleForPath, useModules } from '@/lib/modules'
import { LoadingState } from '@/components/shared/page'
import { KeyboardShortcutsHelp } from '@/components/shared/ux/keyboard-shortcuts-help'
import { pt } from '@/lib/i18n'
import { PublishButton } from '@/components/shared/publish-button'
import { siteUrl } from '@/lib/site-url'

type NavItem = { to: string; label: string; icon: LucideIcon }
type NavGroupId = 'content' | 'growth' | 'store' | 'system' | 'advanced'
type NavGroup = { id: NavGroupId; label: string; items: NavItem[] }

const isRouteActive = (pathname: string, to: string): boolean => (to === '/' ? pathname === '/' : (pathname === to || pathname.startsWith(to + '/')))

const NAV_GROUP_OPEN_KEY = 'hayos:sidebar-open-group:v1'

// Üstte her zaman görünen sabit kısayollar; modül anahtarları config/modules.php ile aynı.
const SHORTCUT_MODULE_KEYS = ['pages', 'posts', 'media', 'seo_panosu']

// Sidebar grupları: modül anahtarları config/modules.php'deki anahtarlarla aynıdır.
// Bilinmeyen yeni modüller Gelişmiş grubuna düşer; menüde kaybolmaz.
const NAV_GROUP_MODULE_KEYS: Record<NavGroupId, string[]> = {
  content: ['categories', 'templates', 'menus', 'comments', 'forms', 'subscribers', 'analytics'],
  growth: ['seo', 'seo_denetimi', 'seo_indeks', 'geo', 'geo_motoru', 'ai_referrals', 'perf_engine', 'redirects', 'mail'],
  store: ['store', 'sellers', 'store_moderation', 'payouts', 'fleet'],
  system: ['themes', 'locations', 'users', 'security', 'system', 'settings'],
  advanced: ['plugins', 'api', 'integrations', 'logs'],
}

const NAV_GROUP_LABELS: Record<NavGroupId, string> = {
  content: 'icerik',
  growth: 'seo_ve_buyume',
  store: 'magaza_ve_fleet',
  system: 'sistem',
  advanced: 'gelismis',
}

const Navigation = ({ items }: { items: NavItem[] }) => {
  const location = useLocation()
  return <SidebarMenu>{items.map((item) => { const isActive = isRouteActive(location.pathname, item.to); return <SidebarMenuItem key={item.to}><SidebarMenuButton asChild isActive={isActive} tooltip={item.label}><NavLink to={item.to} end={item.to === '/'}><item.icon aria-hidden="true" strokeWidth={1.75} /><span className="capitalize group-data-[collapsible=icon]:hidden">{item.label}</span>{" "}<span className="sr-only">{isActive ? `, ${pt('etkin_sayfa')}` : ''}</span></NavLink></SidebarMenuButton></SidebarMenuItem> })}</SidebarMenu>
}

function loadOpenGroup(groups: NavGroup[], activeId: NavGroupId | null): NavGroupId | null {
  // Aktif sayfanın grubu her zaman önceliklidir; grupsuz sayfalarda (Panel/kısayollar) son açık grup hatırlanır.
  if (activeId !== null) return activeId
  try {
    const raw = window.localStorage.getItem(NAV_GROUP_OPEN_KEY)
    if (raw && groups.some((group) => group.id === raw)) return raw as NavGroupId
  } catch {
    // depolama kapalıysa tüm gruplar kapalı kalır
  }
  return null
}

function SidebarNav({ shortcuts, groups }: { shortcuts: NavItem[]; groups: NavGroup[] }) {
  const location = useLocation()
  const { state, isMobile } = useSidebar()
  const activeId = groups.find((group) => group.items.some((item) => isRouteActive(location.pathname, item.to)))?.id ?? null
  // Tek açık grup (akordeon). undefined: gruplar henüz yüklenmedi; kayıtlı durumu ezmemek için bekler.
  const [openGroup, setOpenGroup] = useState<NavGroupId | null | undefined>(undefined)
  const lastPath = useRef(location.pathname)

  useEffect(() => {
    if (openGroup !== undefined || groups.length === 0) return
    setOpenGroup(loadOpenGroup(groups, activeId))
  }, [openGroup, groups, activeId])

  // Rota değişince hedef grubu aç; kısayol/Panel sayfasına geçince tüm grupları kapat.
  // Aynı sayfadayken kullanıcı açık grubu elle kapatabilsin diye lastPath korunur.
  useEffect(() => {
    if (openGroup === undefined || lastPath.current === location.pathname) return
    lastPath.current = location.pathname
    setOpenGroup(activeId)
  }, [activeId, location.pathname, openGroup])

  useEffect(() => {
    if (openGroup === undefined) return
    try {
      window.localStorage.setItem(NAV_GROUP_OPEN_KEY, openGroup ?? '')
    } catch {
      // depolama kapalıysa menü yine çalışır
    }
  }, [openGroup])

  const collapsed = state === 'collapsed' && !isMobile
  return (
    <SidebarContent>
      <SidebarGroup>
        <SidebarGroupLabel>{pt('hizli_erisim')}</SidebarGroupLabel>
        <SidebarGroupContent><Navigation items={shortcuts} /></SidebarGroupContent>
      </SidebarGroup>
      {groups.map((group) => {
        const open = collapsed || openGroup === group.id
        return (
          <SidebarGroup key={group.id}>
            <SidebarGroupLabel asChild>
              <button
                type="button"
                className={cn('h-9 w-full cursor-pointer text-left hover:bg-sidebar-accent hover:text-sidebar-accent-foreground', collapsed && 'pointer-events-none')}
                onClick={() => setOpenGroup((prev) => (prev === group.id ? null : group.id))}
                aria-expanded={open}
                aria-controls={`nav-group-${group.id}`}
                aria-hidden={collapsed || undefined}
                tabIndex={collapsed ? -1 : undefined}
              >
                <span className="truncate">{group.label}</span>
                <span className="ml-auto rounded bg-sidebar-accent/60 px-1.5 py-0.5 text-[11px] tabular-nums">{group.items.length}</span>
                <ChevronDown aria-hidden="true" className={cn('ml-1 size-3.5 shrink-0 transition-transform', !open && '-rotate-90')} />
              </button>
            </SidebarGroupLabel>
            <SidebarGroupContent id={`nav-group-${group.id}`} hidden={!open}>
              <Navigation items={group.items} />
            </SidebarGroupContent>
          </SidebarGroup>
        )
      })}
    </SidebarContent>
  )
}

// Sol menüde gösterilmeyen, ama ⌘K paletinde ve rota da erişilebilir sayfalar.
const HIDDEN_MENU_ROUTES = new Set(['/search'])

// Pencereler (portal: body) pencereye degil icerik alanina ortalanir:
// kenar cubugu genisliginin yarisini belge kokundeki degiskene yazar.
function DialogShiftSync() {
  const { state, isMobile } = useSidebar()
  useEffect(() => {
    const shift = isMobile ? '0px' : state === 'collapsed' ? '1.5rem' : '7.75rem'
    document.documentElement.style.setProperty('--hayos-dialog-shift', shift)
  }, [state, isMobile])
  return null
}

export function AppShell() {
  const [commandOpen, setCommandOpen] = useState(false)
  const [shortcutsOpen, setShortcutsOpen] = useState(false)
  const navigate = useNavigate()
  const location = useLocation()
  const { resolvedTheme, setTheme } = useTheme()
  const { modules, getIcon, flags, edition, loading: modulesLoading } = useModules()
  const requestedModule = moduleForPath(location.pathname)
  const blockedModule = !modulesLoading && requestedModule !== null && !modules[requestedModule]

  const version = useQuery({
    queryKey: ['app', 'version'],
    queryFn: () => api.get<{ version?: string; product?: { name?: string; tagline?: string; author_url?: string; version?: string } }>('auth_me.php').then((response) => response),
    staleTime: 5 * 60 * 1000,
  }).data
  const authorUrl = version?.product?.author_url ?? 'https://yusufalbayrak.dev'

  async function logout(): Promise<void> {
    try { await api.post('auth_logout.php', {}) } catch { /* Oturum yine kapatılır. */ }
    window.location.assign('/admin/login.php')
  }

  useEffect(() => { void bootstrapCsrf().catch((error: unknown) => { console.error(pt('csrf_baslatilamadi'), error); toast.error(pt('guvenlik_jetonu_alinamadi_sayfayi_yenile')) }) }, [])
  useEffect(() => {
    const listener = (event: KeyboardEvent) => {
      if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault()
        setCommandOpen(true)
      }
      if ((event.metaKey || event.ctrlKey) && (event.key === '/' || event.key === '?')) {
        event.preventDefault()
        setShortcutsOpen(true)
      }
    }
    window.addEventListener('keydown', listener)
    return () => window.removeEventListener('keydown', listener)
  }, [])

  function go(path: string): void { setCommandOpen(false); navigate(path) }
  const isDark = resolvedTheme !== 'light'
  function chooseTheme(next: 'dark' | 'light'): void { setTheme(next); toast.success(next === 'dark' ? pt('koyu_tema_acildi') : pt('acik_tema_acildi')) }

  // Modül etiketleri sunucudan Türkçe gelir; bilinenler panel diline eşlenir.
  // (Bilinmeyen/özel modül etiketi aynen gösterilir.) Eşleme render anında
  // yapılır; dil değişiminde ağaç zaten yeniden kurulur.
  const moduleLabel = (label: string): string => ({
    'Sayfalar': pt('sayfalar'),
    'Yazılar': pt('yazilar'),
    'Kategoriler': pt('kategoriler'),
    'Medya': pt('medya'),
    'Aboneler': pt('aboneler'),
    'Yorumlar': pt('yorumlar'),
    'Formlar': pt('formlar'),
    'Şablonlar': pt('sablonlar'),
    'Menüler': pt('menuler'),
    'Sistem Logları': pt('sistem_loglari'),
    'Temalar': pt('temalar'),
    'GEO Takibi': pt('geo_takibi'),
    'SEO Panosu': pt('seo_panosu'),
    'SEO Sağlığı': pt('seo_sagligi'),
    'Ayarlar': pt('ayarlar'),
    'Hesap ve Güvenlik': pt('hesap_ve_guvenlik'),
    'Sistem Durumu': pt('sistem_durumu'),
    'Kullanıcılar': pt('kullanicilar'),
    'API ve Webhook': pt('api_ve_webhook'),
    'Mail': pt('mail'),
    'Yönlendirmeler': pt('yonlendirmeler'),
    'Şubeler': pt('subeler'),
    'GEO Motoru': pt('geo_motoru'),
    'AI Yönlendirmeleri': pt('ai_yonlendirmeleri'),
    'Hız Motoru': pt('hiz_motoru'),
    'SEO Denetimi': pt('seo_denetimi'),
    'İndeks Takibi': pt('indeks_takibi'),
    'Eklentiler': pt('eklentiler'),
    'Entegrasyonlar': pt('entegrasyonlar'),
    'Mağaza': pt('magaza'),
    'Satıcılar': pt('saticilar'),
    'Ürün Moderasyonu': pt('urun_moderasyonu'),
    'Hakedişler': pt('hakedisler'),
    'Analiz': pt('analiz'),
    'Ara': pt('ara'),
    'Fleet': pt('fleet'),
  }[label] ?? label)

  const shortcutItems = useMemo<NavItem[]>(() => {
    const items: NavItem[] = [{ to: '/', label: pt('panel'), icon: LayoutDashboard }]
    for (const key of SHORTCUT_MODULE_KEYS) {
      const mod = modules[key]
      if (!mod || HIDDEN_MENU_ROUTES.has(mod.route)) continue
      items.push({ to: mod.route, label: moduleLabel(mod.label), icon: getIcon(mod.icon) })
    }
    return items
  }, [modules, getIcon])

  const navGroups = useMemo<NavGroup[]>(() => {
    const groups = (Object.keys(NAV_GROUP_MODULE_KEYS) as NavGroupId[]).map((id) => {
      const items: NavItem[] = []
      for (const key of NAV_GROUP_MODULE_KEYS[id]) {
        const mod = modules[key]
        if (!mod || HIDDEN_MENU_ROUTES.has(mod.route)) continue
        items.push({ to: mod.route, label: moduleLabel(mod.label), icon: getIcon(mod.icon) })
      }
      return { id, label: pt(NAV_GROUP_LABELS[id]), items }
    })
    const known = new Set([...Object.values(NAV_GROUP_MODULE_KEYS).flat(), ...SHORTCUT_MODULE_KEYS])
    const advanced = groups.find((group) => group.id === 'advanced')
    if (advanced) {
      for (const [key, mod] of Object.entries(modules)) {
        if (known.has(key) || HIDDEN_MENU_ROUTES.has(mod.route)) continue
        advanced.items.push({ to: mod.route, label: moduleLabel(mod.label), icon: getIcon(mod.icon) })
      }
    }
    const storeRouteActive = NAV_GROUP_MODULE_KEYS.store.some((key) => {
      const mod = modules[key]
      return mod !== undefined && isRouteActive(location.pathname, mod.route)
    })
    return groups.filter((group) => group.items.length > 0 && (group.id !== 'store' || flags.store || flags.fleet || storeRouteActive))
  }, [modules, getIcon, flags.store, flags.fleet, location.pathname])

  return (
    <SidebarProvider>
      <DialogShiftSync />
      <Sidebar collapsible="icon" className="border-r border-sidebar-border">
        <SidebarHeader className="px-3 py-4 group-data-[collapsible=icon]:px-0">
          <Link to="/" className="flex items-center gap-2 px-2 text-sidebar-foreground group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
            <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-primary text-sm font-bold text-primary-foreground">H</span>
            <span className="font-semibold tracking-tight group-data-[collapsible=icon]:hidden">HayOS</span>
          </Link>
        </SidebarHeader>
        <SidebarNav shortcuts={shortcutItems} groups={navGroups} />
        <SidebarFooter className="p-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
          <p className="px-2 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden">HayOS v{version?.version ?? '…'} · {edition === 'core' ? 'Core' : edition === 'pro' ? 'Pro' : 'Commerce'}</p>
          <p className="flex items-center gap-1 px-2 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden">
            <span>powered by</span>
            <a href={authorUrl} target="_blank" rel="noreferrer" className="font-medium text-foreground/80 underline-offset-2 hover:underline">Yusuf Albayrak</a>
          </p>
          <a href={siteUrl('/')} target="_blank" rel="noreferrer" className="mt-1 flex items-center gap-1.5 px-2 py-1 text-xs font-medium text-foreground/80 hover:underline md:hidden">
            <ExternalLink className="size-3.5" aria-hidden="true" />{pt('siteyi_gor')}
          </a>
        </SidebarFooter>
      </Sidebar>
      <main className="flex h-dvh min-w-0 flex-1 flex-col">
        <button type="button" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-primary-foreground" onClick={() => document.getElementById('page-content')?.scrollIntoView({ block: 'start' })}>{pt('icerige_atla')}</button>
        <header className="z-20 flex h-14 shrink-0 items-center gap-2 border-b border-border bg-background/95 px-4 backdrop-blur sm:px-6">
          <SidebarTrigger aria-label={pt("menuyu_ac_veya_kapat")} className="size-9" />
          <Button variant="outline" className="hidden h-9 w-72 justify-start gap-2 text-muted-foreground lg:flex" onClick={() => setCommandOpen(true)}>
            <Search className="size-4" aria-hidden="true" />{pt('ara')}… <kbd className="ml-auto text-xs">⌘K</kbd>
          </Button>
          <div className="flex-1" />
          <div className="flex items-center gap-0.5 rounded-full border border-border bg-muted/30 p-0.5" role="group" aria-label={pt("tema_secimi")}>
            <Button variant="ghost" size="icon" className={cn('rounded-full', isDark ? 'bg-muted text-orange-400 hover:text-orange-400' : 'text-muted-foreground')} aria-label={pt("koyu_tema")} aria-pressed={isDark} onClick={() => chooseTheme('dark')}>
              <Moon className="size-4" aria-hidden="true" />
            </Button>
            <Button variant="ghost" size="icon" className={cn('rounded-full', isDark ? 'text-muted-foreground' : 'bg-muted text-amber-500 hover:text-amber-500')} aria-label={pt("acik_tema")} aria-pressed={!isDark} onClick={() => chooseTheme('light')}>
              <Sun className="size-4" aria-hidden="true" />
            </Button>
          </div>
          <PublishButton />
          <Button variant="outline" size="icon" className="lg:hidden" aria-label={pt('modul_veya_sayfa_ara')} title={pt('modul_veya_sayfa_ara')} onClick={() => setCommandOpen(true)}>
            <Search className="size-4" aria-hidden="true" />
          </Button>
          <Button variant="outline" size="sm" className="hidden md:inline-flex" asChild><a href={siteUrl('/')} target="_blank" rel="noreferrer">{pt('siteyi_gor')}</a></Button>
          <Button variant="ghost" size="icon" aria-label={pt("cikis_yap")} title={pt("cikis_yap")} onClick={() => void logout()}>
            <LogOut className="size-4" aria-hidden="true" />
          </Button>
        </header>
        <div id="page-content" className="flex min-h-0 flex-1 flex-col overflow-y-auto">
          {modulesLoading ? (
            <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><LoadingState /></div>
          ) : blockedModule ? (
            <div role="alert" className="mx-auto flex max-w-lg flex-col items-start gap-3 px-4 py-10 sm:px-6">
              <h1 className="text-xl font-semibold tracking-tight">{pt('modul_pakette_yok')}</h1>
              <p className="text-sm leading-6 text-muted-foreground">{pt('modul_pakette_yok_aciklama')}</p>
              <Button asChild><Link to="/">{pt('panele_don')}</Link></Button>
            </div>
          ) : (
            <Outlet />
          )}
        </div>
      </main>
      <CommandDialog open={commandOpen} onOpenChange={setCommandOpen}>
        <CommandInput placeholder={pt("modul_veya_sayfa_ara")} />
        <CommandList>
          <CommandEmpty>{pt('sonuc_bulunamadi')}</CommandEmpty>
          <CommandGroup heading={pt('hizli_erisim')}>
            {shortcutItems.map((item) => (
              <CommandItem key={`shortcut-${item.to}`} onSelect={() => go(item.to)}>
                <item.icon className="size-4" strokeWidth={1.75} aria-hidden="true" />
                <span>{item.label}</span>
              </CommandItem>
            ))}
          </CommandGroup>
          {navGroups.map((group) => (
            <CommandGroup key={group.id} heading={group.label}>
              {group.items.map((item) => (
                <CommandItem key={`${group.id}-${item.to}`} onSelect={() => go(item.to)}>
                  <item.icon className="size-4" strokeWidth={1.75} aria-hidden="true" />
                  <span>{item.label}</span>
                </CommandItem>
              ))}
            </CommandGroup>
          ))}
          <CommandGroup heading={pt('yardim')}>
            <CommandItem onSelect={() => { setCommandOpen(false); setShortcutsOpen(true) }}>
              <HelpCircle className="size-4" strokeWidth={1.75} aria-hidden="true" />
              <span>{pt('klavye_kisayollari')}</span>
            </CommandItem>
          </CommandGroup>
        </CommandList>
      </CommandDialog>
      <KeyboardShortcutsHelp open={shortcutsOpen} onOpenChange={setShortcutsOpen} />
    </SidebarProvider>
  )
}
