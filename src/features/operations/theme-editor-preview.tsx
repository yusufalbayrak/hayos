import type { RefObject } from 'react'
import { Crosshair, MonitorPlay } from 'lucide-react'
import { pt } from '@/lib/i18n'
import { liveFrameSrc } from './theme-editor-utils'

type PreviewMode = 'desktop' | 'tablet' | 'mobile'

type PreviewProps = {
  activeLabel: string
  inspectOn: boolean
  onToggleInspect: () => void
  previewMode: PreviewMode
  onPreviewModeChange: (mode: PreviewMode) => void
  previewWrapRef: RefObject<HTMLDivElement | null>
  previewFrameRef: RefObject<HTMLDivElement | null>
  frameToken: string
  frameError: string
  liveBusy: boolean
  liveAt: string
  frameLivePath: string
  onFrameLoad: () => void
  setInspectFrame: (element: HTMLIFrameElement | null) => void
}

export function EditorPreview({
  activeLabel,
  inspectOn,
  onToggleInspect,
  previewMode,
  onPreviewModeChange,
  previewWrapRef,
  previewFrameRef,
  frameToken,
  frameError,
  liveBusy,
  liveAt,
  frameLivePath,
  onFrameLoad,
  setInspectFrame,
}: PreviewProps) {
  return (
    <div className="flex min-h-0 min-w-0 flex-[6] flex-col overflow-hidden rounded-md border border-border bg-card">
      <div className="flex shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-border px-3 py-2 text-sm font-medium">
        <span className="flex items-center gap-2"><MonitorPlay className="size-4 text-primary" aria-hidden="true" />{pt('canli_onizleme')}<button
          type="button"
          onClick={onToggleInspect}
          aria-pressed={inspectOn}
          title={inspectOn ? pt('incele_modu_acik_onizlemede_bir_ogeye_ti') : pt('incele_modunu_ac_tikla_editorde_bul')}
          className={inspectOn
            ? 'rounded-md bg-primary px-2 py-1 text-xs font-medium text-primary-foreground'
            : 'rounded-md px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground'}
        >
          <span className="flex items-center gap-1"><Crosshair className="size-3.5" aria-hidden="true" />{pt('incele')}</span>
        </button>
        </span>
        <span className="mx-auto flex items-center gap-1" role="group" aria-label={pt("onizleme_genisligi")}>
          {(['desktop', 'tablet', 'mobile'] as const).map((mode) => (
            <button
              key={mode}
              type="button"
              onClick={() => onPreviewModeChange(mode)}
              aria-pressed={previewMode === mode}
              title={mode === 'desktop' ? pt('masaustu_genisligi') : mode === 'tablet' ? pt('tablet_genisligi_768px') : pt('mobil_genisligi_375px')}
              className={previewMode === mode
                ? 'rounded-md bg-primary px-2 py-1 text-xs font-medium text-primary-foreground'
                : 'rounded-md px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground'}
            >
              {mode === 'desktop' ? pt('masaustu') : mode === 'tablet' ? 'Tablet' : 'Mobil'}
            </button>
          ))}
        </span>
        <span className="truncate text-xs font-normal text-muted-foreground">{frameError ? frameError : liveBusy ? pt('onizleme_guncelleniyor') : liveAt ? pt('onizleme_guncel_liveat', { liveAt }) : activeLabel}</span>
      </div>
      <div ref={previewWrapRef} className="relative h-full overflow-hidden bg-white">
        <div ref={previewFrameRef} className="absolute top-0 left-0 h-full origin-top-left bg-white">
          {/* iframe container: width/height/scale imperative ref ile */}
          {frameToken ? (
            <iframe key={frameToken} ref={setInspectFrame} onLoad={onFrameLoad} title={pt('canli_onizleme_etiket', { etiket: activeLabel })} sandbox="allow-scripts" src={liveFrameSrc(frameToken, frameLivePath)}
              className="absolute top-0 left-0 h-full w-full bg-white" />
          ) : frameError ? (
            <div role="alert" className="flex min-h-0 w-full flex-1 flex-col items-center justify-center gap-2 overflow-auto bg-white p-6 text-center">
              <p className="text-sm font-medium text-destructive">{pt('canli_onizleme_uretilemedi')}</p>
              <p className="max-w-md text-xs text-muted-foreground">{frameError}</p>
              <p className="max-w-md text-xs text-muted-foreground">{pt('taslak_kaydedilmedi_duzenleyici_ustten_d')}</p>
            </div>
          ) : (
            <div className="flex min-h-0 w-full flex-1 items-center justify-center bg-white p-6 text-xs text-muted-foreground">{pt('onizleme_hazirlaniyor')}</div>
          )}
        </div>
      </div>
    </div>
  )
}
