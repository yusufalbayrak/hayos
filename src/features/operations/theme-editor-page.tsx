import { useCallback, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertCircle, ArrowLeft } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { CodeEditor } from '@/components/shared/code-editor'
import { EmptyState, ErrorState, LoadingState, PageBody, PageHeader } from '@/components/shared/page'
import { pt } from '@/lib/i18n'

import { isCssFile, isJsFile } from './theme-editor-utils'
export * from './theme-editor-utils'
export * from './theme-editor-inspect'
import { FileMenu } from './theme-editor-file-menu'
import { EditorToolbar } from './theme-editor-toolbar'
import { EditorPreview } from './theme-editor-preview'
import { EditorStatusLine } from './theme-editor-status'
import { EditorPane } from './theme-editor-editor-pane'
import { useThemeEditorFiles } from './use-theme-editor-files'
import { useThemeLivePreview } from './use-theme-live-preview'
import { useThemeEditorShortcuts } from './use-theme-editor-shortcuts'

export default function ThemeEditorPage() {
  const [cursor, setCursor] = useState({ line: 1, column: 1 })
  const reportCursor = useCallback((pos: { line: number; column: number }) => {
    setCursor((prev) => (prev.line === pos.line && prev.column === pos.column ? prev : pos))
  }, [])
  const [fileFilter, setFileFilter] = useState('')
  const {
    filesQuery,
    contentsQuery,
    files,
    theme,
    homeTemplate,
    activePath,
    setActivePath,
    drafts,
    setDrafts,
    saved,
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
    chooseFile,
    save,
    saveAll,
    reload,
    historyQuery,
    history,
    restoreVersion,
    confirmPending,
    busy,
  } = useThemeEditorFiles()

  const {
    live,
    setLive,
    previewMode,
    setPreviewMode,
    inspectOn,
    toggleInspect,
    clearPendingReveal,
    reveal,
    previewWrapRef,
    previewFrameRef,
    frameToken,
    frameError,
    liveBusy,
    liveAt,
    frameLivePath,
    handleFrameLoad,
    setInspectFrame,
    usedBlocks,
  } = useThemeLivePreview({
    files,
    theme,
    drafts,
    activePath,
    setActivePath,
    shownPath,
    content,
    isTemplate,
    homeTemplate,
    chooseFile,
    setCursor,
    setValidationIssues,
  })

  useThemeEditorShortcuts({ shownPath, dirty, dirtyCount, save, saveAll })

  if (filesQuery.isLoading || (files.length > 0 && drafts === null && contentsQuery.isLoading)) return <PageBody><LoadingState label={pt("tema_dosyalari_yukleniyor")} /></PageBody>
  if (filesQuery.error) return <PageBody><ErrorState error={filesQuery.error} retry={() => void filesQuery.refetch()} /></PageBody>
  if (files.length === 0) {
    return (
      <PageBody>
        <PageHeader
          title={pt("temayi_duzenle")}
          action={<Button variant="outline" asChild><Link to="/themes"><ArrowLeft aria-hidden="true" />{pt('temalara_don')}</Link></Button>}
        />
        <EmptyState title={theme ? pt('duzenlenebilir_dosya_yok') : 'Etkin tema yok'} detail={theme ? pt('bu_temada_html_css_js_php_dosyasi_buluna') : pt('once_temalar_sayfasindan_bir_temayi_etki')} />
      </PageBody>
    )
  }

  const codeLanguage = isCssFile(shownPath) ? 'css' : isJsFile(shownPath) ? 'javascript' : 'html'
  const onCodeChange = (value: string) => {
    setDrafts((current) => ({ ...current, [shownPath]: value }))
    if (validationIssues) setValidationIssues(null)
  }
  const statusLine = (
    <EditorStatusLine cursor={cursor} contentLength={content.length} shownPath={shownPath} dirty={dirty} lastReleased={lastReleased[shownPath]} />
  )

  const editorPane = (
    <EditorPane
      active={active}
      drafts={drafts}
      loaded={loaded}
      contentsLoading={contentsQuery.isLoading}
      shownPath={shownPath}
      reloadPending={reload.isPending}
      onReload={(path) => reload.mutate(path)}
      usedBlocks={usedBlocks}
      onChooseFile={chooseFile}
      content={content}
      onCodeChange={onCodeChange}
      onCursorChange={reportCursor}
      codeLanguage={codeLanguage}
      reveal={reveal}
      statusLine={statusLine}
    />
  )

  return (
    <PageBody className="space-y-[13px]">
      <PageHeader
        className="pb-3"
        title={<>{pt('te_edit_theme')}{theme ? <span className="align-middle text-sm font-normal text-muted-foreground"> · {theme.name} v{theme.version}</span> : null}</>}
        action={<Button variant="outline" asChild><Link to="/themes"><ArrowLeft aria-hidden="true" />{pt('temalara_don')}</Link></Button>}
      />

      <div className="m-0 space-y-[13px]">
        <div className="min-w-0">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div className="flex min-w-0 flex-wrap items-center gap-2">
              <FileMenu
                active={active}
                theme={theme}
                files={files}
                shownPath={shownPath}
                isTemplate={isTemplate}
                homeTemplate={homeTemplate}
                fileFilter={fileFilter}
                onFileFilterChange={setFileFilter}
                drafts={drafts}
                saved={saved}
                dirty={dirty}
                onChooseFile={chooseFile}
              />
            </div>
            <EditorToolbar
              live={live}
              onToggleLive={() => setLive((value) => !value)}
              shownPath={shownPath}
              content={content}
              onDraftChange={onCodeChange}
              onReloadClick={() => { if (dirty) setPendingAction({ kind: 'reload' }); else if (shownPath) reload.mutate(shownPath) }}
              reloadPending={reload.isPending}
              history={history}
              historyLoading={historyQuery.isFetching}
              onRestoreVersion={restoreVersion}
              dirtyCount={dirtyCount}
              busy={busy}
              saveAllPending={saveAll.isPending}
              onSaveAll={() => saveAll.mutate()}
              dirty={dirty}
              saving={save.isPending}
              onSave={() => save.mutate(shownPath)}
              activeLabel={active?.label ?? ''}
            />
          </div>

          {validationIssues && validationIssues.length > 0 ? (
            <div role="alert" className="mb-3 rounded-md border border-destructive/40 bg-destructive/5 p-3">
              <p className="flex items-center gap-2 text-sm font-medium text-destructive"><AlertCircle className="size-4" aria-hidden="true" />{pt('kaydedilmedi_dogrulama_engelledi')}</p>
              <ul className="mt-2 space-y-1 text-xs text-muted-foreground">
                {validationIssues.slice(0, 6).map((issue) => <li key={issue} className="flex items-start gap-1.5"><span className="mt-1.5 size-1 shrink-0 rounded-full bg-destructive" aria-hidden="true" />{issue}</li>)}
              </ul>
            </div>
          ) : null}

          {live ? (
            <div className="h-[calc(100dvh-290px)] flex min-h-[520px] min-w-0 flex-col gap-[13px] 2xl:grid 2xl:grid-cols-2 2xl:items-stretch">
              <div className="flex min-h-0 min-w-0 flex-[4] flex-col overflow-hidden">
                <div className="min-h-0 flex-1">
                  <CodeEditor
                    id="theme-code"
                    value={content}
                    onChange={onCodeChange}
                    onCursorChange={reportCursor}
                    language={codeLanguage}
                    fluid
                    reveal={reveal}
                  />
                </div>
                <div className="mt-2 shrink-0">{statusLine}</div>
              </div>
              <EditorPreview
                activeLabel={active?.label ?? ''}
                inspectOn={inspectOn}
                onToggleInspect={toggleInspect}
                previewMode={previewMode}
                onPreviewModeChange={setPreviewMode}
                previewWrapRef={previewWrapRef}
                previewFrameRef={previewFrameRef}
                frameToken={frameToken}
                frameError={frameError}
                liveBusy={liveBusy}
                liveAt={liveAt}
                frameLivePath={frameLivePath.current}
                onFrameLoad={handleFrameLoad}
                setInspectFrame={setInspectFrame}
              />
            </div>
          ) : editorPane}
        </div>
      </div>

      <AlertDialog open={pendingAction !== null} onOpenChange={(open) => { if (!open) { setPendingAction(null); clearPendingReveal() } }}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{pendingAction?.kind === 'restore' ? pt('bu_surume_geri_donulsun_mu') : pendingAction?.kind === 'reload' ? pt('dosya_diskten_yeniden_yuklensin_mi') : pt('dosya_degistirilsin_mi')}</AlertDialogTitle>
            <AlertDialogDescription>
              {pendingAction?.kind === 'restore'
                ? pt('kaybedilmemis_degisiklikler_atilacak')
                : pendingAction?.kind === 'reload'
                  ? pt('kaydedilmemis_degisiklikler_atilacak_ve')
                  : pt('bu_dosyada_kaybedilmemis_degisiklikler_v')}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{pt('vazgec')}</AlertDialogCancel>
            <AlertDialogAction onClick={confirmPending}>{pt('devam_et')}</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </PageBody>
  )
}
