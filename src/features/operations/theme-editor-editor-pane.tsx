import type { ReactNode } from 'react'
import { ArrowUpRight } from 'lucide-react'
import { CodeEditor, type RevealRequest } from '@/components/shared/code-editor'
import { pt } from '@/lib/i18n'
import type { ThemeFile } from './theme-editor-utils'

type EditorPaneProps = {
  active: ThemeFile | null
  drafts: Record<string, string> | null
  loaded: boolean
  contentsLoading: boolean
  shownPath: string
  reloadPending: boolean
  onReload: (path: string) => void
  usedBlocks: string[]
  onChooseFile: (path: string) => void
  content: string
  onCodeChange: (value: string) => void
  onCursorChange: (pos: { line: number; column: number }) => void
  codeLanguage: 'html' | 'css' | 'javascript'
  reveal: RevealRequest | null
  statusLine: ReactNode
}

export function EditorPane({
  active,
  drafts,
  loaded,
  contentsLoading,
  shownPath,
  reloadPending,
  onReload,
  usedBlocks,
  onChooseFile,
  content,
  onCodeChange,
  onCursorChange,
  codeLanguage,
  reveal,
  statusLine,
}: EditorPaneProps) {
  return (
    <>
      {active && drafts && !loaded && !contentsLoading ? (
        <div role="alert" className="mb-2 flex flex-wrap items-center gap-2 rounded-md border border-amber-400/40 bg-amber-400/10 px-3 py-2 text-xs text-amber-600 dark:text-amber-400">
          <span>{pt('te_file_load_failed', { yol: shownPath })}</span>
          <button type="button" onClick={() => onReload(shownPath)} disabled={reloadPending} className="rounded-md border border-amber-400/40 px-2 py-0.5 font-medium transition-colors hover:bg-amber-400/20 disabled:opacity-50">
            {reloadPending ? pt('yukleniyor') : pt('te_reload')}
          </button>
        </div>
      ) : null}
      {usedBlocks.length > 0 ? (
        <div className="mb-2 flex flex-wrap items-center gap-1.5 text-xs">
          <span className="text-muted-foreground">Bloklar:</span>
          {usedBlocks.map((ref) => {
            const name = ref.replace(/^blocks\//, '').replace(/\.html$/, '')
            const preview = (drafts?.[ref] ?? '').replace(/\s+/g, ' ').slice(0, 120)
            return (
              <button
                key={ref}
                type="button"
                onClick={() => onChooseFile(ref)}
                title={preview}
                className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2 py-0.5 font-mono text-[11px] text-foreground transition-colors hover:bg-muted"
              >
                {name}
                <ArrowUpRight className="size-3 text-muted-foreground" aria-hidden="true" />
              </button>
            )
          })}
        </div>
      ) : null}
      <CodeEditor
        id="theme-code"
        value={content}
        onChange={onCodeChange}
        onCursorChange={onCursorChange}
        language={codeLanguage}
        reveal={reveal}
      />
      <div className="mt-2">{statusLine}</div>
    </>
  )
}
