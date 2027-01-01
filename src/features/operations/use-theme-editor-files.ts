import { useCallback, useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api, ApiError } from '@/lib/api/client'
import { pt } from '@/lib/i18n'
import { isDraftLoaded } from './theme-editor-inspect'
import type { SaveResult, Snapshot, ThemeFile, ThemeInfo } from './theme-editor-utils'

export type PendingAction =
  | { kind: 'switch'; path: string }
  | { kind: 'restore'; id: number }
  | { kind: 'reload' }
  | null

export function useThemeEditorFiles() {
  const [activePath, setActivePath] = useState('')
  const [drafts, setDrafts] = useState<Record<string, string> | null>(null)
  const [saved, setSaved] = useState<Record<string, string>>({})
  const [lastReleased, setLastReleased] = useState<Record<string, string>>({})
  const [validationIssues, setValidationIssues] = useState<string[] | null>(null)
  const [pendingAction, setPendingAction] = useState<PendingAction>(null)
  const client = useQueryClient()

  const filesQuery = useQuery({
    queryKey: ['theme-files'],
    queryFn: () => api.get<{ theme: ThemeInfo; files: ThemeFile[] }>('themes_files.php'),
  })
  const files = filesQuery.data?.files ?? []
  const theme = filesQuery.data?.theme ?? null

  // Yayinin anasayfa icin kullandigi sayfa sablonu (manifest.templates.page).
  // CSS/JS onizlemesi index.html yerine bunu basmali.
  const contextQuery = useQuery({
    queryKey: ['theme-preview-context', theme?.slug, theme?.version],
    staleTime: 60 * 1000,
    enabled: Boolean(theme?.slug && theme?.version),
    queryFn: () => api.get<{ template?: string }>(
      `themes_preview_context.php?slug=${encodeURIComponent(theme!.slug)}&version=${encodeURIComponent(theme!.version)}`,
    ),
  })
  const homeTemplate = contextQuery.data?.template ?? ''

  const contentsQuery = useQuery({
    queryKey: ['theme-files-content', files.map((file) => file.path)],
    queryFn: async () => {
      const out: Record<string, string> = {}
      for (const file of files) {
        const data = await api.get<{ content: string }>(`themes_file_get.php?path=${encodeURIComponent(file.path)}`)
        out[file.path] = data.content
      }
      return out
    },
    enabled: files.length > 0,
  })

  useEffect(() => {
    if (contentsQuery.data && drafts === null) {
      setDrafts(contentsQuery.data)
      setSaved(contentsQuery.data)
    }
  }, [contentsQuery.data, drafts])

  const active = useMemo(() => files.find((file) => file.path === activePath) ?? files[0] ?? null, [files, activePath])
  const shownPath = active?.path ?? ''
  const content = drafts?.[shownPath] ?? ''
  const original = saved[shownPath]
  const loaded = isDraftLoaded(drafts, shownPath)
  const dirty = loaded && content !== original
  const isTemplate = active?.role != null

  const dirtyCount = useMemo(
    () => files.filter((file) => isDraftLoaded(drafts, file.path) && (drafts?.[file.path] ?? '') !== (saved[file.path] ?? '')).length,
    [files, drafts, saved],
  )
  const dirtyPaths = useMemo(
    () => files.filter((file) => isDraftLoaded(drafts, file.path) && (drafts?.[file.path] ?? '') !== (saved[file.path] ?? '')).map((file) => file.path),
    [files, drafts, saved],
  )

  // Dosya gecisi (kirliyse onay diyalogu).
  const chooseFile = useCallback(
    (path: string) => {
      if (path === shownPath) return
      if (dirty) {
        setPendingAction({ kind: 'switch', path })
        return
      }
      setActivePath(path)
    },
    [shownPath, dirty],
  )

  const afterSaved = useCallback(
    (path: string, result?: SaveResult) => {
      const value = drafts?.[path] ?? ''
      setSaved((current) => ({ ...current, [path]: value }))
      // Kayit onizlemeyi de tazeler: icerik ayni olsa da taslak kimligi
      // degisir, onizleme efekti yeniden kosar (cerceve eski jetonda kalmaz).
      setDrafts((current) => (current ? { ...current } : current))
      if (result?.publication?.release) setLastReleased((current) => ({ ...current, [path]: result.publication?.release ?? '' }))
      setValidationIssues(null)
    },
    [drafts],
  )

  const performSave = useCallback(
    async (path: string): Promise<SaveResult> => {
      const result = await api.post<SaveResult>('themes_file_save.php', { path, content: drafts?.[path] ?? '' })
      afterSaved(path, result)
      void client.invalidateQueries({ queryKey: ['theme-history'] })
      void client.invalidateQueries({ queryKey: ['themes'] })
      return result
    },
    [drafts, client, afterSaved],
  )

  const save = useMutation({
    mutationFn: performSave,
    onSuccess: (result) => toast.success(result.message ?? pt('dosya_kaydedildi_ve_site_yeniden_uretild')),
    onError: (error: Error) => {
      setValidationIssues(error instanceof ApiError ? (error.issues ?? null) : null)
      toast.error(error.message)
    },
  })

  const saveAll = useMutation({
    mutationFn: async () => {
      const results = await Promise.all(dirtyPaths.map((path) => performSave(path)))
      return results.length
    },
    onSuccess: (count) => toast.success(pt('count_dosya_kaydedildi_ve_site_yeniden_u', { count })),
    onError: (error: Error) => {
      setValidationIssues(error instanceof ApiError ? (error.issues ?? null) : null)
      toast.error(error.message)
    },
  })

  const performUndo = useCallback(
    async (path: string, id?: number): Promise<SaveResult> => {
      const result = await api.post<SaveResult>('themes_file_undo.php', { path, ...(id ? { id } : {}) })
      const data = await api.get<{ content: string }>(`themes_file_get.php?path=${encodeURIComponent(path)}`)
      setDrafts((current) => ({ ...current, [path]: data.content }))
      setSaved((current) => ({ ...current, [path]: data.content }))
      if (result?.publication?.release) setLastReleased((current) => ({ ...current, [path]: result.publication?.release ?? '' }))
      setValidationIssues(null)
      void client.invalidateQueries({ queryKey: ['theme-history'] })
      void client.invalidateQueries({ queryKey: ['themes'] })
      return result
    },
    [client],
  )

  const undo = useMutation({
    mutationFn: ({ path, id }: { path: string; id?: number }) => performUndo(path, id),
    onSuccess: (result) => toast.success(result.message ?? pt('dosya_onceki_surume_geri_alindi')),
    onError: (error: Error) => {
      setValidationIssues(error instanceof ApiError ? (error.issues ?? null) : null)
      toast.error(error.message)
    },
  })

  // Diskten yeniden yükle: panel açıkken dosya dışarıdan değişmişse (ör. tema
  // güncellemesi) taslak eski içerikte kalır; bu işlem günceli getirir.
  const reload = useMutation({
    mutationFn: async (path: string) => {
      const data = await api.get<{ content: string }>(`themes_file_get.php?path=${encodeURIComponent(path)}`)
      return { path, content: data.content }
    },
    onSuccess: (result) => {
      setDrafts((current) => ({ ...current, [result.path]: result.content }))
      setSaved((current) => ({ ...current, [result.path]: result.content }))
      setValidationIssues(null)
      toast.success(pt('dosya_diskten_yeniden_yuklendi'))
    },
    onError: (error: Error) => toast.error(error.message),
  })

  const historyQuery = useQuery({
    queryKey: ['theme-history', shownPath],
    queryFn: () => api.get<{ history: Snapshot[] }>(`themes_file_history.php?path=${encodeURIComponent(shownPath)}`),
    enabled: shownPath !== '',
  })
  const history = historyQuery.data?.history ?? []

  const restoreVersion = useCallback(
    (id: number) => {
      if (dirty) {
        setPendingAction({ kind: 'restore', id })
        return
      }
      undo.mutate({ path: shownPath, id })
    },
    [dirty, shownPath, undo],
  )

  const confirmPending = useCallback(() => {
    if (!pendingAction) return
    if (pendingAction.kind === 'switch') setActivePath(pendingAction.path)
    else if (pendingAction.kind === 'reload') reload.mutate(shownPath)
    else undo.mutate({ path: shownPath, id: pendingAction.id })
    setPendingAction(null)
  }, [pendingAction, shownPath, reload, undo])

  const busy = save.isPending || saveAll.isPending || undo.isPending

  return {
    filesQuery,
    contextQuery,
    contentsQuery,
    files,
    theme,
    homeTemplate,
    activePath,
    setActivePath,
    drafts,
    setDrafts,
    saved,
    setSaved,
    lastReleased,
    validationIssues,
    setValidationIssues,
    pendingAction,
    setPendingAction,
    active,
    shownPath,
    content,
    loaded,
    dirty,
    isTemplate,
    dirtyCount,
    dirtyPaths,
    chooseFile,
    save,
    saveAll,
    undo,
    reload,
    historyQuery,
    history,
    restoreVersion,
    confirmPending,
    busy,
  }
}
