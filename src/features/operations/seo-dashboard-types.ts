import { pt } from '@/lib/i18n'

export type GscRow = { key: string; clicks: number; impressions: number; ctr: number; position: number }
export type GscReport = {
  generated_at: string
  property: string
  days: number
  start: string
  end: string
  totals: { clicks: number; impressions: number; ctr: number; position: number }
  top_queries: GscRow[]
  top_pages: GscRow[]
}
export type GscStatus = { connected: boolean; email: string; property: string; last: GscReport | null }
export type Issue = { source: string; code: string; count: number; pages: string[] }
export type PageRow = { file: string; errors: number; warnings: number; perf: number }
export type Dashboard = {
  generated_at: string
  domain: string
  cards: {
    gate: { ok: boolean; generated_at: string; pages: number; errors: number; warnings: number; failing_pages: number }
    perf: { ok: boolean; generated_at: string; pages: number; warnings: number; breaching_pages: number }
    indexnow: { status: string; reason: string; urls: number; http: number; generated_at: string; enabled: boolean }
    css: { files: number; saved_bytes: number; removed_faces: number; data_uri_fonts: number; extracted_fonts: number; extracted_bytes: number; generated_at: string }
    robots: { closed: boolean; blocked: number; allowed: number; blocked_bots: string[] }
    verification: { count: number; names: string[] }
    sitemap: { urls: number }
    links: { ok: boolean; generated_at: string; pages: number; links: number; assets: number; broken_links: number; broken_assets: number; redirected: number; chains: number; loops: number }
    gsc: GscStatus
  }
  issues: Issue[]
  pages: PageRow[]
}

export const pct = (v: number) => `${(v * 100).toFixed(1)}%`
export const sourceLabel = (source: string) => {
  if (source === 'gate_error') return pt('panosu_kaynak_kapi_hata')
  if (source === 'gate_warning') return pt('panosu_kaynak_kapi_uyari')
  if (source === 'perf') return pt('panosu_kaynak_performans')
  if (source === 'links') return pt('panosu_kaynak_baglanti')
  return source
}
