export type PostStatus = 'draft' | 'scheduled' | 'published' | 'archived'

export interface Category {
  id: number
  slug: string
  name: string
  post_count: number
  descr?: string
  meta_title?: string
  meta_description?: string
  og_image?: string
  no_index?: boolean | number
}
export interface Page { id: number; slug: string; title: string; body: string; status?: string; template?: string | null; cover_image?: string | null; cover_alt?: string; descr?: string; parent_id?: number | null; sort_order?: number; path?: string; updated_at: string }

export interface AdminUser { id: number; username: string; role?: UserRole }
export type UserRole = 'admin' | 'editor' | 'author'
export interface ManagedUser { id: number; username: string; email?: string | null; role: UserRole; status: 'active' | 'disabled'; totp_required?: number; totp_enabled?: number; created_at?: string }
export interface PostRow {
  id: number; slug: string; title: string; short: string; category: string; category_id: number | null; status: PostStatus
  published_at: string | null; words: number; reading_min: number; seo_score: number; updated_at: string
}
export interface PostDetail extends PostRow {
  descr: string; cover_alt: string; cover_image?: string; ozet: string; body: string; faq: Array<[string, string]>; file?: string
  meta_title?: string | null; meta_description?: string | null; og_image?: string | null; no_index?: number
}
export interface MediaRow { id: number; filename: string; orig_name: string; folder: string; theme_path?: string | null; mime: string; size_kb: number; width: number; height: number; alt: string; caption: string; description: string; tags: string[]; created_at: string; used_count: number; on_site: boolean; used_in: Array<{ id: number; title: string; scope: 'post' | 'page' | 'setting' }> }
export interface MediaFolder { name: string; total: number }
export interface MediaTag { name: string; total: number }
export interface ThemeAsset { path: string; url: string; size_kb: number }
export interface Subscriber {
  id: number
  name: string
  email: string
  role?: string
  plan?: string
  bill?: string
  status: string
  consent_source?: string
  consent_at?: string | null
  confirmed_at?: string | null
  created_at?: string
}
export interface Mail { id: number; sender_name: string; sender_email: string; subject: string; body: string; status: string; archived: number; unread: number; created_at: string }
export interface Pagination { page: number; per_page: number; total: number; pages: number }
export interface OnboardingReadiness {
  steps: Array<{ id: 'site' | 'theme' | 'content' | 'publish'; done: boolean }>
  done: number
  total: number
  published: boolean
  published_at?: string | null
  has_active_theme?: boolean
}
export interface FirstRunReadiness {
  started_at?: string | null
  published_at?: string | null
  published: boolean
  seconds?: number | null
  formatted?: string | null
}

export interface Stats {
  posts: number
  published: number
  drafts: number
  scheduled: number
  archived: number
  subs: number
  media: number
  views: number
  avgSeo: number
  analytics: boolean
  onboarding?: OnboardingReadiness
  first_run?: FirstRunReadiness
  daily?: Array<{ m?: string; views: number }>
  viewsBySlug?: Record<string, number>
  period?: AnalyticsPeriod
}
export interface AnalyticsPeriod {
  key: string
  label: string
  start?: string
  end?: string
  mode?: 'hourly' | 'daily' | 'weekly' | 'monthly'
  total: number
  avgPerDay: number
  series?: Array<{ m?: string; views: number }>
  top?: Array<{ slug?: string; views: number }>
}

export type ThemeEngine = 'mustache' | 'raw' | 'php'
export type BlockRole = 'header' | 'hero' | 'features' | 'content' | 'cta' | 'testimonials' | 'contact' | 'footer'
export interface BlockInfo { role: BlockRole; path: string; exists: boolean; size: number; content: string; has_mustache: boolean }
