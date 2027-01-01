import { Eye, History, LoaderCircle, RotateCcw, Save, Wand2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { formatCss, minifyCss } from '@/lib/format-css'
import { formatWhen } from '@/lib/format-date'
import { pt } from '@/lib/i18n'
import { isCssFile, type Snapshot } from './theme-editor-utils'

type ToolbarProps = {
  live: boolean
  onToggleLive: () => void
  shownPath: string
  content: string
  onDraftChange: (value: string) => void
  onReloadClick: () => void
  reloadPending: boolean
  history: Snapshot[]
  historyLoading: boolean
  onRestoreVersion: (id: number) => void
  dirtyCount: number
  busy: boolean
  saveAllPending: boolean
  onSaveAll: () => void
  dirty: boolean
  saving: boolean
  onSave: () => void
  activeLabel: string
}

export function EditorToolbar({
  live,
  onToggleLive,
  shownPath,
  content,
  onDraftChange,
  onReloadClick,
  reloadPending,
  history,
  historyLoading,
  onRestoreVersion,
  dirtyCount,
  busy,
  saveAllPending,
  onSaveAll,
  dirty,
  saving,
  onSave,
  activeLabel,
}: ToolbarProps) {
  return (
    <div className="flex flex-wrap items-center gap-2">
      <Tooltip>
        <TooltipTrigger asChild>
          <span>
            <Button variant={live ? 'default' : 'outline'} size="sm" onClick={onToggleLive} aria-pressed={live}>
              <Eye aria-hidden="true" />{pt('canli_onizleme')}
            </Button>
          </span>
        </TooltipTrigger>
        <TooltipContent>{pt('ekrani_ikiye_boler_sagda_sitenin_canli_g')}</TooltipContent>
      </Tooltip>
      {isCssFile(shownPath) ? (
        <Tooltip>
          <TooltipTrigger asChild>
            <span>
              <Button variant="outline" size="sm" onClick={() => {
                const formatted = content.trim().includes('\n')
                const next = formatted ? minifyCss(content) : formatCss(content)
                if (next === content || next === '') { toast.info(formatted ? pt('bu_dosya_zaten_sikistirilmis_bicimde') : pt('bu_dosya_zaten_okunur_bicimde')) ; return }
                onDraftChange(next)
              }}>
                <Wand2 aria-hidden="true" />{content.trim().includes('\n') ? pt('sikistir') : pt('bicimlendir')}
              </Button>
            </span>
          </TooltipTrigger>
          <TooltipContent>{content.trim().includes('\n') ? pt('okunur_css_u2019i_tek_satira_sikistirir') : pt('minifiye_css_u2019i_okunur_yapiya_getiri')}</TooltipContent>
        </Tooltip>
      ) : null}
      <Button variant="outline" size="sm" disabled={reloadPending || !shownPath} title={pt("dosyayi_diskten_yeniden_yukle")} onClick={onReloadClick}>
        {reloadPending ? <LoaderCircle className="size-3.5 animate-spin" aria-hidden="true" /> : <RotateCcw aria-hidden="true" />}{pt('te_reload')}
      </Button>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="outline" size="sm" disabled={busy || historyLoading} title={pt("kayit_gecmisi")}>
            <History aria-hidden="true" />{pt('te_history')}{history.length > 0 ? ` (${history.length})` : ''}
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-72">
          <DropdownMenuLabel>{pt('te_history_label', { etiket: activeLabel })}</DropdownMenuLabel>
          <DropdownMenuSeparator />
          {historyLoading ? (
            <div className="flex items-center gap-2 px-2 py-2 text-xs text-muted-foreground"><LoaderCircle className="size-3.5 animate-spin" aria-hidden="true" />{pt('yukleniyor')}</div>
          ) : history.length === 0 ? (
            <p className="px-2 py-2 text-xs text-muted-foreground">{pt('bu_dosyanin_geri_alinabilir_kaydi_yok')}</p>
          ) : (
            history.map((snapshot) => (
              <DropdownMenuItem key={snapshot.id} onClick={() => onRestoreVersion(snapshot.id)} className="justify-between gap-3">
                <span className="flex items-center gap-2"><RotateCcw className="size-3.5" aria-hidden="true" />{formatWhen(snapshot.created_at)}</span>
                <span className="font-mono text-xs text-muted-foreground">{(snapshot.size / 1024).toFixed(1)} kB</span>
              </DropdownMenuItem>
            ))
          )}
        </DropdownMenuContent>
      </DropdownMenu>
      {dirtyCount > 1 ? (
        <Button variant="outline" size="sm" onClick={onSaveAll} disabled={saveAllPending} title={pt('dirtycount_dosyada_kaybedilmemis_degisik', { dirtyCount })}>
          {saveAllPending ? <LoaderCircle className="size-3.5 animate-spin" aria-hidden="true" /> : <Save aria-hidden="true" />}
          {pt('te_save_all', { sayi: dirtyCount })}
        </Button>
      ) : null}
      <Tooltip>
        <TooltipTrigger asChild>
          <span>
            <Button size="sm" onClick={onSave} disabled={!dirty || busy} title={dirty ? pt('kaydet_ve_siteyi_yeniden_uret_s') : pt('kaydedilecek_degisiklik_yok')}>
              {saving ? <LoaderCircle className="size-3.5 animate-spin" aria-hidden="true" /> : <Save aria-hidden="true" />}
              {saving ? 'Kaydediliyor…' : pt('kaydet_ve_yayinla')}
            </Button>
          </span>
        </TooltipTrigger>
        <TooltipContent>⌘S ile kaydedin</TooltipContent>
      </Tooltip>
    </div>
  )
}
