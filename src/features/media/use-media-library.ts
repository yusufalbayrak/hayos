import { ChangeEvent, DragEvent, useMemo, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api, uploadWithProgress } from '@/lib/api/client'
import type { MediaRow, ThemeAsset } from '@/lib/api/types'
import { pt } from '@/lib/i18n'
import {
  ALL,
  KIND_LIMIT_KB,
  NONE,
  formatKb,
  isAllowedFile,
  kindOf,
  limitBytes,
  mimeOf,
  type MediaListResponse,
  type TypeFilter,
  type UploadItem,
  type UsageFilter,
  type ViewMode,
} from './media-utils'

export function useMediaLibrary() {
  const [search, setSearch] = useState('')
  const [searchOpen, setSearchOpen] = useState(false)
  const [folder, setFolder] = useState<string>(ALL)
  const [typeFilter, setTypeFilter] = useState<TypeFilter>('all')
  const [usageFilter, setUsageFilter] = useState<UsageFilter>('all')
  const [tagFilter, setTagFilter] = useState<string>(ALL)
  const [dateFilter, setDateFilter] = useState('all')
  const [view, setView] = useState<ViewMode>('grid')
  const [selectMode, setSelectMode] = useState(false)
  const [selectedIds, setSelectedIds] = useState<number[]>([])
  const [selected, setSelected] = useState<MediaRow | null>(null)
  const [themeSelected, setThemeSelected] = useState<ThemeAsset | null>(null)
  const [creating, setCreating] = useState(false)
  const [newName, setNewName] = useState('')
  const [uploads, setUploads] = useState<UploadItem[]>([])
  const [dragActive, setDragActive] = useState(false)
  const [revById, setRevById] = useState<Record<number, number>>({})
  const [tagToRename, setTagToRename] = useState<string | null>(null)
  const [renameValue, setRenameValue] = useState('')
  const [tagToDelete, setTagToDelete] = useState<string | null>(null)
  const dragDepth = useRef(0)
  const client = useQueryClient()

  const media = useQuery({ queryKey: ['media'], queryFn: () => api.get<MediaListResponse>('media_list.php') })
  const invalidate = (): void => { void client.invalidateQueries({ queryKey: ['media'] }) }

  const removeFolder = useMutation({ mutationFn: (name: string) => api.post('media_folder.php', { action: 'delete', name }), onSuccess: () => { toast.success(pt('klasor_silindi_medya_klasorsuz_e_tasindi')); invalidate() }, onError: (error: Error) => toast.error(error.message) })
  const createFolder = useMutation({
    mutationFn: (name: string) => api.post('media_folder.php', { action: 'create', name }),
    onSuccess: () => { toast.success(pt('klasor_olusturuldu')); setCreating(false); setNewName(''); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const renameTag = useMutation({
    mutationFn: (payload: { name: string; to: string }) => api.post('media_tags.php', { action: 'rename', ...payload }),
    onSuccess: (_data, variables) => { toast.success(pt('etiket_guncellendi')); setTagToRename(null); if (tagFilter === variables.name) setTagFilter(ALL); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const deleteTag = useMutation({
    mutationFn: (name: string) => api.post('media_tags.php', { action: 'delete', name }),
    onSuccess: (_data, name) => { toast.success('Etiket silindi.'); setTagToDelete(null); if (tagFilter === name) setTagFilter(ALL); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })

  function setUpload(key: string, patch: Partial<UploadItem>): void {
    setUploads((current) => current.map((item) => item.key === key ? { ...item, ...patch } : item))
  }
  async function startUpload(file: File, key: string): Promise<void> {
    const data = new FormData()
    data.set('file', file)
    const active = folder !== ALL && folder !== NONE ? folder : ''
    if (active) data.set('folder', active)
    try {
      await uploadWithProgress('media_upload.php', data, (percent) => setUpload(key, { percent }))
      setUpload(key, { percent: 100, status: 'done' })
      invalidate()
      window.setTimeout(() => setUploads((current) => current.filter((item) => item.key !== key)), 2500)
    } catch (error) {
      setUpload(key, { status: 'error', error: error instanceof Error ? error.message : pt('yukleme_basarisiz') })
    }
  }
  function handleFiles(files: FileList | File[]): void {
    const list = Array.from(files)
    if (list.length === 0) return
    for (const file of list) {
      const key = `${file.name}-${file.size}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
      // Sunucuya gitmeden ele: izinli tur + tur bazli boyut siniri.
      if (!isAllowedFile(file)) { toast.error(pt('dosya_tur_desteklenmiyor', { ad: file.name })); continue }
      if (file.size > limitBytes(mimeOf(file))) { toast.error(pt('dosya_boyut_siniri_ad', { ad: file.name, sinir: formatKb(KIND_LIMIT_KB[kindOf(mimeOf(file))] ?? 5120) })); continue }
      setUploads((current) => [...current, { key, name: file.name, percent: 0, status: 'uploading' }])
      void startUpload(file, key)
    }
  }
  function selectFile(event: ChangeEvent<HTMLInputElement>): void {
    if (event.target.files) handleFiles(event.target.files)
    event.target.value = ''
  }
  function onDragEnter(event: DragEvent): void { event.preventDefault(); dragDepth.current += 1; setDragActive(true) }
  function onDragLeave(event: DragEvent): void { event.preventDefault(); dragDepth.current -= 1; if (dragDepth.current <= 0) { dragDepth.current = 0; setDragActive(false) } }
  function onDrop(event: DragEvent): void { event.preventDefault(); dragDepth.current = 0; setDragActive(false); if (event.dataTransfer?.files) handleFiles(event.dataTransfer.files) }

  const allMedia = media.data?.media ?? []
  const folders = media.data?.folders ?? []
  const tagList = media.data?.tags ?? []
  const unsorted = media.data?.unsorted ?? 0
  const q = search.trim().toLocaleLowerCase('tr')
  const monthOptions = useMemo(() => {
    const set = new Set(allMedia.map((item) => (item.created_at ?? '').slice(0, 7)).filter((value) => value !== ''))
    return [...set].sort().reverse()
  }, [allMedia])
  const rows = allMedia.filter((item) => {
    if (folder === NONE && item.folder !== '') return false
    if (folder !== ALL && folder !== NONE && item.folder !== folder) return false
    if (typeFilter !== 'all' && kindOf(item.mime) !== typeFilter) return false
    if (usageFilter === 'used' && item.used_count === 0 && !item.on_site) return false
    if (usageFilter === 'unused' && (item.used_count > 0 || item.on_site)) return false
    if (tagFilter !== ALL && !item.tags.includes(tagFilter)) return false
    if (dateFilter !== 'all' && (item.created_at ?? '').slice(0, 7) !== dateFilter) return false
    return !q || `${item.orig_name} ${item.filename} ${item.folder} ${item.alt} ${item.caption} ${item.description} ${item.tags.join(' ')}`.toLocaleLowerCase('tr').includes(q)
  })
  const themeAssets = (media.data?.theme_assets ?? []).filter((item) => !q || item.path.toLocaleLowerCase('tr').includes(q))
  const brokenList = media.data?.broken ?? []
  const restoreBroken = useMutation({
    mutationFn: (path: string) => api.post<{ ok: true; restored?: boolean; duplicate?: boolean }>('media_import.php', { path }),
    onSuccess: (data) => { toast.success(data.restored ? pt('dosya_temadan_geri_yuklendi') : pt('kayit_zaten_saglam')); invalidate() },
    onError: (error: Error) => toast.error(error.message),
  })
  const selectedSet = useMemo(() => new Set(selectedIds), [selectedIds])
  const removeMedia = useMutation({ mutationFn: (id: number) => api.post('media_delete.php', { id }), onSuccess: () => { toast.success('Medya silindi.'); setSelected(null); invalidate() }, onError: (error: Error) => toast.error(error.message) })

  function toggleSelected(id: number, checked: boolean): void {
    setSelectedIds((current) => checked ? [...new Set([...current, id])] : current.filter((value) => value !== id))
  }
  async function bulkDelete(): Promise<void> {
    const ids = [...selectedIds]
    const names = new Map(rows.map((item) => [item.id, item.orig_name || item.filename] as const))
    const settled = await Promise.allSettled(ids.map((id) => api.post('media_delete.php', { id })))
    const failed = ids.filter((_, index) => { const result = settled[index]; return result !== undefined && result.status === 'rejected' })
    setSelectedIds([])
    setSelectMode(false)
    invalidate()
    if (failed.length === 0) toast.success(ids.length > 1 ? pt('oge_silindi_sayi', { sayi: ids.length }) : 'Medya silindi.')
    else toast.error(pt('silinemeyenler_kullanimda_olabilir_liste', { liste: failed.map((id) => names.get(id) ?? `#${id}`).join(', ') }))
  }
  function pickItem(item: MediaRow): void {
    if (selectMode) toggleSelected(item.id, !selectedSet.has(item.id))
    else setSelected(item)
  }
  function bumpItem(id: number): void { setRevById((current) => ({ ...current, [id]: (current[id] ?? 0) + 1 })); invalidate() }
  function srcFor(item: Pick<MediaRow, 'id' | 'filename'>): string { const rev = revById[item.id] ?? 0; return `/uploads/${item.filename}${rev ? `?v=${rev}` : ''}` }

  return {
    search, setSearch, searchOpen, setSearchOpen,
    folder, setFolder, typeFilter, setTypeFilter, usageFilter, setUsageFilter,
    tagFilter, setTagFilter, dateFilter, setDateFilter, view, setView,
    selectMode, setSelectMode, selectedIds, setSelectedIds, selected, setSelected,
    themeSelected, setThemeSelected, creating, setCreating, newName, setNewName,
    uploads, dragActive, revById,
    tagToRename, setTagToRename, renameValue, setRenameValue, tagToDelete, setTagToDelete,
    media, removeFolder, createFolder, renameTag, deleteTag,
    handleFiles, selectFile, onDragEnter, onDragLeave, onDrop,
    allMedia, folders, tagList, unsorted, q, monthOptions, rows, themeAssets, brokenList,
    restoreBroken, selectedSet, removeMedia, toggleSelected, bulkDelete, pickItem, bumpItem, srcFor,
  }
}
