import type { Dispatch, RefObject, SetStateAction } from 'react'
import { ChevronDown, ChevronUp, Replace, Search, X } from 'lucide-react'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { pt } from '@/lib/i18n'
import type { FindMatch } from './code-editor-find'

type CodeFindBarProps = {
  findInputRef: RefObject<HTMLInputElement | null>
  replaceInputRef: RefObject<HTMLInputElement | null>
  findQuery: string
  setFindQuery: Dispatch<SetStateAction<string>>
  replaceQuery: string
  setReplaceQuery: Dispatch<SetStateAction<string>>
  showReplace: boolean
  setShowReplace: Dispatch<SetStateAction<boolean>>
  caseSensitive: boolean
  setCaseSensitive: Dispatch<SetStateAction<boolean>>
  activeMatch: number
  setActiveMatch: Dispatch<SetStateAction<number>>
  matches: FindMatch[]
  goToMatch: (direction: 1 | -1) => void
  replaceOne: () => void
  replaceAll: () => void
  closeFind: () => void
}

export function CodeFindBar({
  findInputRef,
  replaceInputRef,
  findQuery,
  setFindQuery,
  replaceQuery,
  setReplaceQuery,
  showReplace,
  setShowReplace,
  caseSensitive,
  setCaseSensitive,
  activeMatch,
  setActiveMatch,
  matches,
  goToMatch,
  replaceOne,
  replaceAll,
  closeFind,
}: CodeFindBarProps) {
  return (
        <div className="absolute inset-x-0 top-0 z-10 rounded-t-md border-b border-border bg-popover/95 shadow-sm backdrop-blur">
          <div className="flex flex-wrap items-center gap-1.5 px-2 py-1.5">
          <button
            type="button"
            onClick={() => setShowReplace((v) => !v)}
            title={showReplace ? pt('degistir_satirini_gizle') : pt('degistir_satirini_goster_ctrl_h')}
            aria-expanded={showReplace}
            aria-label={pt("degistir_satiri")}
            className="flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
          >
            <ChevronDown className={cn('size-3.5 transition-transform', showReplace ? 'rotate-180' : '')} aria-hidden="true" />
          </button>
          <Search className="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
          <Input
            ref={findInputRef}
            value={findQuery}
            onChange={(event) => {
              setFindQuery(event.target.value)
              setActiveMatch(0)
            }}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault()
                if (event.shiftKey) goToMatch(-1)
                else goToMatch(1)
              }
            }}
            placeholder="Bul…"
            aria-label={pt("kodda_ara")}
            className="h-7 min-w-0 flex-1 md:w-64 md:flex-none"
          />
          <span className="min-w-8 text-center font-mono text-xs tabular-nums text-muted-foreground" aria-live="polite">{findQuery ? (matches.length > 0 ? `${activeMatch + 1}/${matches.length}` : '0/0') : ''}</span>
          <button
            type="button"
            onClick={() => {
              setCaseSensitive((current) => !current)
              setActiveMatch(0)
            }}
            title={caseSensitive ? pt('buyuk_kucuk_harf_duyarli') : pt('buyuk_kucuk_harf_duyarsiz')}
            aria-pressed={caseSensitive}
            className={cn('flex h-7 w-8 items-center justify-center rounded-md font-medium text-xs transition-colors', caseSensitive ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground')}
          >
            Aa
          </button>
          <button type="button" onClick={() => goToMatch(-1)} disabled={matches.length === 0} title={pt("onceki_eslesme_shift_enter")} aria-label={pt("onceki_eslesme")} className="flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-40">
            <ChevronUp className="size-3.5" aria-hidden="true" />
          </button>
          <button type="button" onClick={() => goToMatch(1)} disabled={matches.length === 0} title={pt("sonraki_eslesme_enter")} aria-label={pt("sonraki_eslesme")} className="flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-40">
            <ChevronDown className="size-3.5" aria-hidden="true" />
          </button>
          <button type="button" onClick={closeFind} title="Kapat (Esc)" aria-label={pt("aramayi_kapat")} className="flex h-7 w-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground">
            <X className="size-3.5" aria-hidden="true" />
          </button>
          </div>
          {showReplace ? (
            <div className="flex flex-wrap items-center gap-1.5 border-t border-border/60 px-2 py-1.5">
              <span className="flex h-7 w-7 items-center justify-center text-muted-foreground" aria-hidden="true">
                <Replace className="size-3.5" />
              </span>
              <Input
                ref={replaceInputRef}
                value={replaceQuery}
                onChange={(event) => setReplaceQuery(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault()
                    if (event.shiftKey) replaceAll()
                    else replaceOne()
                  }
                }}
                placeholder={pt("degistir_2")}
                aria-label={pt("degistirilecek_metin")}
                className="h-7 min-w-0 flex-1 md:w-64 md:flex-none"
              />
              <button
                type="button"
                onClick={replaceOne}
                disabled={matches.length === 0}
                title={pt("gecerli_eslesmeyi_degistir_enter")}
                className="flex h-7 items-center gap-1 rounded-md px-2 text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-40"
              >{pt('degistir')}</button>
              <button
                type="button"
                onClick={replaceAll}
                disabled={matches.length === 0}
                title={pt("tum_eslesmeleri_degistir_shift_enter")}
                className="flex h-7 items-center gap-1 rounded-md px-2 text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-40"
              >{pt('tumunu')}</button>
            </div>
          ) : null}
        </div>
  )
}
