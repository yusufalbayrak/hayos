import { createContext, useContext, useMemo, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import { Activity, ArrowRightLeft, BarChart3, ClipboardList, Folder, Gauge, Image, KeyRound, Layers, LayoutDashboard, LayoutTemplate, Mail, MapPin, Menu, MessageCircle, PenLine, Route, Search, ShieldCheck, SlidersHorizontal, Sparkles, SwatchBook, Tag, Terminal, UserRound, Users } from 'lucide-react'

export type ModuleConfig = {
  label: string
  icon: string
  route: string
  template: string | null
  group: 'content' | 'system'
  page: string | null
  editor: string | null
}

export type ModuleMap = Record<string, ModuleConfig>
export type ModuleUsageFlags = { store: boolean; fleet: boolean }
export type PanelEdition = 'core' | 'pro' | 'commerce'

// Yol -> modul anahtari eslemesi: dogrudan adres yazildiginda paket/rol disi
// sayfayi acmadan once AppShell bu haritayla kontrol eder.
const MODULE_ROUTES: Record<string, string> = {
  '/pages': 'pages', '/posts': 'posts', '/categories': 'categories', '/media': 'media',
  '/subscribers': 'subscribers', '/search': 'search', '/analytics': 'analytics', '/comments': 'comments',
  '/forms': 'forms', '/templates': 'templates', '/menus': 'menus', '/themes': 'themes',
  '/seo': 'seo', '/seo-panosu': 'seo_panosu', '/geo': 'geo', '/plugins': 'plugins',
  '/integrations': 'integrations', '/seo-denetimi': 'seo_denetimi', '/seo-indeks': 'seo_indeks',
  '/geo-motoru': 'geo_motoru', '/ai-yonlendirmeleri': 'ai_referrals', '/hiz-motoru': 'perf_engine',
  '/magaza': 'store', '/saticilar': 'sellers', '/urun-moderasyonu': 'store_moderation',
  '/hakedisler': 'payouts', '/fleet': 'fleet', '/redirects': 'redirects', '/locations': 'locations',
  '/settings': 'settings', '/mail': 'mail', '/security': 'security', '/system': 'system',
  '/users': 'users', '/api': 'api', '/logs': 'logs',
}

export function moduleForPath(pathname: string): string | null {
  const clean = pathname.replace(/\/+$/, '') || '/'
  if (clean === '/') return null
  let best: [string, string] | null = null
  for (const prefix of Object.keys(MODULE_ROUTES)) {
    if (clean === prefix || clean.startsWith(prefix + '/')) {
      if (!best || prefix.length > best[0].length) best = [prefix, MODULE_ROUTES[prefix]]
    }
  }
  return best ? best[1] : null
}

const ICON_MAP: Record<string, typeof LayoutDashboard> = {
  LayoutDashboard, Layers, PenLine, Folder, Image, Tag, Users, UserRound, Search,
  MessageCircle, ClipboardList, LayoutTemplate, Menu, Terminal, SwatchBook, Gauge,
  SlidersHorizontal, ShieldCheck, Activity, KeyRound, Sparkles, Mail, BarChart3,
  Route, ArrowRightLeft, MapPin,
}

const ModuleContext = createContext<{
  modules: ModuleMap
  flags: ModuleUsageFlags
  edition: PanelEdition
  loading: boolean
  getIcon: (name: string) => typeof LayoutDashboard
}>({ modules: {}, flags: { store: false, fleet: false }, edition: 'commerce', loading: true, getIcon: () => LayoutDashboard })

export function useModules() {
  return useContext(ModuleContext)
}

export function ModuleProvider({ children }: { children: ReactNode }) {
  const query = useQuery({
    queryKey: ['modules'],
    queryFn: () => api.get<{ ok: true; modules: ModuleMap; flags?: Partial<ModuleUsageFlags>; edition?: string }>('modules_list.php').then((r) => ({
      modules: r.modules,
      flags: { store: r.flags?.store === true, fleet: r.flags?.fleet === true },
      edition: (r.edition === 'core' || r.edition === 'pro' || r.edition === 'commerce' ? r.edition : 'commerce') as PanelEdition,
    })),
  })

  const getIcon = useMemo(() => (name: string) => ICON_MAP[name] ?? LayoutDashboard, [])
  const edition = query.data?.edition ?? 'commerce'

  return (
    <ModuleContext.Provider value={{ modules: query.data?.modules ?? {}, flags: query.data?.flags ?? { store: false, fleet: false }, edition, loading: query.isLoading, getIcon }}>
      {children}
    </ModuleContext.Provider>
  )
}
