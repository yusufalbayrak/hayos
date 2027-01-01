import type { ChangeEvent, ReactNode, RefObject } from 'react'
import { MatchLayer, MarkLayer } from './code-editor-layers'
import type { TagSpan } from './code-editor-find'

type CodeSurfaceProps = {
  id?: string
  areaRef: RefObject<HTMLTextAreaElement | null>
  layerRef: RefObject<HTMLPreElement | null>
  value: string
  highlighted: ReactNode
  highlightValue: string
  findOpen: boolean
  findQuery: string
  caseSensitive: boolean
  activeMatch: number
  scrollGen: number
  mark: { start: number; end: number; nonce: number } | null
  tagPair: { open: TagSpan; close: TagSpan } | null
  onChange: (event: ChangeEvent<HTMLTextAreaElement>) => void
  onSync: () => void
  onReportCursor: () => void
}

export function CodeSurface({
  id,
  areaRef,
  layerRef,
  value,
  highlighted,
  highlightValue,
  findOpen,
  findQuery,
  caseSensitive,
  activeMatch,
  scrollGen,
  mark,
  tagPair,
  onChange,
  onSync,
  onReportCursor,
}: CodeSurfaceProps) {
  return (
    <>
      <pre ref={layerRef} aria-hidden className="pointer-events-none absolute inset-0 overflow-auto break-words whitespace-pre-wrap p-5 font-mono text-sm leading-6 [scrollbar-width:thin] [scrollbar-color:color-mix(in_srgb,var(--muted-foreground)_35%,transparent)_transparent] [&::-webkit-scrollbar]:w-[10px] [&::-webkit-scrollbar-track]:bg-transparent [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:border-[3px_solid_transparent] [&::-webkit-scrollbar-thumb]:bg-clip-padding [&::-webkit-scrollbar-thumb]:bg-muted-foreground/30">{highlighted}{findOpen ? <MatchLayer preRef={layerRef} code={value} query={findQuery} caseSensitive={caseSensitive} active={activeMatch} scrollGen={scrollGen} /> : null}{mark ? <MarkLayer preRef={layerRef} code={highlightValue} ranges={[{ start: mark.start, end: mark.end }]} tone="emerald" scrollGen={scrollGen} /> : null}{tagPair && !mark ? <MarkLayer preRef={layerRef} code={highlightValue} ranges={[tagPair.open, tagPair.close]} tone="sky" scrollGen={scrollGen} /> : null}</pre>
      <textarea id={id} ref={areaRef} value={value} onChange={onChange} onScroll={onSync} onKeyUp={onReportCursor} onClick={onReportCursor} onSelect={onReportCursor} spellCheck={false} className="relative block h-full w-full resize-none overflow-auto break-words whitespace-pre-wrap bg-transparent p-5 font-mono text-sm leading-6 text-transparent caret-foreground selection:bg-primary/25 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring [scrollbar-width:thin] [scrollbar-color:color-mix(in_srgb,var(--muted-foreground)_35%,transparent)_transparent] [&::-webkit-scrollbar]:w-[10px] [&::-webkit-scrollbar-track]:bg-transparent [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:border-[3px_solid_transparent] [&::-webkit-scrollbar-thumb]:bg-clip-padding [&::-webkit-scrollbar-thumb]:bg-muted-foreground/30 hover:[&::-webkit-scrollbar-thumb]:bg-muted-foreground/50" />
    </>
  )
}
