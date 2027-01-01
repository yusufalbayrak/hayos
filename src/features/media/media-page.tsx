import { UploadCloud } from 'lucide-react'
import { ErrorState, LoadingState, PageBody } from '@/components/shared/page'
import { pt } from '@/lib/i18n'
import { MediaBrokenBanner } from './media-broken-banner'
import { MediaBulkBar } from './media-bulk-bar'
import { MediaDialog } from './media-dialog'
import { MediaLibrary } from './media-library'
import { MediaSidebar } from './media-sidebar'
import { MediaTagDialogs } from './media-tag-dialogs'
import { MediaThemeAssets } from './media-theme-assets'
import { MediaToolbar } from './media-toolbar'
import { MediaUploadHeader } from './media-upload-header'
import { ThemeAssetDialog } from './theme-asset-dialog'
import { useMediaLibrary } from './use-media-library'

export { fileNameOnly } from './media-utils'

export default function MediaPage() {
  const {
    search, setSearch, searchOpen, setSearchOpen,
    folder, setFolder, typeFilter, setTypeFilter, usageFilter, setUsageFilter,
    tagFilter, setTagFilter, dateFilter, setDateFilter, view, setView,
    selectMode, setSelectMode, selectedIds, setSelectedIds, selected, setSelected,
    themeSelected, setThemeSelected, creating, setCreating, newName, setNewName,
    uploads, dragActive,
    tagToRename, setTagToRename, renameValue, setRenameValue, tagToDelete, setTagToDelete,
    media, removeFolder, createFolder, renameTag, deleteTag,
    selectFile, onDragEnter, onDragLeave, onDrop,
    allMedia, folders, tagList, unsorted, q, monthOptions, rows, themeAssets, brokenList,
    restoreBroken, selectedSet, removeMedia, toggleSelected, bulkDelete, pickItem, bumpItem, srcFor,
  } = useMediaLibrary()

  if (media.isLoading) return <PageBody><LoadingState /></PageBody>
  if (media.error) return <PageBody><ErrorState error={media.error} retry={() => void media.refetch()} /></PageBody>

  return (
    <PageBody className="flex min-h-0 flex-1 flex-col">
      <div
        onDragEnter={onDragEnter}
        onDragOver={(event) => event.preventDefault()}
        onDragLeave={onDragLeave}
        onDrop={onDrop}
        className="relative flex min-h-0 flex-1 flex-col"
      >
        {dragActive ? (
          <div className="pointer-events-none absolute inset-0 z-20 flex items-center justify-center rounded-lg border-2 border-dashed border-primary bg-background/80">
            <div className="flex flex-col items-center gap-2 text-primary"><UploadCloud className="size-10" aria-hidden="true" /><p className="font-medium">{pt('dosyalari_birakin')}</p></div>
          </div>
        ) : null}
        <MediaUploadHeader uploads={uploads} selectFile={selectFile} />
        <div className="flex min-h-0 flex-1 gap-[13px]">
          <MediaSidebar
            folder={folder}
            setFolder={setFolder}
            allMedia={allMedia}
            unsorted={unsorted}
            folders={folders}
            creating={creating}
            setCreating={setCreating}
            newName={newName}
            setNewName={setNewName}
            createFolder={createFolder}
            removeFolder={removeFolder}
            tagList={tagList}
            tagFilter={tagFilter}
            setTagFilter={setTagFilter}
            setTagToRename={setTagToRename}
            setRenameValue={setRenameValue}
            setTagToDelete={setTagToDelete}
          />
          <div className="flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto">
            <MediaToolbar
              view={view}
              setView={setView}
              selectMode={selectMode}
              setSelectMode={setSelectMode}
              setSelectedIds={setSelectedIds}
              searchOpen={searchOpen}
              setSearchOpen={setSearchOpen}
              search={search}
              setSearch={setSearch}
              typeFilter={typeFilter}
              setTypeFilter={setTypeFilter}
              usageFilter={usageFilter}
              setUsageFilter={setUsageFilter}
              dateFilter={dateFilter}
              setDateFilter={setDateFilter}
              folder={folder}
              setFolder={setFolder}
              monthOptions={monthOptions}
              allMedia={allMedia}
              unsorted={unsorted}
              folders={folders}
              tagList={tagList}
              tagFilter={tagFilter}
              setTagFilter={setTagFilter}
            />
            <MediaBrokenBanner
              brokenList={brokenList}
              allMedia={allMedia}
              restoreBroken={restoreBroken}
              removeMedia={removeMedia}
            />
            <MediaBulkBar
              selectedIds={selectedIds}
              setSelectedIds={setSelectedIds}
              rows={rows}
              bulkDelete={bulkDelete}
            />
            <MediaLibrary
              rows={rows}
              view={view}
              selectMode={selectMode}
              selectedIds={selectedIds}
              setSelectedIds={setSelectedIds}
              selectedSet={selectedSet}
              folder={folder}
              q={q}
              typeFilter={typeFilter}
              usageFilter={usageFilter}
              tagFilter={tagFilter}
              dateFilter={dateFilter}
              pickItem={pickItem}
              toggleSelected={toggleSelected}
              setSelected={setSelected}
              srcFor={srcFor}
              removeMedia={removeMedia}
            />
            <MediaThemeAssets themeAssets={themeAssets} setThemeSelected={setThemeSelected} />
          </div>
        </div>
      </div>
      <MediaDialog item={selected} folders={folders} onClose={() => setSelected(null)} onSave={bumpItem} onDelete={(id) => removeMedia.mutate(id)} />
      <ThemeAssetDialog item={themeSelected} onClose={() => setThemeSelected(null)} />
      <MediaTagDialogs
        tagToRename={tagToRename}
        setTagToRename={setTagToRename}
        renameValue={renameValue}
        setRenameValue={setRenameValue}
        renameTag={renameTag}
        tagToDelete={tagToDelete}
        setTagToDelete={setTagToDelete}
        deleteTag={deleteTag}
      />
    </PageBody>
  )
}
