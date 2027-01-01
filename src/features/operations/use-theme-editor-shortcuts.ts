import { useEffect } from 'react'

type SaveAction = {
  isPending: boolean
  mutate: (path: string) => void
}

type SaveAllAction = {
  isPending: boolean
  mutate: () => void
}

export function useThemeEditorShortcuts({
  shownPath,
  dirty,
  dirtyCount,
  save,
  saveAll,
}: {
  shownPath: string
  dirty: boolean
  dirtyCount: number
  save: SaveAction
  saveAll: SaveAllAction
}) {
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 's') return
      event.preventDefault()
      if (event.shiftKey) {
        if (dirtyCount > 0 && !saveAll.isPending) saveAll.mutate()
      } else if (shownPath && dirty && !save.isPending) {
        save.mutate(shownPath)
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [shownPath, dirty, dirtyCount, saveAll, save])

  useEffect(() => {
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      if (dirtyCount === 0) return
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', onBeforeUnload)
    return () => window.removeEventListener('beforeunload', onBeforeUnload)
  }, [dirtyCount])
}
