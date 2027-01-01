import type { MediaFolder, MediaRow, MediaTag, ThemeAsset } from '@/lib/api/types'
import { pt } from '@/lib/i18n'
import { panelLocale } from '@/lib/format-date'

export const ALL = '__all__'
export const NONE = '__none__'

export type MediaKind = 'image' | 'pdf' | 'audio' | 'video' | 'other'

// Backend (MediaService.php) ile birebir ayni tur/boyut sinirlari.
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif']
export const ALLOWED_MEDIA_TYPES = [
  ...IMAGE_TYPES,
  'application/pdf',
  'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/wav', 'audio/x-wav',
  'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime',
]
export const KIND_LIMIT_KB: Record<MediaKind, number> = { image: 5120, pdf: 20480, audio: 20480, video: 51200, other: 5120 }
export const REPLACE_ACCEPT: Record<MediaKind, string> = {
  image: IMAGE_TYPES.join(','),
  pdf: 'application/pdf,.pdf',
  audio: 'audio/*,.mp3,.m4a,.ogg,.wav',
  video: 'video/*,.mp4,.webm,.mov,.ogv',
  other: '',
}

export type ViewMode = 'grid' | 'list'
export type TypeFilter = 'all' | 'image' | 'pdf' | 'audio' | 'video'
export type UsageFilter = 'all' | 'used' | 'unused'
export type UploadItem = { key: string; name: string; percent: number; status: 'uploading' | 'done' | 'error'; error?: string }
export type MediaListResponse = { media: MediaRow[]; folders: MediaFolder[]; tags: MediaTag[]; unsorted: number; broken: string[]; theme_assets: ThemeAsset[] }
export type EditPayload = { id: number; rotate?: number; flip_h?: boolean; flip_v?: boolean; crop?: { x: number; y: number; w: number; h: number } }
export type EditResult = { ok: true; id: number; width: number; height: number; size_kb: number; mime: string; theme_sync?: string; publication?: { ok: boolean; message?: string } }

export function kindOf(mime: string): MediaKind {
  if (mime.startsWith('image/')) return 'image'
  if (mime === 'application/pdf') return 'pdf'
  if (mime.startsWith('audio/')) return 'audio'
  if (mime.startsWith('video/')) return 'video'
  return 'other'
}

export function kindLabel(kind: MediaKind): string {
  return kind === 'pdf' ? 'PDF' : kind === 'image' ? pt('gorsel') : kind === 'audio' ? pt('ses') : kind === 'video' ? pt('video') : pt('dosya')
}

export function limitBytes(mime: string): number {
  return (KIND_LIMIT_KB[kindOf(mime)] ?? 5120) * 1024
}

export function fileExtension(name: string): string {
  const dot = name.lastIndexOf('.')
  return dot === -1 ? '' : name.slice(dot + 1).toLowerCase()
}

// Tarayici bazi ses/video turlerinde bos veya genel mime verir: uzantiya bak.
export const EXT_MIME: Record<string, string> = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', pdf: 'application/pdf', mp3: 'audio/mpeg', m4a: 'audio/mp4', ogg: 'audio/ogg', wav: 'audio/wav', mp4: 'video/mp4', webm: 'video/webm', mov: 'video/quicktime', ogv: 'video/ogg' }

export function mimeOf(file: File): string {
  if (file.type) return file.type
  return EXT_MIME[fileExtension(file.name)] ?? ''
}

export function isAllowedFile(file: File): boolean {
  return ALLOWED_MEDIA_TYPES.includes(mimeOf(file))
}

// medya kütüphanesinde gorunen ad: yol temizlenir, UZANTI KORUNUR.
// once titleOnly() uzantiyi kesiyordu; bu, changed()'i her dialog acilisinda
// "degisiklik var" yapip uzantisiz kaydetmeye yol acardi. Disa aktarildi ki
// regresyon testi dogrudan dogrusunu assert edebilsin.
export function fileNameOnly(value: string): string {
  const slash = value.lastIndexOf('/')
  return slash === -1 ? value : value.slice(slash + 1)
}

export function formatKb(sizeKb: number): string {
  return sizeKb >= 1024 ? `${(sizeKb / 1024).toFixed(1)} MB` : `${sizeKb} KB`
}

export function monthLabel(ym: string): string {
  const [y, m] = ym.split('-').map(Number)
  if (!y || !m) return ym
  return new Date(y, m - 1, 1).toLocaleDateString(panelLocale(), { month: 'long', year: 'numeric' })
}

