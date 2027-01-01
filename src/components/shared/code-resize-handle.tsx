import type { PointerEvent as ReactPointerEvent } from 'react'
import { GripHorizontal } from 'lucide-react'
import { pt } from '@/lib/i18n'

type CodeResizeHandleProps = {
  onPointerDown: (event: ReactPointerEvent<HTMLButtonElement>) => void
  onDoubleClick: () => void
}

export function CodeResizeHandle({ onPointerDown, onDoubleClick }: CodeResizeHandleProps) {
  return (
      <button
        type="button"
        onPointerDown={onPointerDown}
        onDoubleClick={onDoubleClick}
        title={pt("surukleyerek_boyutu_degistir_cift_tiklay")}
        aria-label={pt("editoru_yeniden_boyutlandir")}
        className="absolute right-1 bottom-1 z-10 flex h-5 w-7 cursor-ns-resize touch-none items-center justify-center rounded text-muted-foreground/40 select-none transition-colors hover:text-muted-foreground"
      >
        <GripHorizontal className="size-4" aria-hidden="true" />
      </button>
  )
}
