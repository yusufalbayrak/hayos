import { pt } from '@/lib/i18n'
import { isCssFile, isJsFile, isPhpFile } from './theme-editor-utils'

type StatusLineProps = {
  cursor: { line: number; column: number }
  contentLength: number
  shownPath: string
  dirty: boolean
  lastReleased: string | undefined
}

export function EditorStatusLine({ cursor, contentLength, shownPath, dirty, lastReleased }: StatusLineProps) {
  return (
    <div className="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-2">
      <span className="font-mono text-xs text-muted-foreground">{pt('te_line_col', { satir: cursor.line, sutun: cursor.column })}</span>
      <span className="font-mono text-xs text-muted-foreground">{(contentLength / 1024).toFixed(1)} kB</span>
      <span className="font-mono text-xs text-muted-foreground">UTF-8</span>
      <span className="font-mono text-xs text-muted-foreground">{isCssFile(shownPath) ? 'CSS' : isJsFile(shownPath) ? 'JS' : isPhpFile(shownPath) ? 'PHP' : 'HTML'}</span>
      {dirty ? (
        <span className="ml-auto inline-flex items-center gap-1.5 text-xs text-amber-500"><span className="size-1.5 animate-pulse rounded-full bg-amber-400" aria-hidden="true" />{pt('kaybedilmemis_degisiklikler')}</span>
      ) : lastReleased ? (
        <span className="ml-auto inline-flex items-center gap-1 text-xs text-emerald-500"><span className="size-1.5 rounded-full bg-emerald-500" aria-hidden="true" />{pt('te_published', { tarih: lastReleased })}</span>
      ) : (
        <span className="ml-auto inline-flex items-center gap-1 text-xs text-muted-foreground"><span className="size-1.5 rounded-full bg-border" aria-hidden="true" />{pt('guncel')}</span>
      )}
    </div>
  )
}
