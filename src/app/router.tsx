import { lazy, Suspense, useEffect, type ComponentType, type ReactNode } from 'react'
import { createHashRouter, Navigate, RouterProvider } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { AppShell } from '@/app/app-shell'
import { LoadingState } from '@/components/shared/page'
import { RouteError } from '@/app/route-error'
import { pt } from '@/lib/i18n'

const DashboardPage = lazy(() => import('@/features/dashboard/dashboard-page'))
const MediaPage = lazy(() => import('@/features/media/media-page'))
const SubscribersPage = lazy(() => import('@/features/operations/subscribers-page'))
const ThemesPage = lazy(() => import('@/features/operations/themes-page'))
const ThemeEditorPage = lazy(() => import('@/features/operations/theme-editor-page'))
const SeoPage = lazy(() => import('@/features/operations/seo-page'))
const SeoDashboardPage = lazy(() => import('@/features/operations/seo-dashboard-page'))
const GeoPage = lazy(() => import('@/features/operations/geo-page'))
const PluginsPage = lazy(() => import('@/features/operations/plugins-page'))
const IntegrationsPage = lazy(() => import('@/features/operations/integrations-page'))
const SeoAuditPage = lazy(() => import('@/features/operations/seo-audit-page'))
const SeoIndexPage = lazy(() => import('@/features/operations/seo-index-page'))
const GeoEnginePage = lazy(() => import('@/features/operations/geo-engine-page'))
const AiReferralsPage = lazy(() => import('@/features/operations/ai-referrals-page'))
const PerfEnginePage = lazy(() => import('@/features/operations/perf-engine-page'))
const StorePage = lazy(() => import('@/features/operations/store-page'))
const SellersPage = lazy(() => import('@/features/operations/sellers-page'))
const ModerationPage = lazy(() => import('@/features/operations/moderation-page'))
const PayoutsPage = lazy(() => import('@/features/operations/payouts-page'))
const FleetPage = lazy(() => import('@/features/operations/fleet-page'))
const SettingsPage = lazy(() => import('@/features/operations/settings-page'))
const SecurityPage = lazy(() => import('@/features/operations/security-page'))
const SystemPage = lazy(() => import('@/features/operations/system-page'))
const RedirectsPage = lazy(() => import('@/features/operations/redirects-page'))
const LocationsPage = lazy(() => import('@/features/operations/locations-page'))
const MailPage = lazy(() => import('@/features/operations/mail-page'))

// Dinamik modül sayfaları
const PagesPage = lazy(() => import('@/features/pages/pages-page'))
const PageEditorPage = lazy(() => import('@/features/pages/page-editor-page'))
const PostsPage = lazy(() => import('@/features/posts/posts-page'))
const EditorPage = lazy(() => import('@/features/posts/editor-page'))
const CategoriesPage = lazy(() => import('@/features/operations/categories-page'))
const CategoryEditPage = lazy(() => import('@/features/operations/category-edit-page'))
const AnalyticsPage = lazy(() => import('@/features/analytics/analytics-page'))
const SearchPage = lazy(() => import('@/features/operations/search-page'))
const TemplatesPage = lazy(() => import('@/features/operations/templates-page'))
const MenusPage = lazy(() => import('@/features/operations/menus-page'))
const DiffPage = lazy(() => import('@/features/operations/diff-page'))
const LogsPage = lazy(() => import('@/features/operations/logs-page'))
const UsersPage = lazy(() => import('@/features/operations/users-page'))
const ApiPage = lazy(() => import('@/features/operations/api-page'))
const CommentsPage = lazy(() => import('@/features/operations/comments-page'))
const FormsPage = lazy(() => import('@/features/operations/forms-page'))

function Screen({ children }: { children: ReactNode }) {
  return <Suspense fallback={<div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><LoadingState /></div>}>{children}</Suspense>
}

function screen(Page: ComponentType): ReactNode { return <Screen><Page /></Screen> }

// Oturum kapısı: kabuk çizilmeden önce oturum doğrulanır. Doğrudan fetch
// kullanılır ki api istemcisinin 401'deki tam-sayfa login yönlendirmesi
// tetiklenmesin; yetkisiz kullanıcı standalone /admin/login.php'ye gider.
function RequireAuth(): ReactNode {
  const { isPending, isError } = useQuery({
    queryKey: ['auth', 'me'],
    queryFn: async () => {
      const response = await fetch('/admin/api/auth_me.php', { credentials: 'same-origin' })
      if (!response.ok) throw new Error('auth')
      const body: unknown = await response.json()
      if (typeof body !== 'object' || body === null || (body as { ok?: boolean }).ok !== true) throw new Error('auth')
      return body
    },
    retry: false,
    staleTime: 5 * 60 * 1000,
  })
  if (isPending) return <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><LoadingState label={pt("oturum_denetleniyor")} /></div>
  if (isError) return <LoginRedirect />
  return <AppShell />
}

// Tek giris yuzeyi standalone /admin/login.php'dir; SPA ici /login rotasi kaldirildi.
function LoginRedirect(): ReactNode {
  useEffect(() => { window.location.assign('/admin/login.php') }, [])
  return <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><LoadingState label={pt("girise_yonlendiriliyor")} /></div>
}

// Sabit route tanımları (sidebar ile uyumlu)
const contentRoutes = [
  { path: 'pages', element: screen(PagesPage) },
  { path: 'pages/:id', element: screen(PageEditorPage) },
  { path: 'posts', element: screen(PostsPage) },
  { path: 'posts/new', element: screen(EditorPage) },
  { path: 'posts/:id', element: screen(EditorPage) },
  { path: 'categories', element: screen(CategoriesPage) },
  { path: 'categories/:id', element: screen(CategoryEditPage) },
  { path: 'search', element: screen(SearchPage) },
  { path: 'templates', element: screen(TemplatesPage) },
  { path: 'menus', element: screen(MenusPage) },
  { path: 'diff', element: screen(DiffPage) },
  { path: 'logs', element: screen(LogsPage) },
  { path: 'media', element: screen(MediaPage) },
  { path: 'subscribers', element: screen(SubscribersPage) },
  { path: 'analytics', element: screen(AnalyticsPage) },
]

const systemRoutes = [
  { path: 'themes', element: screen(ThemesPage) },
  { path: 'themes/edit', element: screen(ThemeEditorPage) },
  { path: 'seo', element: screen(SeoPage) },
  { path: 'seo-panosu', element: screen(SeoDashboardPage) },
  { path: 'geo', element: screen(GeoPage) },
  { path: 'plugins', element: screen(PluginsPage) },
  { path: 'integrations', element: screen(IntegrationsPage) },
  { path: 'seo-denetimi', element: screen(SeoAuditPage) },
  { path: 'seo-indeks', element: screen(SeoIndexPage) },
  { path: 'geo-motoru', element: screen(GeoEnginePage) },
  { path: 'ai-yonlendirmeleri', element: screen(AiReferralsPage) },
  { path: 'hiz-motoru', element: screen(PerfEnginePage) },
  { path: 'magaza', element: screen(StorePage) },
  { path: 'saticilar', element: screen(SellersPage) },
  { path: 'urun-moderasyonu', element: screen(ModerationPage) },
  { path: 'hakedisler', element: screen(PayoutsPage) },
  { path: 'fleet', element: screen(FleetPage) },
  { path: 'redirects', element: screen(RedirectsPage) },
  { path: 'locations', element: screen(LocationsPage) },
  { path: 'settings', element: screen(SettingsPage) },
  { path: 'mail', element: screen(MailPage) },
  { path: 'security', element: screen(SecurityPage) },
  { path: 'system', element: screen(SystemPage) },
  { path: 'users', element: screen(UsersPage) },
  { path: 'api', element: screen(ApiPage) },
  { path: 'comments', element: screen(CommentsPage) },
  { path: 'forms', element: screen(FormsPage) },
]

export function AppRouter() {
  const router = createHashRouter([
    {
      element: <RequireAuth />,
      errorElement: <RouteError />,
      children: [
        { index: true, element: screen(DashboardPage) },
        ...contentRoutes,
        ...systemRoutes,
        { path: '*', element: <Navigate to="/" replace /> },
      ],
    },
  ])

  return <RouterProvider router={router} />
}
